<?php
namespace GatedDownloadLinks;

defined( 'ABSPATH' ) || exit;

class Install {

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'gdlinks_requests';
	}

	/**
	 * Activation hook: runs the update steps, then creates what is missing (both in Migration::run()).
	 * When a step does not finish, nothing is created.
	 */
	public static function activate(): void {
		Migration::run(); // Ends with install() inside the migration lock; does nothing more when a step fails.
	}

	/**
	 * Creates or updates the table, schedules the daily job and records the version.
	 * Writing gdlinks_db_version is the sign that the update finished.
	 *
	 * @throws \RuntimeException When the table lacks a column after dbDelta() (dbDelta() does not report failures).
	 *                           Nothing is recorded then, so the update is tried again on the next page load.
	 */
	public static function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( self::create_table_sql( self::table() ) );

		if ( ! self::has_column( 'page_id' ) ) {
			throw new \RuntimeException( 'the requests table has no page_id column (could not add it)' );
		}

		update_option( 'gdlinks_db_version', GDLINKS_VERSION );

		if ( ! wp_next_scheduled( 'gdlinks_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'gdlinks_daily' );
		}
	}

	/**
	 * Whether the requests table has the column.
	 */
	public static function has_column( string $column ): bool {
		global $wpdb;
		return null !== $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', self::table(), $wpdb->esc_like( $column ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table; schema check, nothing to cache.
	}

	/**
	 * CREATE TABLE statement for the requests table under the given name.
	 */
	public static function create_table_sql( string $table ): string {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			material_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(32) NOT NULL DEFAULT '',
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			page_id bigint(20) unsigned NOT NULL DEFAULT 0,
			company varchar(255) NOT NULL DEFAULT '',
			name varchar(255) NOT NULL DEFAULT '',
			email varchar(255) NOT NULL DEFAULT '',
			fields longtext,
			token_hash char(64) NOT NULL,
			expires_at datetime NOT NULL,
			created_at datetime NOT NULL,
			first_downloaded_at datetime DEFAULT NULL,
			download_count int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY material_id (material_id),
			KEY email (email),
			KEY created_at (created_at)
		) {$charset};";
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'gdlinks_daily' );
	}
}
