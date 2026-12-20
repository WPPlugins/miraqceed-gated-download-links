<?php
namespace GatedDownloadLinks\Admin;

use GatedDownloadLinks\Core\Materials;
use GatedDownloadLinks\Core\Requests;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class RequestsTable extends \WP_List_Table {

	const PER_PAGE = 20;

	/** @var array<int, string> */
	private $materials = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'request',
				'plural'   => 'requests',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		return array(
			'created_at' => __( 'Date', 'miraqceed-gated-download-links' ),
			'material'   => __( 'Document', 'miraqceed-gated-download-links' ),
			'company'    => __( 'Company', 'miraqceed-gated-download-links' ),
			'name'       => __( 'Name', 'miraqceed-gated-download-links' ),
			'email'      => __( 'Email', 'miraqceed-gated-download-links' ),
			'download'   => __( 'Download', 'miraqceed-gated-download-links' ),
		);
	}

	public function prepare_items() {
		$this->materials       = Materials::all();
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$result                = Requests::query(
			array(
				'material_id' => RequestsPage::current_material_filter(),
				'per_page'    => self::PER_PAGE,
				'page'        => $this->get_pagenum(),
			)
		);
		$this->items           = $result['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	public static function format_time( string $utc ): string {
		$ts = strtotime( $utc . ' UTC' );
		return $ts ? wp_date( 'Y-m-d H:i', $ts ) : '';
	}

	public static function download_summary( array $row ): string {
		if ( empty( $row['first_downloaded_at'] ) ) {
			return __( 'Not yet', 'miraqceed-gated-download-links' );
		}
		$count = (int) $row['download_count'];
		/* translators: 1: date and time of the first download, 2: number of downloads */
		return sprintf( _n( '%1$s (%2$d time)', '%1$s (%2$d times)', $count, 'miraqceed-gated-download-links' ), self::format_time( $row['first_downloaded_at'] ), $count );
	}

	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'created_at':
				return esc_html( self::format_time( $item['created_at'] ) );
			case 'material':
				return esc_html( $this->materials[ $item['material_id'] ] ?? '—' );
			case 'company':
			case 'name':
			case 'email':
				return esc_html( $item[ $column_name ] );
			case 'download':
				return esc_html( self::download_summary( $item ) );
		}
		return '';
	}

	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$current = RequestsPage::current_material_filter();
		echo '<div class="alignleft actions"><label class="screen-reader-text" for="gdlinks-material-filter">' . esc_html__( 'Filter by document', 'miraqceed-gated-download-links' ) . '</label>';
		echo '<select name="material_id" id="gdlinks-material-filter"><option value="0">' . esc_html__( 'All documents', 'miraqceed-gated-download-links' ) . '</option>';
		foreach ( Materials::all() as $id => $title ) {
			printf( '<option value="%d"%s>%s</option>', (int) $id, selected( $current, (int) $id, false ), esc_html( $title ) );
		}
		echo '</select>';
		submit_button( __( 'Filter', 'miraqceed-gated-download-links' ), '', 'filter_action', false );
		printf(
			' <a class="button" href="%s">%s</a>',
			esc_url( RequestsPage::export_url( $current ) ),
			esc_html__( 'Export CSV', 'miraqceed-gated-download-links' )
		);
		echo '</div>';
	}
}
