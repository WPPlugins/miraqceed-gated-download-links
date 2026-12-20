<?php
namespace GatedDownloadLinks\Integrations;

use GatedDownloadLinks\Core\DownloadEndpoint;
use GatedDownloadLinks\Core\Materials;
use GatedDownloadLinks\Core\RequestAgain;
use GatedDownloadLinks\Core\Requests;

defined( 'ABSPATH' ) || exit;

class ContactForm7 {

	const META_MATERIAL = '_gdlinks_material_id';

	const META_FIELDS = '_gdlinks_fields';

	/** '1' / '0': whether this form sends documents. Missing on forms saved before it existed. */
	const META_ENABLED = '_gdlinks_enabled';

	/** Hidden field that carries the document key the page's shortcode chose. */
	const HIDDEN_FIELD = '_gdlinks_document';

	/** Shortcode attribute that sets the document key. */
	const ATTR = 'document';

	/** Mail tag => Materials::get() field. Usable in every mail template. */
	const DOCUMENT_TAGS = array(
		'document_title' => 'title',
		'document_note'  => 'note',
		'document_page'  => 'request_page_url',
	);

	const NONCE_ACTION = 'gdlinks_save_form_settings';

	const NONCE_FIELD = 'gdlinks_form_nonce';

	const ROLES = array( 'company', 'name', 'email' );

	/** @var string Token of the submission being processed ('' when none). */
	private static $token = '';

	/** @var string Expiry (UTC, MySQL format) of the submission being processed. */
	private static $expires_at = '';

	/** @var array|null Document of the submission being processed (null when none). */
	private static $material = null;

	/** @var int Publicly viewable page the form of the submission being processed was on (0 when unknown). */
	private static $page_id = 0;

	/** @var array|null Validated settings waiting for a new form to get its ID. */
	private static $pending = null;

	public static function hooks(): void {
		add_filter( 'wpcf7_editor_panels', array( __CLASS__, 'add_panel' ) );
		add_action( 'wpcf7_save_contact_form', array( __CLASS__, 'save_settings' ), 10, 3 );
		add_action( 'wpcf7_after_save', array( __CLASS__, 'save_pending' ) );
		// Priority 99 so that anything that aborts the submission first (e.g. CF7's Stripe integration at 10) is already known.
		add_action( 'wpcf7_before_send_mail', array( __CLASS__, 'on_before_send_mail' ), 99, 3 );
		add_filter( 'wpcf7_special_mail_tags', array( __CLASS__, 'special_mail_tag' ), 10, 4 );
		add_action( 'wpcf7_enqueue_scripts', array( __CLASS__, 'enqueue_front' ) );
		add_filter( 'shortcode_atts_wpcf7', array( __CLASS__, 'filter_shortcode_atts' ), 10, 3 );
		add_filter( 'wpcf7_form_hidden_fields', array( __CLASS__, 'hidden_fields' ) );
		add_filter( 'wpcf7_form_additional_atts', array( __CLASS__, 'form_atts' ) );
	}

	/**
	 * shortcode_atts_wpcf7 callback: accepts document="<key>" on [contact-form-7]. Anything but a well-formed key is dropped.
	 *
	 * @param array $out   Attributes CF7 keeps.
	 * @param array $pairs CF7's supported attributes and defaults.
	 * @param array $atts  Attributes written in the shortcode.
	 */
	public static function filter_shortcode_atts( $out, $pairs = array(), $atts = array() ): array {
		$out = (array) $out;
		$key = is_array( $atts ) ? ( $atts[ self::ATTR ] ?? null ) : null;
		if ( is_string( $key ) && Materials::is_key( $key ) ) {
			$out[ self::ATTR ] = $key;
		}
		return $out;
	}

	/**
	 * wpcf7_form_hidden_fields callback: carries the page's document key in the form being rendered.
	 *
	 * @param array $fields Hidden fields (name => value).
	 */
	public static function hidden_fields( $fields ): array {
		$fields = (array) $fields;
		$form   = wpcf7_get_current_contact_form();
		$key    = $form ? self::page_key( $form ) : '';
		if ( '' !== $key ) {
			$fields[ self::HIDDEN_FIELD ] = $key;
		}
		return $fields;
	}

	/**
	 * wpcf7_form_additional_atts callback: puts the name and thank-you page of this form's document on its <form>.
	 * Only this form's document; never a key. CF7 escapes the values (wpcf7_format_atts()).
	 *
	 * @param array $atts Extra <form> attributes.
	 */
	public static function form_atts( $atts ): array {
		$atts = (array) $atts;
		$form = wpcf7_get_current_contact_form();
		if ( ! $form || ! self::is_enabled( (int) $form->id() ) ) {
			return $atts;
		}
		$key = self::page_key( $form );
		if ( '' !== $key ) {
			$material = Materials::find_by_key( $key );
		} else {
			$default  = (int) get_post_meta( (int) $form->id(), self::META_MATERIAL, true );
			$material = $default > 0 ? Materials::get( $default ) : null;
		}
		if ( ! $material ) {
			return $atts;
		}
		$atts['data-gdlinks-document'] = (string) $material['title'];
		if ( '' !== (string) $material['thanks_url'] ) {
			$atts['data-gdlinks-thanks'] = (string) $material['thanks_url'];
		}
		return $atts;
	}

	/**
	 * The document key the page's shortcode set for an enabled form, or ''.
	 */
	private static function page_key( \WPCF7_ContactForm $form ): string {
		if ( ! self::is_enabled( (int) $form->id() ) ) {
			return '';
		}
		$key = (string) $form->shortcode_attr( self::ATTR );
		return Materials::is_key( $key ) ? $key : '';
	}

	/**
	 * Loads the tracking/redirect script wherever Contact Form 7 loads its own, when any form sends documents.
	 * The script reads each form's own data attributes; nothing is printed for the whole page.
	 */
	public static function enqueue_front(): void {
		if ( ! self::enabled_forms() ) {
			return;
		}
		wp_enqueue_script(
			'gdlinks-cf7-submit',
			plugins_url( 'assets/js/cf7-submit.js', GDLINKS_FILE ),
			array( 'contact-form-7' ),
			GDLINKS_VERSION,
			true
		);
	}

	/**
	 * Clears the per-submission link state.
	 */
	public static function reset(): void {
		self::$token      = '';
		self::$expires_at = '';
		self::$material   = null;
		self::$page_id    = 0;
		self::$pending    = null;
	}

	/**
	 * Whether the form sends documents. Forms saved before the setting existed count as on when they have a default document.
	 */
	public static function is_enabled( int $form_id ): bool {
		if ( $form_id <= 0 ) {
			return false;
		}
		if ( metadata_exists( 'post', $form_id, self::META_ENABLED ) ) {
			return '1' === (string) get_post_meta( $form_id, self::META_ENABLED, true );
		}
		return (int) get_post_meta( $form_id, self::META_MATERIAL, true ) > 0;
	}

	/**
	 * Published forms that send documents.
	 *
	 * @return array<int,string> form ID => title
	 */
	public static function enabled_forms(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			if ( self::is_enabled( (int) $post->ID ) ) {
				$out[ (int) $post->ID ] = $post->post_title;
			}
		}
		return $out;
	}

	/**
	 * The form's shortcode with the document key added. '' when the form does not exist or the key is malformed.
	 */
	public static function shortcode_for( int $form_id, string $key ): string {
		if ( ! Materials::is_key( $key ) ) {
			return '';
		}
		$form = \WPCF7_ContactForm::get_instance( $form_id );
		if ( ! $form ) {
			return '';
		}
		$shortcode = (string) $form->shortcode();
		if ( ']' !== substr( $shortcode, -1 ) ) {
			return '';
		}
		return substr( $shortcode, 0, -1 ) . ' ' . self::ATTR . '="' . $key . '"]';
	}

	/**
	 * Decides which document a submission asks for.
	 *
	 * A key resolves only to a published document; the form's default keeps any non-trash status.
	 *
	 * @param int   $form_id CF7 form ID.
	 * @param array $posted  Posted data; the key is in $posted['_gdlinks_document'].
	 * @return array{status:string,material:?array} status 'none' (not a document submission), 'ok' or 'invalid' (key that matches no published document).
	 */
	public static function resolve( int $form_id, array $posted ): array {
		$none = array(
			'status'   => 'none',
			'material' => null,
		);
		if ( ! self::is_enabled( $form_id ) ) {
			return $none;
		}
		$key = $posted[ self::HIDDEN_FIELD ] ?? '';
		if ( is_string( $key ) ? '' !== $key : ! empty( $key ) ) {
			$material = is_string( $key ) ? Materials::find_by_key( $key ) : null;
			return array(
				'status'   => $material ? 'ok' : 'invalid',
				'material' => $material,
			);
		}
		$default  = (int) get_post_meta( $form_id, self::META_MATERIAL, true );
		$material = $default > 0 ? Materials::get( $default ) : null;
		if ( ! $material ) {
			if ( $default > 0 ) {
				error_log( sprintf( 'Miraqceed Gated Download Links: material %d for form %d no longer exists; no link was created.', $default, $form_id ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return $none;
		}
		return array(
			'status'   => 'ok',
			'material' => $material,
		);
	}

	/**
	 * Guesses which form tag plays which role.
	 *
	 * @param array $tags WPCF7_FormTag objects (or arrays with name/basetype).
	 * @return array{company:string,name:string,email:string}
	 */
	public static function guess_fields( array $tags ): array {
		$out = array(
			'company' => '',
			'name'    => '',
			'email'   => '',
		);
		foreach ( $tags as $tag ) {
			$tag_name = is_object( $tag ) ? (string) $tag->name : (string) ( $tag['name'] ?? '' );
			$base     = is_object( $tag ) ? (string) $tag->basetype : (string) ( $tag['basetype'] ?? '' );
			if ( '' === $tag_name ) {
				continue;
			}
			$lower = strtolower( $tag_name );
			if ( '' === $out['email'] && 'email' === $base ) {
				$out['email'] = $tag_name;
			}
			if ( '' === $out['company'] && ( false !== strpos( $lower, 'company' ) || false !== strpos( $lower, 'kaisha' ) ) ) {
				$out['company'] = $tag_name;
			}
			if ( '' === $out['name'] && false !== strpos( $lower, 'name' ) && false === strpos( $lower, 'company' ) ) {
				$out['name'] = $tag_name;
			}
		}
		return $out;
	}

	/**
	 * Whether mail (2) is on and uses [download_link].
	 */
	public static function mail_has_link_tag( \WPCF7_ContactForm $form ): bool {
		$mail = $form->prop( 'mail_2' );
		if ( ! is_array( $mail ) || empty( $mail['active'] ) ) {
			return false;
		}
		return false !== strpos( (string) ( $mail['body'] ?? '' ), '[download_link]' );
	}

	/**
	 * The publicly viewable page the submitted form was on, from Contact Form 7's submission meta, or 0.
	 * CF7 fills container_post_id only for forms inside the loop (page or post content).
	 *
	 * @param mixed $submission WPCF7_Submission (or a stand-in with get_meta()).
	 */
	public static function page_id_from_submission( $submission ): int {
		if ( ! is_object( $submission ) || ! method_exists( $submission, 'get_meta' ) ) {
			return 0;
		}
		return RequestAgain::public_page_id( $submission->get_meta( 'container_post_id' ) );
	}

	/**
	 * Records the request for a submitted form that resolves to a document.
	 *
	 * @param int        $form_id  CF7 form ID.
	 * @param array      $posted   Posted data (name => value), with the key in '_gdlinks_document'.
	 * @param array|null $resolved A resolve() result already computed for this submission, or null to resolve here.
	 * @param int        $page_id  Publicly viewable page the form was on (0 when unknown); see page_id_from_submission().
	 * @return array|null The Requests::create() result, or null when nothing was recorded.
	 */
	public static function handle_submission( int $form_id, array $posted, ?array $resolved = null, int $page_id = 0 ): ?array {
		self::reset();

		try {
			$resolved = $resolved ?? self::resolve( $form_id, $posted );
			if ( 'ok' !== $resolved['status'] || ! $resolved['material'] ) {
				return null;
			}
			$material = $resolved['material'];
			// Set before recording so [document_title] and the like still fill the mails if recording fails.
			self::$material = $material;
			self::$page_id  = max( 0, $page_id );

			$form = \WPCF7_ContactForm::get_instance( $form_id );
			$tags = $form ? $form->scan_form_tags() : array();

			$map = get_post_meta( $form_id, self::META_FIELDS, true );
			$map = is_array( $map ) ? array_merge( array_fill_keys( self::ROLES, '' ), $map ) : self::guess_fields( $tags );

			$skip = array();
			foreach ( $tags as $tag ) {
				if ( in_array( $tag->basetype, array( 'acceptance', 'file' ), true ) ) {
					$skip[ $tag->name ] = true;
				}
			}
			foreach ( $map as $name ) {
				if ( '' !== $name ) {
					$skip[ $name ] = true;
				}
			}

			$fields = array();
			foreach ( $posted as $key => $value ) {
				$key = (string) $key;
				if ( 0 === strpos( $key, '_wpcf7' ) || self::HIDDEN_FIELD === $key || 'g-recaptcha-response' === $key || isset( $skip[ $key ] ) ) {
					continue;
				}
				$fields[ $key ] = self::clean_value( $value );
			}

			$result = Requests::create(
				array(
					'material_id' => (int) $material['id'],
					'source'      => 'cf7',
					'form_id'     => $form_id,
					'page_id'     => self::$page_id,
					'company'     => self::posted_text( $posted, $map['company'] ),
					'name'        => self::posted_text( $posted, $map['name'] ),
					'email'       => strtolower( sanitize_email( self::posted_text( $posted, $map['email'] ) ) ),
					'fields'      => $fields,
					'link_days'   => $material['link_days'],
				)
			);
		} catch ( \Throwable $e ) {
			error_log( 'Miraqceed Gated Download Links: could not record the request: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			// No token, so no link; the document stays known for the document tags.
			self::$token      = '';
			self::$expires_at = '';
			return null;
		}

		self::$token      = $result['token'];
		self::$expires_at = $result['expires_at'];
		return $result;
	}

	/**
	 * wpcf7_before_send_mail callback.
	 *
	 * @param \WPCF7_ContactForm $contact_form Form.
	 * @param bool               $abort        True when an earlier callback already aborted the submission.
	 * @param mixed              $submission   WPCF7_Submission.
	 */
	public static function on_before_send_mail( $contact_form, &$abort = false, $submission = null ): void {
		self::reset();
		if ( $abort ) {
			return; // No mail will be sent, so no request is recorded.
		}
		if ( ! $submission || ! method_exists( $submission, 'get_posted_data' ) ) {
			$submission = \WPCF7_Submission::get_instance();
		}
		$posted = $submission ? $submission->get_posted_data() : array();
		$posted = is_array( $posted ) ? $posted : array();

		// CF7 drops posted keys that start with '_' from its posted data, so the key is read from the request itself.
		unset( $posted[ self::HIDDEN_FIELD ] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- CF7 has already validated this submission.
		if ( isset( $_POST[ self::HIDDEN_FIELD ] ) && is_string( $_POST[ self::HIDDEN_FIELD ] ) ) {
			$posted[ self::HIDDEN_FIELD ] = sanitize_text_field( wp_unslash( $_POST[ self::HIDDEN_FIELD ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
		}

		$form_id = (int) $contact_form->id();
		try {
			$resolved = self::resolve( $form_id, $posted );
		} catch ( \Throwable $e ) {
			error_log( 'Miraqceed Gated Download Links: could not find the requested document: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return;
		}
		if ( 'invalid' === $resolved['status'] ) {
			// The page asked for a document that is gone or not published: stop rather than send another one.
			$abort = true;
			if ( $submission && method_exists( $submission, 'set_response' ) ) {
				$submission->set_response( __( 'This document cannot be requested right now. Please reload the page.', 'miraqceed-gated-download-links' ) );
			}
			return;
		}
		self::handle_submission( $form_id, $posted, $resolved, self::page_id_from_submission( $submission ) );
	}

	/**
	 * wpcf7_special_mail_tags callback.
	 *
	 * @param mixed  $output Value so far (null when no one has answered yet).
	 * @param string $name   Tag name.
	 * @param bool   $html   Whether the mail is HTML.
	 * @return mixed
	 */
	public static function special_mail_tag( $output, $name, $html = false ) {
		if ( isset( self::DOCUMENT_TAGS[ $name ] ) ) {
			if ( ! self::$material ) {
				return '';
			}
			if ( 'document_page' === $name ) {
				// The document's setting, or the page the form was on (same as the expired page's button).
				$value = RequestAgain::url( self::$material, self::$page_id );
			} else {
				$value = (string) ( self::$material[ self::DOCUMENT_TAGS[ $name ] ] ?? '' );
			}
			return $html ? nl2br( esc_html( $value ) ) : $value;
		}
		if ( 'download_link' !== $name && 'download_expires' !== $name ) {
			return $output;
		}
		// Only Mail (2) carries the link; elsewhere, or when no token exists, print nothing rather than the literal tag.
		$template = \WPCF7_Mail::get_current_template_name();
		if ( '' === self::$token || ( $template && 'mail_2' !== $template ) ) {
			return '';
		}
		if ( 'download_link' === $name ) {
			return DownloadEndpoint::url( self::$token );
		}
		return wp_date( 'Y-m-d H:i', strtotime( self::$expires_at . ' UTC' ) );
	}

	/* ---------- Editor panel ---------- */

	public static function add_panel( $panels ) {
		$panels['gdlinks-panel'] = array(
			'title'    => __( 'Document download', 'miraqceed-gated-download-links' ),
			'callback' => array( __CLASS__, 'render_panel' ),
		);
		return $panels;
	}

	public static function render_panel( $contact_form ): void {
		$form_id  = (int) $contact_form->id();
		$selected = $form_id > 0 ? (int) get_post_meta( $form_id, self::META_MATERIAL, true ) : 0;
		$enabled  = self::is_enabled( $form_id );
		$map      = $form_id > 0 ? get_post_meta( $form_id, self::META_FIELDS, true ) : '';
		$tags     = $contact_form->scan_form_tags();
		$map      = is_array( $map ) ? array_merge( array_fill_keys( self::ROLES, '' ), $map ) : self::guess_fields( $tags );
		$can_pick = current_user_can( 'manage_options' );
		$names    = array();
		foreach ( $tags as $tag ) {
			if ( '' !== $tag->name && ! in_array( $tag->basetype, array( 'acceptance', 'file', 'submit' ), true ) ) {
				$names[ $tag->name ] = true;
			}
		}
		$labels = array(
			'company' => __( 'Company field', 'miraqceed-gated-download-links' ),
			'name'    => __( 'Name field', 'miraqceed-gated-download-links' ),
			'email'   => __( 'Email field', 'miraqceed-gated-download-links' ),
		);

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<h2>' . esc_html__( 'Document download', 'miraqceed-gated-download-links' ) . '</h2>';
		echo '<p>' . esc_html__( 'Send people who submit this form a time-limited download link for a document: the one set in the page\'s shortcode, or the default document below. Put [download_link] and [download_expires] in Mail (2).', 'miraqceed-gated-download-links' ) . '</p>';

		if ( ! $enabled && $selected > 0 ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This form does not send documents. The default document is ignored until you turn on "Send documents from this form".', 'miraqceed-gated-download-links' ) . '</p></div>';
		}
		if ( $enabled && ! self::mail_has_link_tag( $contact_form ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Mail (2) is off or does not contain [download_link]. Submitters will not receive the download link.', 'miraqceed-gated-download-links' ) . '</p></div>';
		}

		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Send documents', 'miraqceed-gated-download-links' ) . '</th><td>';
		echo '<label><input type="checkbox" name="gdlinks_enabled" id="gdlinks-enabled" value="1"' . checked( $enabled, true, false ) . ( $can_pick ? '' : ' disabled' ) . '> ' . esc_html__( 'Send documents from this form', 'miraqceed-gated-download-links' ) . '</label>';
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="gdlinks-material-id">' . esc_html__( 'Default document', 'miraqceed-gated-download-links' ) . '</label></th><td>';
		echo '<select name="gdlinks_material_id" id="gdlinks-material-id"' . ( $can_pick ? '' : ' disabled' ) . '>';
		echo '<option value="0">' . esc_html__( '— None (only documents set on the page) —', 'miraqceed-gated-download-links' ) . '</option>';
		foreach ( Materials::all() as $id => $title ) {
			printf( '<option value="%d"%s>%s</option>', (int) $id, selected( $selected, (int) $id, false ), esc_html( $title ) );
		}
		echo '</select>';
		if ( ! $can_pick ) {
			echo '<p class="description">' . esc_html__( 'Only administrators can choose a document.', 'miraqceed-gated-download-links' ) . '</p>';
		}
		echo '</td></tr>';
		foreach ( self::ROLES as $role ) {
			echo '<tr><th scope="row"><label for="gdlinks-field-' . esc_attr( $role ) . '">' . esc_html( $labels[ $role ] ) . '</label></th><td>';
			echo '<select name="gdlinks_fields[' . esc_attr( $role ) . ']" id="gdlinks-field-' . esc_attr( $role ) . '"' . ( $can_pick ? '' : ' disabled' ) . '>';
			echo '<option value="">' . esc_html__( '— None —', 'miraqceed-gated-download-links' ) . '</option>';
			foreach ( array_keys( $names ) as $n ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $n ), selected( $map[ $role ], $n, false ), esc_html( $n ) );
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Mail tags: [document_title] [document_note] [document_page] work in Mail and Mail (2). [download_link] [download_expires] work in Mail (2) only.', 'miraqceed-gated-download-links' ) . '</p>';
	}

	/**
	 * wpcf7_save_contact_form callback. Only the admin screen's POST is handled.
	 *
	 * @param \WPCF7_ContactForm $contact_form Form.
	 * @param array              $args         Saved args.
	 * @param string             $context      'save' or 'validate'.
	 */
	public static function save_settings( $contact_form, $args = array(), $context = 'save' ): void {
		self::$pending = null;
		if ( 'save' !== $context || ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}
		$form_id = (int) $contact_form->id();
		if ( $form_id > 0 && ! current_user_can( 'wpcf7_edit_contact_form', $form_id ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$material_id = isset( $_POST['gdlinks_material_id'] ) ? absint( wp_unslash( $_POST['gdlinks_material_id'] ) ) : 0;
		if ( $material_id > 0 && ! array_key_exists( $material_id, Materials::all() ) ) {
			$material_id = 0;
		}

		$valid  = array();
		foreach ( $contact_form->scan_form_tags() as $tag ) {
			$valid[ $tag->name ] = true;
		}
		$posted = isset( $_POST['gdlinks_fields'] ) && is_array( $_POST['gdlinks_fields'] ) ? wp_unslash( $_POST['gdlinks_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per item below.
		$map    = array();
		foreach ( self::ROLES as $role ) {
			$value        = isset( $posted[ $role ] ) && is_string( $posted[ $role ] ) ? sanitize_text_field( $posted[ $role ] ) : '';
			$map[ $role ] = isset( $valid[ $value ] ) ? $value : '';
		}

		self::$pending = array(
			'enabled'  => ! empty( $_POST['gdlinks_enabled'] ) ? '1' : '0',
			'material' => $material_id,
			'fields'   => $map,
		);
		if ( $form_id > 0 ) {
			self::write( $form_id );
		}
	}

	/**
	 * wpcf7_after_save callback: gives a brand-new form its settings.
	 */
	public static function save_pending( $contact_form ): void {
		if ( null !== self::$pending && (int) $contact_form->id() > 0 ) {
			self::write( (int) $contact_form->id() );
		}
	}

	private static function write( int $form_id ): void {
		if ( null === self::$pending ) {
			return;
		}
		update_post_meta( $form_id, self::META_ENABLED, self::$pending['enabled'] );
		update_post_meta( $form_id, self::META_MATERIAL, self::$pending['material'] );
		update_post_meta( $form_id, self::META_FIELDS, self::$pending['fields'] );
		self::$pending = null;
	}

	/* ---------- helpers ---------- */

	private static function posted_text( array $posted, string $key ): string {
		if ( '' === $key || ! isset( $posted[ $key ] ) ) {
			return '';
		}
		$v = $posted[ $key ];
		if ( is_array( $v ) ) {
			$v = implode( ', ', array_map( 'strval', array_filter( $v, 'is_scalar' ) ) );
		}
		return is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
	}

	private static function clean_value( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'clean_value' ), $value );
		}
		return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
	}
}
