<?php
/**
 * Page boost: main image first + delayed third-party scripts.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filter the page HTML (WordPress template output buffer).
 */
add_action(
	'template_redirect',
	function () {
		if ( ! keel_setting( 'preload_hero' ) && ! keel_setting( 'delay_js' ) && ! ( function_exists( 'keel_speed_extras_on' ) && keel_speed_extras_on() ) ) { // delay_js reads 0 in Keel.
			return;
		}
		if ( isset( $_GET['keel_nooptimize'] ) || is_admin() || is_feed() || is_embed() || is_robots() || is_customize_preview() || wp_doing_ajax() || wp_is_json_request() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		add_filter( 'wp_template_enhancement_output_buffer', 'keel_boost_page', 20 );
	},
	2000
);

/**
 * Process a finished page.
 *
 * @param string $html Page HTML.
 * @return string
 */
function keel_boost_page( $html ) {
	if ( '' === $html || false === stripos( $html, '<html' ) ) {
		return $html;
	}
	if ( keel_setting( 'preload_hero' ) ) {
		$html = keel_boost_hero( $html );
	}
	if ( function_exists( 'keel_speed_extras' ) ) {
		$html = keel_speed_extras( $html );
	}
	return $html;
}

// Main image first.

/**
 * Set (or replace) an attribute on an opening tag.
 *
 * @param string $tag Tag.
 * @param string $name Attribute.
 * @param string $value Value (already safe).
 * @return string
 */
function keel_boost_set_attr( $tag, $name, $value ) {
	$tag = keel_boost_remove_attr( $tag, $name );
	return preg_replace( '#^<([a-z]+)\b#i', '<$1 ' . $name . '="' . $value . '"', $tag, 1 );
}

/**
 * Remove an attribute from an opening tag.
 *
 * @param string $tag Tag.
 * @param string $name Attribute.
 * @return string
 */
function keel_boost_remove_attr( $tag, $name ) {
	return preg_replace( '#\s' . preg_quote( $name, '#' ) . '(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?(?=[\s/>])#i', '', $tag );
}

/**
 * Whether an <img> looks like a main image (not an icon or a logo).
 *
 * @param string $tag <img> tag.
 * @return bool
 */
function keel_boost_is_hero( $tag ) {
	$src = (string) keel_tag_attr( $tag, 'src' );
	if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
		return false;
	}
	if ( preg_match( '#\bclass\s*=\s*(["\'])[^"\']*\b(no-hero|no-lazy-hero|custom-logo|logo)\b#i', $tag ) ) {
		return false;
	}
	if ( 'high' === strtolower( (string) keel_tag_attr( $tag, 'fetchpriority' ) ) ) {
		return true;
	}
	$width = (int) keel_tag_attr( $tag, 'width' );
	return $width >= 300 || ( 0 === $width && null !== keel_tag_attr( $tag, 'srcset' ) );
}

/**
 * Prioritise the hero image.
 *
 * @param string $html Page HTML.
 * @return string
 */
function keel_boost_hero( $html ) {
	$body_start = stripos( $html, '<body' );
	if ( false === $body_start ) {
		return $html;
	}
	$head = substr( $html, 0, $body_start );
	$body = substr( $html, $body_start );

	// Hide <noscript>, <script> and <template> contents (their images are not real).
	$masked = preg_replace_callback(
		'#<(noscript|script|template)\b[^>]*>.*?</\1>#is',
		function ( $m ) {
			return str_repeat( ' ', strlen( $m[0] ) );
		},
		$body
	);

	// Only the first few images can be the hero.
	if ( ! preg_match_all( '#<img\b[^>]*>#i', $masked, $images, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}

	foreach ( array_slice( $images[0], 0, 3 ) as $image ) {
		list( $tag, $offset ) = $image;
		if ( ! keel_boost_is_hero( $tag ) ) {
			continue;
		}

		$new  = keel_boost_remove_attr( $tag, 'loading' );
		$new  = keel_boost_set_attr( $new, 'fetchpriority', 'high' );
		$body = substr_replace( $body, $new, $offset, strlen( $tag ) );

		// Inside <picture> the browser may pick another file.
		$before     = substr( $masked, 0, $offset );
		$in_picture = strripos( $before, '<picture' ) > (int) strripos( $before, '</picture' );

		$src = (string) keel_tag_attr( $tag, 'src' );
		if ( ! $in_picture && false === strpos( $head, $src ) ) {
			$link = '<link rel="preload" as="image" href="' . $src . '"';
			foreach ( array( 'srcset' => 'imagesrcset', 'sizes' => 'imagesizes' ) as $attr => $preload_attr ) {
				$value = keel_tag_attr( $tag, $attr );
				if ( null !== $value && '' !== $value ) {
					$link .= ' ' . $preload_attr . '="' . $value . '"';
				}
			}
			$link .= ' fetchpriority="high">';

			// As early as possible, but after <meta charset>.
			if ( preg_match( '#<meta\s[^>]*charset[^>]*>#i', $head, $charset, PREG_OFFSET_CAPTURE ) ) {
				$at = $charset[0][1] + strlen( $charset[0][0] );
			} else {
				$at = stripos( $head, '</head>' );
			}
			if ( false !== $at ) {
				$head = substr_replace( $head, "\n" . $link, $at, 0 );
			}
		}
		break;
	}

	return $head . $body;
}

