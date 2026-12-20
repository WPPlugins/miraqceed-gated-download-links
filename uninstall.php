<?php
/**
 * Removes everything the plugin stored.
 * Only names this plugin uses are removed (no prefix wildcards), so other plugins' data stays.
 * Runs standalone: the plugin is not loaded, so the names are written here.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes a directory tree, only inside $base (the plugin's private folder). Links are removed, never followed.
 *
 * @param string $dir  Directory to delete.
 * @param string $base The private folder that $dir must be or be inside.
 */
function gdlinks_uninstall_rmdir( $dir, $base ) {
	$dir  = wp_normalize_path( $dir );
	$base = wp_normalize_path( $base );
	if ( $dir !== $base && 0 !== strpos( $dir, $base . '/' ) ) {
		return;
	}
	if ( is_link( $dir ) || ! is_dir( $dir ) ) {
		return;
	}
	foreach ( scandir( $dir ) as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		$path = $dir . '/' . $entry;
		if ( is_dir( $path ) && ! is_link( $path ) ) {
			gdlinks_uninstall_rmdir( $path, $base );
		} else {
			unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}
	rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}

function gdlinks_uninstall_site() {
	global $wpdb;

	$post_types       = array(
		'gdlinks_material',
	);
	$post_meta        = array(
		'_gdlinks_file',
		'_gdlinks_original_name',
		'_gdlinks_mime',
		'_gdlinks_link_days',
		'_gdlinks_thanks_url',
		'_gdlinks_request_page_url',
		'_gdlinks_key',
		'_gdlinks_note',
		'_gdlinks_material_id',
		'_gdlinks_fields',
		'_gdlinks_enabled',
	);
	$user_meta        = array(
		'gdlinks_promo_dismissed',
	);
	$options          = array(
		'gdlinks_db_version',
		'gdlinks_retention_days',
		'gdlinks_legacy',
	);
	$transients       = array(
		'gdlinks_store_reachable',
	);
	$error_transients = array( // Each is followed by a user ID.
		'gdlinks_material_error_',
	);
	$tables           = array(
		'gdlinks_requests',
	);
	$hooks            = array(
		'gdlinks_daily',
	);
	$folders          = array(
		'gdlinks-private',
	);

	// Document posts (and their meta).
	foreach ( $post_types as $type ) {
		// The post type is not registered while uninstalling, so the IDs (in every status) are read directly.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s', $wpdb->posts, $type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
		// Screen settings WordPress stored per user for the post type's admin screens.
		$user_meta[] = "closedpostboxes_{$type}";
		$user_meta[] = "metaboxhidden_{$type}";
		$user_meta[] = "meta-box-order_{$type}";
		$user_meta[] = "screen_layout_{$type}";
		$user_meta[] = "manageedit-{$type}columnshidden";
		$user_meta[] = "edit_{$type}_per_page";
	}

	// Form settings left on Contact Form 7 forms, and user settings.
	foreach ( $post_meta as $key ) {
		delete_post_meta_by_key( $key );
	}
	foreach ( $user_meta as $key ) {
		delete_metadata( 'user', 0, $key, '', true );
	}

	foreach ( $options as $option ) {
		delete_option( $option );
	}
	foreach ( $transients as $transient ) {
		delete_transient( $transient );
	}
	foreach ( $error_transients as $start ) {
		$like_value   = $wpdb->esc_like( '_transient_' . $start ) . '%';
		$like_timeout = $wpdb->esc_like( '_transient_timeout_' . $start ) . '%';
		$names        = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $like_value, $like_timeout ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $like_value, $like_timeout ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// Removed with SQL, so drop only their cached copies (not the whole object cache).
		foreach ( $names as $name ) {
			wp_cache_delete( $name, 'options' );
		}
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	foreach ( $tables as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own table is removed on uninstall.
	}

	foreach ( $hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	$upload = wp_upload_dir( null, false );
	foreach ( $folders as $folder ) {
		$dir = $upload['basedir'] . '/' . $folder;
		gdlinks_uninstall_rmdir( $dir, $dir );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $gdlinks_blog_id ) {
		switch_to_blog( (int) $gdlinks_blog_id );
		gdlinks_uninstall_site();
		restore_current_blog();
	}
} else {
	gdlinks_uninstall_site();
}
