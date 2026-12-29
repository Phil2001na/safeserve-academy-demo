<?php
/**
 * Plugin Name: SAFE TRADE Course Rules
 * Description: One meaning of "done" for learners, staff reports and the export; one home for learners (My learning); quiz results that explain the answers. Uses Tutor LMS hooks only, no Tutor file is edited.
 * Author: Cantex Digital Marketing Solutions
 * Version: 1.0
 */

defined( 'ABSPATH' ) || exit;

/* =========================================================================
 * 1. What counts as done
 *    Lesson: marked complete. Quiz: passed. Assignment: marked at or above the pass mark.
 * ====================================================================== */

/** The submission that decides an assignment: the newest passed one, or else the newest one. $subs is newest first. */
function st_deciding_submission( $subs ) {
	foreach ( $subs as $sub ) {
		if ( in_array( st_assessment( $sub )['key'], array( 'passed', 'marked' ), true ) ) {
			return $sub;
		}
	}
	return $subs[0] ?? null;
}

/**
 * Every activity of one learner. state is done, todo, failed (quiz), awaiting or resubmit (assignment).
 * This is the only place progress is worked out. My learning, the course page, staff reports and the CSV all read it.
 */
function st_progress_of( $uid, $course_id = 0 ) {
	global $wpdb;
	$course_id = $course_id ? $course_id : st_course_id();
	$out       = array( 'items' => array(), 'done' => 0, 'total' => 0, 'awaiting' => 0, 'percent' => 0, 'started' => false );
	$best      = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT quiz_id, total_marks, earned_marks FROM {$wpdb->prefix}tutor_quiz_attempts WHERE user_id = %d AND course_id = %d AND attempt_status != 'attempt_started'", $uid, $course_id ) ) as $a ) {
		$best[ $a->quiz_id ] = max( $best[ $a->quiz_id ] ?? 0, $a->total_marks > 0 ? 100 * $a->earned_marks / $a->total_marks : 0 );
	}
	$subs = array();
	foreach ( st_submissions( array( 'user' => $uid ) ) as $sub ) {
		$subs[ (int) get_post_meta( $sub->ID, '_st_lesson', true ) ][] = $sub;
	}
	foreach ( st_modules( $course_id ) as $m ) {
		foreach ( array( 'lessons', 'quizzes', 'assignments' ) as $type ) {
			foreach ( $m[ $type ] as $id ) {
				$it = array( 'id' => $id, 'type' => $type, 'module' => $m['n'], 'state' => 'todo', 'score' => null, 'sub' => null, 'assess' => null );
				if ( 'lessons' === $type ) {
					$it['state'] = get_user_meta( $uid, '_tutor_completed_lesson_id_' . $id, true ) ? 'done' : 'todo';
				} elseif ( 'quizzes' === $type && isset( $best[ $id ] ) ) {
					$it['score'] = (int) round( $best[ $id ] );
					$it['state'] = $best[ $id ] >= st_quiz_pass( $id ) ? 'done' : 'failed';
				} elseif ( 'assignments' === $type && ! empty( $subs[ $id ] ) ) {
					$it['sub']    = st_deciding_submission( $subs[ $id ] );
					$it['assess'] = st_assessment( $it['sub'] );
					$it['state']  = in_array( $it['assess']['key'], array( 'passed', 'marked' ), true ) ? 'done' : $it['assess']['key'];
				}
				++$out['total'];
				$out['done']     += 'done' === $it['state'] ? 1 : 0;
				$out['awaiting'] += 'awaiting' === $it['state'] ? 1 : 0;
				$out['started']   = $out['started'] || 'todo' !== $it['state'];
				$out['items'][ $id ] = $it;
			}
		}
	}
	if ( $out['total'] ) {
		// Never round up to 100 while something is still open.
		$out['percent'] = $out['done'] === $out['total'] ? 100 : min( 99, (int) round( 100 * $out['done'] / $out['total'] ) );
	}
	return $out;
}

/** Pass mark of a quiz, in percent. */
function st_quiz_pass( $quiz_id ) {
	return (float) tutor_utils()->get_quiz_option( $quiz_id, 'passing_grade', 0 );
}

/** What to do next: work sent back first, then the first activity that is not done and not waiting for staff. */
function st_next_step( $progress ) {
	$next = null;
	foreach ( $progress['items'] as $it ) {
		if ( 'resubmit' === $it['state'] ) {
			return $it;
		}
		if ( ! $next && in_array( $it['state'], array( 'todo', 'failed' ), true ) ) {
			$next = $it;
		}
	}
	return $next;
}

function st_step_url( $it ) {
	return $it ? get_permalink( $it['id'] ) . ( 'resubmit' === $it['state'] ? '#st-assign' : '' ) : st_learning_url();
}

// Tutor's own percentage (course page, lesson list, its reports) becomes ours.
add_filter(
	'tutor_course_completed_percent',
	function ( $result, $course_id, $user_id, $get_stats ) {
		if ( (int) $course_id !== st_course_id() || ! $user_id ) {
			return $result;
		}
		$p = st_progress_of( $user_id, $course_id );
		return $get_stats ? array( 'completed_percent' => $p['percent'], 'completed_count' => $p['done'], 'total_count' => $p['total'] ) : $p['percent'];
	},
	99,
	4
);

/**
 * Tutor ticks an assignment page when its "lesson complete" record exists. Keep that record true to the mark,
 * and keep Tutor's "course completed" record true to the whole course.
 */
function st_sync_learner( $uid ) {
	$course = st_course_id();
	$p      = st_progress_of( $uid, $course );
	foreach ( $p['items'] as $id => $it ) {
		if ( 'assignments' !== $it['type'] ) {
			continue;
		}
		$key = '_tutor_completed_lesson_id_' . $id;
		if ( 'done' !== $it['state'] ) {
			delete_user_meta( $uid, $key );
		} elseif ( ! get_user_meta( $uid, $key, true ) ) {
			update_user_meta( $uid, $key, tutor_time() );
		}
	}
	$finished = tutor_utils()->is_completed_course( $course, $uid, false );
	if ( 100 === $p['percent'] && ! $finished ) {
		\Tutor\Models\CourseModel::mark_course_as_completed( $course, $uid );
	} elseif ( 100 !== $p['percent'] && $finished ) {
		foreach ( get_comments( array( 'type' => 'course_completed', 'post_id' => $course, 'user_id' => $uid, 'status' => 'any' ) ) as $c ) {
			wp_delete_comment( $c->comment_ID, true );
		}
	}
	return $p;
}

/** What to open after a lesson: the first unfinished thing in the same module, or else the learner's next step. */
function st_after_lesson( $uid, $lesson_id ) {
	$p    = st_progress_of( $uid );
	$here = $p['items'][ $lesson_id ]['module'] ?? 0;
	foreach ( $p['items'] as $it ) {
		if ( $it['module'] === $here && $it['id'] !== $lesson_id && in_array( $it['state'], array( 'todo', 'failed', 'resubmit' ), true ) ) {
			return $it;
		}
	}
	return st_next_step( $p );
}
add_action(
	'tutor_lesson_completed_after',
	function ( $lesson_id, $uid ) {
		if ( 'tutor_complete_lesson' !== ( $_POST['tutor_action'] ?? '' ) || wp_doing_ajax() || headers_sent() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$next = st_after_lesson( $uid, (int) $lesson_id );
		wp_safe_redirect( $next ? st_step_url( $next ) : st_learning_url() );
		exit;
	},
	999,
	2
);

// "Mark as Complete" stays on lessons. An assignment is completed by staff marking it, never by a button.
add_filter(
	'tutor_validate_lesson_complete',
	function ( $ok, $user_id, $lesson_id ) {
		return get_post_meta( $lesson_id, '_st_assignment', true ) ? false : $ok;
	},
	10,
	3
);
add_filter(
	'tutor_learning_area_lesson_mark_as_complete',
	function ( $html ) {
		if ( ! get_post_meta( get_the_ID(), '_st_assignment', true ) ) {
			// One button that finishes the lesson and opens what comes next. "Next" beside it left lessons uncounted.
			$next = st_after_lesson( get_current_user_id(), get_the_ID() );
			return str_replace(
				array( 'class="tutor-mb-none"', '>' . "\n" . '					Mark as Complete' ),
				array( 'class="tutor-mb-none' . ( false === strpos( $html, 'disabled' ) ? ' st-lesson-done' : '' ) . '"', '>' . "\n" . '					' . ( $next && 'quizzes' === $next['type'] ? 'Done, go to the quiz' : 'Done, go on' ) ),
				$html
			);
		}
		$it = st_progress_of( get_current_user_id() )['items'][ get_the_ID() ] ?? null;
		if ( ! $it ) {
			return '';
		}
		if ( 'done' === $it['state'] ) {
			return '<span class="st-foot-state">Passed &#10003;</span>';
		}
		if ( 'awaiting' === $it['state'] ) {
			return '<span class="st-foot-state">Awaiting review</span>';
		}
		return '<a class="st-foot-state" href="#st-assign">' . ( 'resubmit' === $it['state'] ? 'Upload again' : 'Upload your work' ) . '</a>';
	}
);

// The course is completed by finishing it, so the "Complete Course" button and its error are gone.
add_filter( 'tutor_course/single/complete_form', '__return_empty_string' );
add_filter(
	'tutor_user_can_complete_course',
	function ( $can, $user_id, $course_id ) {
		return (int) $course_id === st_course_id() ? 100 === st_progress_of( $user_id, $course_id )['percent'] : $can;
	},
	10,
	3
);
add_action(
	'template_redirect',
	function () {
		if ( ! function_exists( 'tutor' ) || ! is_user_logged_in() || ! ( st_is_learning_page() || is_singular( array( tutor()->course_post_type, tutor()->lesson_post_type, tutor()->quiz_post_type ) ) ) ) {
			return;
		}
		if ( tutor_utils()->is_enrolled( st_course_id(), get_current_user_id() ) ) {
			st_sync_learner( get_current_user_id() );
		}
	},
	5
);

// The button on the course page opens the same next step as My learning.
add_filter(
	'tutor_course/single/start/button',
	function ( $html, $course_id ) {
		if ( (int) $course_id !== st_course_id() || ! tutor_utils()->is_enrolled( $course_id, get_current_user_id() ) ) {
			return $html;
		}
		$p    = st_progress_of( get_current_user_id(), $course_id );
		$next = st_next_step( $p );
		$text = $next ? ( $p['started'] ? 'Continue learning' : 'Start learning' ) : 'Open My learning';
		return '<a class="tutor-btn tutor-btn-block tutor-btn-primary tutor-mt-20" href="' . esc_url( st_step_url( $next ) ) . '">' . $text . '</a>'
			. ( $p['awaiting'] ? '<p class="st-small">' . (int) $p['awaiting'] . ( 1 === $p['awaiting'] ? ' assignment is' : ' assignments are' ) . ' awaiting review.</p>' : '' );
	},
	10,
	2
);

// Lesson list beside a lesson: say what an assignment or a quiz is waiting for.
add_filter(
	'get_tutor_load_template_variables',
	function ( $vars ) {
		if ( ! isset( $vars['type_label'], $vars['icon'], $vars['item'] ) || ! $vars['item'] instanceof WP_Post || ! is_user_logged_in() || ! class_exists( '\TUTOR\Icon' ) ) {
			return $vars;
		}
		static $items = null;
		$items        = $items ?? st_progress_of( get_current_user_id() )['items'];
		$it           = $items[ $vars['item']->ID ] ?? null;
		if ( ! $it || 'lessons' === $it['type'] ) {
			return $vars;
		}
		$words = array( 'done' => 'passed', 'failed' => 'not passed yet', 'awaiting' => 'awaiting review', 'resubmit' => 'please upload again' );
		$icons = array( 'done' => \TUTOR\Icon::COMPLETED_COLORIZE, 'failed' => \TUTOR\Icon::CROSS_COLORIZE, 'awaiting' => \TUTOR\Icon::INFO_COLORIZE, 'resubmit' => \TUTOR\Icon::CROSS_COLORIZE );
		$vars['type_label'] = ( 'quizzes' === $it['type'] ? 'Quiz' : 'Assignment' ) . ( isset( $words[ $it['state'] ] ) ? ': ' . $words[ $it['state'] ] : '' );
		$vars['icon']       = $icons[ $it['state'] ] ?? $vars['icon'];
		return $vars;
	}
);

/* =========================================================================
 * 2. One home: My learning
 * ====================================================================== */

/** People who build courses keep Tutor's dashboard. Everyone else has one home. */
function st_keeps_tutor_dashboard() {
	return current_user_can( 'manage_options' ) || ( function_exists( 'tutor' ) && current_user_can( tutor()->instructor_role ) );
}

function st_home_for( $user ) {
	return user_can( $user, 'st_view_reports' ) ? home_url( '/staff-area/' ) : st_learning_url();
}

/** The SAFE TRADE page: the course introduction for visitors, My learning for a learner who is logged in. */
function st_learning_url( $view = '' ) {
	$url = home_url( '/safe-trade/' );
	return $view ? add_query_arg( 'learning', $view, $url ) : $url;
}
function st_is_learning_page() {
	return is_page( 'safe-trade' );
}

// Learners who open the site address go straight to My learning. "Meno home" in their menu still opens Meno's own page.
add_action(
	'template_redirect',
	function () {
		if ( ! is_front_page() || ! is_user_logged_in() ) {
			return;
		}
		$view = sanitize_key( $_GET['learning'] ?? '' ); // phpcs:ignore
		if ( $view ) { // Links from before My learning moved.
			$to = add_query_arg( array_filter( array( 'st_pw' => sanitize_key( $_GET['st_pw'] ?? '' ) ) ), st_learning_url( $view ) ); // phpcs:ignore
		} elseif ( ! current_user_can( 'st_view_reports' ) && ! st_keeps_tutor_dashboard() && 'home' !== ( $_GET['view'] ?? '' ) ) { // phpcs:ignore
			$to = st_learning_url();
		} else {
			return;
		}
		nocache_headers();
		wp_safe_redirect( $to );
		exit;
	},
	1
);

add_filter(
	'tutor_dashboard_url',
	function ( $url, $sub = '' ) {
		if ( is_admin() || st_keeps_tutor_dashboard() ) {
			return $url;
		}
		return 'retrieve-password' === trim( (string) $sub, '/' ) ? wp_lostpassword_url() : st_learning_url();
	},
	99,
	2
);
add_filter( 'tutor_lostpassword_url', function () { return wp_lostpassword_url(); }, 99 );

add_action(
	'template_redirect',
	function () {
		if ( ! function_exists( 'tutor_utils' ) || st_keeps_tutor_dashboard() ) {
			return;
		}
		$signup = array_filter( array( (int) tutor_utils()->get_option( 'student_register_page' ), (int) tutor_utils()->get_option( 'instructor_register_page' ) ) );
		$is_out = $signup && is_page( $signup ) && ! get_option( 'users_can_register' );
		// Any address under the dashboard, also ones WordPress no longer knows.
		$dash = (string) get_post_field( 'post_name', (int) tutor_utils()->get_option( 'tutor_dashboard_page_id' ) );
		$path = explode( '/', trim( (string) $GLOBALS['wp']->request, '/' ) );
		if ( ! $is_out && ( '' === $dash || $path[0] !== $dash ) ) {
			return;
		}
		$sub = $path[1] ?? '';
		if ( 'logout' === $sub ) {
			return;
		}
		if ( 'retrieve-password' === $sub && ! is_user_logged_in() ) {
			$to = wp_lostpassword_url();
		} else {
			$to = is_user_logged_in() ? st_home_for( wp_get_current_user() ) : wp_login_url( st_learning_url() );
		}
		wp_safe_redirect( $to );
		exit;
	},
	1
);

// After logging in: learners land on My learning, staff on the staff area.
add_filter(
	'login_redirect',
	function ( $to, $asked, $user ) {
		if ( ! $user instanceof WP_User || user_can( $user, 'manage_options' ) ) {
			return $to;
		}
		$asked = (string) $asked;
		$plain = '' === $asked || 0 === strpos( $asked, admin_url() ) || in_array( untrailingslashit( $asked ), array( untrailingslashit( home_url() ), untrailingslashit( st_learning_url() ) ), true );
		return $plain ? st_home_for( $user ) : $to;
	},
	99,
	3
);
add_action(
	'admin_init',
	function () {
		global $pagenow;
		if ( ! wp_doing_ajax() && 'admin-post.php' !== $pagenow && is_user_logged_in() && ! current_user_can( 'edit_posts' ) && ! current_user_can( 'st_view_reports' ) && ! st_keeps_tutor_dashboard() ) {
			wp_safe_redirect( st_learning_url() );
			exit;
		}
	},
	1
);

// Menu: Log in for guests; My account and Log out for everyone who is logged in.
add_filter(
	'wp_nav_menu_objects',
	function ( $items ) {
		$account = st_learning_url( 'account' );
		$learner = is_user_logged_in() && ! current_user_can( 'st_view_reports' ) && ! st_keeps_tutor_dashboard();
		$items   = array_filter(
			$items,
			function ( $item ) use ( $learner ) {
				// Learners get the course itself. Staff get their own pages instead of the introduction to the course.
				return $learner || ! ( 'Course' === $item->title || ( 'About' === $item->title && is_user_logged_in() ) );
			}
		);
		$last    = null;
		foreach ( $items as $item ) {
			if ( $learner && 'SAFE TRADE' === $item->title ) {
				$item->title      = 'My learning';
				$item->menu_order = 0;
			} elseif ( $learner && untrailingslashit( $item->url ) === untrailingslashit( home_url() ) ) {
				$item->title      = 'Meno home';
				$item->url        = home_url( '/?view=home' );
				$item->menu_order = 90;
			}
			if ( untrailingslashit( $item->url ) === untrailingslashit( $account ) ) {
				if ( is_user_logged_in() ) {
					$last          = clone $item;
					$is_here       = st_is_learning_page() && 'account' === sanitize_key( $_GET['learning'] ?? '' ); // phpcs:ignore
					$item->classes = array_diff( (array) $item->classes, array( 'current-menu-item' ) );
					if ( $is_here ) {
						$item->classes[] = 'current-menu-item';
					}
				} else {
					$item->title      = 'Log in';
					$item->menu_order = 95;
					$item->url   = wp_login_url( st_learning_url() );
				}
			}
		}
		if ( $last && ! current_user_can( 'manage_options' ) ) {
			$last->ID         = 999999;
			$last->db_id      = 999999;
			$last->title      = 'Log out';
			$last->url        = wp_logout_url( home_url( '/' ) );
			$last->classes    = array( 'menu-item', 'st-logout' );
			$last->menu_order = 99;
			$items[]          = $last;
		}
		usort( $items, function ( $a, $b ) { return $a->menu_order <=> $b->menu_order; } );
		return $items;
	},
	20
);

// No Discussions, Announcements or reviews: Meno staff have no place to answer them.
add_filter( 'tutor_course/single/nav_items', function ( $items ) { return array_diff_key( $items, array_flip( array( 'questions', 'announcements', 'reviews' ) ) ); }, 1000 );
add_filter( 'tutor_learning_area_sub_page_menu_items', function ( $items ) { return array_diff_key( $items, array_flip( array( 'qna', 'announcements', 'reviews' ) ) ); }, 99 );

/** My account: name, password and log out, in the same page and style as My learning. */
function st_account_page() {
	$user = wp_get_current_user();
	$biz  = get_user_meta( $user->ID, '_st_business', true );
	$errs = array(
		'current' => 'The current password is not right. Please try again.',
		'short'   => 'Please choose a new password with at least 8 characters.',
	);
	$err  = $errs[ sanitize_key( $_GET['st_pw'] ?? '' ) ] ?? ''; // phpcs:ignore
	$home = st_home_for( $user );
	ob_start();
	?>
	<div class="academy">
	  <header class="ac-head"><div><small>SAFE TRADE &nbsp; / &nbsp; My account</small><h1><?php echo esc_html( $user->display_name ); ?></h1></div></header>
	  <p class="ac-lead">Username: <strong><?php echo esc_html( $user->user_login ); ?></strong><?php foreach ( array_filter( array( 'Cellphone' => st_phone_show( get_user_meta( $user->ID, '_st_phone', true ) ), 'Email' => $user->user_email ) ) as $k => $v ) : ?><br><?php echo $k; // phpcs:ignore ?>: <strong><?php echo esc_html( $v ); ?></strong><?php endforeach; ?><?php if ( $biz ) : ?><br><?php echo esc_html( $biz ); ?><?php endif; ?></p>
	  <p class="ac-acct"><a class="st-btn" href="<?php echo esc_url( $home ); ?>"><?php echo st_learning_url() === $home ? 'Back to My learning' : 'Open the staff area'; ?></a>
	  <a class="st-btn st-btn--light" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Log out</a></p>
	  <h2 id="st-pw">Change your password</h2>
	  <?php if ( $err ) : ?><p class="st-err" role="alert"><?php echo esc_html( $err ); ?></p><?php endif; ?>
	  <?php if ( 'saved' === ( $_GET['st_pw'] ?? '' ) ) : // phpcs:ignore ?><p class="st-ok" role="status">Your new password is saved.</p><?php endif; ?>
	  <form class="st-form-grid" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="st_password"><?php wp_nonce_field( 'st_password', 'st_nonce' ); ?>
		<label>Current password <input type="password" name="current" autocomplete="current-password" required></label>
		<label>New password (8 characters or more) <input type="password" name="new" autocomplete="new-password" minlength="8" required></label>
		<p><button type="submit" class="st-btn">Save new password</button></p>
	  </form>
	  <p class="st-small">Is something here wrong? Ask Meno&#8217;s team to correct it.</p>
	</div>
	<?php
	return ob_get_clean();
}
add_action(
	'admin_post_st_password',
	function () {
		check_admin_referer( 'st_password', 'st_nonce' );
		$user = wp_get_current_user();
		$new  = (string) wp_unslash( $_POST['new'] ?? '' ); // phpcs:ignore
		$say  = 'saved';
		if ( ! wp_check_password( (string) wp_unslash( $_POST['current'] ?? '' ), $user->user_pass, $user->ID ) ) { // phpcs:ignore
			$say = 'current';
		} elseif ( strlen( $new ) < 8 ) {
			$say = 'short';
		} else {
			// Also logs out other phones and browsers that used the old password.
			wp_set_password( $new, $user->ID );
			wp_set_auth_cookie( $user->ID, true );
		}
		wp_safe_redirect( add_query_arg( 'st_pw', $say, st_learning_url( 'account' ) ) . '#st-pw' );
		exit;
	}
);

/* =========================================================================
 * 3. Quiz results that teach
 * ====================================================================== */

/** Right answers, questions and how many are needed, for one attempt. */
function st_attempt_facts( $attempt ) {
	$total = max( 1, (int) $attempt->total_questions );
	$pass  = st_quiz_pass( $attempt->quiz_id );
	$right = 0;
	foreach ( (array) \Tutor\Models\QuizModel::get_quiz_answers_by_attempt_id( (int) $attempt->attempt_id ) as $a ) {
		$right += (int) $a->is_correct ? 1 : 0;
	}
	$pct = $attempt->total_marks > 0 ? 100 * $attempt->earned_marks / $attempt->total_marks : 0;
	return array( 'right' => $right, 'total' => $total, 'need' => (int) ceil( $total * $pass / 100 ), 'passed' => $pct >= $pass );
}

/** Finished attempts of the current learner, newest first. */
function st_my_attempts( $quiz_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}tutor_quiz_attempts WHERE user_id = %d AND quiz_id = %d AND attempt_status != 'attempt_started' ORDER BY attempt_id DESC", get_current_user_id(), $quiz_id ) );
}

function st_try_again_button( $quiz_id, $class = 'st-btn', $label = 'Try again' ) {
	return '<form method="post" action="' . esc_url( get_permalink( $quiz_id ) ) . '">' . wp_nonce_field( tutor()->nonce_action, tutor()->nonce, false, false )
		. '<input type="hidden" name="tutor_action" value="tutor_start_quiz"><input type="hidden" name="quiz_id" value="' . (int) $quiz_id . '"><button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
}

/** Main and second button under a result: try again after a fail, carry on after a pass. */
function st_result_actions( $quiz_id, $passed ) {
	$p = st_progress_of( get_current_user_id() );
	if ( 'done' === ( $p['items'][ $quiz_id ]['state'] ?? '' ) ) {
		$next  = st_next_step( $p );
		$names = array( 'lessons' => 'lesson', 'quizzes' => 'quiz', 'assignments' => 'assignment' );
		return '<a class="st-btn" href="' . esc_url( st_step_url( $next ) ) . '">' . ( $next ? 'Next: Module ' . (int) $next['module'] . ' ' . $names[ $next['type'] ] : 'Back to My learning' ) . '</a>'
			. st_try_again_button( $quiz_id, 'st-btn st-btn--light', $passed ? 'Take it again' : 'Try again' );
	}
	$lesson = 0;
	foreach ( st_modules() as $m ) {
		if ( in_array( (int) $quiz_id, $m['quizzes'], true ) ) {
			$lesson = (int) ( $m['lessons'][0] ?? 0 );
		}
	}
	return st_try_again_button( $quiz_id ) . ( $lesson ? '<a class="st-btn st-btn--light" href="' . esc_url( get_permalink( $lesson ) ) . '">Read the lesson</a>' : '' );
}

/** "3 of 5 right. You need 4 to pass." */
function st_result_box( $attempt, $hint ) {
	$f      = st_attempt_facts( $attempt );
	$before = ! $f['passed'] && 'done' === ( st_progress_of( get_current_user_id() )['items'][ $attempt->quiz_id ]['state'] ?? '' );
	$text   = $f['passed'] ? 'Well done. You needed ' . $f['need'] . ' to pass.' : 'You need ' . $f['need'] . ' to pass.' . ( $before ? ' You already passed this quiz, so your pass is safe.' : '' );
	return '<div class="st-result' . ( $f['passed'] ? ' is-pass' : '' ) . '"><span class="st-result__tag">' . ( $f['passed'] ? '&#10003; Passed' : 'Not passed yet' ) . '</span>'
		. '<strong>' . $f['right'] . ' of ' . $f['total'] . ' right</strong><p>' . esc_html( $text . ( $hint ? ' ' . $hint : '' ) ) . '</p></div>';
}

// Quiz page once there is a result: the result, one clear button, earlier tries.
add_filter(
	'tutor_learning_area_content',
	function ( $html ) {
		if ( ! is_singular( tutor()->quiz_post_type ) || false === strpos( (string) $html, 'tutor-quiz-intro' ) || ! is_user_logged_in() ) {
			return $html;
		}
		$quiz_id  = get_queried_object_id();
		$attempts = st_my_attempts( $quiz_id );
		if ( ! $attempts ) {
			return $html;
		}
		$url = function ( $a ) use ( $quiz_id ) {
			return add_query_arg( array( 'action' => 'view_details', 'attempt_id' => (int) $a->attempt_id ), get_permalink( $quiz_id ) );
		};
		$out = '<div class="st-quiz"><h3>' . esc_html( get_the_title( $quiz_id ) ) . '</h3>' . st_result_box( $attempts[0], '' )
			. '<p class="st-quiz__why"><a href="' . esc_url( $url( $attempts[0] ) ) . '">See the answers and why</a></p>'
			. '<div class="st-quiz__do">' . st_result_actions( $quiz_id, st_attempt_facts( $attempts[0] )['passed'] ) . '</div>';
		if ( count( $attempts ) > 1 ) {
			$out .= '<h4>Earlier tries</h4><ul class="st-tries">';
			foreach ( array_slice( $attempts, 1, 5 ) as $a ) {
				$f    = st_attempt_facts( $a );
				$out .= '<li><a href="' . esc_url( $url( $a ) ) . '"><span>' . esc_html( wp_date( 'j M, H:i', st_site_mysql_to_ts( $a->attempt_ended_at ) ) ) . '</span><span>' . $f['right'] . ' of ' . $f['total'] . ' right</span></a></li>';
			}
			$out .= '</ul>';
		}
		return $out . '</div>';
	}
);

// Answers page: our result box in place of the mark table.
add_filter(
	'should_tutor_load_template',
	function ( $load, $template, $vars ) {
		if ( 'shared.components.quiz.attempt-details.summary' !== $template || ! is_singular( tutor()->quiz_post_type ) || ! empty( $vars['is_instructor_review'] ) || (int) ( $vars['attempt_data']->user_id ?? 0 ) !== get_current_user_id() ) {
			return $load;
		}
		echo '<div class="st-quiz st-quiz--answers"><h3>' . esc_html( get_the_title( $vars['attempt_data']->quiz_id ) ) . '</h3>' . st_result_box( $vars['attempt_data'], 'Read why under each question.' ) . '</div>'; // phpcs:ignore
		return false;
	},
	10,
	3
);

// The explanation written for every question, under its answer.
add_action(
	'tutor_quiz_attempt_details_after_question_template',
	function ( $question ) {
		$why = trim( wp_strip_all_tags( stripslashes( (string) ( $question->answer_explanation ?? '' ) ) ) );
		if ( '' !== $why ) {
			echo '<p class="st-why' . ( (int) ( $question->is_correct ?? 0 ) ? '' : ' is-wrong' ) . '"><strong>Why:</strong> ' . esc_html( $why ) . '</p>';
		}
	}
);

// Small changes inside three Tutor templates that have no hook of their own.
function st_template_edit( $template, $html ) {
	if ( 'learning-area.quiz.attempt' === $template ) {
		// Shown right after sending, before the score is known: no tick, no "Submitted" that reads like a pass.
		$html = preg_replace( '#(<div class="tutor-quiz-result-modal-icon">).*?</svg>\s*(</div>)#s', '$1$2', $html ) ?? $html;
		return str_replace(
			array( 'Quiz Submitted', 'Your answers are locked in. Ready to check your score?', 'View Results' ),
			array( 'Your answers are in', 'See what you got right, and why.', 'See my result' ),
			$html
		);
	}
	if ( 'shared.components.quiz.attempt-details' === $template && is_singular( tutor()->quiz_post_type ) ) {
		$attempt = tutor_utils()->get_attempt( absint( $_GET['attempt_id'] ?? 0 ) ); // phpcs:ignore
		if ( ! $attempt || (int) $attempt->user_id !== get_current_user_id() ) {
			return $html;
		}
		$foot = '<div class="tutor-quiz-summary-footer"><div class="tutor-quiz-summary-footer-inner st-quiz__do">' . st_result_actions( (int) $attempt->quiz_id, st_attempt_facts( $attempt )['passed'] ) . '</div></div></div>';
		$cut  = strrpos( $html, '<div class="tutor-quiz-summary-footer">' );
		if ( false === $cut ) {
			$cut = strrpos( $html, '</div>' ); // Last quiz of the course: Tutor prints no footer.
		}
		return false === $cut ? $html : substr( $html, 0, $cut ) . $foot;
	}
	if ( 'learning-area.components.sidebar' === $template && is_user_logged_in() ) {
		// Module circles count any quiz attempt. Show passed activities instead.
		$mods = array();
		foreach ( st_progress_of( get_current_user_id() )['items'] as $it ) {
			$mods[ $it['module'] ]['all']  = ( $mods[ $it['module'] ]['all'] ?? 0 ) + 1;
			$mods[ $it['module'] ]['done'] = ( $mods[ $it['module'] ]['done'] ?? 0 ) + ( 'done' === $it['state'] ? 1 : 0 );
		}
		$n = 0;
		return preg_replace_callback(
			'#<div class="tutor-learning-nav-header-progress">.*?(?=<div class="tutor-learning-nav-header-title")#s',
			function () use ( &$n, $mods ) {
				$m = $mods[ ++$n ] ?? array( 'done' => 0, 'all' => 0 );
				return '<div class="tutor-learning-nav-header-progress st-count" aria-label="' . $m['done'] . ' of ' . $m['all'] . ' done">' . $m['done'] . '/' . $m['all'] . '</div>';
			},
			$html
		) ?? $html;
	}
	return $html;
}
add_action( 'tutor_load_template_before', function ( $t ) { if ( in_array( $t, array( 'learning-area.quiz.attempt', 'shared.components.quiz.attempt-details', 'learning-area.components.sidebar' ), true ) ) { ob_start(); } }, 99 );
add_action( 'tutor_load_template_after', function ( $t ) { if ( in_array( $t, array( 'learning-area.quiz.attempt', 'shared.components.quiz.attempt-details', 'learning-area.components.sidebar' ), true ) ) { echo st_template_edit( $t, (string) ob_get_clean() ); } }, 1 ); // phpcs:ignore

add_filter(
	'gettext_tutor',
	function ( $translation, $text ) {
		$ours = array(
			'Back to dashboard' => 'Back to My learning',
			'Quiz Summary'      => 'Your result',
			'No Limit'          => 'As many as you need',
			'Total Attempts'    => 'Tries',
			'Passing Grade'     => 'To pass',
			'Course Info'       => 'About this course',
			'Exercise Files'    => 'Worksheet',
			'Question No: %s'   => 'Question %s',
		);
		return $ours[ $text ] ?? $translation;
	},
	20,
	2
);
