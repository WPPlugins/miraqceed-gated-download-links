<?php
namespace GatedDownloadLinks\Admin;

use GatedDownloadLinks\Core\Materials;
use GatedDownloadLinks\Core\Requests;

defined( 'ABSPATH' ) || exit;

class RequestsPage {

	const SLUG          = 'gdlinks-requests';
	const EXPORT_ACTION = 'gdlinks_export';
	const NONCE_EXPORT  = 'gdlinks_export';

	public static function hooks(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( __CLASS__, 'handle_export' ) );
	}

	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Materials::POST_TYPE,
			__( 'Requests', 'miraqceed-gated-download-links' ),
			__( 'Requests', 'miraqceed-gated-download-links' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function current_material_filter(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		return isset( $_GET['material_id'] ) ? absint( wp_unslash( $_GET['material_id'] ) ) : 0;
	}

	public static function export_url( int $material_id = 0 ): string {
		$args = array( 'action' => self::EXPORT_ACTION );
		if ( $material_id > 0 ) {
			$args['material_id'] = $material_id;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::NONCE_EXPORT );
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'miraqceed-gated-download-links' ), 403 );
		}
		$table = new RequestsTable();
		$table->prepare_items();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Requests', 'miraqceed-gated-download-links' ) . '</h1><hr class="wp-header-end">';
		echo '<form method="get"><input type="hidden" name="post_type" value="' . esc_attr( Materials::POST_TYPE ) . '"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		$table->display();
		echo '</form></div>';
	}

	public static function csv_cell( string $v ): string {
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) ) {
			return "'" . $v;
		}
		return $v;
	}

	public static function csv_rows( array $items ): array {
		$rows      = array(
			array(
				__( 'Date', 'miraqceed-gated-download-links' ),
				__( 'Document', 'miraqceed-gated-download-links' ),
				__( 'Company', 'miraqceed-gated-download-links' ),
				__( 'Name', 'miraqceed-gated-download-links' ),
				__( 'Email', 'miraqceed-gated-download-links' ),
				__( 'First download', 'miraqceed-gated-download-links' ),
				__( 'Downloads', 'miraqceed-gated-download-links' ),
			),
		);
		$materials = Materials::all();
		foreach ( $items as $r ) {
			$rows[] = array(
				RequestsTable::format_time( (string) $r['created_at'] ),
				(string) ( $materials[ $r['material_id'] ] ?? '' ),
				(string) $r['company'],
				(string) $r['name'],
				(string) $r['email'],
				empty( $r['first_downloaded_at'] ) ? '' : RequestsTable::format_time( (string) $r['first_downloaded_at'] ),
				(string) (int) $r['download_count'],
			);
		}
		return array_map(
			static function ( $row ) {
				return array_map( array( __CLASS__, 'csv_cell' ), array_map( 'strval', $row ) );
			},
			$rows
		);
	}

	/** File name for the export, dated in the site timezone. */
	public static function csv_filename(): string {
		return 'gated-download-links-' . wp_date( 'Ymd' ) . '.csv';
	}

	/** @return string[] Header lines sent with the export. */
	public static function export_headers(): array {
		return array(
			'Content-Type: text/csv; charset=utf-8',
			'Content-Disposition: attachment; filename="' . self::csv_filename() . '"',
		);
	}

	public static function handle_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export requests.', 'miraqceed-gated-download-links' ), 403 );
		}
		check_admin_referer( self::NONCE_EXPORT );
		$material = self::current_material_filter();

		if ( ! headers_sent() ) {
			nocache_headers();
			foreach ( self::export_headers() as $line ) {
				header( $line );
			}
		}
		self::write_csv( $material );
		exit;
	}

	/** Streams the BOM, header row and all matching requests to php://output. */
	public static function write_csv( int $material = 0 ): void {
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streams to php://output.
		$page  = 1;
		$first = true;
		do {
			$res   = Requests::query( array( 'material_id' => $material, 'per_page' => 500, 'page' => $page ) );
			$rows  = self::csv_rows( $res['items'] );
			if ( ! $first ) {
				array_shift( $rows ); // Header only once.
			}
			$first = false;
			foreach ( $rows as $row ) {
				fputcsv( $out, $row, ',', '"', '' );
			}
			$page++;
		} while ( $res['items'] && ( $page - 1 ) * 500 < $res['total'] );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output stream.
	}
}
