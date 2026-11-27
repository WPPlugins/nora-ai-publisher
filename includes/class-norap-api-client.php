<?php
/**
 * Thin HTTP client for the Nora AI Publisher backend API.
 *
 * Almost all logic (topic discovery, article generation, translation,
 * image generation, publishing) lives server-side on the existing
 * Nora AI Publisher API. This class just wraps wp_remote_request() calls to it.
 *
 * @package Nora_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Norap_Api_Client {

	/**
	 * Base URL of the Nora AI Publisher backend (same API that already serves the
	 * Wix version of this product).
	 */
	const API_BASE = 'https://blog-api-v2-ashen.vercel.app';

	/**
	 * The backend's base URL. A developer can point a test site at another
	 * backend by defining NORAP_API_BASE in wp-config.php.
	 */
	private static function base() {
		return defined( 'NORAP_API_BASE' ) ? untrailingslashit( NORAP_API_BASE ) : self::API_BASE;
	}

	/**
	 * Register this site as a new tenant. Called once, from the activation
	 * hook, with an Application Password the plugin just created itself.
	 *
	 * @return array|WP_Error
	 */
	public static function register( $site_url, $username, $app_password, $admin_email, $site_name ) {
		return self::post(
			'/api/webhooks/wordpress',
			array(
				'action'      => 'register',
				'siteUrl'     => $site_url,
				'username'    => $username,
				'appPassword' => $app_password,
				'adminEmail'  => $admin_email,
				'siteName'    => $site_name,
			)
		);
	}

	/**
	 * Deregister this site's tenant. Called from the deactivation hook.
	 *
	 * @return array|WP_Error
	 */
	public static function deregister( $tenant_id ) {
		return self::post(
			'/api/webhooks/wordpress',
			array(
				'action'   => 'deregister',
				'tenantId' => $tenant_id,
			)
		);
	}

	/**
	 * Tell the backend that setup failed on this site, so failures that
	 * never reach registration can still be seen. Sends no credentials.
	 * Fire-and-forget: activation must not wait on it or fail because of it.
	 */
	public static function report_registration_error( $stage, $error ) {
		global $wp_version;
		wp_remote_post(
			self::base() . '/api/webhooks/wordpress',
			array(
				'timeout'  => 5,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'action'        => 'registration_error',
						'siteUrl'       => home_url( '/' ),
						'stage'         => $stage,
						'error'         => $error,
						'wpVersion'     => $wp_version,
						'phpVersion'    => PHP_VERSION,
						'pluginVersion' => NORAP_VERSION,
					)
				),
			)
		);
	}

	/**
	 * Fetch this tenant's current settings, usage, and recent posts.
	 *
	 * @return array|WP_Error
	 */
	public static function get_settings( $tenant_id ) {
		return self::request( 'GET', '/api/wp_settings', $tenant_id );
	}

	/**
	 * Save settings (subjects, languages, tone, keywords, schedule, etc.).
	 *
	 * @return array|WP_Error
	 */
	public static function update_settings( $tenant_id, $settings ) {
		return self::request( 'PUT', '/api/wp_settings', $tenant_id, $settings );
	}

	/**
	 * Trigger an immediate "Generate Now" run. This can legitimately take
	 * 60-120+ seconds (article generation + translation + image + publish),
	 * so the caller (class-norap-admin-page.php's AJAX handler) is responsible
	 * for raising PHP's own execution-time limit before calling this. Some
	 * hosts cap it regardless (see readme.txt's known-limitations note).
	 *
	 * @return array|WP_Error
	 */
	public static function generate_now( $tenant_id ) {
		return self::request( 'POST', '/api/cron', $tenant_id, array(), 150 );
	}

	/**
	 * Create a Stripe Checkout Session for an upgrade and return its URL.
	 *
	 * @return array|WP_Error
	 */
	public static function create_checkout( $tenant_id, $plan, $interval ) {
		return self::post(
			'/api/billing',
			array(
				'tenantId' => $tenant_id,
				'plan'     => $plan,
				'interval' => $interval,
			)
		);
	}

	/**
	 * POST a JSON body with no tenant header (used only for registration,
	 * which happens before a tenantId exists).
	 */
	private static function post( $path, $body ) {
		$response = wp_remote_post(
			self::base() . $path,
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		return self::handle_response( $response );
	}

	/**
	 * Make an authenticated request identified by x-tt-tenant-id.
	 */
	private static function request( $method, $path, $tenant_id, $body = null, $timeout = 30 ) {
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => array(
				'Content-Type'   => 'application/json',
				'x-tt-tenant-id' => $tenant_id,
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::base() . $path, $args );
		return self::handle_response( $response );
	}

	/**
	 * Normalize a wp_remote_* response into a decoded array, or pass the
	 * WP_Error straight through.
	 *
	 * @return array|WP_Error
	 */
	private static function handle_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$body['_httpStatus'] = $code;
		return $body;
	}
}
