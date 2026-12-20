<?php
namespace GatedDownloadLinks\Core;

defined( 'ABSPATH' ) || exit;

class FileStore {

	const REACHABLE_TRANSIENT = 'gdlinks_store_reachable';

	const PROBE_FILE = 'gdlinks-probe.txt';

	const PROBE_BODY = 'gdlinks-probe';

	public static function dir(): string {
		$upload = wp_upload_dir();
		return $upload['basedir'] . '/gdlinks-private';
	}

	public static function ensure_protection(): void {
		$dir = self::dir();
		wp_mkdir_p( $dir );
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			$rules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
			file_put_contents( $dir . '/.htaccess', $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Stores a file that is already on the server (tests, development scripts), through wp_handle_sideload().
	 * The file at $path is moved away.
	 *
	 * @return array|\WP_Error See receive().
	 */
	public static function store( string $path, string $original_name ) {
		$file = array(
			'name'     => $original_name,
			'tmp_name' => $path,
			'size'     => is_file( $path ) ? (int) filesize( $path ) : 0,
			'error'    => 0,
			'type'     => '',
		);
		return self::receive( $file, 'sideload' );
	}

	/**
	 * Stores a file uploaded from the document screen (one entry of $_FILES), through wp_handle_upload().
	 *
	 * @param array $file Entry of $_FILES: name, type, tmp_name, error, size.
	 * @return array|\WP_Error See receive().
	 */
	public static function store_upload( array $file ) {
		return self::receive( $file, 'upload' );
	}

	/**
	 * Checks the file type, then lets WordPress move the file into the private folder under a random name.
	 *
	 * @param array  $file Entry of $_FILES, or the same shape for a file already on the server.
	 * @param string $how  'upload' (wp_handle_upload) or 'sideload' (wp_handle_sideload).
	 * @return array|\WP_Error array{file: string, original_name: string, mime: string} on success.
	 */
	private static function receive( array $file, string $how ) {
		$original = self::display_name( (string) ( $file['name'] ?? '' ) );
		$tmp      = (string) ( $file['tmp_name'] ?? '' );

		// Checked here too: wp_handle_upload() skips its own type check for users who may upload anything.
		$check = wp_check_filetype_and_ext( $tmp, $original );
		$ext   = $check['ext'];
		$mime  = $check['type'];
		if ( ! $ext || ! $mime || ! in_array( $mime, get_allowed_mime_types(), true ) ) {
			return new \WP_Error( 'gdlinks_file_type', __( 'This file type is not allowed.', 'miraqceed-gated-download-links' ) );
		}

		$saved_error = new \WP_Error( 'gdlinks_file_save', __( 'The file could not be saved.', 'miraqceed-gated-download-links' ) );
		self::ensure_protection();
		if ( ! is_file( self::dir() . '/index.php' ) || ! is_file( self::dir() . '/.htaccess' ) ) {
			return $saved_error; // Never put a file into a folder without its guards.
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file['name'] = $original;
		$overrides    = array(
			'test_form'                => false,
			'unique_filename_callback' => array( __CLASS__, 'random_filename' ),
		);
		add_filter( 'upload_dir', array( __CLASS__, 'private_upload_dir' ) );
		try {
			$result = 'upload' === $how ? wp_handle_upload( $file, $overrides ) : wp_handle_sideload( $file, $overrides );
		} finally {
			remove_filter( 'upload_dir', array( __CLASS__, 'private_upload_dir' ) );
		}

		if ( ! is_array( $result ) || isset( $result['error'] ) || empty( $result['file'] ) ) {
			$message = is_array( $result ) && isset( $result['error'] ) ? (string) $result['error'] : '';
			return '' !== $message ? new \WP_Error( 'gdlinks_file_save', $message ) : $saved_error;
		}

		// Another plugin's filter may have changed the name or the folder: keep only a random name inside the private folder.
		$stored = (string) $result['file'];
		$name   = wp_basename( $stored );
		$folder = realpath( dirname( $stored ) );
		if ( false === $folder || realpath( self::dir() ) !== $folder || ! preg_match( '/^[0-9a-f]{32}\.[A-Za-z0-9]+$/', $name ) ) {
			wp_delete_file( $stored );
			return $saved_error;
		}

		return array(
			'file'          => $name,
			'original_name' => $original,
			'mime'          => $mime,
		);
	}

	/**
	 * upload_dir filter used only while receive() runs: points the upload folder at the private folder.
	 * basedir and baseurl stay as they are, so dir() keeps giving the same folder.
	 *
	 * @param array $uploads Values of wp_upload_dir().
	 */
	public static function private_upload_dir( array $uploads ): array {
		$uploads['path']   = $uploads['basedir'] . '/gdlinks-private';
		$uploads['url']    = $uploads['baseurl'] . '/gdlinks-private';
		$uploads['subdir'] = '/gdlinks-private';
		return $uploads;
	}

	/**
	 * unique_filename_callback of receive(): a random, unguessable name with the file's extension.
	 *
	 * @param string $dir  Folder (not used).
	 * @param string $name File name (not used).
	 * @param string $ext  Extension with its dot, for example ".pdf".
	 */
	public static function random_filename( $dir, $name, $ext ): string {
		return bin2hex( random_bytes( 16 ) ) . $ext;
	}

	/**
	 * The human-facing name of a material's file (shown in the admin and used as the
	 * download's file name). Deliberately not sanitize_file_name(): plugins common on
	 * Japanese sites (WP Multibyte Patch) replace multibyte names with a hash there.
	 * Only path parts, reserved characters and control characters are removed; the
	 * stored file always gets its own random name.
	 */
	public static function display_name( string $name, string $ext = '' ): string {
		$name = wp_basename( str_replace( '\\', '/', $name ) );
		$name = (string) preg_replace( '/[\/:*?"<>|\x00-\x1F\x7F]/u', '', $name );
		$name = rtrim( trim( sanitize_text_field( $name ), " \t" ), '.' );
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 200 );
		}
		$dot  = strrpos( $name, '.' );
		$stem = false === $dot ? $name : substr( $name, 0, $dot );
		if ( '' === trim( $stem ) ) {
			$own = false === $dot ? '' : substr( $name, $dot + 1 );
			$use = '' !== $own ? $own : $ext;
			return 'download' . ( '' !== $use ? '.' . $use : '' );
		}
		return $name;
	}

	/**
	 * Where a stored file is (only its base name is used).
	 */
	public static function path( string $file ): string {
		return self::dir() . '/' . basename( $file );
	}

	/**
	 * Deletes a stored file from the private folder. Links are never followed.
	 */
	public static function delete( string $file ): void {
		if ( '' === $file ) {
			return;
		}
		$path = self::path( $file );
		if ( is_file( $path ) && ! is_link( $path ) ) {
			unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}

	/**
	 * Whether the protected folder can be opened directly from the web:
	 * 'reachable' (probe served), 'protected' (definitive refusal such as 401/403/404),
	 * or 'unknown' (request failed or answer not definitive, e.g. 5xx or redirect).
	 * The only request goes to this site's own uploads URL.
	 */
	public static function protection_status(): string {
		$cached = get_transient( self::REACHABLE_TRANSIENT );
		if ( in_array( $cached, array( 'reachable', 'protected', 'unknown' ), true ) ) {
			return $cached;
		}

		self::ensure_protection();
		$probe = self::dir() . '/' . self::PROBE_FILE;
		file_put_contents( $probe, self::PROBE_BODY ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$upload   = wp_upload_dir();
		$url      = trailingslashit( $upload['baseurl'] ) . 'gdlinks-private/' . self::PROBE_FILE;
		$response = wp_remote_get( $url, array( 'timeout' => 5, 'redirection' => 0 ) );
		@unlink( $probe ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink

		if ( is_wp_error( $response ) ) {
			$status = 'unknown';
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 200 === $code && false !== strpos( (string) wp_remote_retrieve_body( $response ), self::PROBE_BODY ) ) {
				$status = 'reachable';
			} elseif ( in_array( $code, array( 401, 403, 404 ), true ) ) {
				$status = 'protected';
			} else {
				$status = 'unknown';
			}
		}

		set_transient( self::REACHABLE_TRANSIENT, $status, 'unknown' === $status ? HOUR_IN_SECONDS : DAY_IN_SECONDS );
		return $status;
	}

	public static function is_publicly_reachable(): bool {
		return 'reachable' === self::protection_status();
	}
}
