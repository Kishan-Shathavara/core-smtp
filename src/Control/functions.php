<?php
/**
 * Pluggable WordPress core notification overrides for Email Controls.
 *
 * Loaded prior to wp-includes/pluggable.php so new user notifications can be
 * suppressed independently for admin vs. user recipients.
 *
 * @package CoreSMTP
 */

use CoreSMTP\Control\Control;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_new_user_notification' ) ) :
	/**
	 * Override pluggable wp_new_user_notification() to honor Core SMTP Email Controls.
	 *
	 * @param int    $user_id    User ID.
	 * @param null   $deprecated Deprecated.
	 * @param string $notify     Recipient type (`admin`, `user`, `both`, or ``).
	 */
	function wp_new_user_notification( $user_id, $deprecated = null, $notify = '' ) {
		if ( null !== $deprecated ) {
			_deprecated_argument( __FUNCTION__, '4.3.1' );
		}

		$dis_admin = Control::is_disabled( 'dis_new_user_created_to_admin' );
		$dis_user  = Control::is_disabled( 'dis_new_user_created_to_user' );

		if ( 'admin' === $notify || '' === $notify ) {
			if ( $dis_admin ) {
				return;
			}
		} elseif ( 'user' === $notify ) {
			if ( $dis_user ) {
				return;
			}
		} elseif ( 'both' === $notify ) {
			if ( $dis_admin && $dis_user ) {
				return;
			}
			if ( $dis_admin ) {
				$notify = 'user';
			} elseif ( $dis_user ) {
				$notify = 'admin';
			}
		}

		global $wpdb, $wp_hasher;
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		$blogname = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

		if ( 'user' !== $notify ) {
			$switched_locale = switch_to_user_locale( get_current_user_id() );
			/* translators: %s: Site title. */
			$message  = sprintf( __( 'New user registration on your site %s:' ), $blogname ) . "\r\n\r\n";
			/* translators: %s: User login. */
			$message .= sprintf( __( 'Username: %s' ), $user->user_login ) . "\r\n\r\n";
			/* translators: %s: User email address. */
			$message .= sprintf( __( 'Email: %s' ), $user->user_email ) . "\r\n";

			$wp_new_user_notification_email_admin = [
				'to'      => get_option( 'admin_email' ),
				/* translators: New user registration notification email subject. %s: Site title. */
				'subject' => __( '[%s] New User Registration' ),
				'message' => $message,
				'headers' => '',
			];
			$wp_new_user_notification_email_admin = apply_filters( 'wp_new_user_notification_email_admin', $wp_new_user_notification_email_admin, $user, $blogname );

			wp_mail(
				$wp_new_user_notification_email_admin['to'],
				wp_specialchars_decode( sprintf( $wp_new_user_notification_email_admin['subject'], $blogname ) ),
				$wp_new_user_notification_email_admin['message'],
				$wp_new_user_notification_email_admin['headers']
			);

			if ( $switched_locale ) {
				restore_previous_locale();
			}
		}

		if ( 'admin' === $notify || ( empty( $deprecated ) && empty( $notify ) ) ) {
			return;
		}

		$key = get_password_reset_key( $user );
		if ( is_wp_error( $key ) ) {
			return;
		}

		$switched_locale = switch_to_user_locale( $user_id );
		/* translators: %s: User login. */
		$message  = sprintf( __( 'Username: %s' ), $user->user_login ) . "\r\n\r\n";
		$message .= __( 'To set your password, visit the following address:' ) . "\r\n\r\n";
		$message .= network_site_url( "wp-login.php?action=rp&key=$key&login=" . rawurlencode( $user->user_login ), 'login' ) . "\r\n\r\n";
		$message .= wp_login_url() . "\r\n";

		$wp_new_user_notification_email = [
			'to'      => $user->user_email,
			/* translators: New user registration notification email subject. %s: Site title. */
			'subject' => __( '[%s] Login Details' ),
			'message' => $message,
			'headers' => '',
		];
		$wp_new_user_notification_email = apply_filters( 'wp_new_user_notification_email', $wp_new_user_notification_email, $user, $blogname );

		wp_mail(
			$wp_new_user_notification_email['to'],
			wp_specialchars_decode( sprintf( $wp_new_user_notification_email['subject'], $blogname ) ),
			$wp_new_user_notification_email['message'],
			$wp_new_user_notification_email['headers']
		);

		if ( $switched_locale ) {
			restore_previous_locale();
		}
	}
endif;
