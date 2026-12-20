<?php
namespace GatedDownloadLinks\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Where people go to request a document again: the expired-link page's button and the [document_page] mail tag.
 *
 * The document's own setting wins. When it is empty, the page the form was on is used, but only while that page
 * is publicly viewable. The address always comes from get_permalink(), so it is always on this site.
 */
class RequestAgain {

	/**
	 * The ID if it is a publicly viewable post (password-protected posts included), otherwise 0.
	 *
	 * @param mixed $raw A post ID, e.g. Contact Form 7's container_post_id (visitors can change it).
	 */
	public static function public_page_id( $raw ): int {
		if ( ! is_int( $raw ) && ! ( is_string( $raw ) && ctype_digit( $raw ) ) ) {
			return 0;
		}
		$id = (int) $raw;
		if ( $id <= 0 ) {
			return 0;
		}
		$post = get_post( $id );
		if ( ! $post || ! is_post_publicly_viewable( $post ) ) {
			return 0;
		}
		return (int) $post->ID;
	}

	/**
	 * The address to request the document again, or '' when there is none.
	 *
	 * @param array|null $material Materials::get() result (null when the document is gone or in the trash).
	 * @param int        $page_id  The page the form was on (0 when unknown).
	 */
	public static function url( ?array $material, int $page_id ): string {
		if ( ! $material ) {
			return '';
		}
		$own = (string) ( $material['request_page_url'] ?? '' );
		if ( '' !== $own ) {
			return $own;
		}
		$id = self::public_page_id( $page_id );
		if ( $id <= 0 ) {
			return '';
		}
		$url = get_permalink( $id );
		return is_string( $url ) ? $url : '';
	}
}
