<?php
/**
 * Plugin Name: SAFE TRADE People
 * Description: Enrolment and logins for learners who may not have an email address: log in with a cellphone number, short passwords that are easy to type on a phone, login details staff can share, and a reminder by WhatsApp.
 * Author: Cantex Digital Marketing Solutions
 * Version: 1.0
 */

defined( 'ABSPATH' ) || exit;

/* =========================================================================
 * 1. Cellphone numbers
 * ====================================================================== */

/** One spelling for a number: digits with the country code (Namibia unless another code is typed). '' when it is not a phone number. */
function st_phone_clean( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw || ! preg_match( '/^[\d\s()+.\/-]+$/', $raw ) ) {
		return '';
	}
	$d = preg_replace( '/\D/', '', $raw );
	if ( 0 === strpos( $d, '00' ) ) {
		$d = substr( $d, 2 );
	} elseif ( '0' === ( $d[0] ?? '' ) ) {
		$d = '264' . substr( $d, 1 );
	} elseif ( '+' !== $raw[0] && 9 === strlen( $d ) && '8' === $d[0] ) {
		$d = '264' . $d;
	}
	if ( 0 === strpos( $d, '2640' ) ) {
		$d = '264' . substr( $d, 4 ); // +264 (0)81 ...
	}
	$ok = 0 === strpos( $d, '264' ) ? preg_match( '/^264\d{8,9}$/', $d ) : preg_match( '/^[1-9]\d{8,14}$/', $d );
	return $ok ? $d : '';
}

/** 264811234567 becomes 081 123 4567. */
function st_phone_show( $d ) {
	return preg_match( '/^264(\d{2})(\d{3})(\d{3,4})$/', (string) $d, $m ) ? '0' . $m[1] . ' ' . $m[2] . ' ' . $m[3] : ( $d ? '+' . $d : '' );
}

function st_user_by_phone( $d ) {
	if ( ! $d ) {
		return false;
	}
	$found = get_users( array( 'meta_key' => '_st_phone', 'meta_value' => $d, 'number' => 2 ) ); // phpcs:ignore
	return 1 === count( $found ) ? $found[0] : false;
}

// Log in with a cellphone number. A real username always comes first.
add_filter(
	'authenticate',
	function ( $user, $login, $password ) {
		if ( $user instanceof WP_User || '' === (string) $login || '' === (string) $password || get_user_by( 'login', $login ) ) {
			return $user;
		}
		$by_phone = st_user_by_phone( st_phone_clean( $login ) );
		return $by_phone ? wp_authenticate_username_password( null, $by_phone->user_login, $password ) : $user;
	},
	25,
	3
);

add_filter(
	'gettext',
	function ( $out, $text, $domain ) {
		if ( 'default' === $domain && 'Username or Email Address' === $text && 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
			return 'lostpassword' === ( $_REQUEST['action'] ?? '' ) ? 'Username or email address' : 'Cellphone number, username or email'; // phpcs:ignore
		}
		if ( 'default' === $domain && 'Remember Me' === $text ) {
			return 'Keep me logged in';
		}
		return $out;
	},
	10,
	3
);
add_filter(
	'login_message',
	function ( $msg ) {
		if ( 'lostpassword' === ( $_REQUEST['action'] ?? '' ) ) { // phpcs:ignore
			return '<div class="notice notice-info message"><p>We send a link to your email address. <strong>No email address?</strong> Ask Meno&#8217;s team for a new password.</p></div>';
		}
		return $msg;
	}
);

/* =========================================================================
 * 2. Login details staff can hand over
 * ====================================================================== */

/** Like k7mp-3xrq: small letters and numbers, without the ones that look alike. About 40 bits. */
function st_easy_password() {
	$from = 'abcdefghjkmnpqrstuvwxyz23456789';
	$out  = '';
	for ( $i = 0; $i < 8; $i++ ) {
		$out .= ( 4 === $i ? '-' : '' ) . $from[ random_int( 0, strlen( $from ) - 1 ) ];
	}
	return $out;
}

/** What a learner types to log in. */
function st_login_name( $user ) {
	$phone = get_user_meta( $user->ID, '_st_phone', true );
	return $phone ? st_phone_show( $phone ) : $user->user_login;
}

/** A name that belongs to this login on this phone, so two people who share a staff account never get each other's message. */
function st_mine( $what ) {
	return $what . get_current_user_id() . '_' . substr( md5( wp_get_session_token() ), 0, 12 );
}

/** Keep a message for the next page this staff member sees. */
function st_staff_say( $data ) {
	set_transient( st_mine( 'st_say_' ), $data, 300 );
}

/** Show it once, above the tabs so it is seen whichever tab opens. */
function st_staff_said() {
	$d = get_transient( st_mine( 'st_say_' ) );
	if ( ! is_array( $d ) ) {
		return '';
	}
	delete_transient( st_mine( 'st_say_' ) );
	$out = '<div class="st-said' . ( empty( $d['bad'] ) ? '' : ' is-bad' ) . '" role="' . ( empty( $d['bad'] ) ? 'status' : 'alert' ) . '"><p><strong>' . esc_html( $d['title'] ) . '</strong>' . ( empty( $d['text'] ) ? '' : '<br>' . esc_html( $d['text'] ) ) . '</p>';
	$user = empty( $d['user'] ) ? false : get_userdata( $d['user'] );
	if ( $user && ! empty( $d['pass'] ) ) {
		$login = st_login_name( $user );
		$share = 'Hello ' . $user->first_name . ', this is your login for the SAFE TRADE food safety course.' . "\n" . st_learning_url() . "\n" . 'Log in with: ' . $login . "\n" . 'Password: ' . $d['pass'] . "\n" . 'You can change the password under My account.';
		$out  .= '<dl class="st-login"><dt>Log in with</dt><dd>' . esc_html( $login ) . '</dd><dt>Password</dt><dd><code>' . esc_html( $d['pass'] ) . '</code></dd></dl>'
			. '<p class="st-said__do"><button type="button" class="st-btn" data-share="' . esc_attr( $share ) . '">Send to learner</button></p>'
			. '<p class="st-small">Shown only this once. Send it to the learner privately.</p>';
	} elseif ( $user && ! empty( $d['tell'] ) ) {
		$out .= '<p class="st-said__do">' . st_whatsapp( $user, $d['tell'], 'Tell ' . $user->first_name . ' on WhatsApp' ) . '</p>';
	}
	return $out . '</div>';
}

/** Opens WhatsApp with the message ready. With no number saved, WhatsApp asks who to send it to. Nothing is sent by the platform. */
function st_whatsapp( $user, $text, $label ) {
	$phone = get_user_meta( $user->ID, '_st_phone', true );
	return '<a class="st-btn st-btn--light" target="_blank" rel="noopener noreferrer" href="' . esc_attr( 'https://wa.me/' . preg_replace( '/\D/', '', $phone ) . '?text=' . rawurlencode( $text ) ) . '">' . esc_html( $label ) . '</a>';
}

function st_staff_url( $hash ) {
	return home_url( '/staff-area/' ) . '#' . $hash;
}

add_action(
	'admin_post_st_enrol',
	function () {
		if ( ! current_user_can( 'st_enrol_learners' ) ) {
			wp_die( 'Sorry, you are not allowed to do that.', 403 );
		}
		check_admin_referer( 'st_enrol', 'st_nonce' );
		$in = array();
		foreach ( array( 'first', 'last', 'business', 'phone', 'email' ) as $k ) {
			$in[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
		}
		$fail = function ( $why ) use ( $in ) {
			// Give back what was typed, so nobody has to type it again on a phone.
			set_transient( st_mine( 'st_typed_' ), $in, 300 );
			st_staff_say( array( 'bad' => true, 'title' => 'Not enrolled yet', 'text' => $why ) );
			wp_safe_redirect( st_staff_url( 'st-enrol' ) );
			exit;
		};
		$phone = st_phone_clean( $in['phone'] );
		$email = sanitize_email( $in['email'] );
		if ( '' !== $in['phone'] && ! $phone ) {
			$fail( 'That cellphone number does not look right. Example: 081 123 4567.' );
		}
		if ( '' !== $in['email'] && ! is_email( $email ) ) {
			$fail( 'That email address does not look right.' );
		}
		if ( ! $phone && ! $email ) {
			$fail( 'Please give a cellphone number or an email address.' );
		}
		$by_email = $email ? get_user_by( 'email', $email ) : false;
		$by_phone = st_user_by_phone( $phone );
		if ( $by_email && $by_phone && $by_email->ID !== $by_phone->ID ) {
			$fail( 'The cellphone number and the email address belong to two different people here.' );
		}
		$user = $by_email ? $by_email : $by_phone;
		if ( $user && ! $by_email && '' !== $in['first'] && 0 !== strcasecmp( $in['first'], $user->first_name ) ) {
			$fail( $user->display_name . ' already uses this cellphone number. Give this learner another number or an email address.' );
		}
		$pass = '';
		if ( ! $user ) {
			if ( '' === $in['first'] ) {
				$fail( 'Please give the first name.' );
			}
			$base  = sanitize_user( strtolower( remove_accents( $in['first'] . ( $in['last'] ? '.' . $in['last'] : '' ) ) ), true );
			$base  = str_replace( ' ', '', $base );
			$base  = $base ? $base : 'learner';
			$login = $base;
			$i     = 1;
			while ( username_exists( $login ) ) {
				$login = $base . ( ++$i );
			}
			$pass = st_easy_password();
			$uid  = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $email,
					'user_pass'    => $pass,
					'first_name'   => $in['first'],
					'last_name'    => $in['last'],
					'display_name' => trim( $in['first'] . ' ' . $in['last'] ),
					'role'         => 'subscriber',
				)
			);
			if ( is_wp_error( $uid ) ) {
				$fail( $uid->get_error_message() );
			}
			$user = get_userdata( $uid );
		}
		if ( $phone && ! get_user_meta( $user->ID, '_st_phone', true ) ) {
			update_user_meta( $user->ID, '_st_phone', $phone );
		}
		if ( $in['business'] ) {
			update_user_meta( $user->ID, '_st_business', $in['business'] );
		}
		$course = st_course_id();
		$say    = array( 'user' => $user->ID, 'pass' => $pass, 'title' => $user->display_name . ' is now enrolled' );
		if ( tutor_utils()->is_enrolled( $course, $user->ID ) ) {
			$say['title'] = $user->display_name . ' is already enrolled';
		} else {
			\Tutor\Models\EnrollmentModel::do_enroll( $course, 0, $user->ID );
		}
		if ( ! $pass ) {
			$say['text'] = 'They already have an account and log in with ' . st_login_name( $user ) . '.';
		}
		st_staff_say( $say );
		wp_safe_redirect( st_staff_url( 'st-enrol' ) );
		exit;
	}
);

// Correct a cellphone number. The account stays the same, so nothing the learner did is lost.
add_action(
	'admin_post_st_number',
	function () {
		$uid = absint( $_POST['learner'] ?? 0 );
		if ( ! current_user_can( 'st_enrol_learners' ) ) {
			wp_die( 'Sorry, you are not allowed to do that.', 403 );
		}
		check_admin_referer( 'st_number_' . $uid, 'st_nonce' );
		$user = get_userdata( $uid );
		if ( ! $user || array( 'subscriber' ) !== array_values( $user->roles ) || user_can( $user, 'st_view_reports' ) || ! tutor_utils()->is_enrolled( st_course_id(), $uid ) ) {
			wp_die( 'Only the number of an enrolled learner can be changed here.', 403 );
		}
		$new   = st_phone_clean( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
		$old   = (string) get_user_meta( $uid, '_st_phone', true );
		$other = $new ? get_users( array( 'meta_key' => '_st_phone', 'meta_value' => $new, 'exclude' => array( $uid ), 'number' => 1 ) ) : array(); // phpcs:ignore
		if ( ! $new ) {
			$say = array( 'bad' => true, 'title' => 'Number not changed', 'text' => 'That cellphone number does not look right. Example: 081 123 4567.' );
		} elseif ( $other ) {
			$say = array( 'bad' => true, 'title' => 'Number not changed', 'text' => $other[0]->display_name . ' already uses ' . st_phone_show( $new ) . '.' );
		} elseif ( $new === $old ) {
			$say = array( 'title' => 'Nothing to change', 'text' => $user->display_name . ' already has this number.' );
		} else {
			update_user_meta( $uid, '_st_phone', $new );
			$say = array(
				'user'  => $uid,
				'title' => 'New number for ' . $user->display_name,
				'text'  => 'Log in with ' . st_phone_show( $new ) . ' from now on. The password and all progress stay the same.' . ( $old ? ' The old number no longer works.' : '' ),
				'tell'  => 'Hello ' . $user->first_name . ', from now on log in to SAFE TRADE with this number: ' . st_phone_show( $new ) . '. Your password stays the same.' . "\n" . st_learning_url(),
			);
		}
		st_staff_say( $say );
		wp_safe_redirect( st_staff_url( 'st-learner-' . $uid ) );
		exit;
	}
);

// A new password for a learner who forgot it and has no email address.
add_action(
	'admin_post_st_new_password',
	function () {
		$uid = absint( $_POST['learner'] ?? 0 );
		if ( ! current_user_can( 'st_enrol_learners' ) ) {
			wp_die( 'Sorry, you are not allowed to do that.', 403 );
		}
		check_admin_referer( 'st_new_password_' . $uid, 'st_nonce' );
		$user = get_userdata( $uid );
		// Learners only: never an account that can do more than learn.
		if ( ! $user || array( 'subscriber' ) !== array_values( $user->roles ) || user_can( $user, 'st_view_reports' ) || ! tutor_utils()->is_enrolled( st_course_id(), $uid ) ) {
			wp_die( 'Only the password of an enrolled learner can be changed here.', 403 );
		}
		$pass = st_easy_password();
		wp_set_password( $pass, $uid );
		st_staff_say( array( 'user' => $uid, 'pass' => $pass, 'title' => 'New password for ' . $user->display_name, 'text' => 'The old password no longer works.' ) );
		wp_safe_redirect( st_staff_url( 'st-learners' ) );
		exit;
	}
);
