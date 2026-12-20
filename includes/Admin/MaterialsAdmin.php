<?php
namespace GatedDownloadLinks\Admin;

use GatedDownloadLinks\Core\FileStore;
use GatedDownloadLinks\Core\Materials;
use GatedDownloadLinks\Integrations\ContactForm7;

defined( 'ABSPATH' ) || exit;

class MaterialsAdmin {

	const NONCE_ACTION = 'gdlinks_save_material';

	const NONCE_FIELD = 'gdlinks_material_nonce';

	public static function hooks(): void {
		add_action( 'add_meta_boxes_' . Materials::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'post_edit_form_tag', array( __CLASS__, 'form_tag' ) );
		add_action( 'save_post_' . Materials::POST_TYPE, array( __CLASS__, 'handle_save' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
	}

	/**
	 * Loads the small script of the document screen (selects the whole shortcode when its field gets focus).
	 *
	 * @param string $hook_suffix Admin page.
	 */
	public static function enqueue_admin( $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Materials::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script( 'gdlinks-document-admin', plugins_url( 'assets/js/document-admin.js', GDLINKS_FILE ), array(), GDLINKS_VERSION, true );
	}

	public static function form_tag( $post = null ): void {
		$post = $post ? $post : get_post();
		if ( $post && Materials::POST_TYPE === $post->post_type ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	public static function add_meta_box(): void {
		add_meta_box(
			'gdlinks_material_details',
			__( 'Document details', 'miraqceed-gated-download-links' ),
			array( __CLASS__, 'render_meta_box' ),
			Materials::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function render_meta_box( \WP_Post $post ): void {
		$m = Materials::get( (int) $post->ID );
		if ( ! $m ) {
			$m = array(
				'file'             => null,
				'original_name'    => '',
				'link_days'        => Materials::DEFAULT_LINK_DAYS,
				'thanks_url'       => '',
				'request_page_url' => '',
				'note'             => '',
			);
		}
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		$status = FileStore::protection_status();
		if ( 'protected' === $status ) {
			echo '<p>' . esc_html__( 'The private folder looks protected from direct access.', 'miraqceed-gated-download-links' ) . '</p>';
		} elseif ( 'reachable' === $status ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Files in the private folder can be opened directly from the web. Ask your host to block access to uploads/gdlinks-private.', 'miraqceed-gated-download-links' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Could not verify whether the private folder is protected (your server could not reach its own URL). Check your server configuration.', 'miraqceed-gated-download-links' ) . '</p></div>';
		}
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="gdlinks_file"><?php esc_html_e( 'File', 'miraqceed-gated-download-links' ); ?></label></th>
				<td>
					<?php if ( ! empty( $m['file'] ) ) : ?>
						<p><?php echo esc_html( $m['original_name'] ); ?></p>
					<?php endif; ?>
					<input type="file" id="gdlinks_file" name="gdlinks_file">
					<p class="description"><?php esc_html_e( 'Choosing a new file replaces the current one.', 'miraqceed-gated-download-links' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="gdlinks_link_days"><?php esc_html_e( 'Days the link stays valid', 'miraqceed-gated-download-links' ); ?></label></th>
				<td><input type="number" min="1" max="365" id="gdlinks_link_days" name="gdlinks_link_days" value="<?php echo esc_attr( (string) $m['link_days'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="gdlinks_thanks_url"><?php esc_html_e( 'Thank-you page URL (optional)', 'miraqceed-gated-download-links' ); ?></label></th>
				<td>
					<input type="url" class="regular-text" id="gdlinks_thanks_url" name="gdlinks_thanks_url" aria-describedby="gdlinks_thanks_url_description" value="<?php echo esc_attr( $m['thanks_url'] ); ?>">
					<p class="description" id="gdlinks_thanks_url_description"><?php esc_html_e( 'After sending the form, people go to this page. If empty, they stay on the same page.', 'miraqceed-gated-download-links' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="gdlinks_request_page_url"><?php esc_html_e( 'Request-again page URL (optional)', 'miraqceed-gated-download-links' ); ?></label></th>
				<td>
					<input type="url" class="regular-text" id="gdlinks_request_page_url" name="gdlinks_request_page_url" aria-describedby="gdlinks_request_page_url_description" value="<?php echo esc_attr( $m['request_page_url'] ); ?>">
					<p class="description" id="gdlinks_request_page_url_description"><?php esc_html_e( 'Where the "Request the document again" button on the expired-link page leads. If empty, it leads to the page where the form was filled in.', 'miraqceed-gated-download-links' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="gdlinks_note"><?php esc_html_e( 'Text to insert in the mail (optional)', 'miraqceed-gated-download-links' ); ?></label></th>
				<td>
					<textarea class="large-text" rows="4" id="gdlinks_note" name="gdlinks_note" aria-describedby="gdlinks_note_description"><?php echo esc_textarea( (string) ( $m['note'] ?? '' ) ); ?></textarea>
					<p class="description" id="gdlinks_note_description"><?php esc_html_e( 'Inserted where you write [document_note] in the Contact Form 7 mail.', 'miraqceed-gated-download-links' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Shortcode to paste on the page', 'miraqceed-gated-download-links' ); ?></th>
				<td><?php self::render_shortcodes( (int) $post->ID ); ?></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Whether Contact Form 7 is loaded.
	 *
	 * @internal The gdlinks_cf7_active filter exists only so tests can reach the inactive branch; it is not a public API.
	 */
	public static function cf7_active(): bool {
		return (bool) apply_filters( 'gdlinks_cf7_active', class_exists( 'WPCF7_ContactForm' ) );
	}

	private static function render_shortcodes( int $material_id ): void {
		if ( ! self::cf7_active() ) {
			echo '<p>' . esc_html__( 'Contact Form 7 is not active.', 'miraqceed-gated-download-links' ) . '</p>';
			return;
		}
		// Gives older documents a key on first view.
		$key  = Materials::key( $material_id );
		$rows = array();
		if ( '' !== $key ) {
			foreach ( ContactForm7::enabled_forms() as $form_id => $title ) {
				$shortcode = ContactForm7::shortcode_for( (int) $form_id, $key );
				if ( '' !== $shortcode ) {
					$rows[] = array( $title, $shortcode );
				}
			}
		}
		if ( '' !== $key && 'publish' !== get_post_status( $material_id ) ) {
			echo '<p class="description">' . esc_html__( 'This document can be requested only after it is published.', 'miraqceed-gated-download-links' ) . '</p>';
		}
		if ( ! $rows ) {
			if ( '' !== $key ) {
				echo '<p>' . esc_html__( "No form sends documents yet. Turn it on in the form's Document download tab.", 'miraqceed-gated-download-links' ) . '</p>';
			}
			return;
		}
		foreach ( $rows as $row ) {
			printf(
				'<p><label>%1$s<br><input type="text" readonly class="large-text code gdlinks-shortcode" value="%2$s"></label></p>',
				esc_html( $row[0] ),
				esc_attr( $row[1] )
			);
		}
	}

	public static function handle_save( int $post_id, $post = null ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$meta = array();
		if ( isset( $_POST['gdlinks_link_days'] ) ) {
			$days              = (int) $_POST['gdlinks_link_days'];
			$meta['link_days'] = $days > 0 ? $days : Materials::DEFAULT_LINK_DAYS; // Empty keeps the default.
		}
		foreach ( array( 'thanks_url', 'request_page_url' ) as $key ) {
			if ( isset( $_POST[ 'gdlinks_' . $key ] ) ) {
				$meta[ $key ] = esc_url_raw( wp_unslash( $_POST[ 'gdlinks_' . $key ] ) );
			}
		}
		if ( isset( $_POST['gdlinks_note'] ) ) {
			$meta['note'] = Materials::sanitize_note( (string) wp_unslash( $_POST['gdlinks_note'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Materials::sanitize_note().
		}
		Materials::save_meta( $post_id, $meta );
		Materials::key( $post_id );

		$upload_error = isset( $_FILES['gdlinks_file']['error'] ) ? (int) $_FILES['gdlinks_file']['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_NO_FILE === $upload_error ) {
			return;
		}
		if ( UPLOAD_ERR_OK !== $upload_error ) {
			self::remember_error( self::upload_error_message( $upload_error ) );
			return;
		}
		// Each part is cleaned on its own; tmp_name is left without wp_unslash() so a Windows path keeps its backslashes,
		// and wp_handle_upload() checks it with is_uploaded_file().
		$upload = array(
			'name'     => isset( $_FILES['gdlinks_file']['name'] ) ? sanitize_text_field( wp_unslash( $_FILES['gdlinks_file']['name'] ) ) : '',
			'type'     => isset( $_FILES['gdlinks_file']['type'] ) ? sanitize_mime_type( wp_unslash( $_FILES['gdlinks_file']['type'] ) ) : '',
			'tmp_name' => isset( $_FILES['gdlinks_file']['tmp_name'] ) ? sanitize_text_field( $_FILES['gdlinks_file']['tmp_name'] ) : '',
			'error'    => $upload_error,
			'size'     => isset( $_FILES['gdlinks_file']['size'] ) ? absint( $_FILES['gdlinks_file']['size'] ) : 0,
		);
		$result = self::replace_file( $post_id, FileStore::store_upload( $upload ) );
		if ( is_wp_error( $result ) ) {
			self::remember_error( $result->get_error_message() );
		}
	}

	public static function upload_error_message( int $code ): string {
		if ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code ) {
			return __( 'The file is too large for this server, so it was not uploaded. The previous file is still in use.', 'miraqceed-gated-download-links' );
		}
		return __( 'The file could not be uploaded. The previous file is still in use.', 'miraqceed-gated-download-links' );
	}

	private static function remember_error( string $message ): void {
		set_transient( 'gdlinks_material_error_' . get_current_user_id(), $message, 60 );
	}

	public static function render_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Materials::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$key     = 'gdlinks_material_error_' . get_current_user_id();
		$message = get_transient( $key );
		if ( ! $message ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( (string) $message ) );
	}

	/**
	 * Puts a newly stored file on the document and deletes the old one. Nothing changes when $stored is an error.
	 *
	 * @param array|\WP_Error $stored Result of FileStore::store_upload() or FileStore::store().
	 * @return true|\WP_Error
	 */
	public static function replace_file( int $material_id, $stored ) {
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$old = (string) get_post_meta( $material_id, '_gdlinks_file', true );
		Materials::save_meta( $material_id, $stored );
		if ( '' !== $old && $old !== $stored['file'] ) {
			FileStore::delete( $old );
		}
		return true;
	}

	public static function on_delete( $post_id, $post = null ): void {
		$post = $post ? $post : get_post( $post_id );
		if ( ! $post || Materials::POST_TYPE !== $post->post_type ) {
			return;
		}
		FileStore::delete( (string) get_post_meta( (int) $post_id, '_gdlinks_file', true ) );
	}
}
