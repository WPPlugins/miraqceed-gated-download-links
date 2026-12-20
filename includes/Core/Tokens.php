<?php
namespace GatedDownloadLinks\Core;

defined( 'ABSPATH' ) || exit;

class Tokens {

	public static function generate(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	public static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}
}
