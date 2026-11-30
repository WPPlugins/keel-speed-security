<?php
/**
 * Turn comments off completely.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! keel_setting( 'disable_comments' ) ) {
	return;
}

// Closed and empty everywhere.
add_filter( 'comments_open', '__return_false', 99 );
add_filter( 'pings_open', '__return_false', 99 );
add_filter( 'comments_array', '__return_empty_array', 99 );
add_filter( 'get_comments_number', '__return_zero', 99 );
add_filter( 'feed_links_show_comments_feed', '__return_false' );

// No comment support on any post type.
add_action(
	'init',
	function () {
		foreach ( get_post_types() as $type ) {
			if ( post_type_supports( $type, 'comments' ) ) {
				remove_post_type_support( $type, 'comments' );
				remove_post_type_support( $type, 'trackbacks' );
			}
		}
	},
	100
);

// Comment feeds answer "not found".
add_action(
	'template_redirect',
	function () {
		if ( is_comment_feed() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
		}
	},
	9
);

// wp-admin: menus, screens, dashboard, admin bar.
add_action(
	'admin_menu',
	function () {
		remove_menu_page( 'edit-comments.php' );
		remove_submenu_page( 'options-general.php', 'options-discussion.php' );
	},
	999
);

add_action(
	'admin_init',
	function () {
		global $pagenow;
		if ( in_array( $pagenow, array( 'edit-comments.php', 'comment.php', 'options-discussion.php' ), true ) ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
		remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
	}
);

add_action(
	'admin_bar_menu',
	function ( $bar ) {
		$bar->remove_node( 'comments' );
	},
	999
);

// REST API and XML-RPC.
add_filter(
	'rest_endpoints',
	function ( $endpoints ) {
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/comments' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}
);

add_filter(
	'xmlrpc_methods',
	function ( $methods ) {
		unset( $methods['wp.newComment'], $methods['wp.getComments'], $methods['wp.editComment'], $methods['wp.deleteComment'] );
		return $methods;
	}
);

// Don't load the comment reply script.
add_action(
	'wp_enqueue_scripts',
	function () {
		wp_deregister_script( 'comment-reply' );
	},
	100
);
