<?php
/**
 * Small speed improvements that do not change how the site looks.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Heartbeat.

$keel_heartbeat = keel_setting( 'heartbeat_mode' );

if ( 'default' !== $keel_heartbeat ) {
	// Off on the public website.
	add_action(
		'wp_enqueue_scripts',
		function () {
			wp_deregister_script( 'heartbeat' );
		},
		99
	);

	// Once a minute in wp-admin.
	add_filter(
		'heartbeat_settings',
		function ( $settings ) {
			$settings['interval'] = 60;
			return $settings;
		}
	);
}

if ( 'editor' === $keel_heartbeat ) {
	// Keep it only where it powers autosave and post locking.
	add_action(
		'admin_enqueue_scripts',
		function ( $hook ) {
			if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
				wp_deregister_script( 'heartbeat' );
			}
		},
		99
	);
}
unset( $keel_heartbeat );

// Autosave interval (the AUTOSAVE_INTERVAL constant is set before plugins load).

$keel_autosave = (int) keel_setting( 'autosave_interval' );
if ( $keel_autosave >= 10 && 60 !== $keel_autosave ) {
	// Block editor.
	add_filter(
		'block_editor_settings_all',
		function ( $settings ) use ( $keel_autosave ) {
			$settings['autosaveInterval'] = $keel_autosave;
			return $settings;
		}
	);
	// Classic editor.
	add_action(
		'admin_enqueue_scripts',
		function () use ( $keel_autosave ) {
			$scripts = wp_scripts();
			if ( isset( $scripts->registered['autosave'] ) ) {
				$data = (string) $scripts->get_data( 'autosave', 'data' );
				$scripts->add_data( 'autosave', 'data', preg_replace( '/"autosaveInterval":"?\d+"?/', '"autosaveInterval":"' . $keel_autosave . '"', $data ) );
			}
		},
		99
	);
}
unset( $keel_autosave );

// WooCommerce cart fragments only where the cart matters.

if ( keel_setting( 'wc_cart_fragments' ) ) {
	add_action(
		'wp_enqueue_scripts',
		function () {
			if ( ! function_exists( 'is_woocommerce' ) || is_woocommerce() || is_cart() || is_checkout() || ( function_exists( 'is_account_page' ) && is_account_page() ) ) {
				return;
			}
			wp_dequeue_script( 'wc-cart-fragments' );
		},
		999
	);
}

// Revisions.

if ( ! defined( 'WP_POST_REVISIONS' ) || true === WP_POST_REVISIONS ) {
	add_filter(
		'wp_revisions_to_keep',
		function () {
			return (int) keel_setting( 'revisions_limit' );
		}
	);
}

// Uploads: shrink + strip metadata.

/**
 * Resize and/or re-save a fresh JPEG/PNG/WebP upload in place.
 *
 * @param array $upload { file, url, type }.
 * @return array
 */
function keel_optimize_upload( $upload ) {
	$max   = (int) keel_setting( 'max_image_size' );
	$strip = (bool) keel_setting( 'strip_metadata' );

	if ( ! empty( $upload['error'] ) || ( ! $max && ! $strip ) || ! in_array( $upload['type'] ?? '', array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
		return $upload;
	}

	$size = @getimagesize( $upload['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! $size ) {
		return $upload;
	}

	$too_big  = $max && ( $size[0] > $max || $size[1] > $max );
	$has_exif = $strip && 'image/jpeg' === $upload['type'] && keel_jpeg_has_metadata( $upload['file'] );

	if ( $too_big ) {
		// Resizing re-encodes the image; both GD and Imagick.
		$editor = wp_get_image_editor( $upload['file'] );
		if ( ! is_wp_error( $editor ) ) {
			if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
				$editor->maybe_exif_rotate(); // Right way up before orientation data is gone.
			}
			$editor->resize( $max, $max, false );
			$editor->save( $upload['file'] );
		}
	} elseif ( $has_exif ) {
		keel_strip_jpeg_metadata( $upload['file'] );
	}

	return $upload;
}

/**
 * Whether a JPEG carries EXIF/GPS data worth removing.
 *
 * @param string $file Path.
 * @return bool
 */
function keel_jpeg_has_metadata( $file ) {
	if ( function_exists( 'exif_read_data' ) ) {
		$exif = @exif_read_data( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return is_array( $exif ) && ( isset( $exif['Make'] ) || isset( $exif['Model'] ) || isset( $exif['GPSLatitude'] ) || isset( $exif['DateTimeOriginal'] ) || isset( $exif['Orientation'] ) );
	}
	// Without the exif extension, look for an EXIF block in the file header.
	$head = (string) keel_read_file( $file, 65536 );
	return false !== strpos( $head, "Exif\0\0" );
}

/**
 * Remove metadata from a JPEG without resizing it (rotating it upright first).
 *
 * @param string $file Path.
 */
function keel_strip_jpeg_metadata( $file ) {
	if ( class_exists( 'Imagick' ) ) {
		try {
			$im = new Imagick( $file );
			if ( method_exists( $im, 'autoOrientImage' ) ) {
				$im->autoOrientImage();
			}
			$im->stripImage();
			$im->setImageCompressionQuality( 90 );
			$im->writeImage( $file );
			$im->clear();
			return;
		} catch ( Exception $e ) {
			// Fall through to GD.
		}
	}

	if ( ! function_exists( 'imagecreatefromjpeg' ) ) {
		return;
	}

	$img = @imagecreatefromjpeg( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! $img ) {
		return;
	}

	$orientation = 1;
	if ( function_exists( 'exif_read_data' ) ) {
		$exif        = @exif_read_data( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$orientation = (int) ( $exif['Orientation'] ?? 1 );
	}
	$rotations = array( 3 => 180, 6 => -90, 8 => 90 );
	if ( isset( $rotations[ $orientation ] ) ) {
		$img = imagerotate( $img, $rotations[ $orientation ], 0 );
	}

	imagejpeg( $img, $file, 90 ); // GD writes no metadata.
	if ( PHP_VERSION_ID < 80000 ) {
		imagedestroy( $img ); // Freed automatically from PHP 8; deprecated in 8.5.
	}
}
add_filter( 'wp_handle_upload', 'keel_optimize_upload', 5 );

// Match WordPress's own "big image" threshold to the setting.
add_filter(
	'big_image_size_threshold',
	function ( $threshold ) {
		$max = (int) keel_setting( 'max_image_size' );
		return $max ? $max : $threshold;
	}
);

// Instant clicks (hover prefetch).

