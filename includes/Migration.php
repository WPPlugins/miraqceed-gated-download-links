<?php
namespace GatedDownloadLinks;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the update steps when the stored version differs from GDLINKS_VERSION, then Install::install().
 *
 * Every step does nothing when there is nothing to do and gives the same result however often it runs,
 * so a run that stopped half-way is finished by the next one.
 */
class Migration {

	/** Option left by the 0.3.0 data move; no longer read, so the update deletes it. */
	const OLD_MARKER_OPTION = 'gdlinks_legacy';

	/** @var string Reason the last run() failed ('' after a successful run). */
	private static $last_error = '';

	/**
	 * Runs all steps under a named lock, then Install::install() (table, daily job, gdlinks_db_version) under the same lock.
	 *
	 * @return bool True when every step finished. False when another request holds the lock or a step failed.
	 */
	public static function run(): bool {
		global $wpdb;
		self::$last_error = '';

		$name   = self::lock_name();
		$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( null !== $locked && '1' !== (string) $locked ) {
			self::fail( 'another request holds the migration lock' );
			return false;
		}
		// null: the database has no named locks. Run without one; every step is safe to repeat.

		try {
			foreach ( self::steps() as $step_name => $step ) {
				try {
					call_user_func( $step );
				} catch ( \Throwable $e ) {
					self::fail( sprintf( 'step "%s" failed: %s', $step_name, $e->getMessage() ) );
					return false;
				}
			}
			// Still under the lock: once gdlinks_db_version is written, no other request starts the steps again.
			try {
				Install::install();
			} catch ( \Throwable $e ) {
				self::fail( 'install failed: ' . $e->getMessage() );
				return false;
			}
		} finally {
			if ( '1' === (string) $locked ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		return true;
	}

	/**
	 * The steps in the order they run. Each throws \RuntimeException when it fails.
	 *
	 * @return array<string, callable>
	 */
	public static function steps(): array {
		$steps = array(
			'cleanup' => array( __CLASS__, 'cleanup' ),
		);
		/**
		 * Replaces the migration steps.
		 *
		 * @internal Exists only so tests can make a step fail; it is not a public API.
		 */
		return (array) apply_filters( 'gdlinks_migration_steps', $steps );
	}

	/**
	 * MySQL named lock for this site's migration (at most 64 characters).
	 */
	public static function lock_name(): string {
		global $wpdb;
		return 'gdlinks_migrate_' . md5( DB_NAME . '|' . $wpdb->prefix );
	}

	public static function last_error(): string {
		return self::$last_error;
	}

	private static function fail( string $reason ): void {
		self::$last_error = $reason;
		error_log( 'Miraqceed Gated Download Links: data migration did not finish: ' . $reason ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/* ---------- steps ---------- */

	/**
	 * Step "cleanup": deletes the marker option of the 0.3.0 data move, which nothing reads any more.
	 *
	 * @throws \RuntimeException When the option is still there afterwards.
	 */
	public static function cleanup(): void {
		delete_option( self::OLD_MARKER_OPTION );
		if ( false !== get_option( self::OLD_MARKER_OPTION ) ) {
			throw new \RuntimeException( 'could not delete gdlinks_legacy' );
		}
	}
}
