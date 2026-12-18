<?php
/**
 * Import titles, descriptions, noindex, share images, focus keywords and
 * redirects from Yoast, Rank Math, AIOSEO, SEOPress and Redirection.
 *
 * @package Keel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post meta keys each plugin uses.
 *
 * @return array source => [title, desc, noindex, image, focus]
 */
function keel_import_keys() {
	return array(
		'yoast'    => array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_opengraph-image-id', '_yoast_wpseo_focuskw' ),
		'rankmath' => array( 'rank_math_title', 'rank_math_description', 'rank_math_robots', 'rank_math_facebook_image_id', 'rank_math_focus_keyword' ),
		'seopress' => array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_robots_index', '_seopress_social_fb_img_attachment_id', '_seopress_analysis_target_kw' ),
	);
}

/**
 * Plugin names.
 *
 * @return array
 */
function keel_import_names() {
	return array(
		'yoast'       => 'Yoast SEO',
		'rankmath'    => 'Rank Math',
		'aioseo'      => 'All in One SEO',
		'seopress'    => 'SEOPress',
		'redirection' => 'Redirection',
	);
}

/**
 * Whether a database table exists.
 *
 * @param string $table Table name without prefix.
 * @return bool
 */
function keel_import_table( $table ) {
	global $wpdb;
	$name = $wpdb->prefix . $table;
	return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * What each plugin left behind: pages with SEO data, and redirects.
 *
 * @return array source => [pages, redirects]
 */
function keel_import_sources() {
	global $wpdb;
	$out = array();
	foreach ( keel_import_keys() as $source => $keys ) {
		$in    = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$pages = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> ''", $keys ) ); // phpcs:ignore WordPress.DB
		$out[ $source ] = array( 'pages' => $pages, 'redirects' => 0 );
	}
	$out['aioseo']      = array( 'pages' => 0, 'redirects' => 0 );
	$out['redirection'] = array( 'pages' => 0, 'redirects' => 0 );
	if ( keel_import_table( 'aioseo_posts' ) ) {
		$out['aioseo']['pages'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aioseo_posts WHERE (title IS NOT NULL AND title <> '') OR (description IS NOT NULL AND description <> '') OR robots_noindex = 1" ); // phpcs:ignore WordPress.DB
	}
	foreach ( array( 'rankmath', 'yoast', 'aioseo', 'redirection' ) as $source ) {
		$out[ $source ]['redirects'] = count( keel_import_redirect_list( $source ) );
	}
	return array_filter(
		$out,
		function ( $s ) {
			return $s['pages'] || $s['redirects'];
		}
	);
}

/**
 * Fill in a plugin's title variables for one post.
 *
 * @param string  $text Title or description with variables.
 * @param WP_Post $post Post.
 * @param string  $source Plugin.
 * @return string
 */
function keel_import_vars( $text, $post, $source = '' ) {
	$text = (string) $text;
	if ( '' === trim( $text ) ) {
		return '';
	}
	$cats    = get_the_category( $post->ID );
	$excerpt = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 25, '' );
	$values  = array(
		'title'    => get_the_title( $post ),
		'site'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'tagline'  => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
		'sep'      => '|',
		'excerpt'  => $excerpt,
		'category' => $cats ? $cats[0]->name : '',
		'year'     => gmdate( 'Y' ),
		'focus'    => '',
	);
	$map = array(
		// Yoast and SEOPress.
		'%%title%%'            => 'title',
		'%%post_title%%'       => 'title',
		'%%sitename%%'         => 'site',
		'%%sitetitle%%'        => 'site',
		'%%sitedesc%%'         => 'tagline',
		'%%tagline%%'          => 'tagline',
		'%%sep%%'              => 'sep',
		'%%excerpt%%'          => 'excerpt',
		'%%excerpt_only%%'     => 'excerpt',
		'%%post_excerpt%%'     => 'excerpt',
		'%%category%%'         => 'category',
		'%%primary_category%%' => 'category',
		'%%currentyear%%'      => 'year',
		// Rank Math.
		'%title%'              => 'title',
		'%sitename%'           => 'site',
		'%sitedesc%'           => 'tagline',
		'%sep%'                => 'sep',
		'%excerpt%'            => 'excerpt',
		'%category%'           => 'category',
		'%primary_category%'   => 'category',
		'%currentyear%'        => 'year',
		// AIOSEO.
		'#post_title'          => 'title',
		'#site_title'          => 'site',
		'#tagline'             => 'tagline',
		'#separator_sa'        => 'sep',
		'#post_excerpt'        => 'excerpt',
		'#post_excerpt_only'   => 'excerpt',
		'#categories'          => 'category',
		'#current_year'        => 'year',
	);
	uksort(
		$map,
		function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);
	foreach ( $map as $var => $key ) {
		$text = str_ireplace( $var, $values[ $key ], $text );
	}
	// Variables Keel does not know are dropped.
	$text = preg_replace( array( '/%%[a-z0-9_]+%%/i', '/%[a-z0-9_]+(\([^)]*\))?%/i' ), '', $text );
	if ( 'aioseo' === $source ) {
		$text = preg_replace( '/#[a-z][a-z0-9_]{2,}/i', '', $text );
	}
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	$text = trim( preg_replace( '/^([|\-–—•:]\s*)+|(\s*[|\-–—•:])+$/u', '', $text ) );
	return $text;
}

/**
 * One post's SEO data from a plugin.
 *
 * @param string $source Plugin.
 * @param int    $id Post ID.
 * @return array title, desc, noindex, image, focus (missing = not set).
 */
function keel_import_post( $source, $id ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return array();
	}
	$out = array();
	if ( 'aioseo' === $source ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return array();
		}
		$out['title']   = keel_import_vars( $row['title'] ?? '', $post, 'aioseo' );
		$out['desc']    = keel_import_vars( $row['description'] ?? '', $post, 'aioseo' );
		$out['noindex'] = empty( $row['robots_default'] ) && ! empty( $row['robots_noindex'] );
		$out['image']   = ! empty( $row['og_image_custom_url'] ) ? attachment_url_to_postid( $row['og_image_custom_url'] ) : 0;
		$kp             = json_decode( (string) ( $row['keyphrases'] ?? '' ), true );
		$out['focus']   = is_array( $kp ) && ! empty( $kp['focus']['keyphrase'] ) ? $kp['focus']['keyphrase'] : '';
		return $out;
	}
	$keys = keel_import_keys()[ $source ] ?? null;
	if ( ! $keys ) {
		return array();
	}
	$get            = function ( $key ) use ( $id ) {
		return get_post_meta( $id, $key, true );
	};
	$out['title']   = keel_import_vars( $get( $keys[0] ), $post );
	$out['desc']    = keel_import_vars( $get( $keys[1] ), $post );
	$robots         = $get( $keys[2] );
	$out['noindex'] = 'yoast' === $source ? '1' === (string) $robots : ( 'rankmath' === $source ? in_array( 'noindex', (array) $robots, true ) : 'yes' === $robots );
	$image          = (int) $get( $keys[3] );
	if ( ! $image && 'seopress' === $source && $get( '_seopress_social_fb_img' ) ) {
		$image = attachment_url_to_postid( $get( '_seopress_social_fb_img' ) );
	}
	$out['image'] = $image;
	$out['focus'] = trim( explode( ',', (string) $get( $keys[4] ) )[0] );
	return $out;
}

/**
 * Save imported data into Keel's fields.
 *
 * @param int   $id Post ID.
 * @param array $data From keel_import_post().
 * @param bool  $overwrite Replace fields already filled in Keel.
 * @return bool Whether anything changed.
 */
function keel_import_apply( $id, $data, $overwrite ) {
	$post    = get_post( $id );
	$auto    = $post ? get_the_title( $post ) . ' | ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) : '';
	$changed = false;
	$fields  = array(
		'_keel_seo_title'       => ( $data['title'] ?? '' ) !== $auto ? ( $data['title'] ?? '' ) : '',
		'_keel_seo_description' => $data['desc'] ?? '',
		'_keel_seo_image'       => (int) ( $data['image'] ?? 0 ),
		'_keel_seo_focus'       => $data['focus'] ?? '',
	);
	foreach ( $fields as $key => $value ) {
		if ( ! $value || ( ! $overwrite && get_post_meta( $id, $key, true ) ) ) {
			continue;
		}
		update_post_meta( $id, $key, is_int( $value ) ? $value : mb_substr( sanitize_text_field( $value ), 0, '_keel_seo_title' === $key ? 200 : 500 ) );
		$changed = true;
	}
	if ( ! empty( $data['noindex'] ) && ! get_post_meta( $id, '_keel_seo_noindex', true ) ) {
		update_post_meta( $id, '_keel_seo_noindex', 1 );
		$changed = true;
	}
	return $changed;
}

/**
 * Redirects a plugin stored, as [from, to, code].
 *
 * @param string $source Plugin.
 * @return array[]
 */
function keel_import_redirect_list( $source ) {
	global $wpdb;
	$out = array();
	if ( 'rankmath' === $source && keel_import_table( 'rank_math_redirections' ) ) {
		foreach ( (array) $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$wpdb->prefix}rank_math_redirections WHERE status = 'active'" ) as $r ) { // phpcs:ignore WordPress.DB
			foreach ( (array) maybe_unserialize( $r->sources ) as $src ) {
				if ( isset( $src['pattern'] ) && 'exact' === ( $src['comparison'] ?? '' ) ) {
					$out[] = array( '/' . ltrim( $src['pattern'], '/' ), $r->url_to, (int) $r->header_code );
				}
			}
		}
	} elseif ( 'yoast' === $source ) {
		foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $r ) {
			if ( isset( $r['origin'], $r['url'] ) && 'plain' === ( $r['format'] ?? 'plain' ) ) {
				$out[] = array( '/' . ltrim( $r['origin'], '/' ), $r['url'], (int) ( $r['type'] ?? 301 ) );
			}
		}
	} elseif ( 'aioseo' === $source && keel_import_table( 'aioseo_redirects' ) ) {
		foreach ( (array) $wpdb->get_results( "SELECT source_url, target_url, type FROM {$wpdb->prefix}aioseo_redirects WHERE enabled = 1 AND regex = 0" ) as $r ) { // phpcs:ignore WordPress.DB
			$out[] = array( $r->source_url, $r->target_url, (int) $r->type );
		}
	} elseif ( 'redirection' === $source && keel_import_table( 'redirection_items' ) ) {
		foreach ( (array) $wpdb->get_results( "SELECT url, action_data, action_code FROM {$wpdb->prefix}redirection_items WHERE status = 'enabled' AND regex = 0 AND action_type = 'url'" ) as $r ) { // phpcs:ignore WordPress.DB
			$out[] = array( $r->url, $r->action_data, (int) $r->action_code );
		}
	}
	// Keel does 301 and 302; 410 "gone" and similar are left out.
	$codes = array( 301 => 301, 308 => 301, 302 => 302, 303 => 302, 307 => 302 );
	return array_values(
		array_filter(
			array_map(
				function ( $r ) use ( $codes ) {
					return isset( $codes[ $r[2] ] ) && '' !== trim( (string) $r[1] ) ? array( $r[0], $r[1], $codes[ $r[2] ] ) : null;
				},
				$out
			)
		)
	);
}

/**
 * Import a plugin's redirects.
 *
 * @param string $source Plugin.
 * @param bool   $overwrite Replace redirects Keel already has for the same address.
 * @return int Imported.
 */
function keel_import_redirects( $source, $overwrite ) {
	if ( ! function_exists( 'keel_redirect_save' ) ) {
		return 0;
	}
	$have = keel_redirects();
	$n    = 0;
	foreach ( keel_import_redirect_list( $source ) as $r ) {
		if ( ! $overwrite && isset( $have[ keel_redirect_path( $r[0] ) ] ) ) {
			continue;
		}
		if ( true === keel_redirect_save( $r[0], $r[1], $r[2] ) ) {
			++$n;
		}
	}
	return $n;
}

/**
 * Category and tag titles and descriptions.
 *
 * @param string $source Plugin.
 * @param bool   $overwrite Replace filled fields.
 * @return int Terms changed.
 */
function keel_import_terms( $source, $overwrite ) {
	$items = array();
	if ( 'yoast' === $source ) {
		foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
			foreach ( (array) $terms as $term_id => $m ) {
				$items[ (int) $term_id ] = array( $m['wpseo_title'] ?? '', $m['wpseo_desc'] ?? '', 'noindex' === ( $m['wpseo_noindex'] ?? '' ) );
			}
		}
	} elseif ( in_array( $source, array( 'rankmath', 'seopress' ), true ) ) {
		$keys = 'rankmath' === $source ? array( 'rank_math_title', 'rank_math_description', 'rank_math_robots' ) : array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_robots_index' );
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN (%s, %s, %s) AND meta_value <> ''", $keys ) ); // phpcs:ignore WordPress.DB
		foreach ( $ids as $term_id ) {
			$robots                  = get_term_meta( $term_id, $keys[2], true );
			$items[ (int) $term_id ] = array( get_term_meta( $term_id, $keys[0], true ), get_term_meta( $term_id, $keys[1], true ), 'rankmath' === $source ? in_array( 'noindex', (array) $robots, true ) : 'yes' === $robots );
		}
	}
	$n = 0;
	foreach ( $items as $term_id => $m ) {
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) ) {
			continue;
		}
		$vars = function ( $t ) use ( $term ) {
			$t = str_ireplace( array( '%%term_title%%', '%term%', '#taxonomy_title', '%%sitename%%', '%sitename%', '%%sep%%', '%sep%' ), array( $term->name, $term->name, $term->name, get_bloginfo( 'name' ), get_bloginfo( 'name' ), '|', '|' ), (string) $t );
			return trim( preg_replace( array( '/%%[a-z0-9_]+%%/i', '/%[a-z0-9_]+%/i', '/\s+/' ), array( '', '', ' ' ), $t ), " |-–\t" );
		};
		$done = false;
		foreach ( array( 'title' => $vars( $m[0] ), 'description' => $vars( $m[1] ) ) as $key => $value ) {
			if ( '' !== $value && ( $overwrite || ! get_term_meta( $term_id, '_keel_seo_' . $key, true ) ) ) {
				update_term_meta( $term_id, '_keel_seo_' . $key, sanitize_text_field( $value ) );
				$done = true;
			}
		}
		if ( $m[2] && ! get_term_meta( $term_id, '_keel_seo_noindex', true ) ) {
			update_term_meta( $term_id, '_keel_seo_noindex', 1 );
			$done = true;
		}
		$n += $done ? 1 : 0;
	}
	return $n;
}

add_action(
	'wp_ajax_keel_seo_import_step',
	function () {
		check_ajax_referer( 'keel_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'keel-speed-security' ) ), 403 );
		}
		global $wpdb;
		$source    = isset( $_POST['source'] ) ? sanitize_key( $_POST['source'] ) : '';
		$overwrite = ! empty( $_POST['overwrite'] );
		$after     = isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0;
		if ( ! isset( keel_import_names()[ $source ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a plugin to import from.', 'keel-speed-security' ) ) );
		}
		$lines = array();
		if ( ! $after ) {
			if ( ! empty( $_POST['redirects'] ) ) {
				/* translators: %d: redirects */
				$lines[] = sprintf( __( 'Redirects imported: %d', 'keel-speed-security' ), keel_import_redirects( $source, $overwrite ) );
			}
			if ( in_array( $source, array( 'yoast', 'rankmath', 'seopress' ), true ) ) {
				/* translators: %d: categories and tags */
				$lines[] = sprintf( __( 'Categories and tags updated: %d', 'keel-speed-security' ), keel_import_terms( $source, $overwrite ) );
			}
		}
		if ( 'redirection' === $source ) {
			wp_send_json_success( array( 'done' => true, 'lines' => $lines, 'reload' => false ) );
		}
		if ( 'aioseo' === $source ) {
			$ids = keel_import_table( 'aioseo_posts' ) ? $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->prefix}aioseo_posts WHERE post_id > %d ORDER BY post_id ASC LIMIT 100", $after ) ) : array(); // phpcs:ignore WordPress.DB
		} else {
			$keys = keel_import_keys()[ $source ];
			$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> '' AND post_id > %d ORDER BY post_id ASC LIMIT 100", array_merge( $keys, array( $after ) ) ) ); // phpcs:ignore WordPress.DB
		}
		if ( ! $ids ) {
			if ( function_exists( 'keel_cache_purge_all' ) ) {
				keel_cache_purge_all();
			}
			wp_send_json_success( array( 'done' => true, 'lines' => $lines, 'end' => __( 'Import finished.', 'keel-speed-security' ) ) );
		}
		$changed = 0;
		foreach ( $ids as $id ) {
			$changed += keel_import_apply( (int) $id, keel_import_post( $source, (int) $id ), $overwrite ) ? 1 : 0;
		}
		/* translators: 1: pages changed, 2: pages read */
		$lines[] = sprintf( __( '%1$d of %2$d pages updated', 'keel-speed-security' ), $changed, count( $ids ) );
		wp_send_json_success( array( 'done' => false, 'after' => (int) end( $ids ), 'count' => count( $ids ), 'lines' => $lines ) );
	}
);

/**
 * SEO › Import.
 */
function keel_panel_seo_import() {
	$sources = keel_import_sources();
	$names   = keel_import_names();
	keel_admin_card_open( __( 'Import from another SEO plugin', 'keel-speed-security' ), 'download', __( 'Copies SEO titles, descriptions, "hide from Google" settings, share images, focus keywords and redirects into Keel. The other plugin\'s data stays as it was, so you can go back.', 'keel-speed-security' ) );
	if ( ! $sources ) {
		echo wp_kses( '<p class="st-empty">' . keel_icon( 'info', 18 ) . esc_html__( 'No data from Yoast, Rank Math, All in One SEO, SEOPress or Redirection found on this site.', 'keel-speed-security' ) . '</p>', keel_allowed_html() );
		keel_admin_card_close();
		return;
	}
	echo '<div id="st-seo-import" class="st-import">';
	$first = true;
	foreach ( $sources as $key => $s ) {
		$bits = array();
		if ( $s['pages'] ) {
			/* translators: %s: count */
			$bits[] = sprintf( _n( '%s page', '%s pages', $s['pages'], 'keel-speed-security' ), number_format_i18n( $s['pages'] ) );
		}
		if ( $s['redirects'] ) {
			/* translators: %s: count */
			$bits[] = sprintf( _n( '%s redirect', '%s redirects', $s['redirects'], 'keel-speed-security' ), number_format_i18n( $s['redirects'] ) );
		}
		echo '<label class="st-radio"><input type="radio" name="source" value="' . esc_attr( $key ) . '" ' . checked( $first, true, false ) . '> <strong>' . esc_html( $names[ $key ] ) . '</strong> <span class="st-muted">' . esc_html( implode( ', ', $bits ) ) . '</span></label><br>';
		$first = false;
	}
	echo '<p><label><input type="checkbox" name="redirects" value="1" checked> ' . esc_html__( 'Also import redirects', 'keel-speed-security' ) . '</label><br>';
	echo '<label><input type="checkbox" name="overwrite" value="1"> ' . esc_html__( 'Replace what is already filled in Keel (otherwise only empty fields are filled)', 'keel-speed-security' ) . '</label></p>';
	echo '</div>';
	echo '<p><button type="button" class="st-btn st-btn--primary" data-keel-step="keel_seo_import_step" data-keel-fields="#st-seo-import input" data-keel-log="st-import-log">' . wp_kses( keel_icon( 'download', 16 ), keel_allowed_html() ) . '<span>' . esc_html__( 'Import', 'keel-speed-security' ) . '</span></button></p>';
	echo '<ol class="st-log" id="st-import-log" hidden></ol>';
	echo '<p class="st-muted">' . esc_html__( 'Titles that used the plugin\'s variables (like %%title%% %%sep%% %%sitename%%) are filled in for each page. Titles that match Keel\'s automatic "Page | Site" are left empty so they keep updating by themselves.', 'keel-speed-security' ) . '</p>';
	keel_admin_card_close();
}
