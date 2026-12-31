<?php
/**
 * Custom database table installer (strictly 2 tables).
 *
 * @package RestroFlow\Database
 */

declare(strict_types=1);

namespace RestroFlow\Database;

/**
 * Installs and names the rf_tables and rf_kots tables via dbDelta().
 */
final class Schema {

	/**
	 * Return full table name for restaurant tables.
	 */
	public static function tables_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'rf_tables';
	}

	/**
	 * Return full table name for KOT tickets.
	 */
	public static function kots_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'rf_kots';
	}

	/**
	 * Create or update the two custom tables and seed default tables on fresh install.
	 */
	public static function create_tables(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset_collate = $wpdb->get_charset_collate();
		$tables_table    = self::tables_table();
		$kots_table      = self::kots_table();

		$sql_tables = "CREATE TABLE {$tables_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			floor_name varchar(100) NOT NULL DEFAULT 'Main Hall',
			table_name varchar(50) NOT NULL,
			capacity smallint(5) unsigned NOT NULL DEFAULT 4,
			status varchar(20) NOT NULL DEFAULT 'vacant',
			current_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY floor_table (floor_name, table_name),
			KEY status_idx (status),
			KEY order_idx (current_order_id)
		) {$charset_collate};";

		$sql_kots = "CREATE TABLE {$kots_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kot_number int(10) unsigned NOT NULL,
			order_id bigint(20) unsigned NOT NULL,
			station varchar(50) NOT NULL DEFAULT 'main',
			items_json longtext NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			printed_at datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY order_idx (order_id),
			KEY status_created_idx (status, created_at),
			KEY station_idx (station)
		) {$charset_collate};";

		dbDelta( $sql_tables );
		dbDelta( $sql_kots );

		// Seed starter tables if none exist yet.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$existing_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables_table}" );
		if ( 0 === $existing_count ) {
			$now = current_time( 'mysql' );
			for ( $i = 1; $i <= 8; $i++ ) {
				$capacity = $i <= 4 ? 4 : 6;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert(
					$tables_table,
					array(
						'floor_name'       => 'Main Hall',
						'table_name'       => 'T' . $i,
						'capacity'         => $capacity,
						'status'           => 'vacant',
						'current_order_id' => 0,
						'updated_at'       => $now,
					),
					array( '%s', '%s', '%d', '%s', '%d', '%s' )
				);
			}
		}
	}
}
