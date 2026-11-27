<?php
/**
 * Plugin activation: creates a WordPress Application Password for
 * Nora AI Publisher (no manual credential entry needed) and registers this site
 * as a new tenant with the backend.
 *
 * @package Nora_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save a setup failure for the admin page and report it to the backend.
 * Only for failures the backend cannot see: when registration reaches it and
 * is refused there, it already logs that itself.
 */
function norap_registration_failed( $stage, $message ) {
	update_option( 'norap_registration_error', $message );
	Norap_Api_Client::report_registration_error( $stage, $message );
}

/**
 * Runs on register_activation_hook(). Idempotent, safe to run again if a
 * previous registration attempt failed (see norap_registration_error option).
 */
function norap_activate() {
	// Already registered, nothing to do (e.g. plugin was deactivated then
	// reactivated without an intervening uninstall).
	if ( get_option( 'norap_tenant_id' ) ) {
		return;
	}

	$user = wp_get_current_user();
	if ( ! $user || ! $user->exists() ) {
		norap_registration_failed( 'no_user', 'No current user context during activation.' );
		return;
	}

	if ( ! class_exists( 'WP_Application_Passwords' ) ) {
		norap_registration_failed( 'no_app_passwords', 'Application Passwords are not available on this WordPress install (requires WordPress 5.6+).' );
		return;
	}

	$app_password_name = sprintf( 'Nora AI Publisher (%s)', gmdate( 'Y-m-d H:i' ) );
	$created            = WP_Application_Passwords::create_new_application_password(
		$user->ID,
		array( 'name' => $app_password_name )
	);

	if ( is_wp_error( $created ) ) {
		norap_registration_failed( 'app_password_create', $created->get_error_message() );
		return;
	}

	list( $new_password, $item ) = $created;

	// Stored so deactivation can revoke exactly this Application Password.
	update_option( 'norap_app_password_uuid', $item['uuid'] );
	update_option( 'norap_admin_username', $user->user_login );

	$response = Norap_Api_Client::register(
		home_url( '/' ),
		$user->user_login,
		$new_password,
		$user->user_email,
		get_bloginfo( 'name' )
	);

	if ( is_wp_error( $response ) ) {
		norap_registration_failed( 'register_request', $response->get_error_message() );
		WP_Application_Passwords::delete_application_password( $user->ID, $item['uuid'] );
		return;
	}

	if ( ! empty( $response['success'] ) ) {
		update_option( 'norap_tenant_id', sanitize_text_field( $response['tenantId'] ) );
		update_option( 'norap_license_key', sanitize_text_field( $response['licenseKey'] ) );
		delete_option( 'norap_registration_error' );
	} else {
		$error_message = isset( $response['error'] ) ? $response['error'] : 'Unknown registration error.';
		update_option( 'norap_registration_error', $error_message );
		// Registration failed server-side, roll back the Application
		// Password we just created rather than leaving an orphaned one.
		WP_Application_Passwords::delete_application_password( $user->ID, $item['uuid'] );
		delete_option( 'norap_app_password_uuid' );
		delete_option( 'norap_admin_username' );
	}
}

/**
 * Re-run registration from the admin page's "Retry" button after a failed
 * activation attempt (e.g. the site wasn't reachable, or Application
 * Passwords were disabled by a security plugin at the time).
 */
function norap_retry_registration() {
	delete_option( 'norap_tenant_id' );
	norap_activate();
}
