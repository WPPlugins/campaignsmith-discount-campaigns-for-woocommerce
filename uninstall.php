<?php
/**
 * Uninstall.
 *
 * @package CampaignSmith
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove the data of one site, if its owner asked for it in the settings.
 */
function campaignsmith_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'campaignsmith_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_data'] ) ) {
		return;
	}
	foreach ( array( 'campaigns', 'views', 'sales' ) as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dropping the plugin's own tables.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'campaignsmith_' . $table ) );
	}
	delete_option( 'campaignsmith_settings' );
	delete_option( 'campaignsmith_db_version' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $campaignsmith_site_id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		switch_to_blog( $campaignsmith_site_id );
		campaignsmith_uninstall_site();
		restore_current_blog();
	}
} else {
	campaignsmith_uninstall_site();
}
