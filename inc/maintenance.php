<?php
/**
 * Maintenance mode: a branded "back soon" page for visitors.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! keel_setting( 'maintenance_enabled' ) ) {
	return;
}

/**
 * Whether the current visitor gets the real site.
 *
 * @return bool
 */
function keel_maintenance_bypass() {
	if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
		return true;
	}
	if ( keel_setting( 'maintenance_whitelist' ) && function_exists( 'keel_ip_in_list' ) && keel_ip_in_list( keel_client_ip(), 'ip_whitelist' ) ) {
		return true;
	}
	return false;
}

add_action(
	'template_redirect',
	function () {
		if ( keel_maintenance_bypass() || is_robots() || is_feed() ) {
			return;
		}

		$logo  = keel_option( 'logo' );
		$logo  = $logo ? keel_image_url( $logo, 'medium' ) : '';
		$title = (string) keel_setting( 'maintenance_title' );
		$text  = (string) keel_setting( 'maintenance_message' );
		$name  = get_bloginfo( 'name' );

		wp_register_style( 'keel-maintenance', KEEL_URI . '/assets/css/maintenance.css', array(), KEEL_VERSION );
		nocache_headers();
		// Coming soon: a normal page Google may not index yet. Maintenance: "try again later".
		if ( 'soon' === keel_setting( 'maintenance_type' ) ) {
			status_header( 200 );
			header( 'X-Robots-Tag: noindex, nofollow' );
		} else {
			status_header( 503 );
			header( 'Retry-After: 3600' );
		}
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $title . ' | ' . $name ); ?></title>
	<?php wp_print_styles( 'keel-maintenance' ); ?>
</head>
<body>
	<main>
		<?php if ( $logo ) : ?>
			<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $name ); ?>">
		<?php else : ?>
			<div class="name"><?php echo esc_html( $name ); ?></div>
		<?php endif; ?>
		<h1><?php echo esc_html( $title ); ?></h1>
		<p><?php echo esc_html( $text ); ?></p>
		<div class="bar" aria-hidden="true"></div>
	</main>
</body>
</html>
		<?php
		exit;
	},
	-100
);

// Reminder in wp-admin so it is never left on by accident.
add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$url = function_exists( 'keel_admin_url' ) ? keel_admin_url( 'tools', 'maintenance' ) : admin_url();
		printf(
			'<div class="notice notice-warning' . ( 'free' === keel_edition() ? ' is-dismissible' : '' ) . '"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html( 'soon' === keel_setting( 'maintenance_type' ) ? __( 'The coming soon page is on.', 'keel-speed-security' ) : __( 'Maintenance mode is on.', 'keel-speed-security' ) ),
			esc_html__( 'Visitors do not see the site yet.', 'keel-speed-security' ),
			esc_url( $url ),
			esc_html__( 'Turn it off', 'keel-speed-security' )
		);
	}
);
