<?php
namespace GatedDownloadLinks\Core;

defined( 'ABSPATH' ) || exit;

class Privacy {

	const PER_PAGE = 50;

	public static function hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_policy_content' ) );
	}

	public static function register_exporter( array $exporters ): array {
		$exporters['gated-download-links'] = array(
			'exporter_friendly_name' => __( 'Document requests', 'miraqceed-gated-download-links' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( array $erasers ): array {
		$erasers['gated-download-links'] = array(
			'eraser_friendly_name' => __( 'Document requests', 'miraqceed-gated-download-links' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	private static function normalize_email( string $email ): string {
		return strtolower( sanitize_email( $email ) );
	}

	public static function export( string $email, int $page = 1 ): array {
		$email = self::normalize_email( $email );
		$page  = max( 1, $page );
		$rows  = '' === $email ? array() : Requests::find_by_email( $email );
		$slice = array_slice( $rows, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );

		$materials = Materials::all();
		$time      = static function ( $utc ): string {
			$ts = empty( $utc ) ? false : strtotime( $utc . ' UTC' );
			return $ts ? wp_date( 'Y-m-d H:i', $ts ) : '';
		};

		$data = array();
		foreach ( $slice as $r ) {
			$items = array(
				array( 'name' => __( 'Date', 'miraqceed-gated-download-links' ), 'value' => $time( $r['created_at'] ) ),
				array( 'name' => __( 'Document', 'miraqceed-gated-download-links' ), 'value' => (string) ( $materials[ $r['material_id'] ] ?? '' ) ),
				array( 'name' => __( 'Company', 'miraqceed-gated-download-links' ), 'value' => (string) $r['company'] ),
				array( 'name' => __( 'Name', 'miraqceed-gated-download-links' ), 'value' => (string) $r['name'] ),
				array( 'name' => __( 'Email', 'miraqceed-gated-download-links' ), 'value' => (string) $r['email'] ),
				array( 'name' => __( 'First download', 'miraqceed-gated-download-links' ), 'value' => $time( $r['first_downloaded_at'] ) ),
				array( 'name' => __( 'Downloads', 'miraqceed-gated-download-links' ), 'value' => (string) (int) $r['download_count'] ),
				array( 'name' => __( 'Form page', 'miraqceed-gated-download-links' ), 'value' => self::page_url( (int) $r['page_id'] ) ),
			);
			foreach ( (array) $r['fields'] as $key => $value ) {
				$items[] = array(
					'name'  => (string) $key,
					'value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ),
				);
			}
			$data[] = array(
				'group_id'          => 'gdlinks-requests',
				'group_label'       => __( 'Document requests', 'miraqceed-gated-download-links' ),
				'group_description' => __( 'Requests for downloadable documents made through a form on this site.', 'miraqceed-gated-download-links' ),
				'item_id'           => 'gdlinks-request-' . $r['id'],
				'data'              => $items,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) <= $page * self::PER_PAGE,
		);
	}

	/**
	 * Address of the page the form was on, while that post exists (published or not); '' otherwise.
	 */
	private static function page_url( int $page_id ): string {
		if ( $page_id <= 0 || ! get_post( $page_id ) ) {
			return '';
		}
		$url = get_permalink( $page_id );
		return is_string( $url ) ? $url : '';
	}

	public static function erase( string $email, int $page = 1 ): array {
		$email   = self::normalize_email( $email );
		$removed = '' === $email ? 0 : Requests::delete_by_email( $email );
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	public static function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( __( 'Miraqceed Gated Download Links for Contact Form 7', 'miraqceed-gated-download-links' ), wp_kses_post( wpautop( self::policy_text(), false ) ) );
	}

	/**
	 * Suggested privacy policy text (HTML, escaped).
	 */
	public static function policy_text(): string {
		$days = Retention::days();
		return '<h2>' . esc_html__( 'Document requests', 'miraqceed-gated-download-links' ) . '</h2>'
			. '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. Adapt it to how you use this plugin.', 'miraqceed-gated-download-links' ) . '</p>'
			. '<p>' . esc_html__( 'When someone submits a form that offers a downloadable document, this site stores the date, the document requested, the company, name and email address entered, the other fields submitted with the form, the page the form was on, and when and how often the download link was used. The download link is stored only as a hash.', 'miraqceed-gated-download-links' ) . '</p>'
			. '<p>' . esc_html(
				sprintf(
					/* translators: %d: number of days */
					_n( 'These records are deleted automatically after %d day. The retention period can be changed in the plugin settings.', 'These records are deleted automatically after %d days. The retention period can be changed in the plugin settings.', $days, 'miraqceed-gated-download-links' ),
					$days
				)
			) . '</p>';
	}
}
