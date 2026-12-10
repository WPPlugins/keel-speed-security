<?php
/**
 * Design of the emails Keel sends.
 *
 * The text stays what wp_mail() gets (other plugins, the email log and the plain-text copy use
 * it). The design is added just before sending. Pictures travel inside the email.
 *
 * @package Keel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Send an email in Keel's design.
 *
 * @param string|string[] $to Address(es).
 * @param string          $subject Subject.
 * @param string          $text Plain text.
 * @param array           $args { look: admin (Keel logo) | user (the site's name, no Keel branding),
 *                              tone: ok | warn | bad, headers, attachments }.
 * @return bool
 */
function keel_mail( $to, $subject, $text, $args = array() ) {
	$args   = wp_parse_args( $args, array( 'look' => 'admin', 'tone' => '', 'headers' => '', 'attachments' => array() ) );
	$design = function ( $mailer ) use ( $subject, $text, $args ) {
		// Another plugin already made it HTML.
		if ( 'text/plain' !== $mailer->ContentType || '' !== (string) $mailer->AltBody ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			return;
		}
		$html = (string) apply_filters( 'keel_mail_html', keel_mail_html( $subject, $text, $args ), $subject, $text );
		if ( '' !== $html ) {
			// phpcs:disable WordPress.NamingConventions.ValidVariableName
			$mailer->AltBody = $mailer->Body;
			$mailer->Body    = $html;
			// phpcs:enable
			$mailer->isHTML( true );
		}
	};
	add_action( 'phpmailer_init', $design, 1000 );
	$sent = wp_mail( $to, $subject, $text, $args['headers'], $args['attachments'] );
	remove_action( 'phpmailer_init', $design, 1000 );
	return $sent;
}

/**
 * Put Keel's email pictures inside the email (cid:), so mail apps never fetch them from the
 * site: image proxies (Yahoo, Outlook) can be blocked by the host or a firewall.
 * Filter keel_mail_embed: false keeps the links.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
 */
function keel_mail_embed( $mailer ) {
	// phpcs:disable WordPress.NamingConventions.ValidVariableName
	if ( 'text/html' !== $mailer->ContentType || false === strpos( (string) $mailer->Body, '/assets/email/email-' ) || ! apply_filters( 'keel_mail_embed', true ) ) {
		return;
	}
	$done         = array();
	$mailer->Body = (string) preg_replace_callback(
		'#(src=["\'])' . preg_quote( esc_url( KEEL_URI . '/assets/email/' ), '#' ) . '(email-[a-z]+\.(?:png|gif))(["\'])#',
		function ( $m ) use ( $mailer, &$done ) {
			$file = KEEL_DIR . '/assets/email/' . $m[2];
			$cid  = 'keel-' . str_replace( '.', '-', $m[2] ) . '@keel';
			if ( ! isset( $done[ $cid ] ) ) {
				if ( ! is_readable( $file ) || ! $mailer->addEmbeddedImage( $file, $cid, $m[2] ) ) {
					return $m[0];
				}
				$done[ $cid ] = true;
			}
			return $m[1] . 'cid:' . $cid . $m[3];
		},
		(string) $mailer->Body
	);
	// phpcs:enable
}
add_action( 'phpmailer_init', 'keel_mail_embed', 1001 );

/**
 * Whether an address is on this site. Texts can repeat what an attacker sent (a path, a
 * username), so only the site's own addresses become links.
 *
 * @param string $url Address.
 * @return bool
 */
function keel_mail_own_url( $url ) {
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || isset( $parts['user'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
		return false;
	}
	$hosts = array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ), wp_parse_url( network_site_url(), PHP_URL_HOST ) );
	return in_array( strtolower( (string) ( $parts['host'] ?? '' ) ), array_map( 'strtolower', array_filter( $hosts ) ), true );
}

/**
 * One line of text as safe HTML, with links to the site itself.
 *
 * @param string $line Text.
 * @return string
 */
function keel_mail_line( $line ) {
	$out = '';
	foreach ( preg_split( '#(https?://[^\s<>"\']+)#i', $line, -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $part ) {
		$url  = 1 === $i % 2 ? rtrim( $part, '.,;:)' ) : '';
		$rest = '' !== $url ? substr( $part, strlen( $url ) ) : $part;
		if ( '' !== $url ) {
			$out .= keel_mail_own_url( $url )
				? '<a href="' . esc_url( $url ) . '" style="color:#ff9a4d;font-weight:600;text-decoration:none;word-break:break-all;">' . esc_html( $url ) . '</a>'
				: '<span style="word-break:break-all;">' . esc_html( $url ) . '</span>';
		}
		$out .= esc_html( $rest );
	}
	return $out;
}

/**
 * The text of an email as HTML.
 *
 * @param string $text Plain text.
 * @return string
 */
function keel_mail_body_html( $text ) {
	$font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
	$mono = "'SFMono-Regular',Consolas,Menlo,monospace";
	$text = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) );
	preg_match_all( '/^[ \t]*(https?:\/\/\S+)[ \t]*$/m', $text, $alone );
	$main = 1 === count( $alone[1] ) && keel_mail_own_url( $alone[1][0] ) ? $alone[1][0] : ''; // The only link: a button.

	$html = '';
	foreach ( preg_split( '/\n{2,}/', $text ) as $block ) {
		if ( '' === trim( $block ) ) {
			continue;
		}
		if ( preg_match( '/^-{5,}$/', trim( $block ) ) ) {
			$html .= '<div style="height:1px;margin:24px 0;background:#23304a;font-size:0;line-height:0;">&nbsp;</div>';
			continue;
		}
		if ( preg_match( '/^=== (.+) ===$/', trim( $block ), $m ) ) {
			$html .= '<div style="margin:26px 0 14px;padding:10px 14px;border-left:3px solid #ff7a1a;border-radius:8px;background:#0a111e;font:700 16px/1.35 ' . $font . ';color:#ffffff;">' . esc_html( $m[1] ) . '</div>';
			continue;
		}
		if ( preg_match( '/^\s*(\d{6}|KEEL(?:-[A-Z0-9]{4}){4})\s*$/', $block, $m ) ) {
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;"><tr><td align="center" bgcolor="#0a111e" style="padding:20px;border:1px solid #2a3650;border-radius:14px;background:#0a111e;font:700 ' . ( 6 === strlen( $m[1] ) ? '34px/1.1 ' . $mono . ';letter-spacing:10px' : '17px/1.4 ' . $mono . ';letter-spacing:1px' ) . ';color:#ffffff;">' . esc_html( $m[1] ) . '</td></tr></table>';
			continue;
		}
		if ( 0 === strpos( $block, '* ' ) && false === strpos( $block, "\n" ) ) {
			$html .= '<h2 style="margin:22px 0 10px;font:700 17px/1.4 ' . $font . ';color:#ffffff;">' . keel_mail_line( substr( $block, 2 ) ) . '</h2>';
			continue;
		}

		$lines  = array();
		$button = '';
		foreach ( explode( "\n", $block ) as $line ) {
			$trim = trim( $line );
			if ( '' !== $main && $main === $trim ) {
				$button = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:16px 0 8px;"><tr><td bgcolor="#ff7a1a" style="border-radius:12px;background:#ff7a1a;"><a href="' . esc_url( $main ) . '" style="display:inline-block;padding:14px 26px;font:700 15px ' . $font . ';color:#05080f;text-decoration:none;border-radius:12px;">' . esc_html__( 'Open the link', 'keel-speed-security' ) . ' &rarr;</a></td></tr></table>'
					. '<div style="margin:0 0 18px;font:12px/1.5 ' . $mono . ';color:#8794ab;word-break:break-all;">' . esc_html( $main ) . '</div>';
				continue;
			}
			if ( preg_match( '/^(\s*)[-*\x{2022}] +(.+)$/u', $line, $m ) ) {
				$lines[] = '<div style="margin:0 0 6px;padding-left:' . ( 14 + min( 24, 4 * strlen( $m[1] ) ) ) . 'px;text-indent:-14px;"><span style="color:#ff7a1a;">&#9679;</span>&nbsp; ' . keel_mail_line( $m[2] ) . '</div>';
			} elseif ( '' !== $trim ) {
				$lines[] = '<div style="margin:0 0 2px;' . ( ' ' === $line[0] || "\t" === $line[0] ? 'padding-left:14px;color:#aab4c6;font-size:14px;' : '' ) . '">' . keel_mail_line( $trim ) . '</div>';
			}
		}
		$html .= ( $lines ? '<div style="margin:0 0 16px;">' . implode( '', $lines ) . '</div>' : '' ) . $button;
	}
	return $html;
}

/**
 * The whole email as HTML.
 *
 * @param string $subject Subject.
 * @param string $text Plain text.
 * @param array  $args See keel_mail().
 * @return string
 */
function keel_mail_html( $subject, $text, $args = array() ) {
	$user  = 'user' === ( $args['look'] ?? '' );
	$tone  = (string) ( $args['tone'] ?? '' );
	$color = array( 'bad' => '#ef4444', 'warn' => '#f59e0b', 'ok' => '#22c55e' )[ $tone ] ?? ( $user ? '#22c55e' : '#ff7a1a' );
	$font  = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$title = trim( (string) preg_replace( '/^\[[^\]]*\]\s*/', '', (string) $subject ) );
	$img   = KEEL_URI . '/assets/email/';
	$name  = '<span style="font:700 18px/1.3 ' . $font . ';color:#ffffff;">' . esc_html( $site ) . '</span>';

	ob_start();
	?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="supported-color-schemes" content="dark">
<title><?php echo esc_html( $subject ); ?></title>
</head>
<body style="margin:0;padding:0;background:#070b14;-webkit-text-size-adjust:100%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#070b14" style="background:#070b14;">
<tr><td align="center" style="padding:28px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">
	<tr><td bgcolor="#0b1220" style="padding:20px 28px;border:1px solid #1c2638;border-bottom:0;border-radius:18px 18px 0 0;background:#0b1220;">
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
			<?php if ( $user ) : ?>
				<td><?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></td>
			<?php else : ?>
				<td><img src="<?php echo esc_url( $img . 'email-logo.png' ); ?>" width="98" height="28" alt="Keel" style="display:block;border:0;"></td>
				<td align="right" style="padding-left:12px;font:600 13px/1.4 <?php echo esc_attr( $font ); ?>;color:#aab4c6;"><?php echo esc_html( $site ); ?></td>
			<?php endif; ?>
		</tr></table>
	</td></tr>
	<tr><td height="3" bgcolor="<?php echo esc_attr( $color ); ?>" style="height:3px;background:<?php echo esc_attr( $color ); ?>;font-size:0;line-height:0;">&nbsp;</td></tr>
	<tr><td align="center" bgcolor="#0b1220" style="padding:30px 28px 26px;background:#0b1220;">
		<img src="<?php echo esc_url( $img . ( $user ? 'email-secure.png' : 'email-shield.gif' ) ); ?>" width="64" height="64" alt="" style="display:block;margin:0 auto 14px;border:0;">
		<h1 style="margin:0;font:700 24px/1.3 <?php echo esc_attr( $font ); ?>;letter-spacing:-.3px;color:#ffffff;"><?php echo esc_html( $title ); ?></h1>
	</td></tr>
	<tr><td bgcolor="#0d1524" style="padding:28px 28px 18px;border-radius:0 0 18px 18px;background:#0d1524;font:16px/1.6 <?php echo esc_attr( $font ); ?>;color:#c3ccdb;">
		<?php echo keel_mail_body_html( $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every line is escaped in keel_mail_line(). ?>
	</td></tr>
	<tr><td align="center" style="padding:22px 18px 6px;font:12.5px/1.7 <?php echo esc_attr( $font ); ?>;color:#8794ab;">
		<?php
		/* translators: %s: site name */
		echo esc_html( sprintf( __( 'Sent by %s. Never share a login code or login link with anyone.', 'keel-speed-security' ), $site ) );
		?>
		<br><?php echo keel_mail_line( home_url( '/' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
	</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
	<?php
	return trim( (string) ob_get_clean() );
}
