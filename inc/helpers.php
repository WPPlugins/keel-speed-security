<?php
/**
 * Shared helpers.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Site identity and per-post SEO data.

/**
 * Site identity value.
 *
 * @param string $key Key.
 * @return mixed
 */
function keel_option( $key ) {
	$map = array(
		'logo'                => 'site_logo',
		'default_title'       => 'seo_default_title',
		'default_description' => 'seo_default_description',
		'default_image'       => 'seo_default_image',
		'email'               => 'org_email',
		'phone'               => 'org_phone',
		'address'             => 'org_address',
		'social'              => 'org_social',
	);

	$value = isset( $map[ $key ] ) ? keel_setting( $map[ $key ] ) : null;

	if ( 'social' === $key ) {
		$urls = array_filter( array_map( 'trim', preg_split( '/\s+/', (string) $value ) ) );
		if ( ! $urls ) {
			// ACF repeater saved by the theme: options_social_0_url, ...
			$count = (int) get_option( 'options_social', 0 );
			for ( $i = 0; $i < $count; $i++ ) {
				$urls[] = (string) get_option( 'options_social_' . $i . '_url', '' );
			}
		}
		return array_map(
			function ( $url ) {
				return array( 'url' => esc_url_raw( $url ) );
			},
			array_values( array_filter( $urls ) )
		);
	}

	if ( empty( $value ) ) {
		// Value saved by ACF on an options page with the same field name.
		$value = get_option( 'options_' . $key, '' );
	}

	return $value;
}

/**
 * Per-post SEO value.
 *
 * @param string $key Key.
 * @param int    $post_id Post ID.
 * @return mixed
 */
function keel_field( $key, $post_id ) {
	$map = array(
		'seo_title'   => '_keel_seo_title',
		'seo_text'    => '_keel_seo_description',
		'seo_image'   => '_keel_seo_image',
		'seo_noindex' => '_keel_seo_noindex',
	);

	if ( ! isset( $map[ $key ] ) || ! $post_id ) {
		return '';
	}

	$value = get_post_meta( (int) $post_id, $map[ $key ], true );

	if ( '' === $value || null === $value ) {
		// Value saved by ACF with the same field name.
		$value = get_post_meta( (int) $post_id, $key, true );
	}

	return $value;
}

// Images.

/**
 * Attachment ID from an image value (ID, ACF-style array or URL).
 *
 * @param mixed $image Image value.
 * @return int
 */
function keel_image_id( $image ) {
	if ( is_array( $image ) ) {
		return (int) ( $image['ID'] ?? $image['id'] ?? 0 );
	}
	if ( is_numeric( $image ) ) {
		return (int) $image;
	}
	if ( is_string( $image ) && '' !== $image ) {
		return (int) attachment_url_to_postid( $image );
	}
	return 0;
}

/**
 * Image URL from an image value (ID, ACF-style array or URL).
 *
 * @param mixed  $image Image value.
 * @param string $size Image size.
 * @return string
 */
function keel_image_url( $image, $size = 'full' ) {
	if ( is_array( $image ) ) {
		if ( 'full' !== $size && ! empty( $image['sizes'][ $size ] ) ) {
			return $image['sizes'][ $size ];
		}
		return $image['url'] ?? '';
	}
	if ( is_numeric( $image ) && (int) $image > 0 ) {
		return (string) wp_get_attachment_image_url( (int) $image, $size );
	}
	return is_string( $image ) ? $image : '';
}

// Secrets.

/**
 * Lowercase that works without the mbstring extension.
 *
 * @param string $text Text.
 * @return string
 */
function keel_lower( $text ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
}

/**
 * Encrypt a secret for storage (AES-256 with the site's AUTH salt).
 *
 * @param string $plain Plain text.
 * @return string
 */
function keel_encrypt( $plain ) {
	if ( '' === (string) $plain ) {
		return '';
	}
	if ( ! function_exists( 'openssl_encrypt' ) ) {
		return 'p:' . $plain;
	}
	$key = hash( 'sha256', wp_salt( 'auth' ), true );
	$iv  = random_bytes( 16 );
	return 'e:' . base64_encode( $iv . openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}

/**
 * Decrypt a value made by keel_encrypt().
 *
 * @param string $stored Stored value.
 * @return string
 */
function keel_decrypt( $stored ) {
	$stored = (string) $stored;
	if ( 0 === strpos( $stored, 'p:' ) ) {
		return substr( $stored, 2 );
	}
	if ( 0 !== strpos( $stored, 'e:' ) ) {
		return $stored;
	}
	if ( ! function_exists( 'openssl_decrypt' ) ) {
		return '';
	}
	$raw = base64_decode( substr( $stored, 2 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	$key = hash( 'sha256', wp_salt( 'auth' ), true );
	return (string) openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
}

// Requests, headless, assets.

/**
 * Headless mode is on.
 *
 * @return bool
 */
function keel_headless() {
	return false;
}

/**
 * Whether the current request is for the REST API (works early).
 *
 * @return bool
 */
function keel_is_rest_request() {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return true;
	}
	if ( ! empty( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return true;
	}

	$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$prefix = trailingslashit( (string) wp_parse_url( home_url( '/' . rest_get_url_prefix() ), PHP_URL_PATH ) );

	return 0 === strpos( trailingslashit( $uri ), $prefix );
}

/**
 * Public front-end address: the headless front end when set, else the site.
 *
 * @return string No trailing slash.
 */
function keel_frontend_url() {
	if ( defined( 'KEEL_FRONTEND_URL' ) && KEEL_FRONTEND_URL ) {
		return untrailingslashit( KEEL_FRONTEND_URL );
	}
	if ( keel_headless() && keel_setting( 'frontend_url' ) ) {
		return untrailingslashit( keel_setting( 'frontend_url' ) );
	}
	return untrailingslashit( home_url() );
}

/**
 * Version a plugin asset by its modification time.
 *
 * @param string $relative Path relative to the plugin folder.
 * @return string
 */
function keel_asset_version( $relative ) {
	$path = KEEL_DIR . '/' . ltrim( $relative, '/' );
	return file_exists( $path ) ? filemtime( $path ) . '.' . filesize( $path ) : KEEL_VERSION; // Size too: some uploads keep old file dates.
}

/**
 * Read one attribute from a tag.
 *
 * @param string $tag HTML tag.
 * @param string $name Attribute.
 * @return string|null Null when absent.
 */
function keel_tag_attr( $tag, $name ) {
	if ( preg_match( '#\s' . preg_quote( $name, '#' ) . '\s*=\s*(["\'])(.*?)\1#is', $tag, $m ) ) {
		return $m[2];
	}
	if ( preg_match( '#\s' . preg_quote( $name, '#' ) . '\s*=\s*([^\s>]+)#i', $tag, $m ) ) {
		return $m[1];
	}
	return preg_match( '#\s' . preg_quote( $name, '#' ) . '(?=[\s>/])#i', $tag ) ? '' : null;
}
