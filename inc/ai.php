<?php
/**
 * AI crawlers and llms.txt.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Known AI user agents.
 *
 * @return array user-agent => { company, kind, token?
 */
function keel_ai_bots() {
	return array(
		'GPTBot'             => array( 'company' => 'OpenAI', 'kind' => 'training' ),
		'OAI-SearchBot'      => array( 'company' => 'OpenAI (ChatGPT search)', 'kind' => 'search' ),
		'ChatGPT-User'       => array( 'company' => 'OpenAI (ChatGPT)', 'kind' => 'assistant' ),
		'ClaudeBot'          => array( 'company' => 'Anthropic', 'kind' => 'training' ),
		'Claude-SearchBot'   => array( 'company' => 'Anthropic (Claude search)', 'kind' => 'search' ),
		'Claude-User'        => array( 'company' => 'Anthropic (Claude)', 'kind' => 'assistant' ),
		'Google-Extended'    => array( 'company' => 'Google (Gemini training)', 'kind' => 'training', 'token' => true ),
		'Applebot-Extended'  => array( 'company' => 'Apple (Apple Intelligence training)', 'kind' => 'training', 'token' => true ),
		'PerplexityBot'      => array( 'company' => 'Perplexity', 'kind' => 'search' ),
		'Perplexity-User'    => array( 'company' => 'Perplexity', 'kind' => 'assistant' ),
		'meta-externalagent' => array( 'company' => 'Meta', 'kind' => 'training' ),
		'Amazonbot'          => array( 'company' => 'Amazon', 'kind' => 'training' ),
		'CCBot'              => array( 'company' => 'Common Crawl (used by many AI models)', 'kind' => 'training' ),
		'Bytespider'         => array( 'company' => 'ByteDance', 'kind' => 'training' ),
		'cohere-ai'          => array( 'company' => 'Cohere', 'kind' => 'training' ),
	);
}

/**
 * "GPTBot (OpenAI)" style labels for the settings checkboxes.
 *
 * @return string[]
 */
function keel_ai_bot_labels() {
	$labels = array();
	foreach ( keel_ai_bots() as $agent => $bot ) {
		$labels[ $agent ] = $agent . ' (' . $bot['company'] . ')';
	}
	return $labels;
}

/**
 * User agents blocked by the current policy.
 *
 * @return string[]
 */
function keel_ai_blocked_bots() {
	$policy = keel_setting( 'ai_policy' );
	$bots   = keel_ai_bots();

	switch ( $policy ) {
		case 'block_training':
			return array_keys( wp_list_filter( $bots, array( 'kind' => 'training' ) ) );
		case 'block_all':
			return array_keys( $bots );
		case 'custom':
			return array_values( array_intersect( (array) keel_setting( 'ai_custom' ), array_keys( $bots ) ) );
		default:
			return array();
	}
}

/**
 * robots.txt lines for the blocked bots.
 *
 * @return string
 */
function keel_ai_robots_rules() {
	$lines = '';
	foreach ( keel_ai_blocked_bots() as $bot ) {
		$lines .= "User-agent: {$bot}\nDisallow: /\n\n";
	}
	return $lines;
}

add_filter(
	'robots_txt',
	function ( $output, $public ) {
		$rules = keel_ai_robots_rules();
		return ( $public && $rules ) ? rtrim( $output ) . "\n\n# AI crawlers (Keel)\n" . $rules : $output;
	},
	20,
	2
);

/**
 * Firewall: refuse blocked AI crawlers outright.
 *
 * @return string Reason, or ''.
 */
function keel_ai_block_reason() {
	if ( ! keel_setting( 'ai_hard_block' ) ) {
		return '';
	}
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared.
	if ( '' === $ua ) {
		return '';
	}
	$bots = keel_ai_bots();
	foreach ( keel_ai_blocked_bots() as $bot ) {
		if ( empty( $bots[ $bot ]['token'] ) && false !== stripos( $ua, $bot ) ) {
			/* translators: %s: bot */
			return sprintf( __( 'AI crawler (%s)', 'keel-speed-security' ), $bot );
		}
	}
	return '';
}

