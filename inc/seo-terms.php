<?php
/**
 * SEO fields for categories, tags and other public taxonomies.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Taxonomies that get SEO fields.
 *
 * @return string[]
 */
function keel_seo_taxonomies() {
	$taxonomies = get_taxonomies( array( 'public' => true, 'publicly_queryable' => true ), 'names' );
	unset( $taxonomies['post_format'] );
	return apply_filters( 'keel_seo_taxonomies', array_values( $taxonomies ) );
}

/**
 * Term SEO value.
 *
 * @param int    $term_id Term ID.
 * @param string $key Title | description | image | noindex.
 * @return mixed
 */
function keel_term_seo( $term_id, $key ) {
	return get_term_meta( (int) $term_id, '_keel_seo_' . $key, true );
}

add_action(
	'init',
	function () {
		foreach ( keel_seo_taxonomies() as $taxonomy ) {
			foreach ( array( 'title' => 'string', 'description' => 'string', 'image' => 'integer', 'noindex' => 'boolean' ) as $key => $type ) {
				register_term_meta(
					$taxonomy,
					'_keel_seo_' . $key,
					array(
						'type'          => $type,
						'single'        => true,
						'show_in_rest'  => true,
						'auth_callback' => function ( $allowed, $meta_key, $term_id ) {
							return current_user_can( 'edit_term', $term_id );
						},
					)
				);
			}

			add_action( $taxonomy . '_add_form_fields', 'keel_term_seo_add_fields' );
			add_action( $taxonomy . '_edit_form_fields', 'keel_term_seo_edit_fields' );
			add_action( 'created_' . $taxonomy, 'keel_term_seo_save' );
			add_action( 'edited_' . $taxonomy, 'keel_term_seo_save' );
		}
	},
	20
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
			wp_enqueue_media();
			wp_enqueue_style( 'keel-seo-box', KEEL_URI . '/assets/admin/seo-box.css', array(), keel_asset_version( 'assets/admin/seo-box.css' ) );
			wp_enqueue_script( 'keel-media', KEEL_URI . '/assets/admin/media.js', array( 'jquery' ), keel_asset_version( 'assets/admin/media.js' ), true );
		}
	}
);

/**
 * The four inputs, shared by the add and edit screens.
 *
 * @param int $term_id Term ID (0 on the add screen).
 * @return array Label => html.
 */
function keel_term_seo_inputs( $term_id ) {
	$image     = $term_id ? (int) keel_term_seo( $term_id, 'image' ) : 0;
	$image_url = $image ? wp_get_attachment_image_url( $image, 'medium' ) : '';

	return array(
		__( 'SEO title', 'keel-speed-security' )       => '<input type="text" name="keel_term_seo[title]" class="regular-text" value="' . esc_attr( $term_id ? (string) keel_term_seo( $term_id, 'title' ) : '' ) . '"><p class="description">' . esc_html__( 'Leave empty to use "Name | Site name".', 'keel-speed-security' ) . '</p>',
		__( 'SEO description', 'keel-speed-security' ) => '<textarea name="keel_term_seo[description]" rows="3" class="large-text">' . esc_textarea( $term_id ? (string) keel_term_seo( $term_id, 'description' ) : '' ) . '</textarea><p class="description">' . esc_html__( 'About 155 characters. Leave empty to use the description above.', 'keel-speed-security' ) . '</p>',
		__( 'Share image', 'keel-speed-security' )     => '<div class="keel-media" data-mp-media><input type="hidden" name="keel_term_seo[image]" value="' . esc_attr( $image ? $image : '' ) . '" data-mp-media-input><div class="keel-media__preview" data-mp-media-preview>' . ( $image_url ? '<img src="' . esc_url( $image_url ) . '" alt="">' : '' ) . '</div><button type="button" class="button" data-mp-media-choose>' . esc_html__( 'Choose image', 'keel-speed-security' ) . '</button> <button type="button" class="button-link keel-media__remove" data-mp-media-remove ' . ( $image ? '' : 'hidden' ) . '>' . esc_html__( 'Remove', 'keel-speed-security' ) . '</button></div>',
		__( 'Search engines', 'keel-speed-security' )  => '<label><input type="checkbox" name="keel_term_seo[noindex]" value="1" ' . checked( $term_id && keel_term_seo( $term_id, 'noindex' ), true, false ) . '> ' . esc_html__( 'Hide this archive from search engines', 'keel-speed-security' ) . '</label>',
	);
}

function keel_term_seo_add_fields() {
	wp_nonce_field( 'keel_term_seo', 'keel_term_seo_nonce' );
	echo '<h2>' . esc_html__( 'SEO', 'keel-speed-security' ) . '</h2>';
	foreach ( keel_term_seo_inputs( 0 ) as $label => $html ) {
		echo wp_kses( '<div class="form-field"><label>' . esc_html( $label ) . '</label>' . $html . '</div>', keel_allowed_html() );
	}
}

/**
 * @param WP_Term $term Term.
 */
function keel_term_seo_edit_fields( $term ) {
	wp_nonce_field( 'keel_term_seo', 'keel_term_seo_nonce' );
	echo '<tr><th colspan="2"><h2 style="margin:24px 0 0;">' . esc_html__( 'SEO', 'keel-speed-security' ) . '</h2></th></tr>';
	foreach ( keel_term_seo_inputs( $term->term_id ) as $label => $html ) {
		echo wp_kses( '<tr class="form-field"><th scope="row">' . esc_html( $label ) . '</th><td>' . $html . '</td></tr>', keel_allowed_html() );
	}
}

/**
 * @param int $term_id Term ID.
 */
function keel_term_seo_save( $term_id ) {
	if ( ! isset( $_POST['keel_term_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['keel_term_seo_nonce'] ) ), 'keel_term_seo' ) || ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}

	$input  = isset( $_POST['keel_term_seo'] ) ? (array) wp_unslash( $_POST['keel_term_seo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per key below.
	$values = array(
		'title'       => sanitize_text_field( $input['title'] ?? '' ),
		'description' => sanitize_textarea_field( $input['description'] ?? '' ),
		'image'       => absint( $input['image'] ?? 0 ),
		'noindex'     => empty( $input['noindex'] ) ? 0 : 1,
	);

	foreach ( $values as $key => $value ) {
		if ( '' === $value || 0 === $value ) {
			delete_term_meta( $term_id, '_keel_seo_' . $key );
		} else {
			update_term_meta( $term_id, '_keel_seo_' . $key, $value );
		}
	}
}

// Hidden archives: noindex.
add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( ( is_category() || is_tag() || is_tax() ) && keel_term_seo( get_queried_object_id(), 'noindex' ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	},
	30
);
