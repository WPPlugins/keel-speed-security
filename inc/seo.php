<?php
/**
 * SEO: <title>, meta description, canonical, robots, Open Graph, Twitter cards and schema.org JSON-LD.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return bool
 */
function keel_seo_enabled() {
	if ( defined( 'KEEL_SEO_ENABLED' ) && ! KEEL_SEO_ENABLED ) {
		return false;
	}

	return keel_setting( 'seo_enabled' ) && ! keel_seo_plugin();
}

/**
 * Name of an active SEO plugin, or '' when none.
 *
 * @return string
 */
function keel_seo_plugin() {
	$plugins = array(
		'WPSEO_VERSION'     => 'Yoast SEO',
		'RANK_MATH_VERSION' => 'Rank Math',
		'AIOSEO_VERSION'    => 'All in One SEO',
		'SEOPRESS_VERSION'  => 'SEOPress',
	);

	foreach ( $plugins as $constant => $name ) {
		if ( defined( $constant ) ) {
			return $name;
		}
	}

	return '';
}

// Helpers.

/**
 * Public URL for a WordPress URL.
 *
 * @param string $url URL on this WordPress install.
 * @return string
 */
function keel_seo_public_url( $url ) {
	$home     = untrailingslashit( home_url() );
	$frontend = keel_frontend_url(); // Headless front end, or the site itself.

	if ( ! $url || $frontend === $home ) {
		return $url;
	}

	return 0 === strpos( $url, $home ) ? $frontend . substr( $url, strlen( $home ) ) : $url;
}

/**
 * Add the current page number to an archive URL.
 *
 * @param string $url Base archive URL.
 * @param int    $paged Page number.
 * @return string
 */
function keel_seo_paged_url( $url, $paged ) {
	if ( $paged < 2 ) {
		return $url;
	}

	global $wp_rewrite;

	if ( $wp_rewrite->using_permalinks() ) {
		return user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $paged, 'paged' );
	}

	return add_query_arg( 'paged', $paged, $url );
}

/**
 * Make plain text out of HTML and trim it to a meta description length.
 *
 * @param string $text Raw text/HTML.
 * @param int    $length Max characters.
 * @return string
 */
function keel_seo_clean_text( $text, $length = 160 ) {
	$text = wp_strip_all_tags( strip_shortcodes( (string) $text ), true );
	$text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );

	if ( mb_strlen( $text ) <= $length ) {
		return $text;
	}

	$cut = mb_substr( $text, 0, $length - 1 );
	$cut = preg_replace( '/\s+\S*$/u', '', $cut );

	return rtrim( $cut, " ,.;:-" ) . '…';
}

/**
 * Normalise an image value into url/width/height/alt.
 *
 * @param mixed $image Attachment ID, image URL or ACF-style image array.
 * @return array|null
 */
function keel_seo_image( $image ) {
	if ( empty( $image ) ) {
		return null;
	}

	if ( is_array( $image ) && ! empty( $image['url'] ) ) {
		return array(
			'url'    => $image['url'],
			'width'  => (int) ( $image['width'] ?? 0 ),
			'height' => (int) ( $image['height'] ?? 0 ),
			'alt'    => $image['alt'] ?? '',
		);
	}

	$id = keel_image_id( $image );
	if ( $id ) {
		$src = wp_get_attachment_image_src( $id, 'full' );
		if ( $src ) {
			return array(
				'url'    => $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			);
		}
	}

	if ( is_string( $image ) ) {
		return array( 'url' => $image, 'width' => 0, 'height' => 0, 'alt' => '' );
	}

	return null;
}

/**
 * Site-wide defaults from SEO > Site identity.
 *
 * @return array
 */
function keel_seo_defaults() {
	static $defaults = null;

	if ( null === $defaults ) {
		$name    = get_bloginfo( 'name' );
		$tagline = get_bloginfo( 'description' );

		$defaults = array(
			'brand'       => $name,
			'title'       => keel_option( 'default_title' ) ?: ( $tagline ? $name . ' | ' . $tagline : $name ),
			'description' => keel_option( 'default_description' ) ?: $tagline,
			'image'       => keel_seo_image( keel_option( 'default_image' ) )
				?: keel_seo_image( keel_option( 'logo' ) ),
		);
	}

	return $defaults;
}

/**
 * Append " | Site name" unless the title already contains it.
 *
 * @param string $title Title.
 * @return string
 */
function keel_seo_branded( $title ) {
	$brand = keel_seo_defaults()['brand'];

	if ( ! $brand || false !== stripos( $title, $brand ) ) {
		return $title;
	}

	return $title . ' | ' . $brand;
}

// SEO data.

/**
 * SEO data for one post/page.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function keel_seo_for_post( $post_id ) {
	$defaults = keel_seo_defaults();
	$post     = get_post( $post_id );

	if ( ! $post ) {
		return array();
	}

	$is_front = (int) get_option( 'page_on_front' ) === (int) $post->ID && 'page' === get_option( 'show_on_front' );

	// Title: SEO field > (front page: default title) > "Post title | Brand".
	$title = keel_field( 'seo_title', $post->ID );
	if ( ! $title ) {
		$title = $is_front ? $defaults['title'] : keel_seo_branded( get_the_title( $post ) );
	}

	// Description: SEO field > excerpt/content > default.
	$description = keel_field( 'seo_text', $post->ID );
	if ( ! $description && ! $is_front ) {
		$description = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
	}
	$description = keel_seo_clean_text( $description ) ?: $defaults['description'];

	// Image: SEO image > featured image > default image > logo.
	$image = keel_seo_image( keel_field( 'seo_image', $post->ID ) )
		?: keel_seo_image( get_post_thumbnail_id( $post ) )
		?: $defaults['image'];

	$canonical = $is_front ? home_url( '/' ) : wp_get_canonical_url( $post );

	return array(
		'title'       => $title,
		'description' => $description,
		'image'       => $image,
		'canonical'   => keel_seo_public_url( $canonical ),
		'type'        => 'post' === $post->post_type ? 'article' : 'website',
		'published'   => get_post_time( 'c', true, $post ),
		'modified'    => get_post_modified_time( 'c', true, $post ),
		'author'      => get_the_author_meta( 'display_name', $post->post_author ),
		'post_type'   => $post->post_type,
		'is_front'    => $is_front,
	);
}

/**
 * SEO data for the current request.
 *
 * @return array
 */
function keel_seo_data() {
	static $data = null;

	if ( null !== $data ) {
		return $data;
	}

	$defaults = keel_seo_defaults();
	$paged    = max( 1, (int) get_query_var( 'paged' ) );

	$data = array(
		'title'       => $defaults['title'],
		'description' => $defaults['description'],
		'image'       => $defaults['image'],
		'canonical'   => '',
		'type'        => 'website',
		'published'   => '',
		'modified'    => '',
		'author'      => '',
		'post_type'   => '',
		'is_front'    => false,
	);

	if ( is_front_page() && is_home() ) {
		// Front page shows latest posts.
		$data['canonical'] = keel_seo_paged_url( home_url( '/' ), $paged );
		$data['is_front']  = true;

	} elseif ( is_singular() || ( is_home() && get_option( 'page_for_posts' ) ) ) {
		$post_id = is_home() ? (int) get_option( 'page_for_posts' ) : get_queried_object_id();
		$data    = array_merge( $data, keel_seo_for_post( $post_id ) );

		if ( is_home() ) {
			$data['type']      = 'website';
			$data['canonical'] = keel_seo_public_url( keel_seo_paged_url( get_permalink( $post_id ), $paged ) );
		}

	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		$link = get_term_link( $term );

		$data['title']       = keel_term_seo( $term->term_id, 'title' ) ?: keel_seo_branded( single_term_title( '', false ) );
		$data['description'] = keel_seo_clean_text( keel_term_seo( $term->term_id, 'description' ) ?: term_description( $term ) ) ?: $defaults['description'];
		$data['image']       = keel_seo_image( keel_term_seo( $term->term_id, 'image' ) ) ?: $defaults['image'];
		$data['canonical']   = is_wp_error( $link ) ? '' : keel_seo_paged_url( $link, $paged );

	} elseif ( is_post_type_archive() ) {
		$post_type = get_query_var( 'post_type' );
		$post_type = is_array( $post_type ) ? reset( $post_type ) : $post_type;
		$object    = get_post_type_object( $post_type );

		$data['title']       = keel_seo_branded( post_type_archive_title( '', false ) );
		$data['description'] = ( $object && $object->description ) ? keel_seo_clean_text( $object->description ) : $defaults['description'];
		$data['canonical']   = keel_seo_paged_url( (string) get_post_type_archive_link( $post_type ), $paged );

	} elseif ( is_author() ) {
		$data['title']     = keel_seo_branded( get_the_author_meta( 'display_name', get_queried_object_id() ) );
		$data['canonical'] = keel_seo_paged_url( get_author_posts_url( get_queried_object_id() ), $paged );

	} elseif ( is_date() ) {
		$data['title'] = keel_seo_branded( wp_strip_all_tags( get_the_archive_title() ) );

	} elseif ( is_search() ) {
		/* translators: %s: search query */
		$data['title'] = keel_seo_branded( sprintf( __( 'Search results for "%s"', 'keel-speed-security' ), get_search_query() ) );

	} elseif ( is_404() ) {
		$data['title'] = keel_seo_branded( __( 'Page not found', 'keel-speed-security' ) );
	}

	if ( $paged > 1 && ! is_singular() ) {
		/* translators: %d: page number */
		$data['title'] .= ' | ' . sprintf( __( 'Page %d', 'keel-speed-security' ), $paged );
	}

	if ( $data['canonical'] && ! is_singular() ) {
		$data['canonical'] = keel_seo_public_url( $data['canonical'] );
	}

	/**
	 * Filter the SEO data before it is printed.
	 *
	 * @param array $data SEO data.
	 */
	$data = apply_filters( 'keel_seo_data', $data );

	return $data;
}

/**
 * SEO data of a post as its page prints it, with the changes themes and plugins make through `keel_seo_data`.
 * They look at the current page (is_page(), get_queried_object_id()...), so the post becomes that page for a moment.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function keel_seo_page_data( $post_id ) {
	$data = keel_seo_for_post( $post_id );
	if ( ! $data || ! keel_seo_enabled() || ! has_filter( 'keel_seo_data' ) ) {
		return $data;
	}

	$post    = get_post( $post_id );
	$is_blog = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === $post->ID;
	$query   = new WP_Query();
	$query->init();
	$query->query_vars        = $query->fill_query_vars( array( 'page' === $post->post_type ? 'page_id' : 'p' => $post->ID, 'post_type' => 'page' === $post->post_type ? '' : $post->post_type ) );
	$query->queried_object    = $post;
	$query->queried_object_id = $post->ID;
	$query->is_home           = $is_blog;
	$query->is_posts_page     = $is_blog;
	$query->is_singular       = ! $is_blog;
	$query->is_page           = ! $is_blog && 'page' === $post->post_type;
	$query->is_single         = ! $is_blog && 'page' !== $post->post_type;
	if ( ! $is_blog ) {
		$query->posts      = array( $post );
		$query->post       = $post;
		$query->post_count = 1;
	}

	$old = array();
	foreach ( array( 'wp_query', 'wp_the_query', 'post' ) as $name ) {
		$old[ $name ] = $GLOBALS[ $name ] ?? null;
	}
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress' own variables, put back below.
	$GLOBALS['wp_query']     = $query;
	$GLOBALS['wp_the_query'] = $query;
	$GLOBALS['post']         = $post;
	try {
		$page = apply_filters( 'keel_seo_data', $data ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Documented in keel_seo_data().
		$data = is_array( $page ) ? array_merge( $data, $page ) : $data;
	} catch ( Throwable $e ) {
		unset( $e ); // A filter that only works on the front end: keep Keel's own data.
	} finally {
		foreach ( $old as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
	}
	// phpcs:enable

	return $data;
}

// Schema.org graph.

/**
 * @param array $seo SEO data.
 * @return array
 */
function keel_seo_schema( $seo ) {
	$site_url = trailingslashit( keel_seo_public_url( home_url( '/' ) ) );
	$org_id   = $site_url . '#organization';
	$site_id  = $site_url . '#website';
	$logo     = keel_seo_image( keel_option( 'logo' ) );

	$organization = array(
		'@type' => 'Organization',
		'@id'   => $org_id,
		'name'  => keel_seo_defaults()['brand'],
		'url'   => $site_url,
	);

	if ( $logo ) {
		$organization['logo'] = array_filter(
			array(
				'@type'  => 'ImageObject',
				'url'    => $logo['url'],
				'width'  => $logo['width'] ?: null,
				'height' => $logo['height'] ?: null,
			)
		);
	}

	$email = keel_option( 'email' );
	$phone = keel_option( 'phone' );
	if ( $email && is_email( $email ) ) {
		$organization['email'] = $email;
	}
	if ( $phone ) {
		$organization['telephone'] = $phone;
	}
	if ( $address = keel_option( 'address' ) ) {
		$organization['address'] = $address;
	}

	$social = keel_option( 'social' );
	if ( is_array( $social ) ) {
		$same_as = array_values( array_filter( wp_list_pluck( $social, 'url' ) ) );
		if ( $same_as ) {
			$organization['sameAs'] = $same_as;
		}
	}

	$graph = array(
		$organization,
		array(
			'@type'           => 'WebSite',
			'@id'             => $site_id,
			'url'             => $site_url,
			'name'            => keel_seo_defaults()['brand'],
			'inLanguage'      => get_bloginfo( 'language' ),
			'publisher'       => array( '@id' => $org_id ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => $site_url . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			),
		),
	);

	if ( $seo['canonical'] ) {
		$page = array(
			'@type'       => is_singular() || $seo['is_front'] ? 'WebPage' : 'CollectionPage',
			'@id'         => $seo['canonical'] . '#webpage',
			'url'         => $seo['canonical'],
			'name'        => $seo['title'],
			'description' => $seo['description'],
			'inLanguage'  => get_bloginfo( 'language' ),
			'isPartOf'    => array( '@id' => $site_id ),
			'about'       => array( '@id' => $org_id ),
		);

		if ( $seo['image'] ) {
			$page['primaryImageOfPage'] = array( '@type' => 'ImageObject', 'url' => $seo['image']['url'] );
		}
		if ( $seo['published'] ) {
			$page['datePublished'] = $seo['published'];
			$page['dateModified']  = $seo['modified'];
		}

		$graph[] = $page;

		if ( 'article' === $seo['type'] ) {
			$graph[] = array_filter(
				array(
					'@type'            => 'BlogPosting',
					'@id'              => $seo['canonical'] . '#article',
					'headline'         => wp_strip_all_tags( get_the_title( get_queried_object_id() ) ),
					'description'      => $seo['description'],
					'image'            => $seo['image'] ? $seo['image']['url'] : null,
					'datePublished'    => $seo['published'],
					'dateModified'     => $seo['modified'],
					'author'           => array( '@type' => 'Person', 'name' => $seo['author'] ),
					'publisher'        => array( '@id' => $org_id ),
					'mainEntityOfPage' => array( '@id' => $seo['canonical'] . '#webpage' ),
					'isPartOf'         => array( '@id' => $site_id ),
				)
			);
		}
	}

	// Breadcrumbs.
	if ( function_exists( 'keel_breadcrumb_items' ) && keel_setting( 'breadcrumbs_schema' ) && $seo['canonical'] && ! $seo['is_front'] ) {
		$items = keel_breadcrumb_items();
		if ( count( $items ) > 1 ) {
			$list = array();
			foreach ( $items as $position => $item ) {
				$entry = array(
					'@type'    => 'ListItem',
					'position' => $position + 1,
					'name'     => $item['name'],
				);
				$url = $item['url'] ? $item['url'] : ( count( $items ) - 1 === $position ? $seo['canonical'] : '' );
				if ( $url ) {
					$entry['item'] = keel_seo_public_url( $url );
				}
				$list[] = $entry;
			}
			$graph[] = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $seo['canonical'] . '#breadcrumb',
				'itemListElement' => $list,
			);
		}
	}

	return array(
		'@context' => 'https://schema.org',
		'@graph'   => array_values( (array) apply_filters( 'keel_seo_schema_graph', $graph, $seo ) ), // Site entity and per-page rich results: inc/schema.php.
	);
}

// Output.


function keel_seo_render_head() {
	if ( is_feed() || is_robots() || is_trackback() ) {
		return;
	}

	$seo   = keel_seo_data();
	$image = $seo['image'];
	$tags  = array();

	if ( $seo['description'] ) {
		$tags[] = array( 'name', 'description', $seo['description'] );
	}


	echo "\n<!-- SEO -->\n";

	if ( $seo['canonical'] ) {
		echo '<link rel="canonical" href="' . esc_url( $seo['canonical'] ) . "\">\n";
	}

	foreach ( $tags as $tag ) {
		list( $attr, $key, $value ) = $tag;
		if ( '' === (string) $value ) {
			continue;
		}
		printf( "<meta %s=\"%s\" content=\"%s\">\n", esc_attr( $attr ), esc_attr( $key ), esc_attr( $value ) );
	}

	wp_print_inline_script_tag( (string) wp_json_encode( keel_seo_schema( $seo ) ), array( 'type' => 'application/ld+json' ) );

	echo "<!-- /SEO -->\n\n";
}

/**
 * Robots meta (WordPress core prints it via wp_robots()).
 *
 * @param array $robots Robots directives.
 * @return array
 */
function keel_seo_robots( $robots ) {
	$noindex_archive = keel_setting( 'noindex_archives' ) && ( is_author() || is_date() );

	if ( is_404() || is_search() || is_attachment() || $noindex_archive ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['max-image-preview'] );
	} elseif ( get_option( 'blog_public' ) ) {
		$robots['max-image-preview'] = 'large';
	}

	return $robots;
}


if ( keel_seo_enabled() ) {
	add_filter(
		'pre_get_document_title',
		function () {
			return keel_seo_data()['title'];
		},
		99
	);

	// Core's canonical only covers singular pages; ours covers everything.
	remove_action( 'wp_head', 'rel_canonical' );

	add_action( 'wp_head', 'keel_seo_render_head', 2 );
	add_filter( 'wp_robots', 'keel_seo_robots', 20 );
}
