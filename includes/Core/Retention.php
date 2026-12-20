<?php
namespace GatedDownloadLinks\Core;

defined( 'ABSPATH' ) || exit;

class Retention {

	const DEFAULT_DAYS = 365;

	public static function hooks(): void {
		add_action( 'gdlinks_daily', array( __CLASS__, 'run' ) );
	}

	public static function days(): int {
		$days = (int) get_option( 'gdlinks_retention_days', self::DEFAULT_DAYS );
		return min( 3650, max( 1, $days ) );
	}

	/** Deletes request records older than the retention setting. Returns the number deleted. */
	public static function run(): int {
		return Requests::purge_older_than( self::days() );
	}
}
