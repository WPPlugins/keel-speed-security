<?php
/**
 * "Protected by Keel" badge (optional, off by default).
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The partner code in the badge link, or '' for a link without one.
 *
 * @return string
 */
function keel_badge_code() {
	if ( ! keel_setting( 'badge_partner' ) ) {
		return '';
	}
	$code = trim( (string) keel_setting( 'badge_code' ) );
	if ( preg_match( '/[?&]via=([a-z0-9]+)/i', $code, $m ) ) { // The whole partner link was pasted.
		$code = $m[1];
	}
	$code = preg_match( '/^[a-z0-9]{1,40}$/i', $code ) ? strtolower( $code ) : '';
	return $code;
}

/**
 * The moving Keel shield.
 *
 * @param int $size Pixels.
 * @return string SVG.
 */
function keel_badge_mark( $size = 34 ) {
	keel_badge_styles();
	$clip   = wp_unique_id( 'keel-badge-clip-' ); // The shield can be on a page more than once.
	$shield = 'M128 16C152 36 186 46 222 48C223 60 223 78 222 104C220 168 184 214 128 241C72 214 36 168 34 104C33 78 33 60 34 48C70 46 104 36 128 16Z';
	return '<svg class="keel-badge__mark" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="20 4 216 248" aria-hidden="true" focusable="false">'
		. '<clipPath id="' . $clip . '"><path d="' . $shield . '"/></clipPath>'
		. '<path d="' . $shield . '" fill="#16223a" stroke="#3a4e74" stroke-width="7"/>'
		. '<g clip-path="url(#' . $clip . ')"><rect class="keel-badge__scan" x="30" y="10" width="196" height="5" fill="#ffb070"/></g>'
		. '<g transform="translate(31.3 30) scale(4.55)"><path d="M9 8h6v24H9z" fill="#eef2f8"/><path d="M17 20 27 8h6.5L23.5 20z" fill="#eef2f8"/><path class="keel-badge__leg" d="M17.5 21h6.4L33 32h-6.6z" fill="#ff7a1a"/></g>'
		. '<path class="keel-badge__light" d="' . $shield . '" fill="none" stroke="#ff7a1a" stroke-width="8" stroke-linecap="round" pathLength="100"/>'
		. '</svg>';
}

/**
 * Badge HTML.
 *
 * @param string $place footer | left | right | inline.
 * @return string
 */
function keel_badge_html( $place = 'inline' ) {
	$code  = keel_badge_code();
	$url   = $code ? add_query_arg( 'via', $code, 'https://keelwp.com/' ) : 'https://keelwp.com/';
	$light = 'light' === keel_setting( 'badge_style' ) ? ' keel-badge--light' : '';
	$place = in_array( $place, array( 'footer', 'left', 'right' ), true ) ? $place : 'inline';

	// A referral link is paid: it is marked for search engines (sponsored) and for visitors.
	return '<div class="keel-badge keel-badge--' . esc_attr( $place ) . $light . '">'
		. '<a class="keel-badge__link" href="' . esc_url( $url ) . '" target="_blank" rel="' . ( $code ? 'sponsored nofollow noopener' : 'nofollow noopener' ) . '">'
		. keel_badge_mark()
		. '<span class="keel-badge__text"><span>' . esc_html__( 'Protected by', 'keel-speed-security' ) . '</span><strong>Keel</strong></span>'
		. ( $code ? '<span class="keel-badge__note">' . esc_html__( 'Referral link', 'keel-speed-security' ) . '</span>' : '' )
		. '</a></div>';
}

/**
 * Load the badge's CSS (inline, no extra file).
 */
function keel_badge_styles() {
	if ( wp_style_is( 'keel-badge', 'enqueued' ) ) {
		return;
	}
	wp_register_style( 'keel-badge', false, array(), KEEL_VERSION );
	wp_enqueue_style( 'keel-badge' );
	wp_add_inline_style(
		'keel-badge',
		'.keel-badge{display:inline-block;line-height:1}'
		. '.keel-badge--footer{display:block;padding:14px 16px;text-align:center}'
		. '.keel-badge--left,.keel-badge--right{position:fixed;bottom:16px;z-index:90}'
		. '.keel-badge--left{left:16px}.keel-badge--right{right:16px}'
		. '.keel-badge a.keel-badge__link{display:inline-flex;align-items:center;gap:9px;padding:7px 13px 7px 8px;border:1px solid #26324a;border-radius:12px;background:#0b1220;color:#eef2f8;font:400 11px/1.25 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:left;text-decoration:none;box-shadow:none}'
		. '.keel-badge a.keel-badge__link:hover{border-color:#ff7a1a}'
		. '.keel-badge a.keel-badge__link:focus-visible{outline:2px solid #ff7a1a;outline-offset:2px}'
		. '.keel-badge__mark{display:block;flex:none;width:34px;height:34px}'
		. '.keel-badge__text span,.keel-badge__text strong{display:block;color:inherit}'
		. '.keel-badge__text strong{font-size:15px;font-weight:700}'
		. '.keel-badge__note{padding-left:9px;border-left:1px solid #3a4e74;color:#b6c2d6;font-size:11px}'
		. '.keel-badge--light a.keel-badge__link{border-color:#d5dce8;background:#fff;color:#0b1220}'
		. '.keel-badge--light .keel-badge__note{border-color:#d5dce8;color:#4b5a72}'
		. '.keel-badge__light{stroke-dasharray:22 78;animation:keel-badge-light 4s linear infinite}'
		. '.keel-badge__scan{opacity:0;animation:keel-badge-scan 4s ease-in-out infinite}'
		. '.keel-badge__leg{animation:keel-badge-leg 4s ease-in-out infinite}'
		. '@keyframes keel-badge-light{to{stroke-dashoffset:-100}}'
		. '@keyframes keel-badge-scan{0%{opacity:0;transform:translateY(0)}8%,52%{opacity:.85}60%,100%{opacity:0;transform:translateY(230px)}}'
		. '@keyframes keel-badge-leg{0%,58%,80%,100%{opacity:1}68%{opacity:.55}}'
		. '@media (prefers-reduced-motion:reduce){.keel-badge__light,.keel-badge__scan,.keel-badge__leg{animation:none}}'
		. '@media print{.keel-badge{display:none}}'
	);
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( keel_setting( 'badge_on' ) && 'shortcode' !== keel_setting( 'badge_place' ) && ! is_embed() ) {
			keel_badge_styles();
		}
	}
);

add_action(
	'wp_footer',
	function () {
		$place = keel_setting( 'badge_place' );
		if ( keel_setting( 'badge_on' ) && 'shortcode' !== $place && ! is_embed() ) {
			echo wp_kses( keel_badge_html( $place ), keel_allowed_html() );
		}
	},
	5
);

// [keel_badge]: shows the badge where it is placed, once the owner has switched it on.
add_shortcode(
	'keel_badge',
	function () {
		return keel_setting( 'badge_on' ) ? keel_badge_html() : '';
	}
);

