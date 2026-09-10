<?php
/**
 * Plugin deactivation: deregisters this site's tenant with the backend and
 * revokes the Application Password Nora AI Publisher created for itself.
 *
 * @package Nora_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs on register_deactivation_hook().
 */
function norap_deactivate() {
	$tenant_id = get_option( 'norap_tenant_id' );
	if ( $tenant_id ) {
		// Best-effort. If the backend is unreachable, the tenant record
		// simply stays "isActive" until the next scheduled run finds this
		// site's credentials revoked and its posts start failing; nothing
		// destructive happens locally either way.
		Norap_Api_Client::deregister( $tenant_id );
	}

	$uuid     = get_option( 'norap_app_password_uuid' );
	$username = get_option( 'norap_admin_username' );
	if ( $uuid && $username ) {
		$user = get_user_by( 'login', $username );
		if ( $user ) {
			WP_Application_Passwords::delete_application_password( $user->ID, $uuid );
		}
	}

	delete_option( 'norap_tenant_id' );
	delete_option( 'norap_license_key' );
	delete_option( 'norap_app_password_uuid' );
	delete_option( 'norap_admin_username' );
	delete_option( 'norap_registration_error' );
}
