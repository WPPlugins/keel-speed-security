<?php
/**
 * Allowed HTML for escaping Keel's own markup with wp_kses().
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tags and attributes Keel's screens use: post HTML plus SVG icons and form fields.
 *
 * @return array
 */
function keel_allowed_html() {
	static $allowed = null;
	if ( null !== $allowed ) {
		return $allowed;
	}

	$global = array(
		'class'            => true,
		'id'               => true,
		'style'            => true,
		'title'            => true,
		'role'             => true,
		'hidden'           => true,
		'tabindex'         => true,
		'lang'             => true,
		'dir'              => true,
		'data-*'           => true,
		'aria-label'       => true,
		'aria-labelledby'  => true,
		'aria-describedby' => true,
		'aria-hidden'      => true,
		'aria-expanded'    => true,
		'aria-controls'    => true,
		'aria-current'     => true,
		'aria-pressed'     => true,
		'aria-selected'    => true,
		'aria-checked'     => true,
		'aria-haspopup'    => true,
		'aria-live'        => true,
		'aria-modal'       => true,
		'aria-valuenow'    => true,
		'aria-valuemin'    => true,
		'aria-valuemax'    => true,
		'aria-valuetext'   => true,
		'aria-busy'        => true,
		'aria-disabled'    => true,
		'aria-invalid'     => true,
		'aria-required'    => true,
		'aria-atomic'      => true,
		'aria-orientation' => true,
		'aria-sort'        => true,
	);

	$form = array(
		'type'         => true,
		'name'         => true,
		'value'        => true,
		'checked'      => true,
		'selected'     => true,
		'disabled'     => true,
		'readonly'     => true,
		'required'     => true,
		'placeholder'  => true,
		'min'          => true,
		'max'          => true,
		'step'         => true,
		'maxlength'    => true,
		'minlength'    => true,
		'pattern'      => true,
		'size'         => true,
		'multiple'     => true,
		'autocomplete' => true,
		'autofocus'    => true,
		'form'         => true,
		'for'          => true,
		'accept'       => true,
		'list'         => true,
		'inputmode'    => true,
		'spellcheck'   => true,
		'rows'         => true,
		'cols'         => true,
		'wrap'         => true,
		'label'        => true,
		'action'       => true,
		'method'       => true,
		'enctype'      => true,
		'target'       => true,
		'novalidate'   => true,
		'formaction'   => true,
		'open'         => true,
		'datetime'     => true,
		'href'         => true,
		'rel'          => true,
		'src'          => true,
		'alt'          => true,
		'width'        => true,
		'height'       => true,
		'loading'      => true,
		'decoding'     => true,
		'colspan'      => true,
		'rowspan'      => true,
		'scope'        => true,
		'download'     => true,
	);

	$svg = array(
		'xmlns'             => true,
		'viewbox'           => true,
		'width'             => true,
		'height'            => true,
		'fill'              => true,
		'fill-rule'         => true,
		'fill-opacity'      => true,
		'clip-rule'         => true,
		'clip-path'         => true,
		'stroke'            => true,
		'stroke-width'      => true,
		'stroke-linecap'    => true,
		'stroke-linejoin'   => true,
		'stroke-dasharray'  => true,
		'stroke-dashoffset' => true,
		'stroke-opacity'    => true,
		'stroke-miterlimit' => true,
		'opacity'           => true,
		'transform'         => true,
		'd'                 => true,
		'cx'                => true,
		'cy'                => true,
		'r'                 => true,
		'rx'                => true,
		'ry'                => true,
		'x'                 => true,
		'y'                 => true,
		'x1'                => true,
		'y1'                => true,
		'x2'                => true,
		'y2'                => true,
		'dx'                => true,
		'dy'                => true,
		'points'            => true,
		'offset'            => true,
		'stop-color'        => true,
		'stop-opacity'      => true,
		'gradientunits'     => true,
		'gradienttransform' => true,
		'preserveaspectratio' => true,
		'pathlength'        => true,
		'vector-effect'     => true,
		'focusable'         => true,
		'text-anchor'       => true,
		'dominant-baseline' => true,
		'font-size'         => true,
		'font-weight'       => true,
		'mask'              => true,
		'href'              => true,
		'xlink:href'        => true,
	);

	$allowed = wp_kses_allowed_html( 'post' );
	foreach ( array( 'form', 'input', 'select', 'option', 'optgroup', 'textarea', 'button', 'label', 'fieldset', 'legend', 'output', 'progress', 'meter', 'details', 'summary', 'dialog', 'time', 'mark', 'nav', 'ol', 'ul', 'li', 'dl', 'dt', 'dd', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col', 'div', 'span', 'p', 'a', 'b', 'strong', 'i', 'em', 'small', 'code', 'pre', 'kbd', 'br', 'hr', 'img', 'figure', 'figcaption', 'section', 'article', 'header', 'footer', 'aside', 'main', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'sup', 'sub', 'abbr', 'u', 's', 'del', 'ins', 'blockquote', 'q', 'cite', 'iframe' ) as $tag ) {
		$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), $global, $form );
	}
	foreach ( array( 'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'use', 'symbol', 'title', 'desc', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'text', 'tspan' ) as $tag ) {
		$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), $global, $svg );
	}
	return $allowed;
}

/**
 * Escape HTML built from Keel's own parts.
 *
 * @param string $html Markup.
 * @return string
 */
function keel_kses( $html ) {
	return wp_kses( (string) $html, keel_allowed_html() );
}

/**
 * Allowed HTML for showing a logged email: Keel's list plus email layout tags.
 *
 * @return array
 */
function keel_email_allowed_html() {
	$allowed = keel_allowed_html();
	$layout  = array(
		'class'       => true,
		'style'       => true,
		'align'       => true,
		'valign'      => true,
		'bgcolor'     => true,
		'background'  => true,
		'border'      => true,
		'cellpadding' => true,
		'cellspacing' => true,
		'width'       => true,
		'height'      => true,
		'color'       => true,
		'face'        => true,
		'size'        => true,
		'role'        => true,
		'dir'         => true,
		'lang'        => true,
	);
	foreach ( array( 'html', 'head', 'body', 'center', 'font', 'table', 'tr', 'td', 'th', 'tbody', 'thead', 'img', 'div', 'span', 'p', 'a' ) as $tag ) {
		$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), $layout );
	}
	$allowed['style'] = array( 'type' => true, 'media' => true );
	$allowed['meta']  = array( 'charset' => true, 'name' => true, 'content' => true, 'http-equiv' => true );
	$allowed['title'] = array();
	return $allowed;
}
