<?php
/**
 * Duplicate pages, posts and custom post types (including all ACF fields) as a new draft.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! keel_setting( 'duplicate_enabled' ) ) {
	return;
}

/**
 * Whether the current user may duplicate this post.
 *
 * @param WP_Post $post Post.
 * @return bool
 */
function keel_can_duplicate( $post ) {
	if ( ! $post instanceof WP_Post || in_array( $post->post_type, array( 'attachment', 'revision', 'nav_menu_item', 'wp_block', 'acf-field', 'acf-field-group' ), true ) ) {
		return false;
	}
	$type = get_post_type_object( $post->post_type );
	return $type && $type->show_ui && current_user_can( 'edit_post', $post->ID ) && current_user_can( $type->cap->create_posts );
}

/**
 * Link that duplicates a post.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function keel_duplicate_url( $post ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=keel_duplicate&post=' . $post->ID ), 'keel_duplicate_' . $post->ID );
}

/**
 * Copy a post with its fields and terms.
 *
 * @param WP_Post $post Original.
 * @return int|WP_Error New post ID.
 */
function keel_duplicate_post( $post ) {
	$new_id = wp_insert_post(
		array(
			/* translators: %s: title */
			'post_title'     => sprintf( __( '%s (copy)', 'keel-speed-security' ), $post->post_title ),
			'post_content'   => $post->post_content,
			'post_excerpt'   => $post->post_excerpt,
			'post_type'      => $post->post_type,
			'post_status'    => 'draft',
			'post_author'    => get_current_user_id(),
			'post_parent'    => $post->post_parent,
			'menu_order'     => $post->menu_order,
			'comment_status' => $post->comment_status,
			'ping_status'    => $post->ping_status,
			'post_password'  => $post->post_password,
		),
		true
	);

	if ( is_wp_error( $new_id ) ) {
		return $new_id;
	}

	// Custom fields (ACF stores its values here too), page template, featured image.
	$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time' );
	foreach ( get_post_meta( $post->ID ) as $key => $values ) {
		if ( in_array( $key, $skip, true ) ) {
			continue;
		}
		foreach ( $values as $value ) {
			add_post_meta( $new_id, wp_slash( $key ), wp_slash( maybe_unserialize( $value ) ) );
		}
	}

	foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
		$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $terms ) && $terms ) {
			wp_set_object_terms( $new_id, $terms, $taxonomy );
		}
	}

	if ( function_exists( 'keel_activity' ) ) {
		keel_activity( __( 'Content duplicated', 'keel-speed-security' ), $post->post_title, 'content' );
	}

	return $new_id;
}

add_action(
	'admin_post_keel_duplicate',
	function () {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce checked next contains this ID.
		check_admin_referer( 'keel_duplicate_' . $id );

		$post = get_post( $id );
		if ( ! keel_can_duplicate( $post ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this item.', 'keel-speed-security' ) );
		}

		$new_id = keel_duplicate_post( $post );
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}

		wp_safe_redirect( get_edit_post_link( $new_id, 'raw' ) );
		exit;
	}
);

// "Duplicate" in the row actions of every list screen.
$keel_duplicate_link = function ( $actions, $post ) {
	if ( keel_can_duplicate( $post ) ) {
		$actions['keel_duplicate'] = '<a href="' . esc_url( keel_duplicate_url( $post ) ) . '">' . esc_html__( 'Duplicate', 'keel-speed-security' ) . '</a>';
	}
	return $actions;
};
add_filter( 'post_row_actions', $keel_duplicate_link, 10, 2 );
add_filter( 'page_row_actions', $keel_duplicate_link, 10, 2 );
unset( $keel_duplicate_link );

// "Duplicate" button on the edit screen.
add_action(
	'post_submitbox_misc_actions',
	function ( $post ) {
		if ( 'auto-draft' !== $post->post_status && keel_can_duplicate( $post ) ) {
			echo '<div class="misc-pub-section"><a class="button" href="' . esc_url( keel_duplicate_url( $post ) ) . '">' . esc_html__( 'Duplicate', 'keel-speed-security' ) . '</a></div>';
		}
	}
);
