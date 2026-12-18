<?php
/**
 * Email delivery: SMTP, sender address and email log.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}



/**
 * How email is sent right now: "google", "smtp" or "php".
 *
 * @return string
 */
function keel_mail_mode() {
	return 'php';
}

/**
 * Name of an active mail plugin, or ''.
 *
 * @return string
 */
function keel_mail_plugin() {
	$names  = array(
		'wp-mail-smtp'     => 'WP Mail SMTP',
		'wp-mail-smtp-pro' => 'WP Mail SMTP',
		'fluent-smtp'      => 'FluentSMTP',
		'post-smtp'        => 'Post SMTP',
		'easy-wp-smtp'     => 'Easy WP SMTP',
		'easy-wp-smtp-pro' => 'Easy WP SMTP',
		'smtp-mailer'      => 'SMTP Mailer',
		'gmail-smtp'       => 'Gmail SMTP',
		'suremails'        => 'SureMail',
		'mailgun'          => 'Mailgun',
	);
	$active = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
	foreach ( $active as $file ) {
		$folder = strtok( (string) $file, '/' );
		if ( isset( $names[ $folder ] ) ) {
			return $names[ $folder ];
		}
	}
	return '';
}

/**
 * What really sends the site's email: Keel's own connection, another plugin or service, or the
 * server (PHP mail). Based on how the last email was sent, not only on settings.
 *
 * @return array { google | smtp | other | unknown | php, name }.
 */
function keel_mail_sender() {
	$mode = keel_mail_mode();
	if ( 'php' !== $mode ) {
		$names = array(
			'google' => 'Google',
			'smtp'   => 'SMTP',
			'api'    => function_exists( 'keel_mail_api_name' ) ? keel_mail_api_name() : 'API',
		);
		return array( $mode, $names[ $mode ] ?? 'SMTP' );
	}
	$plugin = keel_mail_plugin();
	$core   = wp_normalize_path( keel_wp_dir() . 'wp-includes/' );
	try {
		$own = 0 === strpos( wp_normalize_path( (string) ( new ReflectionFunction( 'wp_mail' ) )->getFileName() ), $core );
	} catch ( ReflectionException $e ) {
		$own = true;
	}
	if ( ! $own ) { // A plugin replaced wp_mail().
		return array( 'other', $plugin ? $plugin : __( 'Another mail plugin', 'keel-speed-security' ) );
	}
	$seen = (string) get_option( 'keel_mail_seen', '' );
	if ( in_array( $seen, array( 'mail', 'sendmail', 'qmail' ), true ) ) {
		return array( 'php', __( 'Server mail', 'keel-speed-security' ) );
	}
	if ( '' !== $seen ) {
		return array( 'other', $plugin ? $plugin : ( 'smtp' === $seen ? 'SMTP' : __( 'Mail service', 'keel-speed-security' ) ) );
	}
	return $plugin ? array( 'unknown', $plugin ) : array( 'php', __( 'Server mail', 'keel-speed-security' ) );
}

// Remember how the last email was sent. Switching a plugin on or off starts again.
add_action(
	'wp_mail_succeeded',
	function () {
		global $phpmailer;
		$seen = is_object( $phpmailer ) && isset( $phpmailer->Mailer ) ? substr( sanitize_key( $phpmailer->Mailer ), 0, 30 ) : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$seen = '' === $seen ? 'other' : $seen;
		if ( get_option( 'keel_mail_seen', '' ) !== $seen ) {
			update_option( 'keel_mail_seen', $seen, false );
		}
	},
	5
);
foreach ( array( 'activated_plugin', 'deactivated_plugin' ) as $keel_hook ) {
	add_action(
		$keel_hook,
		function () {
			delete_option( 'keel_mail_seen' );
		}
	);
}
unset( $keel_hook );

/**
 * State of the site's email: a problem only when emails fail or Keel's own connection is not finished.
 *
 * @return array { ok | warn | bad, name, text }.
 */
function keel_mail_state() {
	list( $type, $name ) = keel_mail_sender();
	if ( is_array( get_option( 'keel_mail_failing' ) ) ) {
		return array( 'bad', $name, __( 'Emails are failing', 'keel-speed-security' ) );
	}
	if ( 'php' === $type ) {
		return array( 'ok', $name, __( 'Sent by your server. If emails land in spam, use a mail service.', 'keel-speed-security' ) );
	}
	if ( 'unknown' === $type ) {
		/* translators: %s: plugin */
		return array( 'ok', $name, sprintf( __( '%s is active. Keel checks how it sends with the next email.', 'keel-speed-security' ), $name ) );
	}
	/* translators: %s: plugin or service */
	return array( 'ok', $name, sprintf( __( 'Sent through %s', 'keel-speed-security' ), $name ) );
}

/**
 * SMTP is configured well enough to use.
 *
 * @return bool
 */
function keel_smtp_ready() {
	return false;
}


// Sender address and name.
add_filter(
	'wp_mail_from',
	function ( $from ) {
		$custom = (string) keel_setting( 'mail_from_email' );
		return is_email( $custom ) ? $custom : $from;
	}
);

add_filter(
	'wp_mail_from_name',
	function ( $name ) {
		$custom = (string) keel_setting( 'mail_from_name' );
		if ( $custom ) {
			return $custom;
		}
		return 'WordPress' === $name ? wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) : $name;
	}
);

// Email log.

if ( keel_setting( 'email_log' ) ) {
	add_filter(
		'wp_mail',
		function ( $args ) {
			$to      = is_array( $args['to'] ) ? implode( ', ', $args['to'] ) : (string) $args['to'];
			$subject = preg_replace( '/\b\d{6}\b/', '••••••', (string) $args['subject'] ); // Hide login codes.

			$GLOBALS['keel_email_log_extra'] = array(
				'to'  => sanitize_text_field( $to ),
				'via' => keel_mail_mode(),
			);
			$GLOBALS['keel_email_log_id']    = keel_log_add( 'email', 'sending', sanitize_text_field( $subject ), '', $GLOBALS['keel_email_log_extra'] );

			if ( $GLOBALS['keel_email_log_id'] && keel_setting( 'email_log_content' ) ) {
				keel_mail_store( $GLOBALS['keel_email_log_id'], $args );
			}

			return $args;
		},
		999
	);

	$keel_mark_email = function ( $status, $error = '' ) {
		$id = (int) ( $GLOBALS['keel_email_log_id'] ?? 0 );
		if ( $id ) {
			$extra          = (array) ( $GLOBALS['keel_email_log_extra'] ?? array() );
			$extra['error'] = sanitize_text_field( $error );
			keel_log_update( $id, array( 'type' => $status, 'extra' => $extra ) );
			$GLOBALS['keel_email_log_id'] = 0;
		}
	};

	add_action(
		'wp_mail_succeeded',
		function () use ( $keel_mark_email ) {
			list( $type, $name )                     = keel_mail_sender();
			$GLOBALS['keel_email_log_extra']         = (array) ( $GLOBALS['keel_email_log_extra'] ?? array() );
			$GLOBALS['keel_email_log_extra']['via'] = 'other' === $type ? $name : $type;
			if ( ! empty( $GLOBALS['keel_mail_backup_used'] ) ) {
				list( $backup, $why )                       = $GLOBALS['keel_mail_backup_used'];
				$GLOBALS['keel_email_log_extra']['via']    = $backup;
				$GLOBALS['keel_email_log_extra']['backup'] = sanitize_text_field( $why );
				$GLOBALS['keel_mail_backup_used']          = null;
			}
			$keel_mark_email( 'sent' );
		}
	);

	add_action(
		'wp_mail_failed',
		function ( $error ) use ( $keel_mark_email ) {
			$keel_mark_email( 'failed', $error instanceof WP_Error ? $error->get_error_message() : '' );
		}
	);

	unset( $keel_mark_email );
}

/**
 * Hide secrets in an email before it is saved.
 *
 * @param string $text Text.
 * @return string
 */
function keel_mail_redact( $text ) {
	$text = preg_replace( '/([?&](?:key|token|code|hash|nonce|confirm_key|login_token|_wpnonce|action_key)=)[^&\s"\'<>]+/i', '$1••••••', (string) $text );
	return (string) preg_replace( '/(?<![\w\/#.-])\d{6,8}(?![\w\/-]|\.\d)/', '••••••', $text );
}

/**
 * Save one email's content.
 *
 * @param int   $log_id Log entry.
 * @param array $args wp_mail() arguments.
 */
function keel_mail_store( $log_id, $args ) {
	global $wpdb;
	$headers = $args['headers'] ?? array();
	$headers = is_array( $headers ) ? implode( "\n", array_map( 'strval', $headers ) ) : (string) $headers;
	$body    = (string) ( $args['message'] ?? '' );
	$is_html = (bool) preg_match( '#content-type:\s*text/html#i', $headers ) || 'text/html' === apply_filters( 'wp_mail_content_type', 'text/plain' ) || (bool) preg_match( '#<(html|body|table|div|p|br)\b#i', $body ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
	$files   = array_map( 'basename', array_filter( array_map( 'strval', (array) ( $args['attachments'] ?? array() ) ) ) );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	$wpdb->replace(
		keel_table( 'mail' ),
		array(
			'log_id'      => (int) $log_id,
			'headers'     => keel_mail_redact( substr( $headers, 0, 20000 ) ),
			'body'        => keel_mail_redact( substr( $body, 0, 512 * KB_IN_BYTES ) ),
			'is_html'     => $is_html ? 1 : 0,
			'attachments' => implode( "\n", $files ),
		),
		array( '%d', '%s', '%s', '%d', '%s' )
	);
	// Keep the newest 500.
	$cutoff = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT log_id FROM %i ORDER BY log_id DESC LIMIT 1 OFFSET 499', keel_table( 'mail' ) ) );
	if ( $cutoff ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE log_id < %d', keel_table( 'mail' ), $cutoff ) );
	}
	// phpcs:enable
}

/**
 * Saved content of an email.
 *
 * @param int $log_id Log entry.
 * @return object|null { log_id, headers, body, is_html, attachments }.
 */
function keel_mail_get( $log_id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE log_id = %d', keel_table( 'mail' ), $log_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Link to view an email.
 *
 * @param int    $log_id Log entry.
 * @param string $mode Page | frame.
 * @return string
 */
function keel_mail_view_url( $log_id, $mode = 'page' ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=keel_email_view&id=' . (int) $log_id . '&mode=' . $mode ), 'keel_email_view_' . (int) $log_id );
}

// Viewer: a page with HTML / Raw tabs.
add_action(
	'admin_post_keel_email_view',
	function () {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce checked next contains this ID.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'keel-speed-security' ), 403 );
		}
		check_admin_referer( 'keel_email_view_' . $id );
		$mode = isset( $_GET['mode'] ) && 'frame' === $_GET['mode'] ? 'frame' : 'page';
		$log  = keel_log_get( $id );
		$mail = keel_mail_get( $id );
		if ( ! $log || 'email' !== $log->channel ) {
			wp_die( esc_html__( 'Email not found.', 'keel-speed-security' ), 404 );
		}
		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );

		if ( 'frame' === $mode ) {
			header( "Content-Security-Policy: sandbox; default-src 'none'; img-src data: https: http:; style-src 'unsafe-inline'; font-src data:" );
			header( 'Content-Type: text/html; charset=utf-8' );
			if ( ! $mail ) {
				exit;
			}
			$body = (string) $mail->body;
			echo wp_kses( $mail->is_html ? $body : '<pre style="white-space:pre-wrap;font:14px/1.5 -apple-system,Segoe UI,sans-serif;margin:16px">' . esc_html( $body ) . '</pre>', keel_email_allowed_html() );
			exit;
		}

		$extra = is_array( $log->extra ) ? $log->extra : array();
		$label = keel_admin_log_label( 'email', $log->type );
		wp_register_style( 'keel-email-viewer', KEEL_URI . '/assets/css/email-viewer.css', array(), KEEL_VERSION );
		wp_register_script( 'keel-email-viewer', KEEL_URI . '/assets/js/email-viewer.js', array(), KEEL_VERSION, true );
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
		<!doctype html>
		<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
		<title><?php echo esc_html( $log->message ); ?></title>
		<?php wp_print_styles( 'keel-email-viewer' ); ?>
		</head><body class="<?php echo isset( $_GET['embed'] ) ? 'embed' : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- layout only. ?>"><div class="w"><div class="c">
			<div class="h">
				<h1><?php echo esc_html( $log->message ); ?></h1>
				<dl class="meta">
					<dt><?php esc_html_e( 'To', 'keel-speed-security' ); ?></dt><dd><?php echo esc_html( (string) ( $extra['to'] ?? '' ) ); ?></dd>
					<dt><?php esc_html_e( 'Sent', 'keel-speed-security' ); ?></dt><dd><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $log->created ) ); ?> · <?php echo esc_html( strtoupper( (string) ( $extra['via'] ?? '' ) ) ); ?></dd>
					<dt><?php esc_html_e( 'Result', 'keel-speed-security' ); ?></dt><dd><span class="pill <?php echo esc_attr( 'error' === $label[0] ? 'bad' : $label[0] ); ?>"><?php echo esc_html( $label[1] ); ?></span> <?php echo esc_html( (string) ( $extra['error'] ?? '' ) ); ?></dd>
					<?php if ( ! empty( $extra['backup'] ) ) : ?>
						<dt><?php esc_html_e( 'Backup', 'keel-speed-security' ); ?></dt><dd><?php /* translators: %s: error */ echo esc_html( sprintf( __( 'Sent by the backup connection. The first try failed: %s', 'keel-speed-security' ), $extra['backup'] ) ); ?></dd>
					<?php endif; ?>
					<?php if ( ! empty( $extra['opens'] ) || ! empty( $extra['clicks'] ) ) : ?>
						<dt><?php esc_html_e( 'Opened', 'keel-speed-security' ); ?></dt><dd><?php echo esc_html( function_exists( 'keel_mail_track_summary' ) ? keel_mail_track_summary( $extra, true ) : '' ); ?></dd>
					<?php endif; ?>
					<?php if ( $mail && $mail->attachments ) : ?>
						<dt><?php esc_html_e( 'Attachments', 'keel-speed-security' ); ?></dt><dd><?php echo esc_html( str_replace( "\n", ', ', (string) $mail->attachments ) ); ?></dd>
					<?php endif; ?>
				</dl>
			</div>
			<?php if ( ! $mail ) : ?>
				<p class="empty"><?php esc_html_e( 'The content of this email was not saved (it was sent before content saving was on, or it is older than the last 500 emails).', 'keel-speed-security' ); ?></p>
			<?php else : ?>
				<div class="tabs" role="tablist">
					<button type="button" role="tab" aria-selected="true" data-tab="html"><?php echo $mail->is_html ? esc_html__( 'HTML', 'keel-speed-security' ) : esc_html__( 'Text', 'keel-speed-security' ); ?></button>
					<button type="button" role="tab" aria-selected="false" data-tab="raw"><?php esc_html_e( 'Raw', 'keel-speed-security' ); ?></button>
				</div>
				<div data-panel="html"><iframe sandbox="" referrerpolicy="no-referrer" src="<?php echo esc_url( keel_mail_view_url( $id, 'frame' ) ); ?>" title="<?php esc_attr_e( 'Email preview', 'keel-speed-security' ); ?>"></iframe></div>
				<div data-panel="raw" hidden><pre><?php echo esc_html( "Subject: " . $log->message . "\nTo: " . ( $extra['to'] ?? '' ) . ( $mail->headers ? "\n" . $mail->headers : '' ) . "\n\n" . $mail->body ); ?></pre></div>
				<p class="note"><?php esc_html_e( 'Login codes and password-reset links were hidden before saving. The preview cannot run scripts.', 'keel-speed-security' ); ?></p>
			<?php endif; ?>
		</div></div>
		<?php wp_print_scripts( 'keel-email-viewer' ); ?>
		</body></html>
		<?php
		exit;
	}
);

/**
 * How email is sent, in words.
 *
 * @return string
 */
function keel_mail_label() {
	switch ( keel_mail_mode() ) {
		default:
			list( $type, $name ) = keel_mail_sender();
			return 'php' === $type ? __( 'the server\'s PHP mail function', 'keel-speed-security' ) : $name;
	}
}

/**
 * Send a test email and capture the error message, if any.
 *
 * @param string $to Recipient.
 * @return array { ok, error }.
 */
function keel_smtp_test( $to ) {
	$error   = '';
	$capture = function ( $wp_error ) use ( &$error ) {
		$error = $wp_error instanceof WP_Error ? $wp_error->get_error_message() : '';
	};
	add_action( 'wp_mail_failed', $capture );

	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$ok   = keel_mail(
		$to,
		/* translators: %s: site name */
		sprintf( __( 'Test email from %s', 'keel-speed-security' ), $site ),
		sprintf(
			/* translators: 1: method, 2: time */
			__( "This is a test email.\n\nSent through: %1\$s\nTime: %2\$s\n\nIf you can read this, email delivery works and two-factor login codes will arrive.", 'keel-speed-security' ),
			keel_mail_label(),
			wp_date( 'Y-m-d H:i:s T' )
		)
	);

	remove_action( 'wp_mail_failed', $capture );

	return array( 'ok' => (bool) $ok, 'error' => $error );
}
