<?php
/**
 * SEO fields on every page, post and public custom post type (no ACF needed).
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post types that get the SEO box.
 *
 * @return string[]
 */
function keel_seo_post_types() {
	$types = get_post_types( array( 'public' => true ), 'names' );
	unset( $types['attachment'] );
	return apply_filters( 'keel_seo_post_types', array_values( $types ) );
}

// Meta registration (REST + sanitizing).

add_action(
	'init',
	function () {
		$fields = array(
			'_keel_seo_title'       => array( 'string', 'sanitize_text_field' ),
			'_keel_seo_description' => array( 'string', 'sanitize_textarea_field' ),
			'_keel_seo_image'       => array( 'integer', 'absint' ),
			'_keel_seo_noindex'     => array( 'boolean', 'rest_sanitize_boolean' ),
		);

		foreach ( keel_seo_post_types() as $type ) {
			foreach ( $fields as $key => $config ) {
				register_post_meta(
					$type,
					$key,
					array(
						'type'              => $config[0],
						'single'            => true,
						'sanitize_callback' => $config[1],
						'show_in_rest'      => true,
						'auth_callback'     => function ( $allowed, $meta_key, $post_id ) {
							return current_user_can( 'edit_post', $post_id );
						},
					)
				);
			}

			// The finished SEO data, ready for a headless front end.
			register_rest_field(
				$type,
				'keel_seo',
				array(
					'get_callback' => function ( $post ) {
						$seo = keel_seo_for_post( (int) $post['id'] );
						if ( ! $seo ) {
							return null;
						}
						return array(
							'title'       => $seo['title'],
							'description' => $seo['description'],
							'canonical'   => $seo['canonical'],
							'image'       => $seo['image'],
							'type'        => $seo['type'],
							'noindex'     => (bool) keel_field( 'seo_noindex', (int) $post['id'] ),
							'published'   => $seo['published'],
							'modified'    => $seo['modified'],
						);
					},
					'schema'       => array(
						'description' => __( 'SEO data from Keel.', 'keel-speed-security' ),
						'type'        => 'object',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
				)
			);
		}
	},
	20
);

// The SEO box.

add_action(
	'add_meta_boxes',
	function () {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		foreach ( keel_seo_post_types() as $type ) {
			add_meta_box( 'keel-seo', __( 'SEO', 'keel-speed-security' ), 'keel_seo_meta_box', $type, 'normal', 'high' );
		}
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! in_array( get_post_type(), keel_seo_post_types(), true ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'keel-seo-box', KEEL_URI . '/assets/admin/seo-box.css', array(), keel_asset_version( 'assets/admin/seo-box.css' ) );
		wp_enqueue_script( 'keel-media', KEEL_URI . '/assets/admin/media.js', array( 'jquery' ), keel_asset_version( 'assets/admin/media.js' ), true );
		wp_enqueue_script( 'keel-seo-box', KEEL_URI . '/assets/admin/seo-box.js', array(), keel_asset_version( 'assets/admin/seo-box.js' ), true );
	}
);

/**
 * Render the SEO box.
 *
 * @param WP_Post $post Post being edited.
 */
function keel_seo_meta_box( $post ) {
	wp_nonce_field( 'keel_seo_save', 'keel_seo_nonce' );

	$title       = (string) get_post_meta( $post->ID, '_keel_seo_title', true );
	$description = (string) get_post_meta( $post->ID, '_keel_seo_description', true );
	$image       = (int) get_post_meta( $post->ID, '_keel_seo_image', true );
	$noindex     = (bool) get_post_meta( $post->ID, '_keel_seo_noindex', true );

	// What is used when the fields are empty (shown as placeholders).
	$auto        = 'auto-draft' !== $post->post_status ? keel_seo_page_data( $post->ID ) : array();
	$auto_title  = $auto['title'] ?? ( $post->post_title ? $post->post_title . ' | ' . get_bloginfo( 'name' ) : '' );
	$auto_desc   = $auto['description'] ?? '';
	$image_url   = $image ? wp_get_attachment_image_url( $image, 'medium' ) : '';
	$permalink   = 'publish' === $post->post_status ? get_permalink( $post ) : home_url( '/' );
	?>
	<div class="keel-seo">
		<div class="keel-seo__preview" aria-hidden="true">
			<span class="keel-seo__preview-url"><?php echo esc_html( keel_seo_public_url( $permalink ) ); ?></span>
			<span class="keel-seo__preview-title" data-mp-preview="title" data-fallback="<?php echo esc_attr( $auto_title ); ?>"><?php echo esc_html( $title ?: $auto_title ); ?></span>
			<span class="keel-seo__preview-desc" data-mp-preview="desc" data-fallback="<?php echo esc_attr( $auto_desc ); ?>"><?php echo esc_html( $description ?: $auto_desc ); ?></span>
		</div>

		<p class="keel-seo__field">
			<label for="keel-seo-field-title"><strong><?php esc_html_e( 'SEO title', 'keel-speed-security' ); ?></strong>
				<span class="keel-seo__count" data-mp-count="keel-seo-field-title" data-max="60"></span></label>
			<input type="text" id="keel-seo-field-title" name="keel_seo_title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( $auto_title ); ?>" class="widefat">
			<span class="description"><?php esc_html_e( 'The blue headline in Google. Leave empty to use "Page title | Site name". Aim for 60 characters or fewer.', 'keel-speed-security' ); ?></span>
		</p>

		<p class="keel-seo__field">
			<label for="keel-seo-field-desc"><strong><?php esc_html_e( 'SEO description', 'keel-speed-security' ); ?></strong>
				<span class="keel-seo__count" data-mp-count="keel-seo-field-desc" data-max="155"></span></label>
			<textarea id="keel-seo-field-desc" name="keel_seo_description" rows="3" class="widefat" placeholder="<?php echo esc_attr( $auto_desc ); ?>"><?php echo esc_textarea( $description ); ?></textarea>
			<span class="description"><?php esc_html_e( 'The text under the headline in Google and in social shares. Leave empty to use the excerpt or the site default. Aim for about 155 characters.', 'keel-speed-security' ); ?></span>
		</p>

		<div class="keel-seo__field">
			<strong><?php esc_html_e( 'Share image', 'keel-speed-security' ); ?></strong>
			<div class="keel-media" data-mp-media>
				<input type="hidden" name="keel_seo_image" value="<?php echo esc_attr( $image ? $image : '' ); ?>" data-mp-media-input>
				<div class="keel-media__preview" data-mp-media-preview><?php echo $image_url ? '<img src="' . esc_url( $image_url ) . '" alt="">' : ''; ?></div>
				<button type="button" class="button" data-mp-media-choose data-title="<?php esc_attr_e( 'Choose a share image', 'keel-speed-security' ); ?>"><?php esc_html_e( 'Choose image', 'keel-speed-security' ); ?></button>
				<button type="button" class="button-link keel-media__remove" data-mp-media-remove <?php echo $image ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'keel-speed-security' ); ?></button>
			</div>
			<span class="description"><?php esc_html_e( 'Shown when the page is shared on Facebook, LinkedIn, WhatsApp and others. 1200 x 630 pixels works everywhere. Leave empty to use the featured image, then the site default.', 'keel-speed-security' ); ?></span>
		</div>

			<p class="keel-seo__field"><strong><?php esc_html_e( 'Rich result in Google', 'keel-speed-security' ); ?></strong> <span class="description"><?php esc_html_e( 'FAQ, product and local business results are part of Keel Pro.', 'keel-speed-security' ); ?></span></p>

		<?php do_action( 'keel_seo_box_after', $post ); ?>

		<p class="keel-seo__field">
			<label><input type="checkbox" name="keel_seo_noindex" value="1" <?php checked( $noindex ); ?>> <?php esc_html_e( 'Hide this page from search engines', 'keel-speed-security' ); ?></label><br>
			<span class="description"><?php esc_html_e( 'Adds "noindex" and leaves the page out of the sitemap. Use it for thank-you pages, landing pages for ads and similar.', 'keel-speed-security' ); ?></span>
		</p>
	</div>
	<?php
}

add_action(
	'save_post',
	function ( $post_id, $post ) {
		if ( ! isset( $_POST['keel_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['keel_seo_nonce'] ) ), 'keel_seo_save' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, keel_seo_post_types(), true ) ) {
			return;
		}

		$values = array(
			'_keel_seo_title'       => isset( $_POST['keel_seo_title'] ) ? sanitize_text_field( wp_unslash( $_POST['keel_seo_title'] ) ) : '',
			'_keel_seo_description' => isset( $_POST['keel_seo_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['keel_seo_description'] ) ) : '',
			'_keel_seo_image'       => isset( $_POST['keel_seo_image'] ) ? absint( $_POST['keel_seo_image'] ) : 0,
			'_keel_seo_noindex'     => ! empty( $_POST['keel_seo_noindex'] ) ? 1 : 0,
		);


		foreach ( $values as $key => $value ) {
			if ( '' === $value || 0 === $value || array() === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	},
	10,
	2
);

// "Hide from search engines": noindex + sitemap.

add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( is_singular() && keel_field( 'seo_noindex', get_queried_object_id() ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	},
	30
);


