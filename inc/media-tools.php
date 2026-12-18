<?php
/**
 * Media tools: replace a file in place (same address), regenerate thumbnails, and find and
 * fill missing alt text.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Readable text from a file name: "red-bike_2024-scaled.jpg" -> "Red bike 2024".
 * Camera names (IMG_1234, DSC0042, PXL_2024...) give ''.
 *
 * @param string $file File name or path.
 * @return string
 */
function keel_media_name_text( $file ) {
	$name = pathinfo( wp_basename( (string) $file ), PATHINFO_FILENAME );
	$name = preg_replace( '/-(scaled|rotated|\d+x\d+|e\d{10,})$/i', '', $name );
	$name = preg_replace( '/-\d{1,2}$/', '', $name ); // WordPress duplicate suffix.
	if ( preg_match( '/^(img|dsc|dscn|dcim|pxl|mvimg|screenshot|image|photo|pic|whatsapp[ _-]image)[\s_-]*[\d_-]*$/i', $name ) || preg_match( '/^[\d_\s-]+$/', $name ) || preg_match( '/^[a-f0-9]{16,}$/i', $name ) ) {
		return '';
	}
	$text = trim( preg_replace( '/\s+/', ' ', str_replace( array( '-', '_', '.', '+' ), ' ', $name ) ) );
	return '' === $text ? '' : ucfirst( $text );
}

// Replace a file.

/**
 * Upload types that may replace an attachment of this type and keep its address.
 *
 * @param string $mime Attachment mime type.
 * @return string[]
 */
function keel_media_replace_types( $mime ) {
	$types = array( $mime );
	// A converted image can be replaced with a new JPEG or PNG: Keel converts it again.
	if ( in_array( $mime, array( 'image/webp', 'image/avif' ), true ) && function_exists( 'keel_webp_encode' ) && function_exists( 'keel_image_format' ) && 'image/' . keel_image_format() === $mime ) {
		$types = array_merge( $types, array( 'image/jpeg', 'image/png' ) );
	}
	return $types;
}

/**
 * Put an uploaded file in place of an attachment, keeping its address.
 *
 * @param int   $id Attachment ID.
 * @param array $upload $_FILES entry.
 * @return true|WP_Error
 */
function keel_media_replace( $id, $upload ) {
	$id   = (int) $id;
	$post = get_post( $id );
	if ( ! $post || 'attachment' !== $post->post_type ) {
		return new WP_Error( 'keel_replace', __( 'That file is not in the media library.', 'keel-speed-security' ) );
	}
	if ( empty( $upload['tmp_name'] ) || ! empty( $upload['error'] ) || ! is_uploaded_file( $upload['tmp_name'] ) ) {
		return new WP_Error( 'keel_replace', __( 'The upload did not arrive. Try again, or check the server\'s upload size limit.', 'keel-speed-security' ) );
	}
	$check = wp_check_filetype_and_ext( $upload['tmp_name'], (string) $upload['name'] );
	$mime  = (string) ( $check['type'] ?? '' );
	if ( '' === $mime || ! in_array( $mime, keel_media_replace_types( $post->post_mime_type ), true ) ) {
		/* translators: %s: file type */
		return new WP_Error( 'keel_replace', sprintf( __( 'Choose a file of the same type (%s), so its address stays the same.', 'keel-speed-security' ), $post->post_mime_type ) );
	}

	$file = (string) get_attached_file( $id );
	if ( '' === $file ) {
		return new WP_Error( 'keel_replace', __( 'The original file is missing on the server.', 'keel-speed-security' ) );
	}
	$meta = (array) wp_get_attachment_metadata( $id );
	$dir  = dirname( $file );
	// Write over the full-size original when WordPress made a -scaled copy: it is rebuilt from it.
	$target = ! empty( $meta['original_image'] ) ? $dir . '/' . $meta['original_image'] : $file;

	// Old thumbnails (and AVIF copies) go; the new ones get the same names when sizes match.
	$old = array( $file );
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
		if ( ! empty( $size['file'] ) ) {
			$old[] = $dir . '/' . $size['file'];
		}
	}
	foreach ( array_unique( $old ) as $path ) {
		if ( $path !== $target && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		if ( file_exists( $path . '.avif' ) ) {
			wp_delete_file( $path . '.avif' );
		}
	}

	$tmp = $target . '.keel-new';
	if ( ! @move_uploaded_file( $upload['tmp_name'], $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return new WP_Error( 'keel_replace', __( 'The new file could not be saved in the uploads folder.', 'keel-speed-security' ) );
	}
	if ( $mime !== $post->post_mime_type ) {
		// A JPEG or PNG for a converted image: convert it into place.
		$ok = function_exists( 'keel_webp_encode' ) && keel_webp_encode( $tmp, $target );
		wp_delete_file( $tmp );
		if ( ! $ok ) {
			return new WP_Error( 'keel_replace', __( 'The new image could not be converted. The old file was kept.', 'keel-speed-security' ) );
		}
	} elseif ( ! @rename( $tmp, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		wp_delete_file( $tmp );
		return new WP_Error( 'keel_replace', __( 'The new file could not be saved in the uploads folder.', 'keel-speed-security' ) );
	}
	$stat = stat( dirname( $target ) );
	@chmod( $target, $stat['mode'] & 0000666 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod

	require_once ABSPATH . 'wp-admin/includes/image.php';
	update_attached_file( $id, $target );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $target ) );
	wp_update_post( array( 'ID' => $id, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ) );
	clean_post_cache( $id );
	if ( function_exists( 'keel_cache_purge_all' ) ) {
		keel_cache_purge_all();
	}
	do_action( 'keel_media_replaced', $id );
	return true;
}

// The Replace screen (Media > Replace file, reached from the library).
add_action(
	'admin_menu',
	function () {
		add_submenu_page( '', __( 'Replace file', 'keel-speed-security' ), __( 'Replace file', 'keel-speed-security' ), 'upload_files', 'keel-replace', 'keel_media_replace_screen' );
	}
);

/**
 * Replace screen.
 */
function keel_media_replace_screen() {
	$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$post = get_post( $id );
	if ( ! $post || 'attachment' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
		wp_die( esc_html__( 'That file is not in the media library.', 'keel-speed-security' ) );
	}
	$error = isset( $_GET['keel_error'] ) ? sanitize_text_field( wp_unslash( $_GET['keel_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$url   = wp_get_attachment_url( $id );
	$types = keel_media_replace_types( $post->post_mime_type );
	$exts  = array();
	foreach ( wp_get_mime_types() as $ext => $type ) {
		if ( in_array( $type, $types, true ) ) {
			$exts[] = '.' . str_replace( '|', ',.', $ext );
		}
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Replace file', 'keel-speed-security' ); ?></h1>
		<?php if ( $error ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'The new file takes the place of the old one. Its address stays the same, so every page, post and link that shows it now shows the new file. Thumbnails are made again.', 'keel-speed-security' ); ?></p>
		<table class="form-table" role="presentation">
			<tr><th><?php esc_html_e( 'Current file', 'keel-speed-security' ); ?></th><td>
				<?php echo wp_attachment_is_image( $id ) ? wp_get_attachment_image( $id, 'thumbnail', false, array( 'style' => 'max-width:150px;height:auto;display:block;margin-bottom:6px' ) ) : ''; ?>
				<code><?php echo esc_html( wp_basename( (string) $url ) ); ?></code> (<?php echo esc_html( $post->post_mime_type ); ?>)
			</td></tr>
		</table>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="keel_media_replace">
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'keel_media_replace_' . $id ); ?>
			<p><input type="file" name="file" required accept="<?php echo esc_attr( implode( ',', $exts ) ); ?>"></p>
			<p class="description"><?php esc_html_e( 'Visitors who saw the old file recently may still get it from their browser\'s cache for a while; a hard refresh shows the new one.', 'keel-speed-security' ); ?></p>
			<?php submit_button( __( 'Replace file', 'keel-speed-security' ) ); ?>
		</form>
	</div>
	<?php
}

add_action(
	'admin_post_keel_media_replace',
	function () {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'keel_media_replace_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		$result = keel_media_replace( $id, $_FILES['file'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked by keel_media_replace.
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'keel-replace', 'id' => $id, 'keel_error' => rawurlencode( $result->get_error_message() ) ), admin_url( 'upload.php' ) ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( array( 'post' => $id, 'action' => 'edit', 'keel_replaced' => 1 ), admin_url( 'post.php' ) ) );
		exit;
	}
);

// Regenerate thumbnails.

/**
 * Make an image's thumbnails again (for a new theme's sizes).
 *
 * @param int $id Attachment ID.
 * @return int|WP_Error Sizes made.
 */
function keel_media_regenerate( $id ) {
	$source = function_exists( 'wp_get_original_image_path' ) ? wp_get_original_image_path( $id ) : '';
	$source = $source && file_exists( $source ) ? $source : (string) get_attached_file( $id );
	if ( '' === $source || ! file_exists( $source ) ) {
		return new WP_Error( 'keel_regen', __( 'file missing on the server', 'keel-speed-security' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$meta = wp_generate_attachment_metadata( $id, $source );
	if ( empty( $meta ) ) {
		return new WP_Error( 'keel_regen', __( 'the server could not read the image', 'keel-speed-security' ) );
	}
	wp_update_attachment_metadata( $id, $meta );
	return count( (array) ( $meta['sizes'] ?? array() ) );
}

add_action(
	'wp_ajax_keel_media_regen',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'keel-speed-security' ) ), 403 );
		}
		wp_raise_memory_limit( 'image' );
		global $wpdb;
		$after = isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0;
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ('image/jpeg','image/png','image/webp','image/gif','image/avif')" ); // phpcs:ignore WordPress.DB
		$id    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ('image/jpeg','image/png','image/webp','image/gif','image/avif') AND ID > %d ORDER BY ID ASC LIMIT 1", $after ) ); // phpcs:ignore WordPress.DB
		if ( ! $id ) {
			wp_send_json_success( array( 'done' => true ) );
		}
		$made  = keel_media_regenerate( $id );
		$title = get_the_title( $id ) ?: wp_basename( (string) get_attached_file( $id ) );
		wp_send_json_success(
			array(
				'done'  => false,
				'after' => $id,
				'total' => $total,
				/* translators: 1: id, 2: title, 3: sizes or error */
				'line'  => is_wp_error( $made ) ? sprintf( '#%1$d %2$s: %3$s', $id, $title, $made->get_error_message() ) : sprintf( _n( '#%1$d %2$s: %3$d size', '#%1$d %2$s: %3$d sizes', $made, 'keel-speed-security' ), $id, $title, $made ),
				'cls'   => is_wp_error( $made ) ? 'is-skip' : '',
			)
		);
	}
);

// Library row links: Replace file, Regenerate thumbnails.
add_filter(
	'media_row_actions',
	function ( $actions, $post ) {
		if ( current_user_can( 'edit_post', $post->ID ) && current_user_can( 'upload_files' ) ) {
			$actions['keel_replace'] = '<a href="' . esc_url( add_query_arg( array( 'page' => 'keel-replace', 'id' => $post->ID ), admin_url( 'upload.php' ) ) ) . '">' . esc_html__( 'Replace file', 'keel-speed-security' ) . '</a>';
		}
		if ( current_user_can( 'manage_options' ) && wp_attachment_is_image( $post->ID ) ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=keel_media_regen_one&id=' . $post->ID ), 'keel_media_regen_' . $post->ID );
			$actions['keel_regen'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Regenerate thumbnails', 'keel-speed-security' ) . '</a>';
		}
		return $actions;
	},
	10,
	2
);

// The same link on the single file screen.
add_filter(
	'attachment_fields_to_edit',
	function ( $fields, $post ) {
		if ( current_user_can( 'edit_post', $post->ID ) && current_user_can( 'upload_files' ) ) {
			$fields['keel_replace'] = array(
				'label' => __( 'Replace file', 'keel-speed-security' ),
				'input' => 'html',
				'html'  => '<a class="button" href="' . esc_url( add_query_arg( array( 'page' => 'keel-replace', 'id' => $post->ID ), admin_url( 'upload.php' ) ) ) . '">' . esc_html__( 'Upload a new version', 'keel-speed-security' ) . '</a>',
			);
		}
		return $fields;
	},
	10,
	2
);

add_action(
	'admin_post_keel_media_regen_one',
	function () {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'keel_media_regen_' . $id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		$made = keel_media_regenerate( $id );
		wp_safe_redirect( add_query_arg( 'keel_regen', is_wp_error( $made ) ? 0 : 1, admin_url( 'upload.php?mode=list' ) ) );
		exit;
	}
);

add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( $screen && 'upload' === $screen->id && isset( $_GET['keel_regen'] ) ) {
			$ok = (bool) absint( $_GET['keel_regen'] );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $ok ? 'success' : 'warning', esc_html( $ok ? __( 'Thumbnails made again.', 'keel-speed-security' ) : __( 'The thumbnails could not be made: the file is missing or unreadable.', 'keel-speed-security' ) ) );
		}
		if ( $screen && 'attachment' === $screen->id && isset( $_GET['keel_replaced'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'File replaced. Its address is the same, and its thumbnails were made again.', 'keel-speed-security' ) . '</p></div>';
		}
		// phpcs:enable
	}
);

// Missing alt text.

/**
 * Images without alt text.
 *
 * @param int $page Page, from 1.
 * @param int $per Per page.
 * @return array { total, ids }
 */
function keel_media_missing_alt( $page = 1, $per = 30 ) {
	global $wpdb;
	$from  = "FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND p.post_mime_type <> 'image/svg+xml' AND ( m.meta_id IS NULL OR TRIM( m.meta_value ) = '' )";
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}" ); // phpcs:ignore WordPress.DB
	$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID {$from} ORDER BY p.ID DESC LIMIT %d OFFSET %d", $per, ( max( 1, $page ) - 1 ) * $per ) ) ); // phpcs:ignore WordPress.DB
	return array( 'total' => $total, 'ids' => $ids );
}

add_action(
	'admin_post_keel_media_alt_save',
	function () {
		check_admin_referer( 'keel_media_alt_save' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ) );
		}
		$saved = 0;
		foreach ( (array) ( $_POST['alt'] ?? array() ) as $id => $alt ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
			$id  = absint( $id );
			$alt = sanitize_text_field( wp_unslash( (string) $alt ) );
			if ( $id && '' !== $alt && current_user_can( 'edit_post', $id ) && 'attachment' === get_post_type( $id ) ) {
				update_post_meta( $id, '_wp_attachment_image_alt', $alt );
				$saved++;
			}
		}
		if ( $saved && function_exists( 'keel_cache_purge_all' ) ) {
			keel_cache_purge_all();
		}
		$page = isset( $_POST['apage'] ) ? absint( $_POST['apage'] ) : 1;
		wp_safe_redirect( keel_admin_url( 'tools', 'media', array( 'apage' => $page, 'keel_alt_saved' => $saved ) ) . '#st-alt' );
		exit;
	}
);

/**
 * Settings panel: Media tools.
 */
function keel_panel_media_tools() {
	// Missing alt text.
	$page = isset( $_GET['apage'] ) ? max( 1, absint( $_GET['apage'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$list = keel_media_missing_alt( $page );
	$fill = '<button type="button" class="st-btn st-btn--small" data-alt-fill ' . disabled( ! $list['ids'], true, false ) . '>' . keel_icon( 'wand', 16 ) . '<span>' . esc_html__( 'Fill empty boxes from file names', 'keel-speed-security' ) . '</span></button>';
	echo '<div id="st-alt"></div>';
	keel_admin_card_open( __( 'Images without alt text', 'keel-speed-security' ), 'image', __( 'Alt text describes an image to people using screen readers and to search engines. Keel suggests text from the file name; check it says what the image shows.', 'keel-speed-security' ), $fill );
	if ( isset( $_GET['keel_alt_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		/* translators: %d: images */
		keel_admin_notice( 'ok', sprintf( _n( 'Alt text saved for %d image.', 'Alt text saved for %d images.', absint( $_GET['keel_alt_saved'] ), 'keel-speed-security' ), absint( $_GET['keel_alt_saved'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	if ( ! $list['total'] ) {
		echo wp_kses( '<p class="st-empty">' . keel_icon( 'check-circle', 18 ) . esc_html__( 'Every image has alt text.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
	} else {
		/* translators: %s: count */
		echo '<p class="st-muted">' . esc_html( sprintf( _n( '%s image has no alt text.', '%s images have no alt text.', $list['total'], 'keel-speed-security' ), number_format_i18n( $list['total'] ) ) ) . '</p>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-alt">
			<input type="hidden" name="action" value="keel_media_alt_save">
			<input type="hidden" name="apage" value="<?php echo (int) $page; ?>">
			<?php wp_nonce_field( 'keel_media_alt_save' ); ?>
			<div class="st-table-wrap"><table class="st-table">
				<thead><tr><th></th><th><?php esc_html_e( 'File', 'keel-speed-security' ); ?></th><th><?php esc_html_e( 'Alt text', 'keel-speed-security' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $list['ids'] as $id ) : ?>
					<?php $file = wp_basename( (string) get_attached_file( $id ) ); ?>
					<tr>
						<td class="st-alt__thumb"><?php echo wp_get_attachment_image( $id, array( 56, 56 ), false, array( 'loading' => 'lazy' ) ); ?></td>
						<td><a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php echo esc_html( get_the_title( $id ) ?: $file ); ?></a><br><span class="st-muted"><?php echo esc_html( $file ); ?></span></td>
						<td><input type="text" class="st-input" name="alt[<?php echo (int) $id; ?>]" value="" placeholder="<?php echo esc_attr( keel_media_name_text( $file ) ?: __( 'Describe the image', 'keel-speed-security' ) ); ?>" data-alt-suggest="<?php echo esc_attr( keel_media_name_text( $file ) ); ?>"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
			<div class="st-actions">
				<button type="submit" class="st-btn st-btn--primary"><?php esc_html_e( 'Save alt text', 'keel-speed-security' ); ?></button>
				<?php
				$pages = (int) ceil( $list['total'] / 30 );
				if ( $pages > 1 ) {
					echo '<span class="st-muted">';
					if ( $page > 1 ) {
						echo '<a href="' . esc_url( keel_admin_url( 'tools', 'media', array( 'apage' => $page - 1 ) ) . '#st-alt' ) . '">&larr; ' . esc_html__( 'Previous', 'keel-speed-security' ) . '</a> ';
					}
					/* translators: 1: page, 2: pages */
					echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'keel-speed-security' ), $page, $pages ) );
					if ( $page < $pages ) {
						echo ' <a href="' . esc_url( keel_admin_url( 'tools', 'media', array( 'apage' => $page + 1 ) ) . '#st-alt' ) . '">' . esc_html__( 'Next', 'keel-speed-security' ) . ' &rarr;</a>';
					}
					echo '</span>';
				}
				?>
			</div>
		</form>
		<script>
		document.querySelectorAll('[data-alt-fill]').forEach(function (b) {
			b.addEventListener('click', function () {
				document.querySelectorAll('[data-alt-suggest]').forEach(function (i) {
					if (!i.value && i.getAttribute('data-alt-suggest')) { i.value = i.getAttribute('data-alt-suggest'); }
				});
			});
		});
		</script>
		<?php
	}
	keel_admin_card_close();

	// Regenerate thumbnails.
	keel_admin_card_open( __( 'Regenerate thumbnails', 'keel-speed-security' ), 'refresh', __( 'Makes every image\'s smaller sizes again, for example after changing theme. Existing thumbnail files are kept, so older posts that use them keep working. Keep this page open while it runs.', 'keel-speed-security' ) );
	echo '<div class="st-actions"><button type="button" class="st-btn st-btn--primary" data-keel-step="keel_media_regen" data-keel-log="st-regen-log" data-confirm="' . esc_attr__( 'Make the thumbnails of every image again? This can take a while on a big library.', 'keel-speed-security' ) . '">' . wp_kses( keel_icon( 'play', 16 ), keel_allowed_html() ) . '<span>' . esc_html__( 'Regenerate all thumbnails', 'keel-speed-security' ) . '</span></button></div>';
	echo '<ol class="st-log" id="st-regen-log" hidden></ol>';
	echo '<p class="st-muted">' . esc_html__( 'One image at a time: Media Library, hover a file, "Regenerate thumbnails". To swap a file for a new version with the same address: hover it and choose "Replace file".', 'keel-speed-security' ) . '</p>';
	keel_admin_card_close();

	if ( function_exists( 'keel_panel_unused_media' ) ) {
		keel_panel_unused_media();
	}
}
