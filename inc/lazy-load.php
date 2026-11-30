<?php
/**
 * Lazy loading for every image and iframe on the front end.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return bool
 */
function keel_lazy_enabled() {
	return (bool) keel_setting( 'lazy_enabled' );
}

if ( ! keel_lazy_enabled() ) {
	// Turn WordPress core lazy loading off too, so the setting means "off".
	add_filter( 'wp_lazy_loading_enabled', '__return_false' );
	return;
}

// Core handles the first images itself; the HTML filter below decides instead.
add_filter( 'wp_omit_loading_attr_threshold', '__return_zero' );

/**
 * Filter the front-end HTML (WordPress template output buffer).
 */
function keel_lazy_start_buffer() {
	if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || wp_is_json_request() || is_customize_preview() ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		return;
	}

	add_filter( 'wp_template_enhancement_output_buffer', 'keel_lazy_filter_html', 10 );
}
add_action( 'template_redirect', 'keel_lazy_start_buffer', PHP_INT_MAX );

/**
 * Rewrite <img> and <iframe> tags in the page HTML.
 *
 * @param string $html Full page HTML.
 * @return string
 */
function keel_lazy_filter_html( $html ) {
	if ( '' === $html || false === stripos( $html, '<html' ) ) {
		return $html; // Not an HTML page (JSON, XML, file download...).
	}

	$skip     = (int) keel_setting( 'lazy_skip' );
	$exclude  = array_filter( preg_split( '/\s+/', (string) keel_setting( 'lazy_exclude' ) ) );
	$iframes  = (bool) keel_setting( 'lazy_iframes' );
	$counter  = 0;

	// Leave <noscript>, <script> and <template> contents untouched.
	$protected = array();
	$html      = preg_replace_callback(
		'#<(noscript|script|template)\b[^>]*>.*?</\1>#is',
		function ( $m ) use ( &$protected ) {
			$protected[] = $m[0];
			return '<!--mp-lazy-' . ( count( $protected ) - 1 ) . '-->';
		},
		$html
	);

	// Only the <body> is processed.
	$body_start = stripos( $html, '<body' );
	if ( false === $body_start ) {
		$body_start = 0;
	}
	$head = substr( $html, 0, $body_start );
	$body = substr( $html, $body_start );

	$body = preg_replace_callback(
		'#<img\b[^>]*>#i',
		function ( $m ) use ( &$counter, $skip, $exclude ) {
			$tag = $m[0];
			$counter++;

			if ( keel_lazy_is_excluded( $tag, $exclude ) ) {
				return $tag;
			}

			$tag = keel_lazy_set_attr( $tag, 'decoding', 'async', false );

			if ( $counter <= $skip ) {
				// Above the fold: never lazy.
				return preg_replace( '#\sloading=(["\'])lazy\1#i', '', $tag );
			}

			return keel_lazy_set_attr( $tag, 'loading', 'lazy', true );
		},
		$body
	);

	if ( $iframes ) {
		$body = preg_replace_callback(
			'#<iframe\b[^>]*>#i',
			function ( $m ) use ( $exclude ) {
				return keel_lazy_is_excluded( $m[0], $exclude ) ? $m[0] : keel_lazy_set_attr( $m[0], 'loading', 'lazy', false );
			},
			$body
		);
	}

	$html = $head . $body;

	// Put the protected blocks back.
	return preg_replace_callback(
		'#<!--mp-lazy-(\d+)-->#',
		function ( $m ) use ( $protected ) {
			return $protected[ (int) $m[1] ] ?? '';
		},
		$html
	);
}

/**
 * Whether a tag opted out of lazy loading.
 *
 * @param string   $tag HTML tag.
 * @param string[] $exclude Class names.
 * @return bool
 */
function keel_lazy_is_excluded( $tag, $exclude ) {
	// Explicit opt-outs: high fetch priority, loading="eager", data-no-lazy.
	if ( preg_match( '#\s(fetchpriority=(["\'])high\2|loading=(["\'])eager\3|data-no-lazy\b)#i', $tag ) ) {
		return true;
	}

	if ( $exclude && preg_match( '#\sclass=(["\'])(.*?)\1#i', $tag, $class ) ) {
		$classes = preg_split( '/\s+/', $class[2] );
		return (bool) array_intersect( $classes, $exclude );
	}

	return false;
}

/**
 * Add an attribute, or replace its value when $overwrite is true.
 *
 * @param string $tag HTML tag.
 * @param string $name Attribute name.
 * @param string $value Attribute value.
 * @param bool   $overwrite Replace an existing value.
 * @return string
 */
function keel_lazy_set_attr( $tag, $name, $value, $overwrite ) {
	$pattern = '#\s' . preg_quote( $name, '#' ) . '=(["\']).*?\1#i';

	if ( preg_match( $pattern, $tag ) ) {
		return $overwrite ? preg_replace( $pattern, ' ' . $name . '="' . $value . '"', $tag, 1 ) : $tag;
	}

	return preg_replace( '#^<(img|iframe)\b#i', '<$1 ' . $name . '="' . $value . '"', $tag, 1 );
}
