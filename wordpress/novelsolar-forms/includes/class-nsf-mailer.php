<?php
/**
 * The notification email sent to staff on every submission.
 *
 * One message to everyone on the form's list (as the WPForms setup sent one
 * per person), From the form's own mailbox, Reply-To the person who filled it
 * in, uploaded files attached.
 *
 * To redirect every notification while testing, set the option
 * nsf_recipient_override to one address; the subject then starts [TEST].
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

class NSF_Mailer {

	/** @var string Last wp_mail failure, for the log. */
	private static $last_error = '';

	public static function recipients( array $form ) {
		$override = trim( (string) get_option( 'nsf_recipient_override', '' ) );
		if ( '' !== $override && is_email( $override ) ) {
			return array( $override );
		}
		return array_values( array_filter( $form['notify'], 'is_email' ) );
	}

	public static function send( $entry_id, array $form, array $items, array $files ) {
		$to = self::recipients( $form );
		if ( ! $to ) {
			return false;
		}

		$reply_to = '';
		foreach ( $items as $it ) {
			if ( 'email' === $it['type'] && is_email( $it['value'] ) ) {
				$reply_to = $it['value'];
				break;
			}
		}

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . $form['from'],
		);
		if ( $reply_to ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		$attachments = array();
		foreach ( $files as $f ) {
			$p = NSF_Uploads::abs_path( $f );
			if ( $p && is_file( $p ) ) {
				$attachments[] = $p;
			}
		}

		$subject = $form['subject'];
		if ( '' !== trim( (string) get_option( 'nsf_recipient_override', '' ) ) ) {
			$subject = '[TEST] ' . $subject;
		}

		self::$last_error = '';
		$fail             = static function ( $err ) {
			self::$last_error = $err->get_error_message();
		};
		add_action( 'wp_mail_failed', $fail );
		$ok = wp_mail( $to, $subject, self::body( $entry_id, $form, $items, $files ), $headers, $attachments );
		remove_action( 'wp_mail_failed', $fail );

		if ( ! $ok ) {
			error_log( 'NovelSolar Forms: notification for entry ' . (int) $entry_id . ' failed: ' . self::$last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
		return (bool) $ok;
	}

	private static function body( $entry_id, array $form, array $items, array $files ) {
		$rows = '';
		foreach ( $items as $it ) {
			$rows .= '<tr><td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;vertical-align:top;width:38%;color:#475569"><strong>'
				. esc_html( $it['label'] ) . '</strong></td><td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;vertical-align:top">'
				. nl2br( esc_html( $it['value'] ) ) . '</td></tr>';
		}
		if ( $files ) {
			$names = array();
			foreach ( $files as $f ) {
				$names[] = esc_html( $f['orig'] );
			}
			$rows .= '<tr><td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;vertical-align:top;color:#475569"><strong>Attached files</strong></td>'
				. '<td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;vertical-align:top">' . implode( '<br>', $names ) . '</td></tr>';
		}
		$link = admin_url( 'admin.php?page=nsf-entries&view=' . (int) $entry_id );

		return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#0f172a;max-width:640px">'
			. '<h2 style="margin:0 0 12px;font-size:18px;color:#002888">' . esc_html( $form['title'] ) . '</h2>'
			. '<table role="presentation" style="width:100%;border-collapse:collapse;border:1px solid #e5e7eb">' . $rows . '</table>'
			. '<p style="margin:16px 0 0;color:#64748b;font-size:12px">Received through the website. '
			. 'Reply to this email to answer the sender. '
			. '<a href="' . esc_url( $link ) . '" style="color:#002888">View the entry in the site admin</a> (login required).</p></div>';
	}
}
