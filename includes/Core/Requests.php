<?php
namespace GatedDownloadLinks\Core;

use GatedDownloadLinks\Install;

defined( 'ABSPATH' ) || exit;

// The requests live in the plugin's own table, which only this class reads and writes; WordPress has no API for it,
// and a cache would risk stale download counts.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

class Requests {

	/**
	 * Records a request and returns its secret download token (the link is time-limited).
	 *
	 * @throws \RuntimeException When the insert fails; gdlinks_request_created is not fired.
	 */
	public static function create( array $data ): array {
		global $wpdb;

		$token     = Tokens::generate();
		$now       = current_time( 'mysql', true );
		$days      = max( 0, (int) ( $data['link_days'] ?? 7 ) );
		$expires   = gmdate( 'Y-m-d H:i:s', strtotime( $now . ' UTC' ) + $days * DAY_IN_SECONDS );
		$fields    = isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array();

		$inserted = $wpdb->insert(
			Install::table(),
			array(
				'material_id' => (int) ( $data['material_id'] ?? 0 ),
				'source'      => (string) ( $data['source'] ?? '' ),
				'form_id'     => (int) ( $data['form_id'] ?? 0 ),
				'page_id'     => max( 0, (int) ( $data['page_id'] ?? 0 ) ),
				'company'     => (string) ( $data['company'] ?? '' ),
				'name'        => (string) ( $data['name'] ?? '' ),
				'email'       => (string) ( $data['email'] ?? '' ),
				'fields'      => wp_json_encode( $fields ),
				'token_hash'  => Tokens::hash( $token ),
				'expires_at'  => $expires,
				'created_at'  => $now,
			),
			array( '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		$id = (int) $wpdb->insert_id;
		if ( false === $inserted || $id <= 0 ) {
			throw new \RuntimeException( 'Could not record the request: ' . esc_html( $wpdb->last_error ) );
		}

		$row = self::find_by_id( $id );
		do_action( 'gdlinks_request_created', $id, $row );

		return array(
			'id'         => $id,
			'token'      => $token,
			'expires_at' => $expires,
		);
	}

	public static function find_by_token( string $token ): ?array {
		global $wpdb;
		if ( '' === $token ) {
			return null;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s', Install::table(), Tokens::hash( $token ) ),
			ARRAY_A
		);
		return $row ? self::normalize( $row ) : null;
	}

	public static function find_by_id( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Install::table(), $id ),
			ARRAY_A
		);
		return $row ? self::normalize( $row ) : null;
	}

	public static function is_expired( array $row ): bool {
		return strtotime( $row['expires_at'] . ' UTC' ) < time();
	}

	public static function record_download( int $id ): void {
		global $wpdb;
		$table = Install::table();
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET download_count = download_count + 1, first_downloaded_at = COALESCE(first_downloaded_at, %s) WHERE id = %d',
				$table,
				current_time( 'mysql', true ),
				$id
			)
		);
		$row = self::find_by_id( $id );
		if ( $row ) {
			do_action( 'gdlinks_downloaded', $id, $row );
		}
	}

	public static function query( array $args ): array {
		global $wpdb;
		$table    = Install::table();
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;
		$material = (int) ( $args['material_id'] ?? 0 );

		if ( $material > 0 ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE material_id = %d', $table, $material ) );
			$rows  = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i WHERE material_id = %d ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d', $table, $material, $per_page, $offset ),
				ARRAY_A
			);
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			$rows  = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d', $table, $per_page, $offset ),
				ARRAY_A
			);
		}

		return array(
			'items' => array_map( array( __CLASS__, 'normalize' ), $rows ? $rows : array() ),
			'total' => $total,
		);
	}

	public static function purge_older_than( int $days ): int {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 0, $days ) * DAY_IN_SECONDS );
		$n      = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Install::table(), $cutoff ) );
		return (int) $n;
	}

	public static function find_by_email( string $email ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY created_at DESC, id DESC', Install::table(), $email ),
			ARRAY_A
		);
		return array_map( array( __CLASS__, 'normalize' ), $rows ? $rows : array() );
	}

	public static function delete_by_email( string $email ): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email = %s', Install::table(), $email ) );
	}

	private static function normalize( array $row ): array {
		foreach ( array( 'id', 'material_id', 'form_id', 'download_count' ) as $k ) {
			$row[ $k ] = (int) $row[ $k ];
		}
		$row['page_id'] = (int) ( $row['page_id'] ?? 0 );
		$decoded       = json_decode( (string) $row['fields'], true );
		$row['fields'] = is_array( $decoded ) ? $decoded : array();
		unset( $row['token_hash'] );
		return $row;
	}
}
