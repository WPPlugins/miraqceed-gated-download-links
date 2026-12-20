<?php
namespace GatedDownloadLinks\Core;

defined( 'ABSPATH' ) || exit;

class DownloadEndpoint {

	const QUERY_VAR = 'gdlinks';

	const NONCE_FIELD = 'gdlinks_nonce';

	public static function hooks(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 1 );
	}

	public static function url( string $token ): string {
		return add_query_arg( self::QUERY_VAR, $token, home_url( '/' ) );
	}

	public static function nonce_action( int $request_id ): string {
		return 'gdlinks_download_' . $request_id;
	}

	/**
	 * Decides what to show. Does not send output or exit.
	 *
	 * @return array{view:string,status:int,request:?array,material:?array,notice:bool} 'notice' is true when a POST came with a missing, wrong or stale nonce.
	 */
	public static function resolve( string $token, string $method ): array {
		$result = array(
			'view'     => 'not_found',
			'status'   => 404,
			'request'  => null,
			'material' => null,
			'notice'   => false,
		);

		$request = Requests::find_by_token( $token );
		if ( ! $request ) {
			return $result;
		}
		$result['request'] = $request;

		if ( Requests::is_expired( $request ) ) {
			$result['view']     = 'expired';
			$result['status']   = 410;
			$result['material'] = Materials::get( (int) $request['material_id'] );
			return $result;
		}

		$material = Materials::get( (int) $request['material_id'] );
		if ( ! $material || null === self::file_path( $material ) ) {
			$result['view']     = 'unavailable';
			$result['status']   = 410;
			$result['material'] = $material;
			return $result;
		}
		$result['material'] = $material;

		$result['view']   = 'landing';
		$result['status'] = 200;

		if ( 'POST' === strtoupper( $method ) ) {
			$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
			if ( '' !== $nonce && wp_verify_nonce( $nonce, self::nonce_action( (int) $request['id'] ) ) ) {
				Requests::record_download( (int) $request['id'] );
				$result['view'] = 'download';
			} else {
				$result['notice'] = true; // E.g. the page was cached or left open too long: ask to press Download again.
			}
		}
		return $result;
	}

	/**
	 * Absolute path of the material's file, only if it exists inside the private folder.
	 */
	public static function file_path( array $material ): ?string {
		if ( empty( $material['file'] ) ) {
			return null;
		}
		$path = realpath( FileStore::path( (string) $material['file'] ) );
		if ( false === $path || ! is_file( $path ) ) {
			return null;
		}
		$dir = realpath( FileStore::dir() );
		if ( false !== $dir && 0 === strpos( $path, rtrim( $dir, '/\\' ) . DIRECTORY_SEPARATOR ) ) {
			return $path;
		}
		return null;
	}

	public static function content_disposition( string $name ): string {
		$ascii = preg_replace( '/[^\x20-\x7E]+/', '_', $name );
		$ascii = str_replace( array( '"', '\\', '%' ), '_', (string) $ascii );
		if ( '' === trim( pathinfo( $ascii, PATHINFO_FILENAME ), '_. ' ) ) {
			$ext   = pathinfo( $name, PATHINFO_EXTENSION );
			$ascii = 'download' . ( preg_match( '/^[A-Za-z0-9]{1,10}$/', $ext ) ? '.' . $ext : '' );
		}
		return 'attachment; filename="' . $ascii . "\"; filename*=UTF-8''" . rawurlencode( $name );
	}

	/**
	 * The download token of this request, or null when the request is not for this plugin.
	 */
	public static function token_from_request(): ?string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token itself is the secret.
		if ( isset( $_GET[ self::QUERY_VAR ] ) && is_string( $_GET[ self::QUERY_VAR ] ) ) {
			return self::clean_token( wp_unslash( $_GET[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_token().
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return null;
	}

	private static function clean_token( string $raw ): string {
		return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $raw );
	}

	/**
	 * Thin output side: headers, body, exit.
	 */
	public static function handle(): void {
		$token = self::token_from_request();
		if ( null === $token ) {
			return; // Not a download link of this plugin: leave the request to WordPress.
		}
		// This page carries a per-visit nonce and a secret token: keep page caches and CDNs from storing it.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard flag read by caching plugins.
		}
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'gated-download-links download page' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's documented hook.

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		$result = self::resolve( (string) $token, $method );

		self::send_headers( $result['status'] );

		if ( 'download' === $result['view'] ) {
			$path = self::file_path( $result['material'] );
			if ( null !== $path ) {
				$name = '' !== $result['material']['original_name'] ? $result['material']['original_name'] : basename( $path );
				$mime = '' !== $result['material']['mime'] ? $result['material']['mime'] : 'application/octet-stream';
				header( 'Content-Type: ' . $mime );
				header( 'Content-Disposition: ' . self::content_disposition( $name ) );
				header( 'Content-Length: ' . filesize( $path ) );
				self::clean_output_buffers();
				readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
				exit;
			}
			$result['view']   = 'unavailable';
			$result['status'] = 410;
			status_header( 410 );
		}

		header( 'Content-Type: text/html; charset=utf-8' );
		self::clean_output_buffers();
		self::output( $result );
		exit;
	}

	/**
	 * Discards open output buffers. Bounded: a non-removable buffer stops the loop.
	 */
	public static function clean_output_buffers(): void {
		$levels = ob_get_level();
		for ( $i = 0; $i < $levels; $i++ ) {
			if ( ! @ob_end_clean() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				break;
			}
		}
	}

	private static function send_headers( int $status ): void {
		status_header( $status );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Cache-Control: no-store' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: DENY' );
	}

	/**
	 * Prints the page for the result: the landing page, the expired-link page or the "not available" page.
	 * The template gets its values in $args and escapes them itself.
	 */
	public static function output( array $result ): void {
		$view = in_array( $result['view'], array( 'landing', 'expired' ), true ) ? $result['view'] : 'unavailable';
		$args = array(
			'site_name' => get_bloginfo( 'name' ),
			'title'     => $result['material'] ? $result['material']['title'] : '',
			'lang'      => str_replace( '_', '-', get_locale() ),
			'nonce'     => '',
			'notice'    => ! empty( $result['notice'] ) ? __( 'Please press Download again.', 'miraqceed-gated-download-links' ) : '',
			'back_url'  => RequestAgain::url( $result['material'], (int) ( $result['request']['page_id'] ?? 0 ) ),
		);
		if ( 'landing' === $view && $result['request'] ) {
			$args['nonce'] = wp_create_nonce( self::nonce_action( (int) $result['request']['id'] ) );
		}
		wp_register_style( 'gdlinks-download-page', plugins_url( 'assets/css/download-page.css', GDLINKS_FILE ), array(), GDLINKS_VERSION );
		include GDLINKS_DIR . 'templates/' . $view . '.php';
	}
}
