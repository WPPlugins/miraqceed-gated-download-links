<?php
namespace GatedDownloadLinks;

defined( 'ABSPATH' ) || exit;

class Plugin {

	/**
	 * Form setting that decides whether a Contact Form 7 form sends documents.
	 * Used only while an update has not finished.
	 */
	const FORM_ENABLED_META = array(
		'_gdlinks_enabled',
	);

	/** Default document of a form. See FORM_ENABLED_META. */
	const FORM_MATERIAL_META = array(
		'_gdlinks_material_id',
	);

	public static function cf7_active(): bool {
		return defined( 'WPCF7_VERSION' );
	}

	public static function boot( ?bool $cf7_active = null ): void {
		if ( get_option( 'gdlinks_db_version' ) !== GDLINKS_VERSION ) {
			if ( ! Migration::run() ) {
				// Running on half-moved data could, for example, give documents new keys and break the pages that use them.
				// So nothing is registered on this request; only document forms are stopped from sending.
				add_action( 'admin_notices', array( __CLASS__, 'render_migration_notice' ) );
				// Pages made now lack the document fields and scripts; keep page caches from serving them later.
				add_action( 'template_redirect', array( __CLASS__, 'prevent_page_cache' ), 0 );
				if ( $cf7_active ?? self::cf7_active() ) {
					add_action( 'wpcf7_before_send_mail', array( __CLASS__, 'block_document_submissions' ), 99, 3 );
				}
				return;
			}
		}

		if ( ! ( $cf7_active ?? self::cf7_active() ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'render_missing_cf7_notice' ) );
			return;
		}

		Core\Materials::hooks();
		Admin\MaterialsAdmin::hooks();
		Admin\RequestsPage::hooks();
		Core\DownloadEndpoint::hooks();
		Core\Retention::hooks();
		Core\Privacy::hooks();
		Admin\SettingsPage::hooks();
		Integrations\ContactForm7::hooks();
	}

	/**
	 * Shown only where it can be acted on: on the Plugins screen, to people who can activate plugins.
	 */
	public static function render_missing_cf7_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Miraqceed Gated Download Links for Contact Form 7 requires Contact Form 7. Please install and activate Contact Form 7.', 'miraqceed-gated-download-links' )
		);
	}

	/**
	 * wpcf7_before_send_mail callback used only while the migration has not finished.
	 * Stops forms that send documents (otherwise Mail (2) would go out with its tags unfilled) and lets other forms send.
	 * Deliberately self-contained: it must work even when the migration or the document classes are what is broken.
	 *
	 * @param \WPCF7_ContactForm $contact_form Form.
	 * @param bool               $abort        True when an earlier callback already aborted the submission.
	 * @param mixed              $submission   WPCF7_Submission.
	 */
	public static function block_document_submissions( $contact_form, &$abort = false, $submission = null ): void {
		if ( $abort || ! is_object( $contact_form ) || ! method_exists( $contact_form, 'id' ) ) {
			return;
		}
		$form_id = (int) $contact_form->id();
		if ( $form_id <= 0 || ! self::sends_documents( $form_id ) ) {
			return;
		}
		$abort = true;
		if ( ( ! $submission || ! method_exists( $submission, 'set_response' ) ) && class_exists( 'WPCF7_Submission' ) ) {
			$submission = \WPCF7_Submission::get_instance();
		}
		if ( $submission && method_exists( $submission, 'set_response' ) ) {
			$submission->set_response( __( 'This document cannot be requested right now. Please reload the page.', 'miraqceed-gated-download-links' ) );
		}
	}

	/**
	 * Whether the form sends documents, judged as ContactForm7::is_enabled() judges it:
	 * the "send documents" setting when it exists ('1' = on), otherwise whether a default document is chosen.
	 * Forms saved with the setting off (for example contact forms) are not stopped.
	 */
	private static function sends_documents( int $form_id ): bool {
		$enabled = self::first_meta( $form_id, self::FORM_ENABLED_META );
		if ( null !== $enabled ) {
			return '1' === $enabled;
		}
		return (int) self::first_meta( $form_id, self::FORM_MATERIAL_META ) > 0;
	}

	/**
	 * Value of the first of the keys that the post has, or null when it has none of them.
	 *
	 * @param int      $post_id Post ID.
	 * @param string[] $keys    Meta keys in order of preference.
	 */
	private static function first_meta( int $post_id, array $keys ): ?string {
		foreach ( $keys as $key ) {
			if ( metadata_exists( 'post', $post_id, $key ) ) {
				return (string) get_post_meta( $post_id, $key, true );
			}
		}
		return null;
	}

	/**
	 * template_redirect callback used only while the migration has not finished: the page is made without
	 * the plugin's form fields and scripts, so page caches and CDNs must not keep it (same signals as DownloadEndpoint).
	 */
	public static function prevent_page_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard flag read by caching plugins.
		}
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'gated-download-links data migration' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's documented hook.
	}

	public static function render_migration_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Miraqceed Gated Download Links could not finish updating its data. Forms that send documents are paused until it does. It will try again on the next page load; details are in the PHP error log.', 'miraqceed-gated-download-links' )
		);
	}
}
