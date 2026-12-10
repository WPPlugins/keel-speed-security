<?php
/**
 * Joining the Keel Hub, and the safety notice (wp-admin only).
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Why join the hub: icon, title, text.
 *
 * @return array[]
 */
function keel_hub_reasons() {
	return array(
		array( 'shield', __( 'Attackers stopped before they arrive', 'keel-speed-security' ), __( 'An address banned for good on any site in the Hub is banned here too, within minutes. Sites only get the address, never why or where it was banned. Every joined site makes all the others safer.', 'keel-speed-security' ) ),
		array( 'bell', __( 'Someone watching when you are not', 'keel-speed-security' ), __( 'Changed files, a new administrator account or an attack in progress raise an alert at the Hub within seconds, not when you next log in.', 'keel-speed-security' ) ),
		array( 'alert', __( 'Early warning about risky plugins', 'keel-speed-security' ), __( 'Plugins and themes with known security problems are spotted across all sites, so you hear about them before they are used against you.', 'keel-speed-security' ) ),
		array( 'refresh', __( 'Updates done for you', 'keel-speed-security' ), __( 'With remote updates allowed, plugins, themes and WordPress can be updated from the Hub, and you see whether it worked.', 'keel-speed-security' ) ),
		array( 'activity', __( 'Faster help when something breaks', 'keel-speed-security' ), __( 'Versions, errors, recent activity and the security log are already there, so support does not start with twenty questions.', 'keel-speed-security' ) ),
		array( 'sparkles', __( 'New shared protections first', 'keel-speed-security' ), __( 'Shared protections added later (for example attacker lists built from all sites) reach joined sites first.', 'keel-speed-security' ) ),
	);
}

/**
 * Reasons as a list.
 *
 * @param string $class Extra class.
 */
function keel_render_hub_reasons( $class = '' ) {
	echo '<ul class="st-reasons ' . esc_attr( $class ) . '">';
	foreach ( keel_hub_reasons() as $reason ) {
		echo wp_kses( '<li><span class="st-reasons__icon">' . keel_icon( $reason[0], 20 ) . '</span><span><strong>' . esc_html( $reason[1] ) . '</strong> ' . esc_html( $reason[2] ) . '</span></li>', keel_allowed_html() );
	}
	echo '</ul>';
}

/**
 * The notice paragraphs.
 */
function keel_render_notice_text() {
	foreach ( keel_notice_text() as $paragraph ) {
		echo '<p>' . esc_html( $paragraph ) . '</p>';
	}
}

/**
 * The notice with its checkbox, until it is accepted.
 *
 * @param string $return Where to come back to.
 */
function keel_render_notice_box( $return ) {
	if ( ! function_exists( 'keel_notice_state' ) || keel_notice_state()['accepted'] || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( function_exists( 'keel_notice_required' ) && ! keel_notice_required() ) {
		return;
	}
	?>
	<section class="st-notice-box" id="keel-notice">
		<span class="st-notice-box__icon"><?php echo wp_kses( keel_icon( 'info', 26 ), keel_allowed_html() ); ?></span>
		<div class="st-notice-box__body">
			<h2><?php esc_html_e( 'Please read: what Keel can and cannot do', 'keel-speed-security' ); ?></h2>
			<?php keel_render_notice_text(); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="st-notice-box__form">
				<input type="hidden" name="action" value="keel_notice_accept">
				<input type="hidden" name="_st_return" value="<?php echo esc_attr( $return ); ?>">
				<?php wp_nonce_field( 'keel_notice_accept' ); ?>
				<label class="st-agree">
					<input type="checkbox" name="accept" value="1" required>
					<span><?php esc_html_e( 'I understand that Keel is a helper plugin and does not guarantee protection against hackers.', 'keel-speed-security' ); ?></span>
				</label>
				<button type="submit" class="st-btn st-btn--primary"><?php esc_html_e( 'Accept', 'keel-speed-security' ); ?></button>
			</form>
		</div>
	</section>
	<?php
}

/**
 * "Join the Hub" card, while the site has not joined.
 *
 * @param string $return Where to come back to.
 */
function keel_render_join_card( $return ) {
	if ( ! function_exists( 'keel_hub_joined' ) || keel_hub_joined() || keel_hub_off() || keel_network_mode() ) {
		return;
	}
	?>
	<section class="st-join">
		<div class="st-join__head">
			<span class="st-join__icon"><?php echo wp_kses( keel_icon( 'globe', 28 ), keel_allowed_html() ); ?></span>
			<div>
				<h2><?php esc_html_e( 'Join the Keel Hub', 'keel-speed-security' ); ?></h2>
				<p><?php esc_html_e( 'Your site is safer together with the others. Joining is free and you can leave any time.', 'keel-speed-security' ); ?></p>
			</div>
		</div>
		<?php keel_render_hub_reasons(); ?>
		<div class="st-join__foot">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="keel_hub_join">
				<input type="hidden" name="on" value="1">
				<input type="hidden" name="_st_return" value="<?php echo esc_attr( $return ); ?>">
				<?php wp_nonce_field( 'keel_hub_join' ); ?>
				<button type="submit" class="st-btn st-btn--primary"><?php echo wp_kses( keel_icon( 'check-circle', 16 ), keel_allowed_html() ); ?><span><?php esc_html_e( 'Join the Hub', 'keel-speed-security' ); ?></span></button>
			</form>
			<span class="st-muted"><?php esc_html_e( 'Joined sites send a daily report (versions, plugins, settings, security and activity events, administrators, owner email, malware scan results with the flagged lines of code) and instant alerts. Never page or database content; values that look like passwords or keys are masked in flagged lines.', 'keel-speed-security' ); ?></span>
		</div>
	</section>
	<?php
}

/**
 * Panel: Setup > Hub connection.
 */
function keel_panel_hub() {
	if ( ! function_exists( 'keel_telemetry_state' ) ) {
		return;
	}
	$state  = keel_telemetry_state();
	$joined = (bool) $state['enabled'];
	$here   = keel_admin_url( 'setup', 'hub' );
	$where  = keel_hub_is_agency() ? __( 'your agency hub', 'keel-speed-security' ) : __( 'the Keel hub', 'keel-speed-security' );
	keel_admin_card_open( __( 'Connection', 'keel-speed-security' ), 'globe', __( 'Joined: a daily report (versions, plugins, settings, security and activity events, administrators, site owner email, malware scan results with the flagged lines of code) and instant alerts go to the hub, and the site gets shared bans. Never page or database content; values that look like passwords or keys are masked in flagged lines.', 'keel-speed-security' ) . ' ' . ( keel_telemetry_basic_on() ? __( 'Not joined: only basic details (address, versions) once a day.', 'keel-speed-security' ) : __( 'Not joined: nothing is sent.', 'keel-speed-security' ) ) );
	?>
	<div class="st-hub-connection">
		<p>
			<?php echo wp_kses( keel_admin_pill( $joined && ! $state['last_error'] ? 'ok' : ( $joined ? 'bad' : 'warn' ), $joined ? __( 'Joined the Hub', 'keel-speed-security' ) : __( 'Not joined', 'keel-speed-security' ) ), keel_allowed_html() ); ?>
			<?php /* translators: %s: "the Keel hub" or "your agency hub" */ ?>
			<span class="st-muted"><?php echo esc_html( sprintf( __( 'Sending to %s.', 'keel-speed-security' ), $where ) ); ?></span>
		</p>
		<p><?php echo esc_html( keel_telemetry_status_text() ); ?></p>
		<?php if ( ! keel_hub_off() ) : ?>
			<p class="st-actions">
				<?php if ( $joined ) : ?>
					<?php keel_admin_tool_button( 'keel_hub_send_now', __( 'Send now', 'keel-speed-security' ), 'primary', 'refresh', array( '_st_return' => $here ) ); ?>
					<?php keel_admin_tool_button( 'keel_hub_join', __( 'Leave the Hub', 'keel-speed-security' ), '', '', array( 'on' => 0, '_st_return' => $here ) ); ?>
				<?php else : ?>
					<?php keel_admin_tool_button( 'keel_hub_join', __( 'Join the Hub', 'keel-speed-security' ), 'primary', 'check-circle', array( 'on' => 1, '_st_return' => $here ) ); ?>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	</div>
	<?php
	keel_admin_card_close();
}
