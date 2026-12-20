<?php
namespace GatedDownloadLinks\Core;

defined( 'ABSPATH' ) || exit;

class Materials {

	const POST_TYPE = 'gdlinks_material';

	const DEFAULT_LINK_DAYS = 7;

	const KEY_META  = '_gdlinks_key';
	const NOTE_META = '_gdlinks_note';

	const KEY_ALPHABET = 'abcdefghijklmnopqrstuvwxyz0123456789';
	const KEY_LENGTH   = 12;

	/** Capability for all material actions; granted to users who can manage_options. */
	const CAP = 'gdlinks_manage_materials';

	public static function hooks(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_cap' ) );
	}

	/**
	 * Gives the materials capability to everyone who has manage_options.
	 * Never map the post type's capabilities to a core capability: WordPress would
	 * then treat that core capability as a meta capability for every user.
	 */
	public static function grant_cap( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::CAP ] = true;
		}
		return $allcaps;
	}

	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Documents', 'miraqceed-gated-download-links' ),
					'singular_name' => __( 'Document', 'miraqceed-gated-download-links' ),
					'menu_name'     => __( 'Document Requests', 'miraqceed-gated-download-links' ),
					'add_new'       => __( 'Add New Document', 'miraqceed-gated-download-links' ),
					'add_new_item'  => __( 'Add New Document', 'miraqceed-gated-download-links' ),
					'edit_item'     => __( 'Edit Document', 'miraqceed-gated-download-links' ),
					'all_items'     => __( 'All Documents', 'miraqceed-gated-download-links' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'menu_icon'           => 'dashicons-download',
				'supports'            => array( 'title' ),
				'map_meta_cap'        => true,
				'capabilities'        => array(
					'edit_post'              => 'gdlinks_edit_material',
					'read_post'              => 'gdlinks_read_material',
					'delete_post'            => 'gdlinks_delete_material',
					'edit_posts'             => self::CAP,
					'edit_others_posts'      => self::CAP,
					'delete_posts'           => self::CAP,
					'publish_posts'          => self::CAP,
					'read_private_posts'     => self::CAP,
					'delete_private_posts'   => self::CAP,
					'delete_published_posts' => self::CAP,
					'delete_others_posts'    => self::CAP,
					'edit_private_posts'     => self::CAP,
					'edit_published_posts'   => self::CAP,
					'create_posts'           => self::CAP,
				),
			)
		);
	}

	/**
	 * @return array|null
	 */
	public static function get( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$file = (string) get_post_meta( $id, '_gdlinks_file', true );
		$days = (int) get_post_meta( $id, '_gdlinks_link_days', true );
		return array(
			'id'               => (int) $post->ID,
			'title'            => $post->post_title,
			'file'             => '' === $file ? null : $file,
			'original_name'    => (string) get_post_meta( $id, '_gdlinks_original_name', true ),
			'mime'             => (string) get_post_meta( $id, '_gdlinks_mime', true ),
			'link_days'        => $days > 0 ? self::clamp_days( $days ) : self::DEFAULT_LINK_DAYS,
			'thanks_url'       => (string) get_post_meta( $id, '_gdlinks_thanks_url', true ),
			'request_page_url' => (string) get_post_meta( $id, '_gdlinks_request_page_url', true ),
			'key'              => (string) get_post_meta( $id, self::KEY_META, true ),
			'note'             => (string) get_post_meta( $id, self::NOTE_META, true ),
		);
	}

	/**
	 * Whether the string is a well-formed document key (12 lowercase letters or digits).
	 */
	public static function is_key( string $s ): bool {
		return 1 === preg_match( '/^[a-z0-9]{12}\z/', $s );
	}

	/**
	 * Returns the document's key, generating and storing one on first use.
	 * A key copied from another document (e.g. by a duplicate-post plugin) is replaced on the newer post; the older one keeps it.
	 * Returns '' for a post that is not a document or is in the trash.
	 */
	public static function key( int $id ): string {
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return '';
		}
		$stored = (string) get_post_meta( $id, self::KEY_META, true );
		if ( self::is_key( $stored ) ) {
			$older = array_filter(
				self::key_holders( $stored, $id ),
				static function ( $other ) use ( $id ) {
					return $other < $id;
				}
			);
			if ( ! $older ) {
				return $stored;
			}
		}
		do {
			$key = '';
			for ( $i = 0; $i < self::KEY_LENGTH; $i++ ) {
				$key .= self::KEY_ALPHABET[ random_int( 0, strlen( self::KEY_ALPHABET ) - 1 ) ];
			}
		} while ( self::key_holders( $key, $id ) );
		update_post_meta( $id, self::KEY_META, $key );
		return $key;
	}

	/**
	 * IDs of other documents, in any status including the trash, that store this key.
	 *
	 * @return int[]
	 */
	private static function key_holders( string $key, int $except_id ): array {
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'any', 'trash' ),
				'meta_key'       => self::KEY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- lookup by unique key, at most a handful of documents.
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- lookup by unique key, at most a handful of documents.
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		return array_values( array_diff( array_map( 'intval', $ids ), array( $except_id ) ) );
	}

	/**
	 * Finds a published document by its key. Anything else gives null.
	 * Two published documents with the same key also give null: better to stop than to send the wrong file.
	 */
	public static function find_by_key( string $key ): ?array {
		if ( ! self::is_key( $key ) ) {
			return null;
		}
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'meta_key'       => self::KEY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- lookup by unique key, at most a handful of documents.
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- lookup by unique key, at most a handful of documents.
				'posts_per_page' => 2,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		return 1 === count( $ids ) ? self::get( (int) $ids[0] ) : null;
	}

	/**
	 * Cleans the mail note while keeping it as typed: URLs (with %-encoding), &, < and > stay.
	 * Only invalid UTF-8 (dropped or replaced by WordPress), NUL bytes and CR line ends (to LF) change.
	 * The note is written only by document editors; HTML mail escapes it and the admin screen uses esc_textarea().
	 */
	public static function sanitize_note( string $note ): string {
		$note = wp_check_invalid_utf8( $note, true );
		$note = str_replace( "\0", '', $note );
		return str_replace( array( "\r\n", "\r" ), "\n", $note );
	}

	public static function save_meta( int $id, array $meta ): void {
		if ( array_key_exists( 'file', $meta ) ) {
			update_post_meta( $id, '_gdlinks_file', sanitize_file_name( (string) $meta['file'] ) );
		}
		if ( array_key_exists( 'original_name', $meta ) ) {
			update_post_meta( $id, '_gdlinks_original_name', sanitize_text_field( (string) $meta['original_name'] ) );
		}
		if ( array_key_exists( 'mime', $meta ) ) {
			update_post_meta( $id, '_gdlinks_mime', sanitize_mime_type( (string) $meta['mime'] ) );
		}
		if ( array_key_exists( 'link_days', $meta ) ) {
			update_post_meta( $id, '_gdlinks_link_days', self::clamp_days( (int) $meta['link_days'] ) );
		}
		if ( array_key_exists( 'thanks_url', $meta ) ) {
			update_post_meta( $id, '_gdlinks_thanks_url', esc_url_raw( (string) $meta['thanks_url'] ) );
		}
		if ( array_key_exists( 'request_page_url', $meta ) ) {
			update_post_meta( $id, '_gdlinks_request_page_url', esc_url_raw( (string) $meta['request_page_url'] ) );
		}
		if ( array_key_exists( 'note', $meta ) ) {
			// wp_slash(): update_post_meta() unslashes, which would eat backslashes the editor typed.
			update_post_meta( $id, self::NOTE_META, wp_slash( self::sanitize_note( (string) $meta['note'] ) ) );
		}
	}

	/**
	 * @return array id => title
	 */
	public static function all(): array {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			$out[ (int) $post->ID ] = $post->post_title;
		}
		return $out;
	}

	private static function clamp_days( int $days ): int {
		return max( 1, min( 365, $days ) );
	}
}
