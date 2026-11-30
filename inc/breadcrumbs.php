<?php
/**
 * Breadcrumbs.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The trail for the current page.
 *
 * @return array[] { name, url } (the last item is the current page).
 */
function keel_breadcrumb_items() {
	$home  = (string) keel_setting( 'breadcrumbs_home' ) ?: __( 'Home', 'keel-speed-security' );
	$items = array( array( 'name' => $home, 'url' => home_url( '/' ) ) );

	$add = function ( $name, $url = '' ) use ( &$items ) {
		$items[] = array( 'name' => wp_strip_all_tags( (string) $name ), 'url' => $url );
	};

	$add_term_ancestors = function ( $term ) use ( $add ) {
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, $term->taxonomy );
			if ( $ancestor && ! is_wp_error( $ancestor ) ) {
				$add( $ancestor->name, get_term_link( $ancestor ) );
			}
		}
	};

	if ( is_front_page() ) {
		return $items;
	}

	if ( is_home() ) {
		$add( get_the_title( (int) get_option( 'page_for_posts' ) ) ?: __( 'Blog', 'keel-speed-security' ) );
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		$type = get_post_type_object( $post->post_type );

		if ( 'post' === $post->post_type ) {
			if ( get_option( 'page_for_posts' ) ) {
				$add( get_the_title( (int) get_option( 'page_for_posts' ) ), get_permalink( (int) get_option( 'page_for_posts' ) ) );
			}
			$categories = get_the_category( $post->ID );
			if ( $categories ) {
				$add_term_ancestors( $categories[0] );
				$add( $categories[0]->name, get_term_link( $categories[0] ) );
			}
		} elseif ( 'page' !== $post->post_type && $type && $type->has_archive ) {
			$add( $type->labels->name, get_post_type_archive_link( $post->post_type ) );
		}

		if ( $type && $type->hierarchical ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
				$add( get_the_title( $ancestor_id ), get_permalink( $ancestor_id ) );
			}
		}

		$add( get_the_title( $post ) );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		$add_term_ancestors( $term );
		$add( $term->name );
	} elseif ( is_post_type_archive() ) {
		$add( post_type_archive_title( '', false ) );
	} elseif ( is_author() ) {
		$add( get_the_author_meta( 'display_name', get_queried_object_id() ) );
	} elseif ( is_date() ) {
		$add( get_the_archive_title() );
	} elseif ( is_search() ) {
		/* translators: %s: search */
		$add( sprintf( __( 'Search results for "%s"', 'keel-speed-security' ), get_search_query() ) );
	} elseif ( is_404() ) {
		$add( __( 'Page not found', 'keel-speed-security' ) );
	}

	$paged = (int) get_query_var( 'paged' );
	if ( $paged > 1 ) {
		$last = count( $items ) - 1;
		if ( ! $items[ $last ]['url'] ) {
			$items[ $last ]['url'] = keel_seo_paged_url( (string) get_pagenum_link( 1 ), 1 );
		}
		/* translators: %d: page */
		$add( sprintf( __( 'Page %d', 'keel-speed-security' ), $paged ) );
	}

	return apply_filters( 'keel_breadcrumb_items', $items );
}

/**
 * Breadcrumb HTML.
 *
 * @param array $args { class }.
 * @return string
 */
function keel_get_breadcrumbs( $args = array() ) {
	$items = keel_breadcrumb_items();
	if ( count( $items ) < 2 ) {
		return '';
	}

	$separator = (string) keel_setting( 'breadcrumbs_separator' );
	$class     = trim( 'keel-breadcrumbs ' . ( $args['class'] ?? '' ) );
	$last      = count( $items ) - 1;

	$html = '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr__( 'Breadcrumb', 'keel-speed-security' ) . '"><ol>';
	foreach ( $items as $i => $item ) {
		$html .= '<li>';
		if ( $i < $last && $item['url'] ) {
			$html .= '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . '</a>';
		} else {
			$html .= '<span' . ( $i === $last ? ' aria-current="page"' : '' ) . '>' . esc_html( $item['name'] ) . '</span>';
		}
		if ( $i < $last ) {
			$html .= '<span class="keel-breadcrumbs__sep" aria-hidden="true">' . esc_html( $separator ) . '</span>';
		}
		$html .= '</li>';
	}
	$html .= '</ol></nav>';

	// Minimal layout (assets/css/breadcrumbs.css); themes can override .keel-breadcrumbs freely.
	wp_enqueue_style( 'keel-breadcrumbs', KEEL_URI . '/assets/css/breadcrumbs.css', array(), KEEL_VERSION );

	return $html;
}

/**
 * Print the breadcrumbs (for themes).
 *
 * @param array $args { class }.
 */
function keel_breadcrumbs( $args = array() ) {
	echo wp_kses( keel_get_breadcrumbs( $args ), keel_allowed_html() );
}

add_shortcode(
	'keel_breadcrumbs',
	function ( $atts ) {
		return keel_get_breadcrumbs( shortcode_atts( array( 'class' => '' ), $atts ) );
	}
);

// "Breadcrumbs" block (rendered on the server, previewed in the editor).
add_action(
	'init',
	function () {
		wp_register_script( 'keel-breadcrumbs-block', KEEL_URI . '/assets/blocks/breadcrumbs.js', array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n' ), keel_asset_version( 'assets/blocks/breadcrumbs.js' ), true );
		register_block_type(
			'keel/breadcrumbs',
			array(
				'api_version'     => 3,
				'editor_script'   => 'keel-breadcrumbs-block',
				'render_callback' => function ( $attributes ) {
					return keel_get_breadcrumbs( array( 'class' => $attributes['className'] ?? '' ) );
				},
				'attributes'      => array( 'className' => array( 'type' => 'string' ) ),
				'supports'        => array( 'html' => false, 'className' => true ),
			)
		);
	}
);
