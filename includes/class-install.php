<?php
/**
 * Database installation.
 *
 * @package CampaignSmith
 */

namespace CampaignSmith;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the plugin tables.
 */
final class Install {

	const DB_VERSION = '1';

	/**
	 * Plugin activation.
	 *
	 * On a network activation every other site installs itself on its first request.
	 */
	public static function activate() {
		self::create_tables();
	}

	/**
	 * Create the tables when they are missing or outdated.
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( 'campaignsmith_db_version' ) ) {
			self::create_tables();
		}
	}

	/**
	 * Full name of a plugin table.
	 *
	 * @param string $name campaigns, views or sales.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'campaignsmith_' . $name;
	}

	/**
	 * Run dbDelta.
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate   = $wpdb->get_charset_collate();
		$campaigns = self::table( 'campaigns' );
		$views     = self::table( 'views' );
		$sales     = self::table( 'sales' );

		dbDelta(
			"CREATE TABLE {$campaigns} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  type varchar(20) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'active',
  scope varchar(20) NOT NULL DEFAULT 'all',
  scope_ids longtext NULL,
  rules longtext NULL,
  options longtext NULL,
  start_at datetime NULL DEFAULT NULL,
  end_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status_end (status,end_at)
) {$collate};"
		);

		dbDelta(
			"CREATE TABLE {$views} (
  campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  day date NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (campaign_id,product_id,day),
  KEY day (day)
) {$collate};"
		);

		dbDelta(
			"CREATE TABLE {$sales} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(30) NOT NULL DEFAULT '',
  quantity double NOT NULL DEFAULT 0,
  revenue decimal(19,4) NOT NULL DEFAULT 0,
  discount decimal(19,4) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY campaign_created (campaign_id,created_at),
  KEY order_id (order_id)
) {$collate};"
		);

		update_option( 'campaignsmith_db_version', self::DB_VERSION );
	}
}
