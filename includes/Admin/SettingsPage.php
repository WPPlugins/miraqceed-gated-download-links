<?php
namespace GatedDownloadLinks\Admin;

use GatedDownloadLinks\Core\FileStore;
use GatedDownloadLinks\Core\Materials;
use GatedDownloadLinks\Core\Retention;
use GatedDownloadLinks\Promo;

defined( 'ABSPATH' ) || exit;

class SettingsPage {

	const SLUG   = 'gdlinks-settings';
	const OPTION = 'gdlinks_retention_days';
	const GROUP  = 'gdlinks_settings';

	const RECHECK_ACTION = 'gdlinks_recheck_protection';

	public static function hooks(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_gdlinks_recheck_protection', array( __CLASS__, 'handle_recheck' ) );
	}

	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Materials::POST_TYPE,
			__( 'Settings', 'miraqceed-gated-download-links' ),
			__( 'Settings', 'miraqceed-gated-download-links' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function register_settings(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'integer',
				'default'           => Retention::DEFAULT_DAYS,
				'sanitize_callback' => array( __CLASS__, 'sanitize_days' ),
			)
		);
	}

	/** @param mixed $value */
	public static function sanitize_days( $value ): int {
		if ( ! is_numeric( $value ) ) {
			return Retention::DEFAULT_DAYS;
		}
		return min( 3650, max( 1, (int) $value ) );
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'miraqceed-gated-download-links' ), 403 );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Settings', 'miraqceed-gated-download-links' ) . '</h1>';
		settings_errors();

		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="gdlinks_retention_days">' . esc_html__( 'Days to keep request records', 'miraqceed-gated-download-links' ) . '</label></th><td>';
		printf(
			'<input type="number" min="1" max="3650" id="gdlinks_retention_days" name="%1$s" value="%2$d" class="small-text"> ',
			esc_attr( self::OPTION ),
			(int) Retention::days()
		);
		echo '<p class="description">' . esc_html__( 'Records older than this are deleted automatically once a day.', 'miraqceed-gated-download-links' ) . '</p></td></tr></table>';
		submit_button();
		echo '</form>';

		echo '<h2>' . esc_html__( 'Protection of the file folder', 'miraqceed-gated-download-links' ) . '</h2>';
		self::render_protection_check();

		echo '<h2>' . esc_html__( 'About this plugin', 'miraqceed-gated-download-links' ) . '</h2>';
		echo '<p>' . esc_html__( 'This plugin is made by Miraqceed.', 'miraqceed-gated-download-links' ) . '</p><ul>';
		$link = Promo::about_link();
		printf(
			'<li><a href="%1$s" target="_blank" rel="noopener">%2$s</a> &mdash; %3$s</li>',
			esc_url( $link['url'] ),
			esc_html( $link['label'] ),
			esc_html( $link['description'] )
		);
		echo '</ul></div>';
	}

	/**
	 * "Check again": forgets the saved result so the next view of the Settings screen probes the folder again.
	 */
	public static function handle_recheck(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'miraqceed-gated-download-links' ), 403 );
		}
		check_admin_referer( self::RECHECK_ACTION );
		delete_transient( FileStore::REACHABLE_TRANSIENT );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	public static function page_url(): string {
		return admin_url( 'edit.php?post_type=' . Materials::POST_TYPE . '&page=' . self::SLUG );
	}

	/**
	 * nginx rule for the private folder, using the real path of the uploads URL.
	 */
	public static function nginx_example(): string {
		$upload = wp_upload_dir();
		$path   = (string) wp_parse_url( $upload['baseurl'], PHP_URL_PATH );
		return 'location ^~ ' . trailingslashit( $path ) . "gdlinks-private/ {\n\tdeny all;\n}";
	}

	private static function render_protection_check(): void {
		$status = FileStore::protection_status();
		if ( 'protected' === $status ) {
			echo '<p>' . esc_html__( 'The file folder cannot be opened directly from the web. Files are only handed out through download links.', 'miraqceed-gated-download-links' ) . '</p>';
			self::render_recheck_button();
			return;
		}
		if ( 'reachable' === $status ) {
			$msg = __( 'The file folder can be opened from outside. Please change your server settings to block direct access to wp-content/uploads/gdlinks-private/.', 'miraqceed-gated-download-links' );
		} else {
			$msg = __( 'Could not verify whether the folder is protected (your server could not reach its own URL). Check your server configuration.', 'miraqceed-gated-download-links' );
		}
		echo '<div class="notice notice-warning inline"><p>' . esc_html( $msg ) . '</p></div>';
		echo '<p>' . esc_html__( 'Example for nginx:', 'miraqceed-gated-download-links' ) . '</p>';
		echo '<pre><code>' . esc_html( self::nginx_example() ) . '</code></pre>';
		self::render_recheck_button();
	}

	private static function render_recheck_button(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="gdlinks_recheck_protection">';
		wp_nonce_field( self::RECHECK_ACTION );
		submit_button( __( 'Check again', 'miraqceed-gated-download-links' ), 'secondary', 'submit', false );
		echo '</form>';
	}
}
