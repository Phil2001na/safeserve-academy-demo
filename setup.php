<?php
/**
 * SAFE TRADE learning platform: concept demo content setup.
 *
 * Concept demo prepared by Cantex Digital Marketing Solutions for Meno's SAFE TRADE application.
 * Builds the demo on a FRESH WordPress install with Tutor LMS (free) and the Astra theme active,
 * and with the SAFE TRADE Platform Tools must use plugin in place (mu-plugin/safe-trade-tools.php).
 *
 * Media (lesson videos, caption files, posters, staff training videos) are written by the
 * blueprint to wp-content/uploads/safe-trade-media/ before this script runs.
 *
 * Visible text rule: no dash or hyphen characters in any visible site text.
 */

defined( 'ABSPATH' ) || exit;

if ( get_option( 'safetrade_demo_installed' ) ) {
	echo "SAFE TRADE demo content already exists on this site. Nothing was changed.\n";
	return;
}
if ( ! function_exists( 'tutor' ) || ! function_exists( 'tutor_utils' ) ) {
	throw new Exception( 'Tutor LMS must be installed and active before running setup.php.' );
}

global $wpdb;
require_once ABSPATH . 'wp-admin/includes/post.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

if ( ! get_option( 'tutor_version' ) && class_exists( '\TUTOR\Tutor' ) && method_exists( '\TUTOR\Tutor', 'tutor_activate' ) ) {
	\TUTOR\Tutor::tutor_activate();
}

$ss_admin = get_user_by( 'login', 'admin' );
if ( ! $ss_admin ) {
	$ss_admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
	$ss_admin  = $ss_admins ? $ss_admins[0] : null;
}
if ( ! $ss_admin ) {
	throw new Exception( 'No administrator account found.' );
}
$ss_admin_id = (int) $ss_admin->ID;
wp_set_current_user( $ss_admin_id );

add_filter( 'tutor_enroll_data', function ( $data ) { $data['post_title'] = 'Course enrolment'; return $data; } );

// Real Unix time. The helpers turn it into the forms Tutor stores (site clock text, tutor_time()).
$ss_now = time();

/* -------------------------------------------------------------------------
 * 1. Helpers
 * ---------------------------------------------------------------------- */

/**
 * Insert a post or stop with a clear error.
 */
function safetrade_insert( array $args ) {
	$id = wp_insert_post( wp_slash( $args ), true );
	if ( is_wp_error( $id ) ) {
		throw new Exception( 'Could not create "' . ( $args['post_title'] ?? '' ) . '": ' . $id->get_error_message() );
	}
	return (int) $id;
}

/**
 * Build a simple one page A4 PDF (standard Helvetica fonts, no libraries).
 *
 * @param array $ops List of drawing operations:
 *                   array( 'text', x, y, size, bold, string, white )
 *                   array( 'box',  x, y, w, h )
 *                   array( 'line', x1, y1, x2, y2 )
 *                   array( 'fill', x, y, w, h, r, g, b )   colours 0 to 1
 * @return string PDF bytes.
 */
function safetrade_build_pdf( array $ops ) {
	$stream = '';
	foreach ( $ops as $op ) {
		switch ( $op[0] ) {
			case 'text':
				list( , $x, $y, $size, $bold, $str ) = $op;
				$white   = ! empty( $op[6] );
				$str     = str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $str );
				$str     = mb_convert_encoding( $str, 'Windows-1252', 'UTF-8' );
				$font    = $bold ? 'F2' : 'F1';
				$text    = "BT /{$font} {$size} Tf {$x} {$y} Td ({$str}) Tj ET";
				$stream .= ( $white ? "q 1 1 1 rg {$text} Q" : $text ) . "\n";
				break;
			case 'box':
				list( , $x, $y, $w, $h ) = $op;
				$stream                  .= "0.6 w {$x} {$y} {$w} {$h} re S\n";
				break;
			case 'line':
				list( , $x1, $y1, $x2, $y2 ) = $op;
				$stream                      .= "0.5 w {$x1} {$y1} m {$x2} {$y2} l S\n";
				break;
			case 'fill':
				list( , $x, $y, $w, $h, $r, $g, $b ) = $op;
				$stream                             .= "q {$r} {$g} {$b} rg {$x} {$y} {$w} {$h} re f Q\n";
				break;
		}
	}

	$objects   = array();
	$objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
	$objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
	$objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>';
	$objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
	$objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
	$objects[] = '<< /Length ' . strlen( $stream ) . " >>\nstream\n" . $stream . 'endstream';
	$objects[] = '<< /Title (' . ( $GLOBALS['st_pdf_title'] ?? 'SAFE TRADE worksheet' ) . ') /Author (Meno Safe & Sustainable Foods, SAFE TRADE) /Creator (Concept demo prepared by Cantex Digital Marketing Solutions) >>';

	$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
	$offsets = array();
	foreach ( $objects as $i => $body ) {
		$offsets[ $i + 1 ] = strlen( $pdf );
		$pdf              .= ( $i + 1 ) . " 0 obj\n" . $body . "\nendobj\n";
	}
	$xref = strlen( $pdf );
	$pdf .= 'xref' . "\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
	foreach ( $offsets as $off ) {
		$pdf .= sprintf( "%010d 00000 n \n", $off );
	}
	$pdf .= 'trailer' . "\n<< /Size " . ( count( $objects ) + 1 ) . ' /Root 1 0 R /Info ' . count( $objects ) . " 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
	return $pdf;
}

/**
 * Upload bytes to the media library. Returns attachment ID or 0.
 */
function safetrade_add_media( $filename, $bytes, $title, $parent_id = 0 ) {
	$upload = wp_upload_bits( $filename, null, $bytes );
	if ( ! empty( $upload['error'] ) ) {
		return 0;
	}
	$type = wp_check_filetype( $upload['file'] );
	$id   = wp_insert_attachment(
		array(
			'post_title'     => $title,
			'post_mime_type' => $type['type'],
			'post_status'    => 'inherit',
			'post_content'   => '',
		),
		$upload['file'],
		$parent_id,
		true
	);
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	return (int) $id;
}

/**
 * Default quiz settings, merged with Tutor's own defaults when available.
 */
function safetrade_quiz_option( $question_count, $passing_grade ) {
	$defaults = array();
	if ( class_exists( '\TUTOR\Quiz' ) && method_exists( '\TUTOR\Quiz', 'get_default_quiz_settings' ) ) {
		$defaults = \TUTOR\Quiz::get_default_quiz_settings();
	}
	return array_merge(
		$defaults,
		array(
			'time_limit'               => array(
				'time_type'  => 'minutes',
				'time_value' => 0,
			),
			// Tutor LMS 4 keys.
			'limit_attempts_allowed'   => '1',
			'enable_answer_reveal'     => '0',
			'enable_pagination'        => '0',
			// Tutor LMS 3 key (retry mode allows several attempts).
			'feedback_mode'            => 'retry',
			// 0 = no limit. A quiz has to be passed to finish the course, so a learner can never run out of tries.
			'attempts_allowed'         => 0,
			'passing_grade'            => $passing_grade,
			'max_questions_for_answer' => $question_count,
			'question_layout_view'     => 'single_question',
			'questions_order'          => 'sorting',
			'hide_quiz_time_display'   => 1,
			'pass_is_required'         => 0,
		)
	);
}

/**
 * Create a quiz with its questions. Returns array( quiz_id, questions ).
 * Each question: array( type, title, explanation, answers, correct_index )
 * type is 'multiple_choice' (one correct answer) or 'true_false'.
 */
function safetrade_create_quiz( $topic_id, $title, $intro, $menu_order, array $questions, $passing_grade ) {
	global $wpdb;

	$quiz_id = safetrade_insert(
		array(
			'post_type'    => tutor()->quiz_post_type,
			'post_title'   => $title,
			'post_content' => $intro,
			'post_status'  => 'publish',
			'post_author'  => get_current_user_id(),
			'post_parent'  => $topic_id,
			'menu_order'   => $menu_order,
		)
	);
	update_post_meta( $quiz_id, 'tutor_quiz_option', safetrade_quiz_option( count( $questions ), $passing_grade ) );

	$saved = array();
	foreach ( $questions as $q_index => $q ) {
		list( $type, $q_title, $explanation, $answers, $correct_index ) = $q;

		$settings = array(
			'question_type'               => $type,
			'answer_required'             => '1',
			'randomize_question'          => '0',
			'question_mark'               => 1,
			'show_question_mark'          => '0',
			'has_multiple_correct_answer' => '0',
		);

		$ok = $wpdb->insert(
			$wpdb->prefix . 'tutor_quiz_questions',
			array(
				'quiz_id'              => $quiz_id,
				'question_title'       => $q_title,
				'question_description' => '',
				'answer_explanation'   => $explanation,
				'question_type'        => $type,
				'question_mark'        => 1,
				'question_settings'    => maybe_serialize( $settings ),
				'question_order'       => $q_index + 1,
			)
		);
		if ( false === $ok ) {
			throw new Exception( 'Could not save a quiz question: ' . $wpdb->last_error );
		}
		$question_id = (int) $wpdb->insert_id;

		$answer_ids = array();
		foreach ( $answers as $a_index => $answer_title ) {
			$wpdb->insert(
				$wpdb->prefix . 'tutor_quiz_question_answers',
				array(
					'belongs_question_id'   => $question_id,
					'belongs_question_type' => $type,
					'answer_title'          => $answer_title,
					'is_correct'            => ( $a_index === $correct_index ) ? 1 : 0,
					'image_id'              => 0,
					'answer_two_gap_match'  => '',
					'answer_view_format'    => 'text',
					'answer_settings'       => null,
					'answer_order'          => $a_index + 1,
				)
			);
			$answer_ids[] = (int) $wpdb->insert_id;
		}

		$saved[] = array(
			'id'          => $question_id,
			'type'        => $type,
			'answer_ids'  => $answer_ids,
			'correct_idx' => $correct_index,
		);
	}

	return array( $quiz_id, $saved );
}

/**
 * Record a finished quiz attempt for a learner, the same way Tutor stores one.
 * $choices: answer index picked for each question, in order.
 */
function safetrade_record_attempt( $course_id, $quiz_id, array $questions, $user_id, array $choices, $ended_ts ) {
	global $wpdb;

	$option = (array) get_post_meta( $quiz_id, 'tutor_quiz_option', true );
	$option['time_limit']['time_limit_seconds'] = 0;

	$total  = count( $questions );
	$earned = 0;
	$rows   = array();
	foreach ( $questions as $i => $q ) {
		$picked     = $choices[ $i ];
		$answer_id  = $q['answer_ids'][ $picked ];
		$is_correct = ( $picked === $q['correct_idx'] );
		$earned    += $is_correct ? 1 : 0;
		$rows[]     = array(
			'question_id'   => $q['id'],
			// Tutor stores multiple choice answers as a serialized array of IDs,
			// and true or false answers as a single answer ID.
			'given_answer'  => ( 'multiple_choice' === $q['type'] ) ? maybe_serialize( array( (string) $answer_id ) ) : (string) $answer_id,
			'achieved_mark' => $is_correct ? 1 : 0,
			'is_correct'    => $is_correct ? 1 : 0,
		);
	}

	// Tutor stores attempt times as site clock text (Windhoek time), like date( 'Y-m-d H:i:s', tutor_time() ).
	$started = wp_date( 'Y-m-d H:i:s', $ended_ts - ( $GLOBALS['st_attempt_minutes'] ?? 6 ) * MINUTE_IN_SECONDS );
	$ended   = wp_date( 'Y-m-d H:i:s', $ended_ts );

	$attempt = array(
		'course_id'                => $course_id,
		'quiz_id'                  => $quiz_id,
		'user_id'                  => $user_id,
		'total_questions'          => $total,
		'total_answered_questions' => $total,
		'total_marks'              => $total,
		'earned_marks'             => $earned,
		'attempt_info'             => maybe_serialize( $option ),
		'attempt_status'           => 'attempt_ended',
		'attempt_ip'               => '127.0.0.1',
		'attempt_started_at'       => $started,
		'attempt_ended_at'         => $ended,
	);

	// The result column exists in Tutor LMS 3.7.1 and later.
	if ( defined( 'TUTOR_VERSION' ) && version_compare( TUTOR_VERSION, '3.7.1', '>=' ) ) {
		$attempt['result'] = ( ( $earned * 100 / $total ) >= (int) ( $option['passing_grade'] ?? 0 ) ) ? 'pass' : 'fail';
	}

	if ( false === $wpdb->insert( $wpdb->prefix . 'tutor_quiz_attempts', $attempt ) ) {
		throw new Exception( 'Could not save a quiz attempt: ' . $wpdb->last_error );
	}
	$attempt_id = (int) $wpdb->insert_id;

	foreach ( $rows as $row ) {
		$wpdb->insert(
			$wpdb->prefix . 'tutor_quiz_attempt_answers',
			array(
				'user_id'         => $user_id,
				'quiz_id'         => $quiz_id,
				'question_id'     => $row['question_id'],
				'quiz_attempt_id' => $attempt_id,
				'given_answer'    => $row['given_answer'],
				'question_mark'   => 1,
				'achieved_mark'   => $row['achieved_mark'],
				'minus_mark'      => 0,
				'is_correct'      => $row['is_correct'],
			)
		);
	}

	// Let Tutor recalculate the stored result with its own rules when it can.
	if ( class_exists( '\Tutor\Models\QuizModel' ) && method_exists( '\Tutor\Models\QuizModel', 'update_attempt_result' ) ) {
		\Tutor\Models\QuizModel::update_attempt_result( $attempt_id );
	}

	return $attempt_id;
}

/**
 * Mark a lesson complete for a learner at a given time.
 */
function safetrade_complete_lesson( $lesson_id, $user_id, $ts ) {
	if ( class_exists( '\Tutor\Models\LessonModel' ) && method_exists( '\Tutor\Models\LessonModel', 'mark_lesson_complete' ) ) {
		\Tutor\Models\LessonModel::mark_lesson_complete( $lesson_id, $user_id );
	} elseif ( method_exists( tutor_utils(), 'mark_lesson_complete' ) ) {
		tutor_utils()->mark_lesson_complete( $lesson_id, $user_id );
	}
	// Same meta key Tutor uses, in Tutor's form: tutor_time(), which is Unix time plus the site offset.
	update_user_meta( $user_id, '_tutor_completed_lesson_id_' . $lesson_id, $ts + wp_timezone()->getOffset( new DateTimeImmutable( '@' . $ts ) ) );
}

/**
 * Enrol a learner in a course. Returns the enrolment record ID.
 */
function safetrade_enrol( $course_id, $user_id, $ts ) {
	global $wpdb;
	if ( class_exists( '\Tutor\Models\EnrollmentModel' ) && method_exists( '\Tutor\Models\EnrollmentModel', 'do_enroll' ) ) {
		$enrol_id = \Tutor\Models\EnrollmentModel::do_enroll( $course_id, 0, $user_id );
	} else {
		$enrol_id = tutor_utils()->do_enroll( $course_id, 0, $user_id );
	}
	if ( ! $enrol_id ) {
		throw new Exception( 'Could not enrol user ' . $user_id . ' in the course.' );
	}
	// Backdate the enrolment so the dashboard shows a realistic timeline.
	$wpdb->update(
		$wpdb->posts,
		array(
			'post_date'     => wp_date( 'Y-m-d H:i:s', $ts ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $ts ),
			'post_status'   => 'completed',
		),
		array( 'ID' => $enrol_id )
	);
	clean_post_cache( $enrol_id );
	return (int) $enrol_id;
}


/* -------------------------------------------------------------------------
 * 2. Site settings
 * ---------------------------------------------------------------------- */

update_option( 'blogname', 'SAFE TRADE' );
update_option( 'blogdescription', 'Food safety training by Meno Safe & Sustainable Foods' );
update_option( 'timezone_string', 'Africa/Windhoek' );
update_option( 'date_format', 'j F Y' );
update_option( 'time_format', 'H:i' );
update_option( 'start_of_week', 1 );
// Meno's team creates the accounts, so nobody can sign up on their own.
update_option( 'users_can_register', 0 );
update_option( 'default_role', 'subscriber' );
update_option( 'default_comment_status', 'closed' );

foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page' ) as $slug => $type ) {
	$p = get_page_by_path( $slug, OBJECT, $type );
	if ( $p ) {
		wp_delete_post( $p->ID, true );
	}
}
$ss_privacy = get_post( (int) get_option( 'wp_page_for_privacy_policy' ) );
if ( $ss_privacy && 'draft' === $ss_privacy->post_status ) {
	wp_delete_post( $ss_privacy->ID, true );
	update_option( 'wp_page_for_privacy_policy', 0 );
}

wp_update_user( array( 'ID' => $ss_admin_id, 'first_name' => 'SAFE TRADE', 'last_name' => 'Team', 'display_name' => 'SAFE TRADE Team', 'nickname' => 'SAFE TRADE Team' ) );
update_user_meta( $ss_admin_id, '_tutor_profile_job_title', 'Course team' );

/* -------------------------------------------------------------------------
 * 3. Brand assets and media
 * ---------------------------------------------------------------------- */

// Meno logo, cropped and cleaned from Meno's SAFE TRADE call for applications (flyer).
$ss_logo_green = safetrade_add_media( 'meno-logo-green.webp', base64_decode( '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' ), 'Meno Safe and Sustainable Foods logo' );
$ss_logo_white = safetrade_add_media( 'meno-logo-white.webp', base64_decode( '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' ), 'Meno Safe and Sustainable Foods logo (white)' );
if ( $ss_logo_green ) {
	set_theme_mod( 'custom_logo', $ss_logo_green );
	update_option( 'site_logo', $ss_logo_green );
}
$ss_logo_white_url = $ss_logo_white ? wp_get_attachment_url( $ss_logo_white ) : '';

// Register the lesson videos the blueprint placed in uploads/safe-trade-media/.
$ss_media = array();
for ( $ss_m = 1; $ss_m <= 4; $ss_m++ ) {
	$ss_file = st_media_path( 'safe-trade-module' . $ss_m . '.mp4' );
	$ss_info = array( 'exists' => file_exists( $ss_file ), 'size' => 0, 'length' => 0, 'id' => 0 );
	if ( $ss_info['exists'] ) {
		$ss_info['size'] = filesize( $ss_file );
		$ss_aid          = wp_insert_attachment( array( 'post_title' => 'SAFE TRADE Module ' . $ss_m . ' lesson video', 'post_mime_type' => 'video/mp4', 'post_status' => 'inherit' ), $ss_file, 0, true );
		if ( ! is_wp_error( $ss_aid ) ) {
			$ss_meta = wp_generate_attachment_metadata( $ss_aid, $ss_file );
			wp_update_attachment_metadata( $ss_aid, $ss_meta );
			$ss_info['id']     = (int) $ss_aid;
			$ss_info['length'] = (int) ( $ss_meta['length'] ?? 0 );
		}
	}
	$ss_media[ $ss_m ] = $ss_info;
}

/* -------------------------------------------------------------------------
 * 4. Worksheets (one page A4 PDFs built without libraries)
 * ---------------------------------------------------------------------- */

/**
 * Worksheet layout. $blocks: array of
 *   array( 'checks', heading, items )
 *   array( 'table', heading, columns (label => width), rows )
 *   array( 'lines', heading, count )
 */
function safetrade_worksheet( $module_label, $title, $intro, array $blocks ) {
	$ops   = array(
		array( 'fill', 0, 772, 595, 70, 0.09, 0.29, 0.17 ),
		array( 'text', 50, 816, 9, true, 'SAFE TRADE  |  Meno Safe & Sustainable Foods', true ),
		array( 'text', 50, 792, 19, true, $title, true ),
		array( 'text', 470, 816, 9, false, $module_label, true ),
		array( 'text', 50, 748, 10, false, $intro ),
		array( 'text', 50, 722, 10, true, 'Business name' ),
		array( 'line', 130, 720, 330, 720 ),
		array( 'text', 345, 722, 10, true, 'Name' ),
		array( 'line', 380, 720, 545, 720 ),
	);
	$y     = 690;
	foreach ( $blocks as $blk ) {
		$ops[] = array( 'fill', 50, $y - 4, 495, 18, 0.89, 0.94, 0.86 );
		$ops[] = array( 'text', 56, $y, 11, true, $blk[1] );
		$y    -= 26;
		if ( 'checks' === $blk[0] ) {
			foreach ( $blk[2] as $item ) {
				$ops[] = array( 'box', 52, $y - 2, 10, 10 );
				$ops[] = array( 'text', 70, $y, 9.5, false, $item );
				$y    -= 20;
			}
		} elseif ( 'table' === $blk[0] ) {
			$x = 50;
			foreach ( $blk[2] as $label => $w ) {
				$ops[] = array( 'text', $x + 3, $y, 8.5, true, $label );
				$x    += $w;
			}
			$y -= 6;
			for ( $r = 0; $r <= $blk[3]; $r++ ) {
				$ops[] = array( 'line', 50, $y - $r * 20, 545, $y - $r * 20 );
			}
			$x = 50;
			foreach ( $blk[2] as $w ) {
				$ops[] = array( 'line', $x, $y, $x, $y - $blk[3] * 20 );
				$x    += $w;
			}
			$ops[] = array( 'line', 545, $y, 545, $y - $blk[3] * 20 );
			$y    -= $blk[3] * 20 + 22;
		} else {
			for ( $i = 1; $i <= $blk[2]; $i++ ) {
				$ops[] = array( 'line', 50, $y - ( $i - 1 ) * 22, 545, $y - ( $i - 1 ) * 22 );
			}
			$y -= $blk[2] * 22 + 8;
		}
		$y -= 6;
	}
	$ops[] = array( 'line', 50, 84, 545, 84 );
	$ops[] = array( 'text', 50, 70, 8, false, 'General guidance based on the WHO Five Keys to Safer Food. Always follow the current rules of your local authority.' );
	$ops[] = array( 'text', 50, 57, 8, false, 'Concept demo prepared by Cantex Digital Marketing Solutions for Meno' . "\u{2019}" . 's SAFE TRADE application.' );
	$GLOBALS['st_pdf_title'] = 'SAFE TRADE ' . $title;
	return safetrade_build_pdf( $ops );
}

$ss_ws = array();
$ss_ws[1] = array( 'Daily kitchen hygiene check', 'safe-trade-m1-daily-kitchen-hygiene-check.pdf', safetrade_worksheet( 'Module 1 worksheet', 'Daily kitchen hygiene check', 'Use this for one full working day. Tick each item when it is true for today.', array(
	array( 'checks', 'Keep clean', array(
		'Everyone washed hands with soap and clean water before starting work.',
		'Hands were washed again after the toilet, raw meat, rubbish and handling money.',
		'Work surfaces, chopping boards and knives were cleaned and sanitised.',
		'Bins were covered and emptied, and no pests or droppings were seen.',
		'Clean towels or paper were used to dry hands and equipment.',
	) ),
	array( 'checks', 'Separate raw and cooked', array(
		'Raw meat, poultry and fish were kept apart from ready to eat food.',
		'Separate boards and knives were used for raw food, or washed between uses.',
		'Raw meat was stored covered on the bottom shelf of the fridge.',
	) ),
	array( 'lines', 'The two hardest items today, and one change for each', 4 ),
	array( 'lines', 'Checked by and time', 1 ),
) ) );
$ss_ws[2] = array( 'Temperature log', 'safe-trade-m2-temperature-log.pdf', safetrade_worksheet( 'Module 2 worksheet', 'Temperature log', 'Record readings twice a day for five working days. Cold food at 5' . "\u{00B0}" . 'C or below; hot food for serving above 60' . "\u{00B0}" . 'C.', array(
	array( 'table', 'Readings', array( 'Day' => 60, 'Fridge AM' => 70, 'Fridge PM' => 70, 'Freezer AM' => 70, 'Hot food' => 70, 'Initials' => 55, 'Action if out of range' => 100 ), 6 ),
	array( 'checks', 'Every day', array(
		'Cooked food did not stand at room temperature for more than 2 hours.',
		'Frozen food was thawed in the fridge, not on the counter.',
		'Leftovers were reheated until piping hot all the way through.',
		'Chilled food was carried in a cooler box with ice packs, out of the sun.',
	) ),
	array( 'checks', 'No thermometer? Write these checks in the log instead of degrees', array(
		'Fridge or cooler box: food feels cold, and the door or lid closes tightly.',
		'Freezer: food is frozen hard.',
		'Hot food: steaming hot all the way through, and on the heat until it is served.',
		'Time: food was off the heat or out of the cold for not more than 2 hours.',
	) ),
	array( 'lines', 'Any reading or check that was not right: what we did', 3 ),
) ) );
$ss_ws[3] = array( 'Supplier and delivery check', 'safe-trade-m3-supplier-and-delivery-check.pdf', safetrade_worksheet( 'Module 3 worksheet', 'Supplier and delivery check', 'Fill in one line for each delivery or purchase. Reject anything that fails a check.', array(
	array( 'table', 'Deliveries', array( 'Date' => 55, 'Supplier' => 95, 'Items' => 110, 'Cold or frozen OK' => 75, 'Pack OK' => 50, 'Date OK' => 50, 'Accepted' => 60 ), 7 ),
	array( 'checks', 'Water and ingredients', array(
		'Water used for cooking, drinks, ice and washing food was safe or treated.',
		'Fruit and vegetables eaten raw were washed in safe water.',
		'Milk and dairy used were pasteurised.',
		'No food past its expiry or use by date was used.',
	) ),
	array( 'lines', 'Supplier problems and what we did', 3 ),
) ) );
$ss_ws[4] = array( 'Inspection readiness checklist', 'safe-trade-m4-inspection-readiness-checklist.pdf', safetrade_worksheet( 'Module 4 worksheet', 'Inspection readiness checklist', 'Work through this list with your team. Keep it with your records.', array(
	array( 'checks', 'People and display', array(
		'Staff with vomiting, diarrhoea, fever or an infected wound stay away from food.',
		'Food on display is covered and protected from dust, flies and hands.',
		'Tongs or clean utensils are used to serve.',
		'Staff can tell customers what is in each dish, including common allergens.',
	) ),
	array( 'checks', 'Records in one place', array(
		'Permits and rules for our trading place checked with the local authority.',
		'Hygiene checks, temperature logs and delivery checks kept together.',
		'A complaints record is kept, with the action taken for each complaint.',
		'Certificates of training kept ready to show an inspector.',
	) ),
	array( 'lines', 'Our two most important actions this month', 3 ),
) ) );
foreach ( $ss_ws as $ss_k => $ss_w ) {
	$ss_ws[ $ss_k ]['id']  = safetrade_add_media( $ss_w[1], $ss_w[2], $ss_w[0] . ' worksheet' );
	$ss_ws[ $ss_k ]['url'] = $ss_ws[ $ss_k ]['id'] ? wp_get_attachment_url( $ss_ws[ $ss_k ]['id'] ) : '';
}

/* -------------------------------------------------------------------------
 * 5. Course
 * ---------------------------------------------------------------------- */

$ss_cover_id = 0;
if ( file_exists( st_media_path( 'safe-trade-module1-poster.jpg' ) ) ) {
	$ss_cover_id = safetrade_add_media( 'safe-trade-course-cover.jpg', file_get_contents( st_media_path( 'safe-trade-module1-poster.jpg' ) ), 'SAFE TRADE course cover' );
}

$ss_cat = wp_insert_term( 'Food safety', 'course-category' );
$ss_cat = is_wp_error( $ss_cat ) ? 0 : (int) $ss_cat['term_id'];

// Honest times. On the phone: the video (about 1.5 minutes), the reading, five questions and sending the work. The practice is done at work.
$ss_phone_time = 'About 20 minutes on your phone';
$ss_practice   = array( 1 => 'one full working day', 2 => 'five working days', 3 => 'three deliveries or purchases', 4 => 'one meeting with your team' );
$ss_time_line  = $ss_phone_time . ' for each module, plus practice at work: ' . $ss_practice[1] . ' for Module 1, ' . $ss_practice[2] . ' for Module 2, ' . $ss_practice[3] . ' for Module 3 and ' . $ss_practice[4] . ' for Module 4.';
$ss_sheet      = function ( $n ) use ( $ss_ws ) {
	return '<a href="' . esc_url( $ss_ws[ $n ]['url'] ) . '" download>' . esc_html( $ss_ws[ $n ][0] ) . ' worksheet</a> (PDF, ' . esc_html( size_format( strlen( $ss_ws[ $n ][2] ), 0 ) ) . ')';
};

$ss_course_id = safetrade_insert(
	array(
		'post_type'    => tutor()->course_post_type,
		'post_status'  => 'publish',
		'post_author'  => $ss_admin_id,
		'post_title'   => 'SAFE TRADE: Practical food safety for small food businesses',
		'post_name'    => 'safe-trade-food-safety',
		'post_excerpt' => 'Four short modules on safe food handling for small food businesses in Namibia, made for phones: video with captions, a written lesson, a worksheet, a quiz and a practical assignment in every module.',
		'post_content' => '<p><strong>Time:</strong> ' . $ss_time_line . '</p><p>SAFE TRADE helps small food businesses in Namibia access practical food safety training on their phones. Each module has a short captioned video, a written lesson you can read offline, a printable worksheet, a quick quiz and a practical assignment you upload from your phone.</p>'
			. '<p>Your progress is saved as you go, so you can stop and pick up where you left off at any time from <strong>My learning</strong>.</p>'
			. '<p class="st-sample-note"><strong>About this content:</strong> the lessons in this concept demo are sample content written by Cantex Digital Marketing Solutions from the World Health Organization&#8217;s <em>Five Keys to Safer Food</em>. On the live platform they are replaced by Meno&#8217;s own approved recordings and materials. Always follow the current rules of your local authority.</p>',
	)
);
update_option( 'safetrade_course_id', $ss_course_id );
update_post_meta( $ss_course_id, '_tutor_course_price_type', 'free' );
update_post_meta( $ss_course_id, '_tutor_course_level', 'beginner' );
update_post_meta( $ss_course_id, '_tutor_is_public_course', 'no' );
update_post_meta( $ss_course_id, '_tutor_enable_qa', 'yes' );
update_post_meta( $ss_course_id, '_course_duration', array( 'hours' => '1', 'minutes' => '20' ) );
update_post_meta( $ss_course_id, '_tutor_course_benefits', "Keep hands, surfaces and tools clean\nKeep raw and cooked food apart\nCook food thoroughly and keep it at safe temperatures\nUse safe water and safe ingredients, and check deliveries\nServe customers safely and be ready for an inspection" );
update_post_meta( $ss_course_id, '_tutor_course_requirements', "A phone, tablet or computer with internet access\nAccess to the kitchen, stall or workspace where you prepare food" );
update_post_meta( $ss_course_id, '_tutor_course_target_audience', "Owners and staff of small food businesses in Namibia taking part in SAFE TRADE" );
update_post_meta( $ss_course_id, '_tutor_course_material_includes', "Four captioned videos with transcripts\nFour printable worksheets\nFour quizzes\nFour practical assignments you upload from your phone" );
update_post_meta( $ss_course_id, '_tutor_course_settings', array( 'maximum_students' => 0, 'enable_content_drip' => 0 ) );
if ( $ss_cat ) {
	wp_set_object_terms( $ss_course_id, array( $ss_cat ), 'course-category' );
}
if ( $ss_cover_id ) {
	set_post_thumbnail( $ss_course_id, $ss_cover_id );
}
if ( ! in_array( (string) $ss_course_id, get_user_meta( $ss_admin_id, '_tutor_instructor_course_id' ), true ) ) {
	add_user_meta( $ss_admin_id, '_tutor_instructor_course_id', $ss_course_id );
}

$ss_topic = function ( $title, $summary, $order ) use ( $ss_course_id, $ss_admin_id ) {
	return safetrade_insert( array( 'post_type' => tutor()->topics_post_type, 'post_status' => 'publish', 'post_author' => $ss_admin_id, 'post_title' => $title, 'post_content' => $summary, 'post_parent' => $ss_course_id, 'menu_order' => $order ) );
};
$ss_lesson = function ( $topic_id, $title, $slug, $content, $order ) use ( $ss_admin_id ) {
	$id = safetrade_insert( array( 'post_type' => tutor()->lesson_post_type, 'post_status' => 'publish', 'post_author' => $ss_admin_id, 'post_title' => $title, 'post_name' => $slug, 'post_content' => $content, 'post_parent' => $topic_id, 'menu_order' => $order ) );
	update_post_meta( $id, '_is_preview', 0 );
	return $id;
};

/** Video block with captions, poster, data size and a transcript. */
$ss_video_block = function ( $n, $title, array $transcript ) use ( $ss_media ) {
	$info = $ss_media[ $n ];
	if ( ! $info['exists'] ) {
		return '<div class="st-video-missing"><p><strong>Video:</strong> ' . esc_html( $title ) . '. The video file is not on this copy of the site. Read the transcript below.</p></div>';
	}
	$len   = $info['length'] ? sprintf( '%d min %02d s', floor( $info['length'] / 60 ), $info['length'] % 60 ) : '';
	$size  = number_format( $info['size'] / 1000000, 1 ) . ' MB';
	$html  = '<figure class="st-video">';
	$html .= '<video controls preload="none" playsinline poster="' . esc_url( st_media_url( 'safe-trade-module' . $n . '-poster.jpg' ) ) . '">';
	$html .= '<source src="' . esc_url( st_media_url( 'safe-trade-module' . $n . '.mp4' ) ) . '" type="video/mp4">';
	$html .= '<track kind="captions" srclang="en" label="English" src="' . esc_url( st_media_url( 'safe-trade-module' . $n . '.vtt' ) ) . '">';
	$html .= '</video>';
	$html .= '<figcaption><span class="st-chip">Captions built in</span> <span class="st-chip">' . esc_html( $len ) . '</span> <span class="st-chip">' . esc_html( $size ) . ' of data</span> <a class="st-chip st-chip--link" href="' . esc_url( st_media_url( 'safe-trade-module' . $n . '.mp4' ) ) . '" download>Save video for offline</a></figcaption>';
	$html .= '</figure>';
	$html .= '<details class="st-transcript" id="transcript"><summary>Read the video transcript</summary><p>' . esc_html( implode( ' ', $transcript ) ) . '</p></details>';
	return $html;
};

$ss_ws_block = function ( $n ) use ( $ss_ws ) {
	if ( ! $ss_ws[ $n ]['url'] ) {
		return '';
	}
	return '<div class="st-worksheet" id="worksheet"><p><strong>Worksheet: ' . esc_html( $ss_ws[ $n ][0] ) . '</strong><br>One printable page (PDF, ' . esc_html( size_format( strlen( $ss_ws[ $n ][2] ), 0 ) ) . '). Print it, or copy it into a notebook.</p><p><a class="st-btn" href="' . esc_url( $ss_ws[ $n ]['url'] ) . '" download>Download the worksheet</a></p></div>';
};

$ss_sample_note = '<p class="st-sample-note">Sample lesson written for this concept demo from the WHO <em>Five Keys to Safer Food</em>. Meno&#8217;s approved recordings and materials replace it on the live platform.</p>';

$ss_scripts = json_decode( '{"modules": [{"n": 1, "slug": "module1", "title": "Keep it clean", "sub": "Keys 1 and 2 of the WHO Five Keys to Safer Food", "scenes": [{"kind": "title", "say": ["Welcome to SAFE TRADE. This is Module 1: keeping food clean, and keeping raw and cooked food apart.", "These habits come from the World Health Organization\'s Five Keys to Safer Food."]}, {"kicker": "KEY 1", "head": "Keep clean", "chips": ["Soap and clean water", "Before food, and often"], "stickers": ["🧼", "💧", "🙌"], "say": ["Key one is keep clean. Wash your hands with soap and clean water before you handle food, and often while you work.", "Wash them again after the toilet, after touching raw meat, after taking out rubbish, and after handling money."]}, {"kicker": "KEY 1", "head": "Scrub every part", "chips": ["Palms and backs", "Between fingers", "Under nails"], "stickers": ["🫧", "✋", "🧻"], "say": ["Scrub every part of your hands: palms, backs, between the fingers and under the nails. Then dry them on a clean towel."]}, {"kicker": "KEY 1", "head": "Clean surfaces", "chips": ["Clean, then sanitise", "Keep pests away"], "stickers": ["🧽", "🪰", "🚫"], "say": ["Clean and sanitise every surface and tool that touches food.", "Keep insects, pests and other animals away from food and from your work area."]}, {"kicker": "KEY 2", "head": "Separate raw and cooked", "chips": ["Own board for raw", "Own knife for raw"], "stickers": ["🥩", "🔪", "🥗"], "say": ["Key two is separate raw and cooked. Raw meat, poultry and seafood can carry germs that spread to other food.", "Use a separate board and knife for raw food, or wash and sanitise them before you prepare ready to eat food."]}, {"kicker": "KEY 2", "head": "Raw on the bottom shelf", "chips": ["Covered container", "No drips on other food"], "stickers": ["🧊", "🍗", "⬇️"], "say": ["In the fridge, store raw meat in a covered container on the bottom shelf, so juices cannot drip onto other food."]}, {"kind": "recap", "head": "Your Module 1 habits", "chips": ["Clean hands", "Clean surfaces", "Raw and cooked apart"], "say": ["Clean hands, clean surfaces, and raw and cooked food kept apart.", "Now download the daily hygiene check, try it for one working day, and take the Module 1 quiz."]}]}, {"n": 2, "slug": "module2", "title": "Cook it, keep it safe", "sub": "Keys 3 and 4 of the WHO Five Keys to Safer Food", "scenes": [{"kind": "title", "say": ["Welcome back to SAFE TRADE. Module 2 covers two more keys: cook food thoroughly, and keep food at safe temperatures."]}, {"kicker": "KEY 3", "head": "Cook thoroughly", "chips": ["Meat, poultry, eggs, seafood", "Juices clear, not pink"], "stickers": ["🍳", "🔥", "🍲"], "say": ["Key three is cook thoroughly, especially meat, poultry, eggs and seafood.", "Bring soups and stews to the boil. For meat and poultry, the juices should run clear, not pink. A food thermometer is the surest check."]}, {"kicker": "KEY 3", "head": "Reheat until piping hot", "chips": ["Hot all the way through"], "stickers": ["♨️", "🥘", "🌡️"], "say": ["When you reheat cooked food, heat it until it is piping hot all the way through."]}, {"kicker": "KEY 4", "head": "Mind the danger zone", "chips": ["Cold: 5°C or below", "Hot: above 60°C"], "stickers": ["🌡️", "🦠", "❄️"], "say": ["Key four is keep food at safe temperatures. Germs can multiply very quickly between 5 and 60 degrees Celsius.", "So keep cold food at 5 degrees or below, and keep hot food for serving above 60 degrees."]}, {"kicker": "KEY 4", "head": "Watch the clock", "chips": ["Two hours at most", "Then cool and refrigerate"], "stickers": ["⏰", "🍛", "🧊"], "say": ["Do not leave cooked food at room temperature for more than two hours. Cool it and put it in the fridge promptly."]}, {"kicker": "KEY 4", "head": "Thaw in the fridge", "chips": ["Not on the counter", "Do not store too long"], "stickers": ["🧊", "🥶", "📆"], "say": ["Do not thaw frozen food on the counter. Thaw it in the fridge.", "And do not store food for too long, even in the fridge."]}, {"kicker": "ON THE MOVE", "head": "Keep the cold chain", "chips": ["Cooler box and ice packs", "Out of the sun"], "stickers": ["🧺", "🧊", "🌤️"], "say": ["On the way to market, carry chilled food in a cooler box with ice packs, out of the sun.", "If you are not sure food stayed cold, throw it out."]}, {"kind": "recap", "head": "Your Module 2 habits", "chips": ["Cook it through", "Cold or hot, never warm", "Watch the clock"], "say": ["Cook it through, keep it cold or keep it hot, and watch the clock.", "Fill in the temperature log worksheet for a week, then take the Module 2 quiz."]}]}, {"n": 3, "slug": "module3", "title": "Safe water, safe ingredients", "sub": "Key 5 of the WHO Five Keys to Safer Food", "scenes": [{"kind": "title", "say": ["This is Module 3 of SAFE TRADE. It is about the fifth key: use safe water and safe raw materials."]}, {"kicker": "KEY 5", "head": "Use safe water", "chips": ["Cooking, drinks, ice", "Washing food"], "stickers": ["🚰", "💧", "🫗"], "say": ["Use safe water for cooking, for drinks, for ice and for washing food.", "If you are not sure the water is safe, treat it before you use it, for example by boiling it."]}, {"kicker": "KEY 5", "head": "Fresh and wholesome", "chips": ["Choose fresh food", "Wash what is eaten raw"], "stickers": ["🥬", "🍅", "🥕"], "say": ["Choose fresh and wholesome food. Wash fruit and vegetables in safe water, especially if they will be eaten raw."]}, {"kicker": "KEY 5", "head": "Processed for safety", "chips": ["Pasteurised milk"], "stickers": ["🥛", "✅", "🧀"], "say": ["Choose foods processed for safety, such as pasteurised milk."]}, {"kicker": "KEY 5", "head": "Check dates and packs", "chips": ["Not past its date", "Reject damaged packs"], "stickers": ["📅", "📦", "🔍"], "say": ["Check dates and packaging. Do not use food after its expiry or use by date, and reject packs that are damaged, swollen or leaking."]}, {"kicker": "SUPPLIERS", "head": "Check every delivery", "chips": ["Chilled food cold", "Frozen food hard frozen"], "stickers": ["🚚", "🤝", "❄️"], "say": ["Buy from suppliers you trust, and check deliveries when they arrive. Chilled food should be cold, and frozen food should be hard frozen."]}, {"kicker": "RECORDS", "head": "Write it down", "chips": ["What, from whom, when"], "stickers": ["📒", "✏️", "🧾"], "say": ["Keep a simple record of what you bought, from whom and when. If there is ever a problem, a record helps you find the cause quickly."]}, {"kind": "recap", "head": "Your Module 3 habits", "chips": ["Safe water", "Good ingredients", "Simple records"], "say": ["Safe water, good ingredients, trusted suppliers and simple records.", "Use the supplier and delivery check worksheet, then take the Module 3 quiz."]}]}, {"n": 4, "slug": "module4", "title": "Selling food safely", "sub": "People, customers and being ready for inspection", "scenes": [{"kind": "title", "say": ["Welcome to Module 4 of SAFE TRADE. It brings everything together: selling food safely, looking after customers and being ready for an inspection."]}, {"kicker": "PEOPLE", "head": "Sick? Stay away from food", "chips": ["Vomiting or diarrhoea", "Fever or infected wound"], "stickers": ["🤒", "🏠", "🩹"], "say": ["Anyone with vomiting, diarrhoea, fever or an infected wound should stay away from preparing or serving food until they are well."]}, {"kicker": "DISPLAY", "head": "Cover and protect", "chips": ["Covered from dust and flies", "Serve with tongs"], "stickers": ["🍢", "🪰", "🥢"], "say": ["Keep food on display covered and protected from dust, flies and customers\' hands. Use tongs or clean utensils to serve."]}, {"kicker": "CUSTOMERS", "head": "Answer honestly", "chips": ["Check the ingredients", "Never guess about allergies"], "stickers": ["🥜", "❓", "🗣️"], "say": ["If a customer asks what is in a dish, check the ingredients and answer honestly. A wrong guess about an allergy can be dangerous."]}, {"kicker": "CUSTOMERS", "head": "Learn from complaints", "chips": ["Write it down", "Find the cause, fix it"], "stickers": ["📝", "🔧", "🙂"], "say": ["Treat every complaint seriously. Write it down, find the cause and fix it, so the same problem does not happen again."]}, {"kicker": "COMPLIANCE", "head": "Ready for inspection", "chips": ["Ask your local authority", "Records in one place"], "stickers": ["🏪", "📁", "✅"], "say": ["Ask your local authority which permits and rules apply where you trade.", "Keep your records, worksheets and certificates together, ready to show an inspector."]}, {"kind": "recap", "head": "Your Module 4 habits", "chips": ["Healthy staff", "Protected food", "Honest answers"], "say": ["Healthy staff, protected food, honest answers and good records.", "Complete the inspection readiness checklist, upload it as your assignment, and take the Module 4 quiz. Well done on finishing SAFE TRADE."]}]}]}', true );
$ss_transcript = function ( $n ) use ( $ss_scripts ) {
	$out = array();
	foreach ( $ss_scripts['modules'][ $n - 1 ]['scenes'] as $sc ) {
		$out = array_merge( $out, $sc['say'] );
	}
	return $out;
};

$ss_modules = array(
	1 => array(
		'topic'   => array( 'Module 1: Keep it clean', 'Clean hands, clean surfaces, and raw and cooked food kept apart. Keys 1 and 2 of the WHO Five Keys to Safer Food.' ),
		'lesson'  => array( 'Keep it clean: hands, surfaces and separating food', 'keep-it-clean' ),
		'video'   => 'Keep it clean',
		'body'    => '<h3>Key 1: Keep clean</h3><ul><li>Wash your hands with soap and clean water before you handle food, and often while you work.</li><li>Wash them again after the toilet, after touching raw meat, after taking out rubbish and after handling money.</li><li>Scrub every part: palms, backs, between the fingers and under the nails. Dry them on a clean towel.</li><li>Clean and sanitise every surface and tool that touches food.</li><li>Keep insects, pests and other animals away from food and from your work area.</li></ul><h3>Key 2: Separate raw and cooked</h3><ul><li>Raw meat, poultry and seafood can carry germs that spread to other food.</li><li>Use a separate board and knife for raw food, or wash and sanitise them before you prepare ready to eat food.</li><li>Store raw meat in a covered container on the bottom shelf of the fridge, so juices cannot drip onto other food.</li></ul>',
		'assign'  => array( 'Module 1 assignment: Your kitchen hygiene check', 'module-1-assignment-kitchen-hygiene-check', '<p>Put Module 1 into practice in your own kitchen, stall or workspace.</p><p class="st-time"><strong>Time:</strong> ' . $ss_practice[1] . '. Sending it takes a few minutes.</p><h3>What to do</h3><ol><li>Use the ' . $ss_sheet( 1 ) . ' for one full working day. Print it, or copy it into a notebook.</li><li>Pick the two items you found hardest to tick, and make one practical change for each. For example, a separate board for raw meat, or a soap and towel station by the door.</li><li>Take a photo of your completed worksheet and of each change. Do not include customers&#8217; or staff faces.</li><li>Upload your photos or a PDF below, with a short note (2 marks): what did you change, and why?</li></ol><h3>How it is marked</h3><ul><li>Completed worksheet: 4 marks</li><li>Two practical changes with photos: 4 marks</li><li>Short note: 2 marks</li></ul><p>Total 10 marks. You pass with 6 marks or more.</p>' ),
		'quiz'    => array(
			array( 'multiple_choice', 'When must food handlers wash their hands?', 'Wash before handling food and every time hands may have picked up germs, such as after the toilet, raw meat, rubbish or money.', array( 'Only at the start of the working day', 'Before handling food, and after the toilet, raw meat, rubbish or money', 'Only when they look dirty', 'Only after serving customers' ), 1 ),
			array( 'true_false', 'Raw meat should be stored on the bottom shelf of the fridge, below ready to eat food.', 'True. On the bottom shelf, juices from raw meat cannot drip onto food that will not be cooked again.', array( 'True', 'False' ), 0 ),
			array( 'multiple_choice', 'Which parts of the hands need scrubbing?', 'All of them: palms, backs, between the fingers and under the nails.', array( 'Only the palms', 'Only the fingertips', 'Palms, backs, between the fingers and under the nails', 'Only the parts that touched food' ), 2 ),
			array( 'multiple_choice', 'What is the best way to keep pests away from food?', 'Keep food covered, keep the work area clean and bins covered, and keep animals out.', array( 'Leave food uncovered so it cools faster', 'Keep food covered, the work area clean and bins covered', 'Spray insect spray over the food', 'Keep a pet in the kitchen' ), 1 ),
			array( 'true_false', 'A chopping board used for raw chicken is safe for salad if you wipe it with a dry cloth.', 'False. Wash and sanitise the board first, or use a separate board for ready to eat food.', array( 'True', 'False' ), 1 ),
		),
	),
	2 => array(
		'topic'   => array( 'Module 2: Cook it, keep it safe', 'Cook food thoroughly and keep it out of the danger zone. Keys 3 and 4 of the WHO Five Keys to Safer Food.' ),
		'lesson'  => array( 'Cook it, keep it safe: cooking and safe temperatures', 'cook-it-keep-it-safe' ),
		'video'   => 'Cook it, keep it safe',
		'body'    => '<h3>Key 3: Cook thoroughly</h3><ul><li>Cook food thoroughly, especially meat, poultry, eggs and seafood.</li><li>Bring soups and stews to the boil. For meat and poultry, the juices should run clear, not pink. A food thermometer is the surest check.</li><li>Reheat cooked food until it is piping hot all the way through.</li></ul><h3>Key 4: Keep food at safe temperatures</h3><ul><li>Germs can multiply very quickly between 5&#176;C and 60&#176;C. Keep cold food at 5&#176;C or below and hot food for serving above 60&#176;C.</li><li>Do not leave cooked food at room temperature for more than 2 hours. Cool it and put it in the fridge promptly.</li><li>Thaw frozen food in the fridge, not on the counter, and do not store food too long, even in the fridge.</li><li>On the way to market, carry chilled food in a cooler box with ice packs, out of the sun. If you are not sure food stayed cold, throw it out.</li></ul>',
		'assign'  => array( 'Module 2 assignment: Your temperature log', 'module-2-assignment-temperature-log', '<p>Show that your food stays out of the danger zone.</p><p class="st-time"><strong>Time:</strong> ' . $ss_practice[2] . '. Sending it takes a few minutes.</p><h3>What to do</h3><ol><li>Use the ' . $ss_sheet( 2 ) . ' for five working days, twice a day. Print it, or copy it into a notebook.</li><li>If a reading or check is not right, write down what you did about it.</li><li>Upload a photo or PDF of the completed log below, with a short note (2 marks): what did you learn?</li></ol><h3>No thermometer?</h3><p>Do the same log with these checks, and write what you found instead of degrees:</p><ul><li><strong>Fridge or cooler box:</strong> food feels cold, and the door or lid closes tightly.</li><li><strong>Freezer:</strong> food is frozen hard. No freezer? Write &#8220;none&#8221;.</li><li><strong>Hot food:</strong> it is steaming hot all the way through, and stays on the heat until it is served.</li><li><strong>Time:</strong> write when food came off the heat or out of the cold, and when it was eaten or put away. Not more than 2 hours.</li></ul><p>You can get full marks this way. A thermometer is still the surest check. If you are not sure that food is safe, throw it out.</p><h3>How it is marked</h3><ul><li>Complete log for five days, in degrees or with the checks: 6 marks</li><li>Sensible action for any reading or check that was not right: 2 marks</li><li>Short note: 2 marks</li></ul><p>Total 10 marks. You pass with 6 marks or more.</p>' ),
		'quiz'    => array(
			array( 'multiple_choice', 'What is the surest way to check that chicken is cooked through?', 'Use a food thermometer, or check that the juices run clear, not pink.', array( 'It looks brown on the outside', 'Use a food thermometer, or check the juices run clear, not pink', 'It has cooked for ten minutes', 'It smells cooked' ), 1 ),
			array( 'true_false', 'Germs can multiply very quickly between 5°C and 60°C.', 'True. That is why cold food stays at 5°C or below and hot food above 60°C.', array( 'True', 'False' ), 0 ),
			array( 'multiple_choice', 'What is the longest time cooked food should stand at room temperature?', 'Two hours. After that, cool it and put it in the fridge, or throw it away.', array( '30 minutes', '2 hours', '6 hours', 'Until closing time' ), 1 ),
			array( 'multiple_choice', 'How should you thaw frozen meat?', 'In the fridge, so it stays cold while it thaws.', array( 'On the counter overnight', 'In the fridge', 'In the sun', 'In warm water left all day' ), 1 ),
			array( 'multiple_choice', 'Hot food for serving should be kept at what temperature?', 'Above 60°C, so germs cannot multiply.', array( 'Above 60°C', 'Around 40°C', 'Room temperature', 'Any temperature, if it is covered' ), 0 ),
		),
	),
	3 => array(
		'topic'   => array( 'Module 3: Safe water, safe ingredients', 'Safe water, fresh ingredients, careful buying and simple records. Key 5 of the WHO Five Keys to Safer Food.' ),
		'lesson'  => array( 'Safe water, safe ingredients: buying and checking', 'safe-water-safe-ingredients' ),
		'video'   => 'Safe water, safe ingredients',
		'body'    => '<h3>Key 5: Use safe water and raw materials</h3><ul><li>Use safe water for cooking, drinks, ice and washing food. If you are not sure it is safe, treat it before you use it, for example by boiling it.</li><li>Choose fresh and wholesome food. Wash fruit and vegetables in safe water, especially if they will be eaten raw.</li><li>Choose foods processed for safety, such as pasteurised milk.</li><li>Do not use food after its expiry or use by date, and reject packs that are damaged, swollen or leaking.</li></ul><h3>Suppliers and records</h3><ul><li>Buy from suppliers you trust and check every delivery: chilled food cold, frozen food hard frozen.</li><li>Keep a simple record of what you bought, from whom and when. If there is ever a problem, a record helps you find the cause quickly.</li></ul>',
		'assign'  => array( 'Module 3 assignment: Your supplier and delivery check', 'module-3-assignment-supplier-check', '<p>Check what comes into your business.</p><p class="st-time"><strong>Time:</strong> ' . $ss_practice[3] . '. Sending it takes a few minutes.</p><h3>What to do</h3><ol><li>Use the ' . $ss_sheet( 3 ) . ' for at least three deliveries or purchases. Print it, or copy it into a notebook.</li><li>Tick the water and ingredient checks.</li><li>Upload a photo or PDF of the worksheet below, with a short note (2 marks): did you find a problem, and what did you do? If there was none, say what you checked.</li></ol><h3>How it is marked</h3><ul><li>Three deliveries checked: 6 marks</li><li>Water and ingredient checks: 2 marks</li><li>Short note: 2 marks</li></ul><p>Total 10 marks. You pass with 6 marks or more.</p>' ),
		'quiz'    => array(
			array( 'multiple_choice', 'Which water is safe to use for making ice?', 'Only safe water, or water treated to make it safe, for example by boiling.', array( 'Safe water, or water treated to make it safe', 'Any water from a tap or river', 'Water from a bucket left uncovered', 'Rainwater straight from the roof' ), 0 ),
			array( 'true_false', 'Fruit and vegetables that will be eaten raw should be washed in safe water.', 'True. Washing in safe water removes dirt and some germs.', array( 'True', 'False' ), 0 ),
			array( 'multiple_choice', 'A delivery of frozen chicken arrives soft and dripping. What should you do?', 'Reject it and tell the supplier. Frozen food must arrive hard frozen.', array( 'Accept it and freeze it again', 'Reject it and tell the supplier', 'Cook it all today to sell tomorrow', 'Put it in the fridge and use it later' ), 1 ),
			array( 'multiple_choice', 'Which milk has been processed for safety?', 'Pasteurised milk has been heat treated to kill harmful germs.', array( 'Pasteurised milk', 'Milk left out overnight', 'Unlabelled milk from an unknown seller', 'Milk past its use by date' ), 0 ),
			array( 'true_false', 'Keeping a record of what you bought, and from whom, helps you trace a problem.', 'True. Records help you find the cause quickly.', array( 'True', 'False' ), 0 ),
		),
	),
	4 => array(
		'topic'   => array( 'Module 4: Selling food safely', 'Healthy staff, protected food, honest answers to customers and readiness for an inspection.' ),
		'lesson'  => array( 'Selling food safely: people, customers and inspections', 'selling-food-safely' ),
		'video'   => 'Selling food safely',
		'body'    => '<h3>People</h3><ul><li>Anyone with vomiting, diarrhoea, fever or an infected wound stays away from preparing or serving food until they are well.</li></ul><h3>Display and serving</h3><ul><li>Keep food on display covered and protected from dust, flies and customers&#8217; hands.</li><li>Use tongs or clean utensils to serve.</li></ul><h3>Customers</h3><ul><li>If a customer asks what is in a dish, check the ingredients and answer honestly. A wrong guess about an allergy can be dangerous.</li><li>Treat every complaint seriously. Write it down, find the cause and fix it.</li></ul><h3>Ready for an inspection</h3><ul><li>Ask your local authority which permits and rules apply where you trade.</li><li>Keep your records, worksheets and certificates together, ready to show an inspector.</li></ul>',
		'assign'  => array( 'Module 4 assignment: Inspection readiness', 'module-4-assignment-inspection-readiness', '<p>Get your business ready to show an inspector, or a customer, how you keep food safe.</p><p class="st-time"><strong>Time:</strong> ' . $ss_practice[4] . '. Sending it takes a few minutes.</p><h3>What to do</h3><ol><li>Work through the ' . $ss_sheet( 4 ) . ' with your team. Print it, or copy it into a notebook.</li><li>Put your records from Modules 1 to 3 together in one folder or file.</li><li>Upload a photo or PDF of the completed checklist below, with a short note (2 marks): what are your two most important actions this month?</li></ol><h3>How it is marked</h3><ul><li>Completed checklist: 4 marks</li><li>Records kept together: 4 marks</li><li>Short note with two actions: 2 marks</li></ul><p>Total 10 marks. You pass with 6 marks or more.</p>' ),
		'quiz'    => array(
			array( 'multiple_choice', 'A member of staff has diarrhoea. What should happen?', 'They stay away from preparing or serving food until they are well.', array( 'They stay away from preparing or serving food until they are well', 'They keep working but wear gloves', 'They only serve drinks', 'They work if they feel strong enough' ), 0 ),
			array( 'multiple_choice', 'A customer asks if a dish contains peanuts and you are not sure. What should you do?', 'Check the ingredients and answer honestly. A wrong guess about an allergy can be dangerous.', array( 'Say no, so you do not lose the sale', 'Check the ingredients and tell them honestly', 'Tell them to pick something else without checking', 'Say it probably has a little, but it should be fine' ), 1 ),
			array( 'multiple_choice', 'Who should you ask about the permits your food business needs?', 'Your local authority can tell you which permits and rules apply where you trade.', array( 'Your local authority', 'Your suppliers', 'Your customers', 'Nobody, small businesses never need permits' ), 0 ),
			array( 'true_false', 'Food on display should be covered and served with tongs or clean utensils.', 'True. Covering food and using utensils protects it from dust, flies and hands.', array( 'True', 'False' ), 0 ),
			array( 'true_false', 'Writing down customer complaints helps you stop the same problem from happening again.', 'True. A simple complaints record shows patterns and helps you fix the cause.', array( 'True', 'False' ), 0 ),
		),
	),
);

$ss_built = array();
foreach ( $ss_modules as $ss_n => $ss_m ) {
	$ss_t  = $ss_topic( $ss_m['topic'][0], $ss_m['topic'][1] . ' ' . $ss_phone_time . ', plus practice at work: ' . $ss_practice[ $ss_n ] . '.', $ss_n );
	$ss_nav = '<nav class="ac-lesson" aria-label="Lesson tools"><a href="' . esc_url( home_url( '/safe-trade/?learning=modules' ) ) . '">← Modules</a><span>Module ' . (int) $ss_n . ' of ' . count($ss_modules) . '</span><a href="#transcript">Transcript</a><a href="#worksheet">Worksheet</a></nav>';
    $ss_c  = $ss_nav . $ss_video_block( $ss_n, $ss_m['video'], $ss_transcript( $ss_n ) );
	$ss_c .= '<h3 class="st-lesson-intro">In this lesson</h3>' . $ss_m['body'] . $ss_ws_block( $ss_n ) . $ss_sample_note;
	$ss_l  = $ss_lesson( $ss_t, $ss_m['lesson'][0], $ss_m['lesson'][1], $ss_c, 1 );
	if ( $ss_ws[ $ss_n ]['id'] ) {
		update_post_meta( $ss_l, '_tutor_attachments', array( $ss_ws[ $ss_n ]['id'] ) );
		wp_update_post( array( 'ID' => $ss_ws[ $ss_n ]['id'], 'post_parent' => $ss_l ) );
	}
	list( $ss_q, $ss_qq ) = safetrade_create_quiz( $ss_t, 'Module ' . $ss_n . ' quiz', 'Five quick questions on the lesson. You need 4 right answers to pass. You can try as often as you like.', 2, $ss_m['quiz'], 70 );
	$ss_a = $ss_lesson( $ss_t, $ss_m['assign'][0], $ss_m['assign'][1], $ss_m['assign'][2], 3 );
	wp_update_post( array( 'ID' => $ss_a, 'post_content' => $ss_m['assign'][2] . '[safetrade_assignment id="' . $ss_a . '"]' ) );
	update_post_meta( $ss_a, '_st_assignment', 1 );
	update_post_meta( $ss_a, '_st_total_marks', 10 );
	update_post_meta( $ss_a, '_st_pass_marks', 6 );
	if ( $ss_ws[ $ss_n ]['id'] ) {
		update_post_meta( $ss_a, '_tutor_attachments', array( $ss_ws[ $ss_n ]['id'] ) );
	}
	$ss_built[ $ss_n ] = array( 'topic' => $ss_t, 'lesson' => $ss_l, 'quiz' => $ss_q, 'qq' => $ss_qq, 'assign' => $ss_a );
}

/* -------------------------------------------------------------------------
 * 6. Pages, front page and menu
 * ---------------------------------------------------------------------- */

$ss_course_url    = get_permalink( $ss_course_id );
$ss_account_url   = home_url( '/safe-trade/?learning=account' );
$ss_html          = function ( $html ) {
	return "<!-- wp:html -->\n{$html}\n<!-- /wp:html -->\n\n";
};

$ss_total_mb = 0;
$ss_max_mb   = 0;
foreach ( $ss_media as $ss_i ) {
	$ss_total_mb += $ss_i['size'];
	$ss_max_mb    = max( $ss_max_mb, $ss_i['size'] );
}

$ss_photo = safetrade_add_media( 'kitchen.webp', base64_decode( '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' ), 'Rinsing tomatoes under running water' );
update_option( 'st_kitchen_photo', $ss_photo );
$ss_skills = array(
    1 => 'Set up a clean work area and keep raw food away from cooked food.',
    2 => 'Check cooking temperatures and know when to chill leftovers.',
    3 => 'Choose safe water and check ingredients before you buy.',
    4 => 'Protect food on display and prepare for an inspection.',
);
$ss_cards = '';
foreach ( $ss_modules as $ss_n => $ss_m ) {
    $ss_cards .= '<a class="st-card" href="' . esc_url( get_permalink( $ss_built[ $ss_n ]['lesson'] ) ) . '">'
        . '<span class="st-card__num">Module 0' . (int) $ss_n . '</span>'
        . '<span class="st-card__title">' . esc_html( preg_replace( '/^Module [0-9]+: /', '', $ss_m['topic'][0] ) ) . '</span>'
        . '<span class="st-card__desc">' . esc_html( $ss_skills[ $ss_n ] ) . '</span>'
        . '<span class="st-card__meta">20 min on your phone + ' . esc_html( $ss_practice[ $ss_n ] ) . ' <span aria-hidden="true">&#8594;</span></span></a>';
}
$ss_trade_url     = home_url( '/safe-trade/' );
$ss_trade_content =
    $ss_html( '<section class="st-hero"><div class="st-hero__text"><p class="st-eyebrow">SAFE TRADE</p>'
        . '<h1 class="st-hero__title">Food safety for your business</h1>'
        . '<p class="st-hero__lead">From washing produce to serving customers, practise safe food handling in your own kitchen. A short course for small food businesses in Namibia.</p>'
        . '<div class="st-actions"><a class="st-btn" href="' . esc_url( $ss_course_url ) . '">Start course &nbsp; &#8594;</a>'
        . '<a class="st-btn st-btn--ghost" href="' . esc_url( wp_login_url( $ss_trade_url ) ) . '">Log in</a></div></div>'
        . ( $ss_photo ? '<img class="st-photo" src="' . esc_url( wp_get_attachment_url( $ss_photo ) ) . '" alt="A cook rinses tomatoes under running water" width="900" height="900" fetchpriority="high">' : '' ) . '</section>' )
    . $ss_html( '<h2 class="st-h2">Your four modules</h2><p class="st-subtitle">' . esc_html( $ss_time_line ) . ' The course covers the World Health Organization&#8217;s Five Keys to Safer Food.</p><div class="st-cards">' . $ss_cards . '</div>' )
	. $ss_html( '<section class="st-features"><h2 class="st-h2">Built for phones and slow data</h2><div class="st-feature-grid">'
		. '<div class="st-feature"><span class="st-feature__icon" aria-hidden="true">&#9654;</span><h3>Small videos</h3><p>Each lesson video is ' . esc_html( number_format( ceil( $ss_max_mb / 100000 ) / 10, 1 ) ) . ' MB or less and only loads when you press play.</p></div>'
		. '<div class="st-feature"><span class="st-feature__icon" aria-hidden="true">CC</span><h3>Captions and transcripts</h3><p>Follow without sound in a busy kitchen, or read the transcript instead of watching.</p></div>'
		. '<div class="st-feature"><span class="st-feature__icon" aria-hidden="true">&#8595;</span><h3>Save for offline</h3><p>Download videos and worksheets once on WiFi and use them anywhere.</p></div>'
		. '<div class="st-feature"><span class="st-feature__icon" aria-hidden="true">&#10003;</span><h3>Pick up where you left off</h3><p>Your progress is saved after every lesson, quiz and assignment.</p></div>'
		. '</div></section>' )
	. $ss_html( '<section class="st-staff-teaser"><div><h2 class="st-h2">For Meno staff</h2><p>Enrol learners, review assignments and see who needs support. Download a spreadsheet of progress, quiz scores and time spent on each module.</p></div><p><a class="st-btn" href="' . esc_url( home_url( '/staff-area/' ) ) . '">Open the staff area</a></p></section>' )
	. $ss_html( '<p class="st-demo-note">This is a concept demo. The lessons are sample content written from the WHO Five Keys to Safer Food, and the learners are fictional demo accounts. <a href="' . esc_url( home_url( '/demo-guide/' ) ) . '">See how this demo covers the SAFE TRADE brief</a>.</p>' );

// Meno's own front page. Only what Meno has already told us goes here; the rest is marked as still to come.
$ss_soon         = '<span class="st-soon">To come from Meno</span>';
$ss_home_content =
	$ss_html( '<section class="st-hero"><div class="st-hero__text"><p class="st-eyebrow">Meno Safe &amp; Sustainable Foods</p>'
		. '<h1 class="st-hero__title">Safe food from small businesses</h1>'
		. '<p class="st-hero__lead">Meno runs SAFE TRADE, practical food safety training for small food businesses in Namibia. You learn on your own phone, in your own kitchen or stall.</p>'
		. '<div class="st-actions st-actions--big"><a class="st-btn" href="' . esc_url( $ss_trade_url ) . '">Open SAFE TRADE &nbsp; &#8594;</a>'
		. '<a class="st-btn st-btn--ghost" href="' . esc_url( wp_login_url( $ss_trade_url ) ) . '">Log in</a></div></div>'
		. ( $ss_photo ? '<img class="st-photo" src="' . esc_url( wp_get_attachment_url( $ss_photo ) ) . '" alt="A cook rinses tomatoes under running water" width="900" height="900" fetchpriority="high">' : '' ) . '</section>' )
	. $ss_html( '<section class="st-block" id="who"><h2 class="st-h2">Who we are</h2><p>Meno Safe &amp; Sustainable Foods helps small food businesses in Namibia handle food safely. Owners and staff learn at their own pace and put each lesson into practice the same day.</p>'
		. '<p class="st-demo-note">Meno&#8217;s own story, team and photos go here. ' . $ss_soon . '</p></section>' )
	. $ss_html( '<section class="st-block"><h2 class="st-h2">How SAFE TRADE works</h2><ol class="st-steps"><li><strong>Learn.</strong> Watch a short video or read the lesson, then answer five questions. ' . $ss_phone_time . ' for each module.</li><li><strong>Practise.</strong> Use the worksheet where you work and send photos of what you did. This takes from one meeting to five working days.</li><li><strong>Get feedback.</strong> Meno&#8217;s team marks your work and confirms when you have finished.</li></ol>'
		. '<p><a class="st-btn st-btn--light" href="' . esc_url( home_url( '/about/' ) ) . '">More about SAFE TRADE</a></p></section>' )
	. $ss_html( '<section class="st-block" id="contact"><h2 class="st-h2">Contact Meno</h2><dl class="st-contact"><div><dt>Phone and WhatsApp</dt><dd>' . $ss_soon . '</dd></div><div><dt>Email</dt><dd>' . $ss_soon . '</dd></div><div><dt>Office</dt><dd>' . $ss_soon . '</dd></div></dl>'
		. '<p>Already on the course and forgot your password? Ask Meno&#8217;s team for a new one.</p></section>' )
	. $ss_html( '<p class="st-demo-note">This is a concept demo, not Meno&#8217;s official website. <a href="' . esc_url( home_url( '/demo-guide/' ) ) . '">Demo guide</a> &nbsp; <a href="' . esc_url( home_url( '/handover/' ) ) . '">Handover pack</a></p>' );

// What Meno receives at the end. Say plainly what can be tried now and what does not exist yet.
$ss_tag_now  = '<span class="st-state st-state--now">Try it in this demo</span>';
$ss_tag_then = '<span class="st-state">Made at handover</span>';
$ss_tag_todo = '<span class="st-state st-state--todo">Still to come</span>';
$ss_pack = array(
	array( 'Administrator access', $ss_tag_now, 'Full control of the website and the course: pages, lessons, accounts and settings. Meno&#8217;s team also gets staff accounts for daily work, without full administrator rights.', '' ),
	array( 'Full backup', $ss_tag_then, 'A copy of all the website&#8217;s files and its database, so the site can be restored or moved to another host.', '' ),
	array( 'Course materials', $ss_tag_now, 'One ZIP file with the lessons, quizzes, worksheets, videos and captions, for STREAMING or for safe keeping. Staff download it under Reports.', '<a class="st-btn st-btn--light" href="' . esc_url( home_url( '/staff-area/#st-exports' ) ) . '">Open Reports</a>' ),
	array( 'Course data', $ss_tag_now, 'A spreadsheet (CSV) with each learner&#8217;s progress, quiz scores, time spent and assignments. Staff download it under Reports whenever they need it.', '' ),
	array( 'Staff training', $ss_tag_now, 'Five short videos on enrolling learners, following progress and marking work, with captions built in.', '<a class="st-btn st-btn--light" href="' . esc_url( home_url( '/staff-training/' ) ) . '">Watch the videos</a>' ),
	array( 'Written user guide', '<span class="st-state st-state--now">Ready to read</span>', 'A short guide to the daily work in the staff area: enrol, follow, mark, confirm and report. Opens on a phone and prints on A4.', '<a class="st-btn st-btn--light" href="' . esc_url( home_url( '/user-guide/' ) ) . '">Open the user guide</a>' ),
	array( 'Hosting and licence costs', $ss_tag_todo, 'A list of what has to be renewed, when, and what it costs. The amounts are not known yet.', '' ),
);
$ss_pack_html = '';
foreach ( $ss_pack as $ss_p ) {
	$ss_pack_html .= '<li class="st-pack__item"><h3>' . $ss_p[0] . '</h3>' . $ss_p[1] . '<p>' . $ss_p[2] . '</p>' . $ss_p[3] . '</li>';
}
$ss_costs = '';
foreach ( array( 'Website hosting' => '', 'Website address (domain name)' => '', 'WordPress' => 'free', 'Astra theme, free version' => 'free', 'Tutor LMS, free version' => 'free' ) as $ss_k => $ss_v ) {
	$ss_costs .= '<tr><th scope="row">' . $ss_k . '</th><td>' . ( $ss_v ? 'Free software, no licence to renew' : $ss_tag_todo ) . '</td></tr>';
}

// The user guide for Meno's team. Written from the staff area as it works: change it when a button or rule there changes.
$ss_guide_parts = array(
	'start'    => array( 'Log in', '<ol><li>Open the site and tap <strong>Log in</strong> in the menu.</li><li>Type the staff username and password. On a private phone, tick <strong>Keep me logged in</strong>.</li><li>The <strong>Staff area</strong> opens. It has five tabs: Overview, To mark, Learners, Enrol and Reports.</li></ol>'
		. '<p>To change the password, open <strong>My account</strong> in the menu. To stop work on a shared phone, tap <strong>Log out</strong>.</p>' ),
	'daily'    => array( 'Check what needs attention', '<ol><li>Open <strong>Overview</strong>. <strong>Needs attention</strong> is at the top.</li><li>Tap <strong>Mark</strong> to open work that waits for a mark, or <strong>Open</strong> to see the learner.</li></ol>'
		. '<p>A learner appears there when:</p><ul><li>an assignment waits for a mark</li><li>everything is passed and the completion record must be confirmed</li><li>a quiz has not been passed yet</li><li>nothing was done for 7 days or more</li><li>an assignment must be sent again, or the course has not been started.</li></ul>' ),
	'enrol'    => array( 'Enrol a learner', '<ol><li>Open <strong>Enrol</strong>.</li><li>Type the name, and a cellphone number, an email address or both. Add the business name.</li><li>Check the cellphone number. The learner logs in with it.</li><li>Tap <strong>Enrol learner</strong>. The login details appear at the top.</li><li>Tap <strong>Send to learner</strong> and choose WhatsApp, SMS or another app. On a computer the message is copied, ready to paste.</li></ol>'
		. '<p class="st-tip"><strong>The password is shown only once.</strong> Send it before leaving the page. If it is lost, give a new one.</p>' ),
	'password' => array( 'Give a learner a new password', '<ol><li>Open <strong>Learners</strong> and tap the learner&#8217;s name.</li><li>Tap <strong>New password</strong> and confirm.</li><li>Tap <strong>Send to learner</strong>. The old password no longer works.</li></ol>' ),
	'number'   => array( 'Correct a cellphone number', '<ol><li>Open <strong>Learners</strong> and tap the learner&#8217;s name.</li><li>Tap <strong>Edit number</strong> (<strong>Add a number</strong> if none is saved), type the right number and tap <strong>Save number</strong>.</li><li>Tap <strong>Tell</strong> the learner on WhatsApp. The learner logs in with the new number and the same password.</li></ol>'
		. '<p>All progress is kept. The old number no longer works. A number that another learner uses is refused.</p>' ),
	'follow'   => array( 'Follow and remind learners', '<ol><li>Open <strong>Learners</strong>. Type a name or business to search, or tap <strong>Needs attention</strong>, <strong>In progress</strong>, <strong>Completed</strong> or <strong>Not started</strong>.</li><li>Tap a name to see quiz scores, time spent, assignments and the last active date.</li><li>Tap <strong>Remind on WhatsApp</strong>. WhatsApp opens with a message that names the next step. Read it, then send it there.</li></ol>'
		. '<p>The site itself sends no messages. If no cellphone number is saved, WhatsApp asks who should get the message.</p>' ),
	'mark'     => array( 'Mark an assignment', '<ol><li>Open <strong>To mark</strong>.</li><li>Tap a photo to see it large. Read the learner&#8217;s note.</li><li>Go through the <strong>Marking points</strong> above the mark and add up the marks. The business name is at the top.</li><li>Type the marks out of 10. <strong>6 or more passes.</strong></li><li>Write feedback: what was good, and what to do better. With 5 or less, feedback is required.</li><li>Tap <strong>Save mark</strong>, then <strong>Tell</strong> the learner on WhatsApp.</li></ol>'
		. '<p>With 5 or less, the learner must send the work again. The new version then appears under To mark.</p><p>To correct a mark, open the work under <strong>Marked</strong>, change it and tap <strong>Update mark</strong>.</p>' ),
	'confirm'  => array( 'Confirm completion', '<p>A learner finishes by completing 4 lessons, passing 4 quizzes and passing 4 assignments. A quiz needs 4 of 5 right answers and can be tried as often as needed.</p><ol><li>Open <strong>Learners</strong>, tap <strong>Completed</strong> and open the learner.</li><li>Tap <strong>Confirm completion</strong>. The record gets a number.</li><li>Tap <strong>Tell</strong> the learner on WhatsApp. The learner can now open, print or share the record.</li></ol>'
		. '<p>If a mark is later lowered to 5 or less, the record stops counting until the work is passed again.</p>' ),
	'reports'  => array( 'Download reports and copies', '<p>Open <strong>Reports</strong>.</p><ul><li><strong>Download progress report (CSV)</strong> gives one row for each learner. It opens in Excel or Google Sheets. <strong>Assignments sent back, not yet passed</strong> shows who still has work to improve.</li><li><strong>Download course materials (ZIP)</strong> gives the lessons, quizzes, worksheets, videos and captions. The file is large, so use WiFi.</li></ul>'
		. '<p class="st-tip">The progress report holds names and contact details. Keep it private.</p>' ),
	'who'      => array( 'What needs an administrator', '<p>A staff account does the work in this guide. It cannot change the course or other accounts. An administrator account can.</p><table class="st-table st-who"><thead><tr><th>Task</th><th>Who</th></tr></thead><tbody>'
		. '<tr><th scope="row">Edit a lesson, video, worksheet or quiz</th><td>Administrator. Staff training videos 2 and 3 show how.</td></tr>'
		. '<tr><th scope="row">Change pages, such as Meno home</th><td>Administrator</td></tr>'
		. '<tr><th scope="row">Add a staff account</th><td>Administrator: in WordPress, Users, Add User, role <strong>Platform staff</strong></td></tr>'
		. '<tr><th scope="row">Correct a learner&#8217;s name or email address</th><td>Administrator: in WordPress, Users</td></tr>'
		. '<tr><th scope="row">Remove a learner</th><td>Administrator: in WordPress, Users, Delete, <strong>Delete all content</strong>, Confirm Deletion. This cannot be undone.</td></tr>'
		. '<tr><th scope="row">Backup, updates and hosting</th><td>Administrator or the hosting company</td></tr></tbody></table>' ),
	'problems' => array( 'When something goes wrong', '<dl class="st-faq"><dt>A learner cannot log in</dt><dd>Check <strong>Log in with</strong> under the learner&#8217;s name. If it is right, give a new password.</dd>'
		. '<dt>The cellphone number was typed wrong</dt><dd>Open the learner under <strong>Learners</strong> and tap <strong>Edit number</strong>. See part 5.</dd>'
		. '<dt>&#8220;Not enrolled yet&#8221; appears</dt><dd>The message says what is wrong. What was typed stays in the form, so correct it and tap <strong>Enrol learner</strong> again.</dd>'
		. '<dt>A learner has a weak signal</dt><dd>Quiz answers and photos stay on the learner&#8217;s phone until they are sent. Ask the learner to keep the page open and try again with a better signal.</dd>'
		. '<dt>The staff password is lost</dt><dd>Tap <strong>Lost your password?</strong> on the login page to get a link by email, or ask an administrator.</dd></dl>' ),
	'help'     => array( 'Get help', '<p>Support contact: <span class="st-soon">Still to come</span></p><p>Five short videos show this work, and how an administrator edits lessons and quizzes: open <strong>Reports</strong> and tap <strong>Watch the staff training videos</strong>.</p>' ),
);
$ss_guide_toc  = '';
$ss_guide_body = '';
$ss_guide_n    = 0;
foreach ( $ss_guide_parts as $ss_gk => $ss_gp ) {
	++$ss_guide_n;
	$ss_guide_toc  .= '<li><a href="#guide-' . $ss_gk . '">' . $ss_guide_n . '. ' . $ss_gp[0] . '</a></li>';
	$ss_guide_body .= '<section id="guide-' . $ss_gk . '"><h2>' . $ss_guide_n . '. ' . $ss_gp[0] . '</h2>' . $ss_gp[1] . '</section>';
}
$ss_user_guide = $ss_html(
	'<div class="st-guide"><p class="st-subtitle">For Meno&#8217;s staff. How to enrol learners, follow them, mark their work and confirm completion.</p>'
	. '<p class="st-guide__do"><button type="button" class="st-btn" data-print>Print or save as PDF</button><a class="st-btn st-btn--light" href="' . esc_url( home_url( '/staff-area/' ) ) . '">Open the staff area</a></p>'
	. '<nav class="st-guide__toc" aria-label="In this guide"><ul>' . $ss_guide_toc . '</ul></nav>' . $ss_guide_body . '</div>'
);
$ss_handover_content = $ss_html(
	'<p class="st-subtitle">What Meno receives on 14 May 2027, so Meno&#8217;s team can run SAFE TRADE on its own.</p>'
	. '<ul class="st-pack">' . $ss_pack_html . '</ul>'
	. '<section class="st-block"><h2 class="st-h2">Costs to renew</h2><table class="st-table st-costs"><thead><tr><th>Item</th><th>Cost and renewal date</th></tr></thead><tbody>' . $ss_costs . '</tbody></table>'
	. '<p class="st-small">This demo uses no paid plugins or themes. The hosting and address figures are added once they are agreed.</p></section>'
);

$ss_about_content = $ss_html(
	'<div class="st-prose"><h2>About SAFE TRADE</h2><p>SAFE TRADE is a learning platform by Meno Safe &amp; Sustainable Foods. It helps small food businesses in Namibia access practical food safety training on their phones, so owners and staff can learn at their own pace and put each lesson into practice the same day.</p>'
	. '<h3>How learning works</h3><ol><li>Meno&#8217;s team enrols you with your cellphone number or email address and sends you a password.</li><li>Open a module: watch the short captioned video or read the transcript.</li><li>Download the worksheet and use it in your own kitchen or stall. Depending on the module this takes from one meeting to five working days.</li><li>Take the quiz. See which answers were right and why, and try again until you pass.</li><li>Upload your assignment from your phone. Meno&#8217;s team marks it and leaves feedback. It counts as done when it is passed.</li></ol>'
	. '<h3>Getting help</h3><p>Forgot your password? Ask Meno&#8217;s team for a new one. If you gave an email address, you can also use <a href="' . esc_url( wp_lostpassword_url() ) . '">Lost your password</a> on the login page. For anything else, Meno&#8217;s support contact details will appear here on the live platform.</p>'
	. '<h3>About this concept demo</h3><p>This site is a concept demo prepared by Cantex Digital Marketing Solutions for Meno&#8217;s SAFE TRADE application. It runs on WordPress with the free Tutor LMS plugin and the free Astra theme. The lesson content is sample content written from the World Health Organization&#8217;s <em>Five Keys to Safer Food</em>; on the live platform it is replaced by Meno&#8217;s own approved materials. All learners and their activity are fictional demo data.</p></div>'
);

$ss_rows = array(
	array( 'Website and learning page', 'A short menu that works on phones; a Meno home page that shows how the refreshed website can look; a SAFE TRADE page with the course introduction and log in. Meno enrols the learners, who open all four modules and resume from My learning.', array( 'Meno home' => home_url( '/' ), 'SAFE TRADE' => $ss_trade_url ) ),
	array( 'Sample lesson', 'Module 1 is a complete lesson: captioned video with a WebVTT caption track, transcript, written lesson, worksheet, quiz and assignment upload. Video size and length are shown so data use can be checked on a phone with Meno.', array( 'Module 1 lesson' => get_permalink( $ss_built[1]['lesson'] ) ) ),
	array( 'Four modules uploaded', 'All four modules have a video with captions, a downloadable worksheet PDF, a five question quiz and an assignment that learners upload from their phone.', array( 'Course curriculum' => $ss_course_url ) ),
	array( 'Progress reporting', 'Staff area with enrolment, completion rates, time spent per module, quiz scores and assignment submissions, plus a spreadsheet (CSV) export. Visible to administrators and to a Platform staff role.', array( 'Staff area' => home_url( '/staff-area/' ) ) ),
	array( 'Testing and fixes', 'Before handover, check page loading, video playback, quiz submission and assignment upload on desktop and on a phone over a throttled 3G connection. Record the results and any fixes.', array() ),
	array( 'Handover', 'Administrator access, a course materials export (ZIP with lessons, quizzes, worksheets, videos and captions) for STREAMING, staff training videos, a short written guide and a list of hosting and licence renewal costs.', array( 'Handover pack' => home_url( '/handover/' ), 'User guide' => home_url( '/user-guide/' ), 'Staff training' => home_url( '/staff-training/' ) ) ),
);
$ss_table = '<div class="st-scroll"><table class="st-table st-table--brief"><thead><tr><th>What the brief asks for</th><th>Where to see it in this demo</th></tr></thead><tbody>';
foreach ( $ss_rows as $ss_r ) {
	$ss_links = '';
	foreach ( $ss_r[2] as $ss_lbl => $ss_url ) {
		$ss_links .= ' <a class="st-chip st-chip--link" href="' . esc_url( $ss_url ) . '">' . esc_html( $ss_lbl ) . '</a>';
	}
	$ss_table .= '<tr><th scope="row">' . esc_html( $ss_r[0] ) . '</th><td>' . $ss_r[1] . $ss_links . '</td></tr>';
}
$ss_table .= '</tbody></table></div>';

$ss_guide_content = $ss_html(
	'<div class="st-prose"><h2>Explore SAFE TRADE</h2><p>Follow a lesson from the kitchen to the staff report. All learner records in this demo are fictional.</p>'
    . '<ol class="st-tour"><li><a href="' . esc_url( get_permalink( $ss_built[1]['lesson'] ) ) . '">Open the first lesson</a><br>Play the captioned video or read the transcript, then download the worksheet.</li>'
    . '<li><a href="' . esc_url( home_url( '/staff-area/#st-learners' ) ) . '">Find a learner</a><br>Search for Selma and see their progress, time and quiz scores.</li>'
    . '<li><a href="' . esc_url( home_url( '/staff-area/#st-assignments' ) ) . '">Review the work</a><br>Open an assignment, look at the feedback form and use Reports to download the report.</li><li><a href="' . esc_url( home_url( '/staff-area/#st-learners' ) ) . '">Confirm a finished learner</a><br>Martha has passed everything. Open that entry and confirm the completion record.</li></ol>'
    . '<h3>SAFE TRADE brief</h3>' . $ss_table
	. '<h3>Extras included</h3><ul><li>Assignment uploads and marking with feedback, built with free code (no paid add on).</li><li>Time spent per module, counted only while a lesson or quiz is open and in use.</li><li>A Platform staff role, so Meno staff can see reports, mark work and enrol learners without full administrator rights.</li><li>Course materials export (ZIP) for STREAMING and for backup.</li><li>Captions burned into every video plus a separate WebVTT caption track, and a full transcript under each video.</li><li>Data use shown next to every video, videos load only on play, and a Save for offline link.</li><li>Learners without an email address: they enrol and log in with a cellphone number, and staff can give them a new password.</li><li>Weak signal: photos, notes and quiz answers stay on the phone until they are sent.</li><li>A completion record that staff confirm and the learner prints or shares as a picture.</li><li>Reminders to learners through the staff member&#8217;s own WhatsApp, with the message ready to send.</li><li>Five short staff training videos.</li></ul>'
	. '<h3>Try another role</h3><div class="st-scroll"><table class="st-table"><thead><tr><th>Role</th><th>Username</th><th>Password</th></tr></thead><tbody><tr><td>Administrator</td><td>admin</td><td>password</td></tr><tr><td>Platform staff (Meno)</td><td>staff</td><td>SafeTrade2026!</td></tr><tr><td>Learner, halfway</td><td>selma</td><td>SafeServe2026!</td></tr><tr><td>Learner, just started</td><td>petrus</td><td>SafeServe2026!</td></tr><tr><td>Learner, finished with a completion record</td><td>hilma</td><td>SafeServe2026!</td></tr></tbody></table></div>'
	. '<p class="st-small">You are logged in as admin when the demo opens. Choose Log out in the menu to try another role. Use these sample passwords only in this demo.</p></div>'
);

$ss_pages = array(
	'home'           => array( 'Home', $ss_home_content ),
	'safe-trade'     => array( 'SAFE TRADE', $ss_trade_content ),
	'about'          => array( 'About', $ss_about_content ),
	'staff-area'     => array( 'Staff area', $ss_html( '[safetrade_staff_area]' ) ),
	'staff-training' => array( 'Staff training', $ss_html( '<p class="st-subtitle">Short walkthroughs for Meno staff. Each has captions built in.</p>[safetrade_staff_training]' ) ),
	'handover'       => array( 'Handover pack', $ss_handover_content ),
	'user-guide'     => array( 'User guide', $ss_user_guide ),
	'demo-guide'     => array( 'Demo guide', $ss_guide_content ),
);
$ss_page_ids = array();
$ss_order    = 1;
foreach ( $ss_pages as $ss_slug => $ss_pg ) {
	$ss_page_ids[ $ss_slug ] = safetrade_insert( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $ss_pg[0], 'post_name' => $ss_slug, 'post_content' => $ss_pg[1], 'menu_order' => $ss_order++ ) );
	update_post_meta( $ss_page_ids[ $ss_slug ], 'site-sidebar-layout', 'no-sidebar' );
	update_post_meta( $ss_page_ids[ $ss_slug ], 'site-content-layout', 'page-builder' === $ss_slug ? 'page-builder' : 'plain-container' );
}
update_post_meta( $ss_page_ids['home'], 'site-post-title', 'disabled' );
update_post_meta( $ss_page_ids['safe-trade'], 'site-post-title', 'disabled' );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $ss_page_ids['home'] );

$ss_menu_id = wp_create_nav_menu( 'SAFE TRADE main menu' );
if ( ! is_wp_error( $ss_menu_id ) ) {
	$ss_items = array(
		array( 'Home', 'page', $ss_page_ids['home'] ),
		array( 'SAFE TRADE', 'page', $ss_page_ids['safe-trade'] ), // Reads My learning for a learner who is logged in.
		array( 'Course', tutor()->course_post_type, $ss_course_id ),
		array( 'My account', 'custom', $ss_account_url ),
		array( 'About', 'page', $ss_page_ids['about'] ),
		array( 'Staff area', 'page', $ss_page_ids['staff-area'] ),
		array( 'Handover pack', 'page', $ss_page_ids['handover'] ),
		array( 'Demo guide', 'page', $ss_page_ids['demo-guide'] ),
	);
	foreach ( $ss_items as $ss_pos => $ss_it ) {
		if ( ! $ss_it[2] ) {
			continue;
		}
		wp_update_nav_menu_item( $ss_menu_id, 0, array( 'menu-item-title' => $ss_it[0], 'menu-item-type' => 'custom' === $ss_it[1] ? 'custom' : 'post_type', 'menu-item-url' => 'custom' === $ss_it[1] ? $ss_it[2] : '', 'menu-item-object' => $ss_it[1], 'menu-item-object-id' => 'custom' === $ss_it[1] ? 0 : $ss_it[2], 'menu-item-status' => 'publish', 'menu-item-position' => $ss_pos + 1 ) );
	}
	$ss_loc = (array) get_theme_mod( 'nav_menu_locations', array() );
	foreach ( array_keys( get_registered_nav_menus() ) as $ss_l ) {
		if ( in_array( $ss_l, array( 'primary', 'mobile_menu' ), true ) ) {
			$ss_loc[ $ss_l ] = $ss_menu_id;
		}
	}
	if ( empty( $ss_loc ) ) {
		$ss_loc['primary'] = $ss_menu_id;
	}
	set_theme_mod( 'nav_menu_locations', $ss_loc );
}

/* -------------------------------------------------------------------------
 * 7. Theme settings and brand styling
 * ---------------------------------------------------------------------- */

$ss_astra = (array) get_option( 'astra-settings', array() );
$ss_astra['footer-copyright-editor']        = 'Demo built by Cantex Digital Marketing Solutions';
$ss_astra['site-sidebar-layout']            = 'no-sidebar';
$ss_astra['single-page-sidebar-layout']     = 'no-sidebar';
$ss_astra['archive-post-sidebar-layout']    = 'no-sidebar';
$ss_astra['ast-header-responsive-logo-width'] = array( 'desktop' => 150, 'tablet' => 130, 'mobile' => 118 );
$ss_astra['display-site-title-responsive']  = array( 'desktop' => 0, 'tablet' => 0, 'mobile' => 0 );
$ss_astra['display-site-tagline-responsive'] = array( 'desktop' => 0, 'tablet' => 0, 'mobile' => 0 );
update_option( 'astra-settings', $ss_astra );

$ss_css = '
:root{--st-deep:#174a2b;--st-green:#1f5c36;--st-leaf:#5f9e4a;--st-mint:#e8f2e3;--st-mint2:#f3f8f0;--st-ink:#10301b;--st-clay:#c4623e;--tutor-color-primary:#1f5c36;--tutor-color-primary-rgb:31,92,54;--tutor-color-primary-hover:#174a2b;}
body{color:#1e2b22;font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;}
h1,h2,h3,.entry-title{font-family:Georgia,"Times New Roman",serif;color:var(--st-ink);letter-spacing:-.01em;}
a{color:var(--st-green);}
.st-concept-bar{background:var(--st-mint);color:var(--st-deep);font-size:.82rem;text-align:center;padding:6px 14px;line-height:1.4;border-bottom:1px solid #d3e6cb;}
.main-header-menu .menu-link,.ast-header-break-point .main-header-menu .menu-link{color:var(--st-deep);font-weight:600;}
.main-header-menu .current-menu-item>.menu-link{color:var(--st-leaf);}
.site-footer,.site-footer .site-below-footer-wrap,.site-footer .site-primary-footer-wrap,.site-footer .ast-builder-grid-row-container,.ast-small-footer{background:var(--st-deep)!important;color:#dfeedd!important;}
.site-footer .ast-footer-copyright,.site-footer .ast-footer-copyright p{color:#e6f1e2!important;font-size:.9rem;}
.site-footer a,.ast-small-footer a{color:#fff!important;}
.ast-footer-copyright{color:#dfeedd;}
.st-hero{display:grid;grid-template-columns:1.15fr 1fr;align-items:stretch;background:#103f34;border-radius:18px;overflow:hidden;margin:4px 0 48px}
.st-hero__text{align-self:center;padding:clamp(28px,4vw,60px)}
.st-hero .st-eyebrow,.st-card__num{font:700 .76rem/1.5 system-ui;letter-spacing:.14em;text-transform:uppercase;color:#ffd584;margin:0 0 20px}
.st-hero .st-hero__title{font:normal clamp(2.6rem,5vw,4.65rem)/1.02 Georgia,serif;letter-spacing:-.045em;color:white;margin:0 0 22px;text-wrap:balance}
.st-hero .st-hero__lead{color:#eef5ed;line-height:1.6;font-size:1.06rem;margin:0;max-width:42ch}
.st-hero .st-photo{height:100%;width:100%;object-fit:cover;object-position:50% 40%;min-height:0;aspect-ratio:1}
.st-actions{display:flex;flex-wrap:wrap;gap:12px;margin:28px 0 0}
.st-btn,a.st-btn,button.st-btn{display:inline-flex;align-items:center;justify-content:center;padding:14px 20px;color:white!important;background:var(--st-green);border:0;border-radius:8px;text-decoration:none!important;font:650 1rem/1.25 system-ui;cursor:pointer}
a.st-btn:hover,button.st-btn:hover{background:#103f34}
.st-hero a.st-btn{color:#10382e!important;background:#ffce74}
.st-hero a.st-btn:hover{background:#ffe2a6}
.st-hero a.st-btn--ghost{color:white!important;background:transparent;box-shadow:inset 0 0 0 1px #aac5b9}
.st-hero a.st-btn--ghost:hover{background:#24594b}
.st-btn.st-btn--light{background:var(--st-mint);color:var(--st-deep)!important}
.st-btn.st-btn--light:hover{background:#d5e7ce}
.st-btn.st-btn--small{padding:10px 16px;font-size:.92rem}
.st-h2{font-size:clamp(1.8rem,3vw,2.45rem);letter-spacing:-.035em;margin:0 0 8px}
.st-subtitle{max-width:74ch;color:#475f54;margin:0 0 24px}
.st-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:48px}
a.st-card{display:flex;flex-direction:column;padding:22px;background:#fff;border:1px solid #d6dfd9;border-top:4px solid #267157;border-radius:10px;text-decoration:none!important;color:#183c30}
a.st-card:nth-child(2){border-top-color:#d48b36}
a.st-card:nth-child(3){border-top-color:#39838d}
a.st-card:nth-child(4){border-top-color:#b86045}
a.st-card:hover{background:#f8faf5;box-shadow:0 6px 18px #16372814}
.st-card__num{color:#436557;margin-bottom:14px}
.st-card__title{font:normal 1.5rem/1.12 Georgia,serif;letter-spacing:-.025em}
.st-card__desc{font-size:.95rem;line-height:1.55;color:#465d54;margin:12px 0 24px}
.st-card__meta{display:flex;justify-content:space-between;align-items:center;margin-top:auto;padding-top:12px;border-top:1px solid #dae4dc;font-weight:600;font-size:.88rem}
.st-card__meta span{font-size:1.4rem;line-height:1}
@media(max-width:1050px){.st-cards{grid-template-columns:1fr 1fr}}
@media(max-width:800px){
.st-hero{grid-template-columns:1fr;margin-bottom:32px}
.st-hero .st-photo{height:clamp(230px,70vw,420px);object-position:50% 43%}
.st-hero__text{padding:28px 22px}
.st-hero .st-hero__title{font-size:clamp(2.2rem,8.8vw,3.5rem)}
.st-hero .st-hero__lead{font-size:1rem}
}
@media(max-width:560px){.st-cards{grid-template-columns:1fr;gap:12px}.st-actions a.st-btn{width:100%}.st-card__desc{margin-bottom:14px}}
.st-card:focus-visible,.st-btn:focus-visible,.st-tabs a:focus-visible,.st-scroll:focus-visible{outline:3px solid #bd6419;outline-offset:4px}
.st-hero .st-btn:focus-visible{outline-color:white}
.st-features{background:var(--st-mint2);border-radius:20px;padding:30px 22px;margin:0 0 36px;}
.st-feature-grid{display:grid;grid-template-columns:1fr;gap:18px;margin-top:16px;}
@media(min-width:700px){.st-feature-grid{grid-template-columns:repeat(4,1fr);}}
.st-feature h3{font-size:1.08rem;margin:10px 0 4px;}
.st-feature p{margin:0;font-size:.95rem;color:#3d4f43;}
.st-feature__icon{display:inline-flex;width:44px;height:44px;border-radius:50%;background:var(--st-green);color:#fff;font-weight:800;align-items:center;justify-content:center;font-size:1rem;font-family:system-ui,sans-serif;}
.st-staff-teaser{display:grid;gap:12px;align-items:center;border:2px solid var(--st-mint);border-radius:20px;padding:26px 22px;margin:0 0 28px;}
@media(min-width:800px){.st-staff-teaser{grid-template-columns:1fr auto;}}
.st-demo-note{font-size:.9rem;color:#4b5d50;border-left:4px solid var(--st-leaf);padding:8px 14px;background:var(--st-mint2);border-radius:0 10px 10px 0;}
.st-sample-note{font-size:.88rem;color:#4b5d50;background:var(--st-mint2);border-radius:10px;padding:10px 14px;margin-top:22px;}
.st-video{margin:0 0 14px;}
.st-video video{width:100%;height:auto;aspect-ratio:16/9;border-radius:14px;background:#174a2b;display:block;box-shadow:0 8px 26px rgba(16,48,27,.18);}
.st-video figcaption{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px;}
.st-chip{display:inline-block;background:var(--st-mint);color:var(--st-deep);border-radius:999px;padding:4px 11px;font-size:.8rem;font-weight:600;text-decoration:none!important;}
a.st-chip--link{background:#fff;box-shadow:inset 0 0 0 1.5px var(--st-leaf);}
.st-transcript{background:#fff;border:1px solid #dbe8d4;border-radius:12px;padding:10px 14px;margin:0 0 20px;}
.st-transcript summary{cursor:pointer;font-weight:700;color:var(--st-green);}
.st-worksheet{display:flex;flex-wrap:wrap;gap:10px 20px;align-items:center;justify-content:space-between;background:var(--st-mint2);border:1px dashed var(--st-leaf);border-radius:14px;padding:14px 18px;margin:20px 0;}
.st-worksheet p{margin:0;}
.st-assign{background:#fff;border:2px solid var(--st-mint);border-radius:16px;padding:18px 18px 8px;margin:24px 0;}
.st-assign h3{margin-top:0;}
.st-upload input[type=file]{max-width:100%;padding:10px;border:1px dashed #9cc48b;border-radius:10px;width:100%;background:var(--st-mint2);}
.st-upload textarea,.st-form-grid input,.st-grade input,.st-grade textarea{width:100%;border:1px solid #c9dcc0;border-radius:10px;padding:10px;}
.st-ok{background:#e3f3dc;border-left:4px solid var(--st-leaf);padding:10px 14px;border-radius:0 10px 10px 0;}
.st-err{background:#fbe9e2;border-left:4px solid var(--st-clay);padding:10px 14px;border-radius:0 10px 10px 0;}
.st-small{font-size:.84rem;color:#5b6b60;}
.st-muted{color:#8a998e;}
.st-badge{display:inline-block;background:var(--st-mint);color:var(--st-deep);border-radius:999px;padding:2px 10px;font-size:.78rem;font-weight:700;}
.st-sublist{padding-left:18px;}
.st-sublist li{margin-bottom:8px;}
.st-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 0 18px;}
.st-table{border-collapse:collapse;width:100%;font-size:.92rem;background:#fff;}
.st-table th,.st-table td{border-bottom:1px solid #e1ebdc;padding:9px 10px;text-align:left;vertical-align:top;}
.st-table thead th{background:var(--st-mint);color:var(--st-deep);font-size:.8rem;text-transform:uppercase;letter-spacing:.04em;white-space:nowrap;}
.st-table--learners td{white-space:nowrap;}
.st-table--brief th[scope=row]{width:28%;color:var(--st-deep);}
.st-bar{display:inline-block;vertical-align:middle;width:70px;height:8px;background:#e1ebdc;border-radius:99px;overflow:hidden;}
.st-bar span{display:block;height:100%;background:var(--st-leaf);}
.st-staff section{margin:0 0 34px;scroll-margin-top:90px;}
.st-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 20px;position:sticky;top:0;background:#fff;padding:8px 0;z-index:5;}
.st-tabs a{background:var(--st-mint);color:var(--st-deep);border-radius:999px;padding:7px 14px;font-weight:700;font-size:.88rem;text-decoration:none;}
.st-kpis{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:0 0 18px;}
@media(min-width:800px){.st-kpis{grid-template-columns:repeat(4,1fr);}}
.st-kpi{background:var(--st-deep);color:#e6f1e2;border-radius:16px;padding:16px;display:flex;flex-direction:column;gap:4px;font-size:.85rem;}
.st-kpi__n{font-family:Georgia,serif;font-size:2rem;color:#fff;line-height:1;}
.st-subs{display:grid;gap:12px;}
@media(min-width:900px){.st-subs{grid-template-columns:1fr 1fr;}}
.st-sub{border:1px solid #dbe8d4;border-radius:14px;padding:14px;background:#fff;}
.st-sub.is-waiting{border-left:5px solid var(--st-clay);}
.st-sub.is-graded{border-left:5px solid var(--st-leaf);}
.st-sub p{margin:8px 0;}
.st-note{font-style:italic;color:#3d4f43;}
.st-grade{display:grid;gap:8px;margin-top:8px;}
.st-form-grid{display:grid;gap:12px;max-width:720px;}
@media(min-width:700px){.st-form-grid{grid-template-columns:1fr 1fr;}}
.st-form-grid label,.st-grade label{font-weight:600;font-size:.9rem;display:block;}
.st-export-row{display:flex;flex-wrap:wrap;gap:12px;margin:0 0 10px;}
.st-training{display:grid;gap:20px;}
@media(min-width:900px){.st-training{grid-template-columns:1fr 1fr;}}
.st-video-card{background:#fff;border:1px solid #dbe8d4;border-radius:16px;padding:14px;}
.st-video-card h3{margin:0 0 10px;font-size:1.1rem;}
.st-video-card video{width:100%;border-radius:10px;background:#174a2b;}
.st-panel{background:var(--st-mint2);border-radius:16px;padding:22px;}
.st-prose{max-width:860px;}
.st-prose h3{margin-top:1.6em;}
.tutor-course-details-page .tutor-course-thumbnail img{border-radius:16px;}

/* Tutor lesson, quiz and assignment pages: the Completed / Next footer is sticky with a transparent background, so it covered lesson text while scrolling. Keep it in the normal page flow. */
.tutor-learning-area-footer{position:static!important;bottom:auto!important;margin-top:16px;}

/* Phones: the theme\'s floating scroll to top button sat over lesson and upload text. Hide it on small screens. */
@media (max-width:768px){#ast-scroll-top,.ast-scroll-top-icon{display:none!important;}}

.st-prose .st-tour{margin:24px 0;padding:0;list-style-position:inside;background:#f3f7f3;border-radius:12px}
.st-tour li{padding:18px 22px;border-bottom:1px solid #d5e3da}
.st-tour li:last-child{border:0}
.st-tour li::marker,.st-tour a{font-weight:700;color:#175239}

/* Learner workspace */
.academy{--pine:#103f34;--line:#d9e4df;margin:12px auto 64px;max-width:1060px;color:var(--pine);font:1rem/1.55 system-ui,sans-serif}
.ac-head,.ac-nav,.ac-meter,.ac-row,.ac-lesson{display:flex;align-items:center;flex-wrap:wrap;gap:12px;justify-content:space-between}
.academy small{font-size:.75rem;letter-spacing:.13em;text-transform:uppercase;font-weight:700}
.academy h1,.academy h2{font:normal clamp(2.1rem,4vw,3rem)/1.14 Georgia,serif;letter-spacing:-.035em;margin:6px 0 12px;color:var(--pine)}
.academy>h2{font-size:1.85rem;margin:30px 0 16px}
.ac-head a{font-size:.88rem}
.academy .ac-nav{justify-content:flex-start;gap:0 28px;border-bottom:1px solid var(--line);margin:8px 0 24px}
.academy .ac-nav a,.ac-lesson a,.academy a.ac-row{text-decoration:none!important;color:var(--pine);font-weight:600}
.academy .ac-nav a{padding:12px 0;border-bottom:3px solid transparent;color:#53675f}
.academy .ac-nav a:is([aria-current],:hover){color:#10503c;border-color:#167055}
.ac-banner{background:var(--pine);color:white;display:grid;grid-template-columns:1.45fr 1fr;overflow:hidden;border-radius:16px}
.ac-banner>div{padding:clamp(24px,4vw,44px)}
.ac-banner small{color:#ffda91}
.ac-banner h2{color:white;margin:10px 0}
.ac-banner p{color:#e5f0eb;margin:0 0 22px}
.ac-banner a.st-btn{background:#ffd17b;color:#12372d!important}
.ac-banner a.st-btn:hover{background:#ffe2aa}
.ac-banner img{width:100%;height:100%;min-height:0;max-height:345px;object-fit:cover;object-position:50% 40%;align-self:center}
.ac-meter{margin:24px 0;font-size:.95rem}
.ac-meter progress{width:100%;height:10px;accent-color:#197454;border-radius:8px;overflow:hidden;border:none;background:#e1ebe6}
.ac-meter progress::-webkit-progress-bar{background:#e1ebe6}
.ac-meter progress::-webkit-progress-value{background:#197454}
.ac-unit{border:1px solid var(--line);border-radius:12px;background:white;margin:12px 0;overflow:hidden}
.ac-unit summary{display:grid;grid-template-columns:auto 1fr auto auto;gap:16px;align-items:center;cursor:pointer;list-style:none;padding:18px 22px}
.ac-unit summary::-webkit-details-marker{display:none}
.ac-unit summary b{background:#e0eee7;color:#174e38;width:40px;height:40px;border-radius:10px;display:grid;place-items:center}
.ac-unit summary:after{content:"+";font-size:1.35rem}
.ac-unit[open] summary:after{content:"−"}
.ac-unit[open] summary,.ac-unit summary:hover,.academy .ac-row:hover{background:#f1f7f3}
.ac-row,.ac-unit p{padding:14px 22px 14px 78px;border-top:1px solid var(--line);margin:0}
.ac-row em,.ac-unit summary span{font:normal .9rem/1.45 system-ui;color:#476256}
.academy :is(a,summary):focus-visible,.ac-lesson a:focus-visible{outline:3px solid #c66b20;outline-offset:-3px}
.ac-lesson{background:#edf5ef;padding:14px 18px;border-radius:10px;margin-bottom:18px;font-size:.92rem;color:#174a2b}
.ac-lesson a:hover{text-decoration:underline!important}
.st-transcript,.st-worksheet{scroll-margin-top:90px}
.st-transcript:target,.st-worksheet:target{outline:2px solid #387758}
.st-video video{max-height:68vh}
@media(max-width:680px){
.academy .ac-nav{gap:0 16px;font-size:.9rem}
.academy .ac-nav a{padding:10px 0}
.ac-banner{grid-template-columns:1fr}
.ac-banner img{display:none}
.ac-unit summary{grid-template-columns:auto 1fr auto;gap:3px 12px;padding:14px}
.ac-unit summary b{grid-row:1/3}
.ac-unit summary span{grid-column:2}
.ac-unit summary:after{grid-column:3;grid-row:1/3}
.ac-row,.ac-unit p{padding:14px;font-size:.94rem}
.ac-lesson{gap:10px;font-size:.85rem}
.ac-lesson span{order:-1;width:100%}
}
@media(max-width:520px){
.academy .ac-nav{gap:0 6px;justify-content:space-between;font-size:clamp(.75rem,3.25vw,.89rem)}
.academy .ac-nav a{padding:14px 0}
}
@media(max-width:359px){
.academy .ac-nav{display:grid;grid-template-columns:repeat(3,1fr);text-align:center}
}

.st-filter:not([hidden]){display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0}
.st-filter input[type=search]{max-width:100%;width:290px;border:1px solid #91aa9d;background:white;border-radius:7px;padding:10px 14px;font-size:16px}
.st-filter label{font-weight:600}
.st-filter span{font-size:.9rem;color:#466057}
.st-staff section{margin-bottom:40px;scroll-margin-top:120px}
.st-staff .st-scroll{border:1px solid #dae4de;border-radius:10px;background:white}
.st-staff .st-table{margin:0;border:0;font-variant-numeric:tabular-nums}
.st-staff .st-table th,.st-staff .st-table td{padding:13px 14px;border:0;border-bottom:1px solid #e3eae4}
.st-staff .st-table tr:hover td{background:#f4f8f3}
.st-table--learners tr[hidden]{display:none}
.st-table--learners tr>:first-child{position:sticky;left:0;box-shadow:2px 0 4px #103f3410;white-space:normal;min-width:140px}
.st-table--learners td:first-child{background:white}
.st-staff .st-kpi{border-radius:10px;background:#103f34;padding:20px;font-size:.9rem}
.st-staff .st-kpi:last-child{background:#fff0cf;color:#643b13}
.st-staff .st-kpi__n{font:600 2.25rem/1.15 system-ui;letter-spacing:-.04em}
.st-staff .st-kpi:last-child .st-kpi__n{color:#643b13}
.st-staff .st-tabs{flex-wrap:wrap}
.st-staff .st-tabs a{border-radius:6px}
.st-staff .st-tabs a:hover{background:#103f34;color:white}
@media(max-width:800px){
.st-staff .st-tabs{position:static}
.st-staff .st-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}
.st-staff .st-kpi{padding:14px;overflow-wrap:anywhere}
.st-staff .st-subs,.st-staff .st-training{grid-template-columns:minmax(0,1fr)}
.st-staff .st-table--learners tr>:first-child{min-width:110px;max-width:130px;overflow-wrap:anywhere}
}
.st-staff section[hidden]{display:none!important}
.st-staff .st-tabs a[aria-current]{background:#103f34;color:#fff!important}
.st-staff .st-kpi:last-child a{color:#643b13}
.st-staff .st-tabs{position:static;border-bottom:1px solid #d9e4df;padding-bottom:14px}
.st-staff .st-bar{width:clamp(70px,12vw,160px);height:10px}
.st-staff .st-bar span{background:#157053}
/* Assessment status badges (activity and assessment are shown apart) */
.st-badge--submitted{background:#e3eae4;color:#103f34}
.st-badge--awaiting{background:#fff0cf;color:#643b13}
.st-badge--passed,.st-badge--marked{background:#dcefd5;color:#1d5a2c}
.st-badge--resubmit{background:#fbe2d8;color:#8a3215}
.st-sub.is-resubmit{border-left-color:#c4623e}
.st-sub.is-awaiting{border-left-color:#e2a72e}
.academy .ac-row em .st-badge{margin-left:6px;font-style:normal;white-space:normal}
.academy .ac-row.is-resubmit{background:#fdf3ee}
.ac-unit.is-resubmit summary b{background:#fbe2d8;color:#8a3215}
.ac-legend{display:grid;gap:8px;margin:0 0 16px;padding:14px 16px;list-style:none;border:1px solid #dae4de;border-radius:10px;background:#fff;font-size:.9rem;color:#355046}
.ac-legend li{margin:0}
.ac-legend .st-badge{margin-right:6px}
.st-resubmit{margin:0 0 14px}
/* Several photos: previews before upload, thumbnails after */
.st-previews,.st-thumbs{display:grid;grid-template-columns:repeat(auto-fill,minmax(96px,1fr));gap:10px;margin:8px 0 12px;padding:0;list-style:none}
.st-previews:empty{display:none}
.st-previews li,.st-thumbs li{margin:0;min-width:0}
.st-previews li{display:flex;flex-direction:column;gap:4px;padding:6px;border:1px solid #dae4de;border-radius:10px;background:#fff}
.st-previews img,.st-thumbs img{display:block;width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px;background:#e3eae4}
.st-previews .st-small{font-size:.75rem;line-height:1.3;overflow-wrap:anywhere}
.st-remove{align-self:flex-start;border:1px solid #c4623e;background:#fff;color:#8a3215;border-radius:6px;padding:3px 10px;font-size:.78rem;font-weight:600;cursor:pointer}
.st-remove:hover,.st-remove:focus{background:#fbe2d8;color:#8a3215}
.st-sublist .st-thumbs{max-width:440px}
/* Staff overview charts, real figures from the course records */
.st-charts{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:14px;margin:18px 0 22px}
.st-chart{margin:0;padding:18px;border:1px solid #dae4de;border-radius:10px;background:#fff;min-width:0}
.st-chart h3{margin:0;font-size:1.05rem;color:#103f34}
.st-chart figcaption p{margin:4px 0 16px;font-size:.82rem;line-height:1.4;color:#466057}
.st-hbars{display:grid;gap:12px;margin:0;padding:0;list-style:none}
.st-hbars li{display:grid;grid-template-columns:1fr auto;align-items:center;gap:5px 10px;margin:0}
.st-hbars__label{font-size:.86rem;color:#1f3a30}
.st-hbars__val{font-weight:700;font-size:.92rem;color:#103f34;font-variant-numeric:tabular-nums;white-space:nowrap}
.st-hbars__track{grid-column:1/-1;position:relative;height:12px;border-radius:99px;background:#e3eae4}
.st-hbars__track>span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,#103f34,#157053)}
.st-hbars__track>span.is-below{background:linear-gradient(90deg,#b4552f,#c4623e)}
.st-passline{position:absolute;top:-4px;bottom:-4px;width:3px;margin-left:-1px;border-radius:2px;background:#e2a72e}
.st-chart__key{display:flex;align-items:center;gap:8px;margin:14px 0 0;font-size:.8rem;color:#643b13}
.st-passkey{display:inline-block;width:3px;height:14px;border-radius:2px;background:#e2a72e}
.st-cols{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);gap:12px;align-items:end;margin:0;padding:0;list-style:none}
.st-cols li{display:flex;flex-direction:column;align-items:center;gap:6px;margin:0;min-width:0}
.st-cols__val{font-weight:700;font-size:.85rem;color:#103f34;white-space:nowrap}
.st-cols__bar{display:flex;align-items:flex-end;width:100%;max-width:56px;height:130px;border-radius:8px;background:#f1f6f2}
.st-cols__bar>span{display:block;width:100%;border-radius:8px;background:linear-gradient(180deg,#e2a72e,#c98f1c)}
.st-cols__label{font-size:.78rem;color:#466057;text-align:center}
.st-stack{display:flex;height:22px;border-radius:99px;overflow:hidden;background:#e3eae4;gap:2px}
.st-stack>span{display:block;min-width:6px}
.st-legend{display:grid;gap:8px;margin:14px 0 0;padding:0;list-style:none}
.st-legend li{display:grid;grid-template-columns:auto 1fr auto;align-items:center;gap:10px;margin:0;font-size:.86rem;color:#1f3a30}
.st-legend i{display:inline-block;width:12px;height:12px;border-radius:3px}
.st-legend b{font-variant-numeric:tabular-nums;color:#103f34;white-space:nowrap}
.st-k0{background:#cfdcd4}.st-k1{background:#7fb39a}.st-k2{background:#157053}.st-k3{background:#103f34}
.st-kwait{background:#e2a72e}.st-kpass{background:#157053}.st-kredo{background:#c4623e}
.st-table-title{margin:6px 0 10px;font-size:1.05rem}
.st-sublist li>strong{display:block;margin-bottom:4px}
';
$ss_css .= '
/* === Brand Polish Round: unified tokens, logo animation, Tutor LMS & Staff UX === */
:root{
  --st-deep:#174a2b;
  --st-green:#1f5c36;
  --st-leaf:#5f9e4a;
  --st-mint:#e8f2e3;
  --st-mint2:#f3f8f0;
  --st-ink:#10301b;
  --st-clay:#c4623e;
  --st-border:#dbe8d4;
  --st-muted:#3d4f43;
  --st-radius-sm:8px;
  --st-radius-md:12px;
  --st-radius-lg:16px;
  --st-radius-pill:999px;
  --st-shadow-sm:0 1px 2px rgba(16,48,27,.06),0 4px 12px rgba(16,48,27,.05);
  --st-shadow-md:0 2px 4px rgba(16,48,27,.07),0 10px 26px rgba(16,48,27,.08);
  --st-space-1:8px;
  --st-space-2:12px;
  --st-space-3:16px;
  --st-space-4:24px;
  --st-space-5:32px;
  --ast-global-color-0:#1f5c36;
  --ast-global-color-1:#174a2b;
  --ast-global-color-2:#10301b;
  --ast-global-color-3:#1e2b22;
  --tutor-color-primary:#1f5c36;
  --tutor-color-primary-rgb:31,92,54;
  --tutor-color-primary-hover:#174a2b;
  --tutor-font-family-body:system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;
}

/* 1. Unified Meno palette & typography across Astra and Tutor */
body{color:#1e2b22;font-family:var(--tutor-font-family-body);overflow-x:hidden;}
h1,h2,h3,.entry-title,.tutor-course-details-title,.tutor-course-name a{font-family:Georgia,"Times New Roman",serif;color:var(--st-ink);}
a{color:var(--st-green);}
a:hover,a:focus{color:var(--st-deep);}
.ast-builder-menu-1 .menu-item>.menu-link,.main-header-menu .menu-link,.ast-header-break-point .main-header-menu .menu-link{color:var(--st-deep)!important;font-weight:600;}
.ast-builder-menu-1 .menu-item.current-menu-item>.menu-link,.main-header-menu .current-menu-item>.menu-link,.ast-builder-menu-1 .menu-item:hover>.menu-link{color:var(--st-leaf)!important;}
.ast-builder-menu-1 .menu-item.current-menu-item>.menu-link{box-shadow:inset 0 -2px 0 var(--st-leaf);}
.ast-mobile-menu-trigger-minimal,.ast-button-wrap .menu-toggle{color:var(--st-deep)!important;border-color:var(--st-border)!important;}
.ast-mobile-menu-trigger-minimal .ast-mobile-svg{fill:var(--st-deep)!important;}
#ast-scroll-top,.ast-scroll-to-top-right{background-color:var(--st-green)!important;color:#fff!important;border-radius:var(--st-radius-sm)!important;box-shadow:var(--st-shadow-sm)!important;}
#ast-scroll-top:hover{background-color:var(--st-deep)!important;}

/* 2. Bowl logo clean placement + light CSS-only once-playing animation */
.site-header .custom-logo-link{position:relative;display:inline-flex;align-items:center;padding:2px 0;}
.site-header .custom-logo-link .custom-logo{height:auto;max-width:150px;display:block;}
@keyframes st-logo-in{
  0%{opacity:0;transform:translate3d(0,-6px,0) scale(.96);}
  60%{opacity:1;transform:translate3d(0,1px,0) scale(1.01);}
  100%{opacity:1;transform:none;}
}
@keyframes st-logo-line{
  0%{transform:scaleX(0);}
  100%{transform:scaleX(1);}
}
@media (prefers-reduced-motion:no-preference){
  .site-header .custom-logo-link .custom-logo{transform-origin:left center;animation:st-logo-in .55s cubic-bezier(.2,.8,.2,1) 0s 1 both;}
  .site-header .custom-logo-link::after{content:"";position:absolute;left:0;right:0;bottom:-3px;height:2px;background:var(--st-leaf);border-radius:var(--st-radius-pill);transform:scaleX(0);transform-origin:left;animation:st-logo-line .4s ease-out .35s 1 both;}
}
@media (prefers-reduced-motion:reduce){
  .site-header .custom-logo-link .custom-logo{animation:none!important;opacity:1!important;transform:none!important;}
  .site-header .custom-logo-link::after{display:none!important;}
}

/* 3. Shared radius, shadow and spacing scale for buttons, cards and form fields */
.st-btn,a.st-btn,button.st-btn{border-radius:var(--st-radius-sm);box-shadow:var(--st-shadow-sm);transition:background-color .15s ease,transform .15s ease;}
.tutor-btn-primary,.tutor-btn-outline-primary{border-radius:var(--st-radius-pill)!important;font-weight:600;}
.st-card,.st-assign,.st-panel,.st-chart,.st-sub,.tutor-card,.tutor-sidebar-card,.tutor-course-card{border-radius:var(--st-radius-lg)!important;border:1px solid var(--st-border)!important;box-shadow:var(--st-shadow-sm)!important;background:#fff;}
.st-upload input[type=file],.st-upload textarea,.st-filter input[type=search],.st-form-grid input,.st-grade input,.st-grade textarea{border:1px solid #b6cbb2!important;border-radius:var(--st-radius-sm)!important;padding:10px 12px!important;background:#fff;font-family:inherit;}
.st-upload textarea:focus,.st-filter input[type=search]:focus,.st-form-grid input:focus,.st-grade input:focus,.st-grade textarea:focus{outline:2px solid var(--st-leaf);outline-offset:1px;border-color:var(--st-green)!important;}

/* 4. Single course page: mobile progress above curriculum, hide Wishlist/Share, WCAG AA intro */
.tutor-course-details-page{overflow-x:hidden;max-width:100%;}
.tutor-course-details-page .tutor-container{max-width:100%;box-sizing:border-box;}
.tutor-course-details-actions,.tutor-course-wishlist-btn,.tutor-course-share-btn{display:none!important;}
.tutor-course-details-content,.tutor-course-details-content p,.tutor-toggle-more-content,.tutor-toggle-more-content p{color:#1e2b22!important;opacity:1!important;}
.tutor-toggle-more-content,.tutor-toggle-more-content.tutor-toggle-more-collapsed{-webkit-mask-image:none!important;mask-image:none!important;}
.tutor-toggle-more-content::before,.tutor-toggle-more-content::after,.tutor-toggle-more-content.tutor-toggle-more-collapsed::before,.tutor-toggle-more-content.tutor-toggle-more-collapsed::after{display:none!important;content:none!important;background:none!important;}
.tutor-course-details-content .tutor-toggle-more-content{max-height:none!important;}
.tutor-course-details-page .tutor-btn-show-more,.tutor-course-details-page .tutor-btn-show-more span{color:var(--st-deep)!important;font-weight:650!important;opacity:1!important;}
.tutor-accordion-item{border:1px solid var(--st-border)!important;border-radius:var(--st-radius-md)!important;margin-bottom:var(--st-space-1);overflow:hidden;}
.tutor-accordion-item-header{background:var(--st-mint2)!important;color:var(--st-ink)!important;font-weight:700;}
.tutor-progress-bar{background:#e1ebdc!important;border-radius:var(--st-radius-pill)!important;height:8px!important;}
.tutor-progress-bar .tutor-progress-value,.tutor-progress-bar>span{background:var(--st-leaf)!important;border-radius:var(--st-radius-pill)!important;}
@media (max-width:1199px){
  .tutor-course-details-page .tutor-row{display:flex!important;flex-direction:column!important;margin-left:0!important;margin-right:0!important;}
  .tutor-course-details-page .tutor-row>[class*="tutor-col-"]{width:100%!important;max-width:100%!important;padding-left:0!important;padding-right:0!important;}
  .tutor-course-details-page .tutor-col-xl-4{order:-1!important;margin-top:0!important;margin-bottom:var(--st-space-4)!important;}
  .tutor-single-course-sidebar{margin-top:0!important;}
}

/* 5. Lesson & assignment pages: full title on phone, clean footer below upload card, hide quiz puzzle */
.tutor-learning-area-content{max-width:740px;}
.tutor-learning-header,.tutor-learning-area-header{height:auto!important;min-height:56px;}
.tutor-learning-header-title,.tutor-single-lesson-title{white-space:normal!important;overflow:visible!important;text-overflow:clip!important;line-height:1.3!important;word-break:break-word;}
.tutor-quiz-intro-icon{display:none!important;}
.tutor-quiz-question-option{border-radius:var(--st-radius-md)!important;padding:12px 14px!important;min-height:44px;}
.st-assign{padding:var(--st-space-4)!important;margin:var(--st-space-4) 0!important;}
.tutor-learning-area-footer{position:static!important;clear:both!important;background:#fff!important;border-top:1px solid var(--st-border)!important;padding:var(--st-space-3) 0!important;margin-top:var(--st-space-4)!important;z-index:1;}
.tutor-learning-area-footer .tutor-btn{min-height:44px;}

/* 6. Learner dashboard (My learning): compact phone stat cards, brand green icons & values */
.tutor-stat-card{border-radius:var(--st-radius-lg)!important;border:1px solid var(--st-border)!important;background:#fff!important;box-shadow:var(--st-shadow-sm)!important;padding:14px 16px!important;min-height:0!important;gap:10px!important;}
.tutor-stat-card-title{color:var(--st-muted)!important;font-weight:600!important;}
.tutor-stat-card-value,.tutor-stat-card-value *{font-family:Georgia,"Times New Roman",serif!important;color:var(--st-deep)!important;font-size:1.75rem!important;line-height:1.15!important;}
.tutor-stat-card-icon,.tutor-stat-card-icon svg,.tutor-stat-card-icon i{color:var(--st-leaf)!important;stroke:var(--st-leaf)!important;}
/* Keep mobile dashboard nav items clean */
@media (max-width:767px){
  .tutor-stat-card{padding:12px 14px!important;min-height:0!important;height:auto!important;gap:12px!important;}
  .tutor-stat-card-value,.tutor-stat-card-value *{font-size:1.5rem!important;}
}

/* 7. Staff dashboard: v2 KPI cards, CSS donuts, SVG bars, desktop full table, phone learner cards, collapsed graded */
.st-staff .st-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:var(--st-space-3);margin:var(--st-space-3) 0 var(--st-space-4);}
@media (max-width:860px){.st-staff .st-kpis{grid-template-columns:repeat(2,minmax(0,1fr));}}
.st-staff .st-kpi--v2{display:flex;flex-direction:column;justify-content:space-between;background:#fff!important;color:var(--st-muted)!important;border:1px solid var(--st-border);border-top:4px solid var(--st-leaf);border-radius:var(--st-radius-lg)!important;padding:18px 18px 16px!important;box-shadow:var(--st-shadow-sm);text-decoration:none!important;}
.st-staff .st-kpi--v2 .st-kpi__n{font-family:Georgia,"Times New Roman",serif!important;font-size:2.1rem!important;line-height:1.1;color:var(--st-deep)!important;font-weight:700;margin-bottom:4px;}
.st-staff .st-kpi--v2 .st-kpi__l{font-size:.88rem;color:var(--st-muted);line-height:1.35;}
.st-staff .st-kpi--v2.is-alert{border-top-color:var(--st-clay)!important;background:#fffaf6!important;}
.st-staff .st-kpi--v2.is-alert .st-kpi__n{color:var(--st-clay)!important;}
.st-staff .st-kpi--v2.is-alert .st-kpi__l{color:#7a3820;font-weight:600;}
.st-staff .st-kpi--v2:hover{box-shadow:var(--st-shadow-md);}

.st-donuts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:var(--st-space-3);margin-bottom:var(--st-space-3);}
@media (max-width:600px){.st-donuts{grid-template-columns:1fr;}}
.st-donut-card{display:flex;align-items:center;gap:var(--st-space-4);padding:var(--st-space-4)!important;}
.st-donut{width:104px;height:104px;flex:0 0 104px;border-radius:50%;display:grid;place-items:center;background:conic-gradient(var(--st-leaf) calc(var(--p) * 1%),#e1ebdc 0);}
.st-donut::before{content:"";grid-area:1/1;width:72%;height:72%;border-radius:50%;background:#fff;}
.st-donut__n{grid-area:1/1;position:relative;font:700 1.35rem/1 Georgia,"Times New Roman",serif;color:var(--st-deep);}
.st-donut-meta h3{margin:0 0 4px;font-size:1.05rem;}
.st-donut-meta p{margin:0;font-size:.88rem;color:var(--st-muted);line-height:1.4;}
.st-svg-chart{width:100%;height:auto;max-width:360px;display:block;margin:8px auto 0;}
.st-meter{display:inline-block;vertical-align:middle;width:100%;max-width:130px;height:8px;background:#e1ebdc;border-radius:var(--st-radius-pill);overflow:hidden;}
.st-meter>span{display:block;height:100%;background:linear-gradient(90deg,var(--st-leaf),var(--st-green));border-radius:var(--st-radius-pill);}

/* Fix desktop Learners table so all 12 columns fit with zero ASSIGNM cutoff */
.st-staff .st-table--learners{width:100%;table-layout:auto;font-size:.81rem;}
.st-staff .st-table--learners th,.st-staff .st-table--learners td{padding:10px 7px!important;white-space:nowrap;}
.st-staff .st-table--learners th:first-child,.st-staff .st-table--learners td:first-child{white-space:normal;min-width:132px;max-width:170px;}
.st-staff .st-table--learners .st-bar{width:46px!important;}

/* Phone Learners cards */
.st-learner-cards{display:none;}
@media (max-width:760px){
  .st-learners-table-wrap{display:none!important;}
  .st-learner-cards{display:grid;gap:12px;}
}
.st-learner-card{background:#fff;border:1px solid var(--st-border);border-radius:var(--st-radius-lg);padding:14px 16px;box-shadow:var(--st-shadow-sm);}
.st-learner-card[hidden]{display:none!important;}
.st-learner-card__head{display:flex;justify-content:space-between;align-items:baseline;gap:8px;}
.st-learner-card__pct{font:700 1.05rem Georgia,serif;color:var(--st-deep);}
.st-learner-card__biz{font-size:.84rem;color:var(--st-muted);margin:2px 0 8px;}
.st-learner-card .st-meter{max-width:none;margin-bottom:10px;}
.st-learner-card dl{display:grid;grid-template-columns:auto 1fr;gap:4px 12px;margin:0;font-size:.86rem;}
.st-learner-card dt{color:var(--st-muted);font-weight:600;}
.st-learner-card dd{margin:0;color:#1e2b22;}
.st-learner-card details{margin-top:10px;border-top:1px solid var(--st-border);padding-top:8px;font-size:.85rem;}
.st-learner-card summary{cursor:pointer;color:var(--st-green);font-weight:600;}
.st-learner-card__mods{list-style:none;margin:8px 0 0;padding:0;display:grid;gap:4px;}

/* Assignments: waiting first, graded collapsed */
.st-sub-heading{font-size:1.15rem;margin:20px 0 12px;color:var(--st-deep);}
details.st-sub.is-graded{padding:0!important;overflow:hidden;}
details.st-sub.is-graded>summary{list-style:none;cursor:pointer;padding:14px 16px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;background:var(--st-mint2);}
details.st-sub.is-graded>summary::-webkit-details-marker{display:none;}
details.st-sub.is-graded>summary::after{content:"Show details";font-size:.8rem;font-weight:600;color:var(--st-green);}
details.st-sub.is-graded[open]>summary::after{content:"Hide details";}
details.st-sub.is-graded .st-sub__body{padding:14px 16px;border-top:1px solid var(--st-border);}

/* 8. Tidy footer, preserving Cantex credit text */
.site-footer{border-top:3px solid var(--st-leaf)!important;}
.site-footer .site-below-footer-wrap{padding:20px 16px!important;}
.site-footer .ast-footer-copyright p{letter-spacing:.01em;margin:0;}


/* === Round 2: Phone-First Stability + Advanced Learner & Staff Dashboards === */
html,body{overflow-x:clip;overscroll-behavior-x:none;-webkit-text-size-adjust:100%;}
a,button,summary,input,select,textarea,label,.tutor-accordion-item-header{touch-action:manipulation;}
input:not([type=checkbox]):not([type=radio]):not([type=hidden]),textarea,select{font-size:16px!important;min-height:44px;box-sizing:border-box;}
.st-btn,a.st-btn,button.st-btn,.st-tabs a,.ac-nav a,.ac-row,.tutor-btn,.tutor-nav-link,.tutor-accordion-item-header,.main-header-menu .menu-link,.ast-mobile-menu-trigger-minimal{min-height:44px;display:inline-flex;align-items:center;}
.ac-row{display:flex!important;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px!important;}
.st-btn:active,a.st-btn:active,button.st-btn:active{transform:none!important;}
.tutor-learning-area,.tutor-dashboard-layout{min-height:100dvh;}
.tutor-learning-area-content p,.tutor-learning-area-content li{font-size:1rem;line-height:1.6;}
.tutor-course-content-list-item,.tutor-course-topic-item a{min-height:44px;display:flex;align-items:center;}

/* Learner Dashboard (My learning) phone-first upgrade */
.academy{max-width:980px;margin:0 auto;}
.ac-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:10px;margin-bottom:14px;}
.ac-head small{display:block;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--st-leaf);font-size:.74rem;margin-bottom:4px;}
.ac-head h1{margin:0;font-size:clamp(1.65rem,4.5vw,2.3rem);line-height:1.15;}
.ac-preview-link{font-size:.88rem;font-weight:600;color:var(--st-green);min-height:44px;display:inline-flex;align-items:center;}
.ac-nav{display:flex;flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch;gap:6px;border-bottom:1px solid var(--st-border);margin:0 0 18px;padding-bottom:2px;scrollbar-width:none;}
.ac-nav::-webkit-scrollbar{display:none;}
.ac-nav a{flex:0 0 auto;padding:0 12px;font-weight:600;color:var(--st-muted);text-decoration:none;border-bottom:2px solid transparent;white-space:nowrap;}
.ac-nav a[aria-current="page"]{color:var(--st-deep);border-bottom-color:var(--st-leaf);}

.ac-hero-summary{display:grid;grid-template-columns:1fr;gap:14px;background:#fff;border:1px solid var(--st-border);border-radius:var(--st-radius-lg);padding:16px;box-shadow:var(--st-shadow-sm);margin-bottom:16px;}
@media (min-width:720px){.ac-hero-summary{grid-template-columns:auto 1fr;align-items:center;gap:22px;padding:18px 22px;}}
.ac-ring-wrap{display:flex;align-items:center;gap:14px;}
.st-donut--sm{width:76px;height:76px;flex:0 0 76px;}
.st-donut--sm .st-donut__n{font-size:1.12rem;}
.ac-ring-meta{display:flex;flex-direction:column;gap:2px;}
.ac-ring-meta strong{font-family:Georgia,serif;font-size:1.05rem;color:var(--st-ink);}
.ac-ring-meta span{font-size:.86rem;color:var(--st-muted);}
.ac-stat-pills{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;}
.ac-stat-pills--wide{grid-template-columns:repeat(2,minmax(0,1fr));margin:14px 0 22px;}
@media (min-width:680px){.ac-stat-pills--wide{grid-template-columns:repeat(4,minmax(0,1fr));}}
.ac-pill{background:var(--st-mint2);border:1px solid var(--st-border);border-radius:var(--st-radius-md);padding:10px 10px;display:flex;flex-direction:column;gap:2px;}
.ac-pill__n{font:700 1.05rem/1.2 Georgia,serif;color:var(--st-deep);}
.ac-pill__l{font-size:.76rem;color:var(--st-muted);font-weight:600;}

.ac-banner{display:grid;grid-template-columns:1fr;background:#103f34;color:#fff;border-radius:var(--st-radius-lg);overflow:hidden;margin:0 0 16px;box-shadow:var(--st-shadow-md);}
@media (min-width:720px){.ac-banner{grid-template-columns:1.2fr 1fr;}}
.ac-banner>div{padding:20px;display:flex;flex-direction:column;justify-content:center;gap:10px;}
.ac-banner small{color:#ffd584;font:700 .74rem/1.3 system-ui;letter-spacing:.12em;text-transform:uppercase;}
.ac-banner h2{margin:0;color:#fff;font-size:clamp(1.45rem,4vw,2.15rem);line-height:1.15;}
.ac-banner p{margin:0;color:#eef5ed;font-size:.95rem;line-height:1.5;}
.ac-banner .st-btn{align-self:flex-start;background:#ffce74!important;color:#10382e!important;width:100%;justify-content:center;}
@media (min-width:520px){.ac-banner .st-btn{width:auto;}}
.ac-banner img{width:100%;height:190px;object-fit:cover;object-position:50% 35%;display:block;}
@media (min-width:720px){.ac-banner img{height:100%;min-height:220px;}}

.ac-cert-card{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;background:#fff;border:1px solid var(--st-border);border-left:4px solid var(--st-leaf);border-radius:var(--st-radius-md);padding:14px 16px;margin-bottom:20px;box-shadow:var(--st-shadow-sm);}
.ac-cert-card.is-ready{background:var(--st-mint2);border-left-color:var(--st-deep);}
.ac-cert-card strong{display:block;color:var(--st-ink);font-size:.98rem;margin-bottom:2px;}
.ac-cert-card p{margin:0;font-size:.88rem;color:var(--st-muted);max-width:60ch;}
.ac-empty{background:var(--st-mint2);border:1px dashed #9dbf93;border-radius:var(--st-radius-md);padding:18px;margin:0 0 18px;}
.ac-empty strong{display:block;color:var(--st-deep);margin-bottom:4px;}
.ac-empty p{margin:0;color:var(--st-muted);font-size:.92rem;}
.ac-lead{color:var(--st-muted);font-size:.92rem;margin:0 0 14px;}

.ac-unit{background:#fff;border:1px solid var(--st-border);border-radius:var(--st-radius-lg);margin-bottom:12px;box-shadow:var(--st-shadow-sm);overflow:hidden;}
.ac-unit>summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:12px;padding:14px 16px;min-height:56px;background:var(--st-mint2);}
.ac-unit>summary::-webkit-details-marker{display:none;}
.ac-unit>summary b{flex:0 0 34px;width:34px;height:34px;border-radius:10px;background:var(--st-mint);color:var(--st-deep);display:grid;place-items:center;font-size:.88rem;}
.ac-unit.is-done>summary b{background:var(--st-leaf);color:#fff;}
.ac-unit.is-resubmit>summary b{background:var(--st-clay);color:#fff;}
.ac-unit__title{flex:1;min-width:0;display:flex;flex-direction:column;gap:4px;}
.ac-unit__title strong{font-size:1rem;color:var(--st-ink);line-height:1.25;}
.ac-unit__sub{font-size:.8rem;color:var(--st-muted);}
.ac-unit__bar{max-width:220px;height:6px;}
.ac-unit__time{margin:0;padding:10px 16px;font-size:.85rem;color:var(--st-muted);border-top:1px solid var(--st-border);background:#fafdf9;}

/* Staff Dashboard Round 2: Hero bar, CSV export CTA, Needs Attention, Recent Activity, Sort & Filter */
.st-staff-top{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;padding:16px 18px;background:var(--st-mint2);border:1px solid var(--st-border);border-radius:var(--st-radius-lg);}
.st-staff-top__copy h2{margin:0 0 2px;font-size:1.25rem;color:var(--st-ink);}
.st-staff-top__copy p{margin:0;font-size:.88rem;color:var(--st-muted);}
.st-staff-top__actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center;}
.st-staff-top__actions form{margin:0;}

.st-insights-grid{display:grid;grid-template-columns:1fr;gap:16px;margin:18px 0 24px;}
@media (min-width:860px){.st-insights-grid{grid-template-columns:1.15fr 1fr;}}
.st-insight-card{background:#fff;border:1px solid var(--st-border);border-radius:var(--st-radius-lg);padding:18px;box-shadow:var(--st-shadow-sm);}
.st-insight-card h3{margin:0 0 4px;font-size:1.08rem;color:var(--st-ink);}
.st-insight-card>.st-small{margin:0 0 12px;display:block;}

.st-attention-list,.st-feed-list{list-style:none;margin:0;padding:0;display:grid;gap:10px;}
.st-attention-item{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:12px;background:#fffaf6;border:1px solid #f0d7c7;border-left:4px solid var(--st-clay);border-radius:var(--st-radius-md);}
.st-attention-item.is-mild{background:var(--st-mint2);border-color:var(--st-border);border-left-color:var(--st-leaf);}
.st-attention-item__text{min-width:0;flex:1 1 180px;}
.st-attention-item__text strong{display:block;color:var(--st-ink);font-size:.94rem;}
.st-attention-item__text span{font-size:.84rem;color:var(--st-muted);}
.st-attention-item a{flex:0 0 auto;}

.st-feed-item{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;padding:10px 0;border-bottom:1px solid var(--st-border);font-size:.88rem;}
.st-feed-item:last-child{border-bottom:0;padding-bottom:0;}
.st-feed-item strong{color:var(--st-ink);}
.st-feed-item__meta{color:var(--st-muted);font-size:.8rem;display:block;margin-top:2px;}
.st-feed-item__time{flex:0 0 auto;font-size:.78rem;color:var(--st-muted);white-space:nowrap;}

/* Learners Sort & Filter toolbar */
.st-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:14px 0 16px;}
.st-chips{display:flex;flex-wrap:wrap;gap:6px;}
.st-chip{min-height:44px;padding:0 14px;border-radius:var(--st-radius-pill);border:1px solid var(--st-border);background:#fff;color:var(--st-deep);font-weight:600;font-size:.86rem;cursor:pointer;display:inline-flex;align-items:center;}
.st-chip[aria-pressed="true"]{background:var(--st-deep);color:#fff;border-color:var(--st-deep);}
.st-sort-select{min-height:44px;padding:0 12px;border-radius:var(--st-radius-sm);border:1px solid #b6cbb2;background:#fff;color:var(--st-ink);font-size:16px!important;}

/* Phone tap targets: at least 44px high and wide. Astra switches to its phone layout at 921px. */
@media (max-width:921px){
.tutor-btn,.menu-toggle.main-header-menu-toggle,.tutor-dashboard-header-user-avatar{min-width:44px!important;min-height:44px!important;}
.tutor-tabs-tab,.tutor-mark-as-complete-button,.tutor-learning-nav-header{min-height:44px!important;}
.ac-lesson a,.tutor-quiz-item-info-title,.tutor-preview-trigger,.tutor-preview-trigger-text,.tutor-quiz-item-info a,.tutor-single-course-sidebar a.tutor-color-black{display:inline-flex!important;align-items:center;min-height:44px;}
.tutor-preview-trigger-text{line-height:44px;display:inline-block!important;}
.st-transcript{padding-top:0!important;padding-bottom:0!important;}
.st-transcript>summary{min-height:44px;line-height:1.4;padding:11px 0;}
.st-transcript[open]{padding-bottom:12px!important;}
.st-upload input[type=file]{min-height:48px;max-width:100%;padding:4px 0;}
.st-upload input[type=file]::file-selector-button{min-height:44px;padding:0 16px;margin-right:10px;border:1px solid var(--st-green);border-radius:var(--st-radius-sm);background:#fff;color:var(--st-green);font:inherit;font-weight:600;}
.st-previews .st-remove{min-width:44px;min-height:44px;}
#tutor-login-form .tutor-label,#tutor-login-form a,.tutor-login-form-wrapper a{display:inline-flex;align-items:center;min-height:44px;}
#tutor-login-form .tutor-input-field>span{min-width:44px;min-height:44px;inset-inline-end:0!important;}
.tutor-dashboard-nav-mobile-list a,.tutor-dashboard-nav-mobile-list button{min-width:44px;}
.tutor-course-content-list-item-title a{display:inline-flex;align-items:center;min-height:44px;}
}
.st-staff .st-kpi--v2 .st-kpi__n.is-text{font-size:1.25rem!important;line-height:1.3;}
.ac-pill__n.is-text{font-size:.84rem;}

/* Phones set to dark mode: these panels stay white, so their words must stay dark. */
html:not([data-tutor-theme=light]) .st-assign h3,html:not([data-tutor-theme=light]) .st-assign p,html:not([data-tutor-theme=light]) .st-assign strong,html:not([data-tutor-theme=light]) .st-assign em,html:not([data-tutor-theme=light]) .st-assign li,html:not([data-tutor-theme=light]) .st-worksheet h3,html:not([data-tutor-theme=light]) .st-worksheet p,html:not([data-tutor-theme=light]) .st-worksheet strong,html:not([data-tutor-theme=light]) .st-worksheet em,html:not([data-tutor-theme=light]) .st-worksheet li,html:not([data-tutor-theme=light]) .st-transcript h3,html:not([data-tutor-theme=light]) .st-transcript p,html:not([data-tutor-theme=light]) .st-transcript strong,html:not([data-tutor-theme=light]) .st-transcript em,html:not([data-tutor-theme=light]) .st-transcript li{color:var(--ast-global-color-3);}
html:not([data-tutor-theme=light]) .tutor-learning-area-footer .tutor-btn-ghost{color:var(--st-deep);}

/* === Course rules: quiz results, assignment state in the lesson footer, module counts, account page === */
.st-quiz{display:grid;gap:14px;max-width:560px;margin:0 auto;width:100%;}
.st-quiz--answers{margin-bottom:24px;padding:0 16px;box-sizing:border-box;}
.st-sublist,.st-thumbs{list-style:none!important;padding-left:0!important;}
.st-sublist li,.st-thumbs li{list-style:none!important;}
.st-quiz h3{margin:0;font-size:1.35rem;line-height:1.25;}
.st-quiz h4{margin:12px 0 0;font-size:1rem;}
.st-result{background:#fffaf6;border:1px solid #f0d7c7;border-left:5px solid var(--st-clay);border-radius:var(--st-radius-md);padding:16px;color:#1e2b22;}
.st-result.is-pass{background:var(--st-mint2);border-color:var(--st-border);border-left-color:var(--st-leaf);}
.st-result__tag{display:block;font-weight:700;font-size:.92rem;color:#9a4526;margin-bottom:4px;}
.st-result.is-pass .st-result__tag{color:var(--st-green);}
.st-result strong{display:block;font:700 1.75rem/1.2 Georgia,"Times New Roman",serif;color:var(--st-ink);}
.st-result p{margin:6px 0 0;font-size:1rem;line-height:1.5;color:#1e2b22;}
.st-quiz__why{margin:0;}
.st-quiz__why a{display:inline-flex;align-items:center;min-height:44px;font-weight:600;text-decoration:underline;}
.st-quiz__do{display:flex!important;flex-direction:column;gap:10px;}
.st-quiz__do form{margin:0;}
.tutor-quiz-summary-footer-inner.st-quiz__do{flex-direction:row;}
.tutor-quiz-summary-footer-inner.st-quiz__do>*{flex:1 1 0;min-width:0;margin:0;}
.tutor-quiz-summary-footer-inner.st-quiz__do .st-btn{padding-left:8px;padding-right:8px;}
.st-quiz__do .st-btn{width:100%;justify-content:center;text-align:center;box-sizing:border-box;}
@media (min-width:600px){.st-quiz__do{flex-direction:row;}.st-quiz__do .st-btn{width:auto;}}
.st-tries{list-style:none;margin:0;padding:0;border-top:1px solid var(--st-border);}
.st-tries li{margin:0;border-bottom:1px solid var(--st-border);}
.st-tries a{display:flex;justify-content:space-between;align-items:center;min-height:44px;}
/* These sit on Tutor\'s own background, which turns dark on a phone in dark mode, so they follow its text colour. */
.st-quiz h3,.st-quiz h4,.st-quiz__why a,.st-tries a,.tutor-learning-area-footer a.st-foot-state,.tutor-learning-area-footer .st-foot-state{color:inherit!important;}
.st-why{margin:12px 0 0;padding:12px 14px;background:var(--st-mint2);border-left:4px solid var(--st-leaf);border-radius:0 10px 10px 0;color:#1e2b22;line-height:1.5;font-size:1rem;}
.st-why.is-wrong{background:#fffaf6;border-left-color:var(--st-clay);}
.st-foot-state{display:inline-flex;align-items:center;justify-content:center;min-height:44px;font-weight:700;color:var(--st-green);text-align:center;}
a.st-foot-state{text-decoration:underline;}
.st-count.tutor-learning-nav-header-progress{width:34px;height:34px;flex:0 0 34px;border-radius:50%;background:var(--st-mint);color:var(--st-deep);display:grid;place-items:center;font:700 .78rem/1 system-ui,sans-serif;}
.ac-acct{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 24px;}
.tutor-quiz-question-header-score,.tutor-quiz-question-header-divider:has(+.tutor-quiz-question-header-score){display:none!important;}

/* ---------- Staff area on a phone ---------- */
.st-staff .st-tabs{position:sticky;top:0;z-index:20;display:grid;grid-template-columns:repeat(5,minmax(0,auto));justify-content:space-between;gap:4px;margin:0 -4px 16px;padding:6px 4px;background:#fff;border-bottom:1px solid var(--st-border);}
.st-staff .st-tabs a{justify-content:center;padding:0 8px;font-size:.86rem;text-decoration:none!important;white-space:nowrap;border-radius:10px;background:transparent;}
.st-staff .st-tabs a b{margin-left:5px;min-width:20px;padding:0 5px;border-radius:99px;background:var(--st-clay);color:#fff;font-size:.74rem;line-height:20px;text-align:center;}
@media (max-width:380px){.st-staff .st-tabs{gap:0;}.st-staff .st-tabs a{padding:0 6px;font-size:.8rem;}}
@media (max-width:760px){.st-insight-card--feed{display:none;}}
@media (min-width:761px){.st-staff .st-tabs{justify-content:start;gap:8px;}.st-staff .st-tabs a{padding:0 16px;}}
.st-staff section{scroll-margin-top:64px;}
.st-staff section>h2:first-child{margin-top:0;}
.st-staff .st-sub,.st-staff .st-learner-card{scroll-margin-top:72px;}
.st-staff .st-btn{min-height:46px;box-sizing:border-box;padding-top:0;padding-bottom:0;}
.st-staff .st-learner-card a.st-btn,.st-staff .st-said a.st-btn{background:#fff;border:1.5px solid var(--st-leaf);}
.st-said{margin:0 0 16px;padding:14px 16px;border:1px solid var(--st-leaf);border-left-width:5px;border-radius:12px;background:var(--st-mint2);}
.st-said.is-bad{border-color:var(--st-clay);background:#fffaf6;}
.st-said p{margin:0 0 10px;}.st-said>:last-child{margin-bottom:0;}
.st-said__do .st-btn{width:100%;justify-content:center;}
.st-login{display:grid;grid-template-columns:auto 1fr;gap:4px 14px;margin:0 0 12px;}
.st-login dt{color:var(--st-muted);}.st-login dd{margin:0;font-weight:700;}
.st-login code{font-size:1.15rem;letter-spacing:.04em;background:none;padding:0;color:inherit;}
.st-staff .st-insights-grid{margin-top:0;}
.st-staff .st-insight-card:first-child h3{margin-bottom:12px;}
.st-staff .st-attention-list,.st-staff .st-feed-list{margin:0!important;padding:0!important;}
.st-staff .st-attention-list li{margin:0;}
.st-staff .st-learner-cards+*{margin-top:16px;}
.st-staff a.st-attention-item{flex-wrap:nowrap;min-height:56px;text-decoration:none!important;color:inherit;}
.st-staff .st-attention-item b{color:var(--st-green);font-size:.9rem;white-space:nowrap;}
.st-staff .st-attention-item b::after{content:" \\203A";}
.st-more{margin:0 0 20px;border:1px solid var(--st-border);border-radius:var(--st-radius-lg);padding:0 14px;background:#fff;}
.st-more>summary{min-height:52px;display:flex;align-items:center;justify-content:space-between;font-weight:700;color:var(--st-green);cursor:pointer;list-style:none;}
.st-more>summary::-webkit-details-marker,.st-learner-card>summary::-webkit-details-marker{display:none;}
.st-more>summary::after{content:"Show";font-size:.85rem;}.st-more[open]>summary::after{content:"Hide";}
.st-staff .st-filter{display:grid;grid-template-columns:1fr auto;gap:6px 10px;width:100%;margin:0;}
.st-staff .st-filter[hidden]{display:none;}
.st-staff .st-filter label{font-size:.86rem;margin:0;}
.st-staff .st-filter label:first-of-type{grid-area:1/1;}.st-staff .st-filter label:last-of-type{grid-area:1/2;}
.st-staff .st-filter input[type=search]{grid-area:2/1;width:100%;min-width:0;min-height:46px;}
.st-staff .st-filter select{grid-area:2/2;min-height:46px;max-width:150px;margin:0;}
.st-staff .st-filter [role=status]{grid-column:1/-1;}
@media (min-width:761px){.st-staff .st-filter{width:auto;flex:1;max-width:560px;}}
@media (max-width:760px){.st-staff .st-chips{flex-wrap:nowrap;overflow-x:auto;margin:0 -20px;padding:2px 20px 6px;width:calc(100% + 40px);scrollbar-width:none;}.st-staff .st-chips::-webkit-scrollbar{display:none;}.st-staff .st-chip{flex:0 0 auto;}}
.st-staff .st-learner-card{padding:0;}
.st-staff .st-learner-card>summary{display:block;list-style:none;padding:13px 16px;cursor:pointer;color:inherit;font-weight:400;}
.st-learner-card>summary>span{display:block;}
.st-learner-card>summary .st-learner-card__head{display:flex;}
.st-learner-card>summary .st-learner-card__biz{margin:0 0 7px;}
.st-learner-card>summary .st-meter{margin-bottom:7px;}
.st-learner-card__now{font-size:.88rem;color:var(--st-muted);}
.st-learner-card__now::before{content:"";display:inline-block;width:8px;height:8px;margin-right:7px;border-radius:50%;background:var(--st-leaf);}
.st-learner-card__now.is-att{color:#7a3820;font-weight:600;}.st-learner-card__now.is-att::before{background:var(--st-clay);}
.st-staff .st-learner-card dl{margin:0 16px;padding:12px 0;border-top:1px solid var(--st-border);font-size:.9rem;}
.st-learner-card__do{display:flex;flex-wrap:wrap;gap:8px;padding:0 16px 16px;}
.st-learner-card__do form{margin:0;}
@media (max-width:760px){.st-learner-card__do>*,.st-learner-card__do .st-btn{flex:1 1 auto;width:100%;justify-content:center;}}
@media (min-width:761px){.st-staff .st-learner-cards{display:block;}.st-staff .st-learner-card:not([open]){display:none;}.st-staff .st-learner-card{max-width:560px;margin-bottom:16px;}}
.st-staff .st-grade input[type=number]{max-width:140px;font-size:1.15rem;min-height:48px;}
.st-staff .st-grade .st-btn{justify-content:center;}
.st-staff .st-export-row .st-btn{width:100%;justify-content:center;}
@media (max-width:760px){.st-staff .st-export-row form,.st-staff .st-form-grid .st-btn{width:100%;justify-content:center;}}

/* ---------- Photos of an assignment, full screen ---------- */
.st-view{width:100vw;height:100dvh;max-width:none;max-height:none;margin:0;padding:0;border:0;background:#0d1712;color:#fff;}
.st-view[open]{display:grid;grid-template-rows:auto 1fr auto;}
.st-view::backdrop{background:#0d1712;}
.st-view img{width:100%;height:100%;min-height:0;object-fit:contain;}
.st-view div{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 14px;}
.st-view button{min-width:88px;min-height:46px;padding:0 14px;border:1px solid #ffffff66;border-radius:10px;background:transparent;color:#fff;font:600 1rem/1 inherit;}
.st-view button[disabled]{opacity:.35;}

/* ---------- Lessons on a small phone ---------- */
.tutor-lesson-wrapper :is(ul,ol):not(.st-thumbs,.st-previews,.st-sublist){margin-left:0!important;padding-left:22px!important;}
.st-assign .st-sublist{margin-left:0!important;}
.tutor-learning-header-toggle-mobile .tutor-btn{width:auto!important;padding:0 8px!important;gap:6px;}
.tutor-learning-header-toggle-mobile .tutor-btn::after{content:"Contents";font-size:.86rem;font-weight:600;}
.tutor-learning-header-toggle-mobile{width:auto!important;margin-left:auto;}
.ac-legend{box-sizing:border-box;}
.ac-legend.ac-legend{padding:14px 16px!important;margin:0 0 16px!important;}
.ac-legend.ac-legend li{line-height:1.6;}
.ac-pill__l{overflow-wrap:normal;hyphens:none;}
.ac-row{min-height:52px;padding:8px 14px!important;box-sizing:border-box;}
@media (max-width:760px){.tutor-quiz-questions{justify-content:flex-start!important;}}
.st-send.st-ok,.st-send.st-err{margin:0 0 14px;}
@media (max-width:760px){.tutor-toast-container{top:12px!important;bottom:auto!important;}}

/* ---------- Completion record ---------- */
.st-record{margin:0 0 18px;padding:24px 18px;border:3px solid var(--st-green);border-radius:var(--st-radius-lg);background:#fff;text-align:center;box-shadow:inset 0 0 0 5px #fff,inset 0 0 0 7px #ffcc70;}
.st-record img{width:150px;height:auto;margin:0 auto 14px;display:block;}
.st-record p{margin:0 0 6px;}
.st-record .st-record__name{font-size:1.9rem;font-weight:700;line-height:1.2;margin:8px 0;}
.st-record table{border:0;width:100%;margin:16px 0;border-collapse:collapse;font-size:.92rem;}
.st-record :is(th,td){padding:8px 4px;border:0;border-bottom:1px solid var(--st-border);text-align:left;}
.st-record :is(th,td):not(:first-child){text-align:right;white-space:nowrap;}
.st-record .st-record__ok{font-weight:700;color:var(--st-green);}
@media (max-width:760px){.st-record__do .st-btn{width:100%;justify-content:center;margin-bottom:10px;}}
@media print{body:has(.st-record) *{visibility:hidden;}body:has(.st-record) .st-record,body:has(.st-record) .st-record *{visibility:visible;}.st-record{position:absolute;left:0;top:0;width:100%;box-sizing:border-box;}}
body.login form .button-primary{width:100%;min-height:48px;margin-top:6px;}
.error-404,.error404 .ast-container{background:transparent!important;}
.error404 .site-content{background:#fff!important;}
.error404 .ac-home{padding:40px 20px;}
.st-badge--replaced{background:#e8ece9;color:#3f4f46;}
.st-attention-list+p{margin:14px 0 0;}

.st-file-quiet.st-file-quiet{position:absolute!important;width:1px!important;height:1px!important;min-height:0!important;padding:0!important;border:0!important;opacity:0;overflow:hidden;}
.st-pick[hidden]{display:none;}
.st-pick .st-btn{width:100%;justify-content:center;min-height:52px;box-sizing:border-box;border:2px dashed var(--st-leaf);cursor:pointer;}
.st-upload:has(.st-file-quiet:focus-visible) .st-pick .st-btn{outline:3px solid #ffcc70;outline-offset:2px;}
@media (max-width:760px){.st-upload button[type=submit]{width:100%;justify-content:center;min-height:52px;}
.st-table--brief,.st-table--brief :is(tbody,tr,th,td){display:block;width:auto;border:0;}
.st-table--brief thead{display:none;}
.st-table--brief tr{padding:14px 0;border-top:1px solid var(--st-border);}
.st-table--brief :is(th,td){padding:0 0 6px;background:none;}}

.st-again{border:1px solid var(--st-border);border-radius:var(--st-radius-md);padding:0 14px;}
.st-again>summary{min-height:50px;display:flex;align-items:center;justify-content:space-between;font-weight:700;color:var(--st-green);cursor:pointer;list-style:none;}
.st-again>summary::-webkit-details-marker{display:none;}
.st-again>summary::after{content:"+";font-size:1.3rem;}.st-again[open]>summary::after{content:"\\2212";}
@media (max-width:760px){.st-table--brief :is(th,td){min-width:0!important;width:auto!important;}}

/* Staff videos recorded on a phone are upright. */
.st-training video{width:100%;max-height:78vh;background:#174a2b;}
.st-training{align-items:start;}

/* A lesson that is not finished yet: one clear button at the end. */
.tutor-learning-area-footer:has(.st-lesson-done)>a:last-child{display:none;}
.st-lesson-done.st-lesson-done{flex:1 1 auto;display:flex;justify-content:flex-end;}
.st-lesson-done .tutor-mark-as-complete-button{min-height:52px;padding:0 22px;background:var(--st-green)!important;color:#fff!important;border-radius:99px;font-weight:700;}
.st-lesson-done .tutor-mark-as-complete-button svg{color:#fff!important;}
@media (max-width:760px){.tutor-learning-area-footer:has(.st-lesson-done){padding-left:12px!important;padding-right:12px!important;}.tutor-learning-area-footer:has(.st-lesson-done)>a[style*=hidden]{display:none;}.st-lesson-done .tutor-mark-as-complete-button{width:100%;justify-content:center;}}
.tutor-quiz-intro .tutor-learning-area-footer{padding:12px!important;box-sizing:border-box;gap:8px;}
.st-staff .st-tabs a{min-width:44px;box-sizing:border-box;}

/* Course page on a phone: progress first, then the modules, then what the course is about. */
.tutor-single-course-sidebar .tutor-icon-purchase-mark{display:none;}
@media (max-width:760px){
  .tutor-course-details-page main.tutor-col-xl-8,.tutor-course-details-page aside.tutor-col-xl-4,.tutor-course-details-page .tutor-single-course-sidebar,.tutor-course-details-page .tutor-course-details-tab,.tutor-course-details-page .tutor-course-details-tab .tutor-tab,.tutor-course-details-page .tutor-tab-item.is-active{display:contents!important;}
  .tutor-course-details-page .tutor-sidebar-card{order:1;}
  .tutor-course-details-page .tutor-tab-item>div:has(>.tutor-course-content-title){order:2;margin-top:28px!important;}
  .tutor-course-details-page .tutor-course-thumbnail{order:3;margin-top:32px;}
  .tutor-course-details-page .tutor-tab-item>.tutor-course-details-content{order:4;margin-top:24px;}
  .tutor-course-details-page .tutor-tab-item>.tutor-btn-show-more{order:5;align-self:flex-start;margin-top:12px!important;}
  .tutor-course-details-page .tutor-tab-item>.tutor-course-details-widget{order:6;}
  .tutor-course-details-page .tutor-single-course-sidebar-more{order:7;}
  .tutor-course-details-page .tutor-course-details-instructors{display:none;}
}
.tutor-course-details-page .tutor-accordion-item-header{display:flex!important;align-items:center;width:100%!important;box-sizing:border-box;}
@media (max-width:760px){.tutor-course-details-page .tutor-accordion-item-header{font-size:17px!important;line-height:1.35!important;}}

/* Meno home and the handover pack. */
.st-block{margin:0 0 40px;max-width:860px;}
.st-actions--big a.st-btn:first-child{min-height:60px;padding:0 28px;font-size:1.15rem;}
.st-soon,.st-state{display:inline-block;padding:3px 11px;border-radius:99px;font-size:.82rem;font-weight:650;line-height:1.5;background:#fdf1d8;color:#6b4708;}
.st-state{background:#eef1ef;color:#33463b;}
.st-state--now{background:var(--st-mint);color:var(--st-deep);}
.st-state--todo{background:#fdf1d8;color:#6b4708;}
.st-steps{margin:0 0 20px;padding-left:1.3em;}
.st-steps li{margin:0 0 10px;}
.st-contact{margin:0 0 18px;border:1px solid var(--st-border);border-radius:var(--st-radius-lg);background:#fff;}
.st-contact>div{display:flex;flex-wrap:wrap;gap:4px 14px;align-items:center;justify-content:space-between;padding:14px 18px;}
.st-contact>div+div{border-top:1px solid var(--st-border);}
.st-contact dt{font-weight:650;margin:0;}.st-contact dd{margin:0;}
.st-demo-note a{display:inline-flex;align-items:center;min-height:44px;}
.st-pack.st-pack.st-pack{list-style:none;margin:0 0 40px;padding:0;display:grid;gap:14px;}
.st-pack__item{margin:0;padding:18px;border:1px solid var(--st-border);border-radius:var(--st-radius-lg);background:#fff;}
.st-pack__item h3{margin:0 0 8px;font-size:1.15rem;}
.st-pack__item p{margin:10px 0 0;}
.st-pack__item .st-btn{margin-top:14px;}
.st-costs{width:100%;}.st-costs th,.st-costs td{text-align:left;vertical-align:top;}
@media (min-width:800px){.st-pack{grid-template-columns:1fr 1fr;}}
.st-pack+.st-block{margin-top:44px;}

/* User guide: read on a phone, print on A4. */
.st-guide{max-width:760px;}
.st-guide section{scroll-margin-top:110px;margin:0 0 34px;}
.st-guide h2{font-size:1.45rem;margin:0 0 12px;}
.st-guide ol,.st-guide ul{margin:0 0 14px;padding-left:1.4em;}
.st-guide li{margin:0 0 8px;}
.st-guide p{margin:0 0 14px;}
.st-guide__do{display:flex;flex-wrap:wrap;gap:10px;}
.st-guide .st-guide__toc ul{list-style:none;padding:0;margin:0 0 34px;border:1px solid var(--st-border);border-radius:var(--st-radius-lg);background:#fff;overflow:hidden;}
.st-guide .st-guide__toc li{margin:0;}
.st-guide .st-guide__toc li+li{border-top:1px solid var(--st-border);}
.st-guide .st-guide__toc a{display:flex;align-items:center;min-height:46px;padding:4px 16px;text-decoration:none;font-weight:600;}
.st-tip{border-left:4px solid var(--st-leaf);background:var(--st-mint2);padding:10px 14px;border-radius:0 10px 10px 0;}
.st-faq{margin:0;}.st-faq dt{font-weight:700;margin:0 0 4px;}.st-faq dd{margin:0 0 16px;}
.st-who th[scope=row]{width:45%;}
@media (max-width:560px){.st-guide__do .st-btn{width:100%;box-sizing:border-box;}}
@media print{
  body:has(.st-guide) :is(#masthead,.site-footer,#colophon,.st-concept-bar,#wpadminbar,.st-guide__do,.st-guide__toc,.skip-link){display:none!important;}
  body:has(.st-guide),html:has(.st-guide){margin:0!important;padding:0!important;background:#fff!important;}
  .st-guide{max-width:none;font-size:10.5pt;line-height:1.32;}
  .st-guide h2{font-size:14pt;break-after:avoid;margin-bottom:6px;}
  .st-guide section{margin-bottom:11px;}.st-guide :is(p,ol,ul,table){margin-bottom:7px;}.st-guide dd{margin-bottom:8px;}.st-guide :is(th,td){padding:4px 8px;}
  .st-guide li{margin-bottom:3px;}
  .st-guide li,.st-guide tr,.st-guide dd,.st-guide .st-tip{break-inside:avoid;}
  .st-guide dt{break-after:avoid;}
}
@page{margin:14mm 16mm;}
@media print{#guide-who{break-inside:avoid;}html:has(.st-record),body:has(.st-record){height:250mm!important;min-height:0!important;overflow:hidden!important;}}

/* Marking points, correcting a number, time on a task. */
.st-points{background:var(--st-mint2);border:1px solid var(--st-border);border-radius:12px;padding:12px 14px;margin:0 0 14px;}
.st-points ul{margin:6px 0 0;padding-left:1.2em;}.st-points li{margin:0 0 4px;}
.st-sub__biz{font-weight:650;color:var(--st-deep);}
.st-need{display:block;color:#8a3412;font-weight:600;}.st-need[hidden]{display:none;}
.st-number{flex:1 1 100%;}
.st-number>summary{display:flex;align-items:center;justify-content:center;min-height:46px;box-sizing:border-box;padding:0 20px;border:1.5px solid var(--st-leaf);border-radius:8px;background:#fff;color:var(--st-deep);font-weight:600;cursor:pointer;list-style:none;}
.st-number>summary::-webkit-details-marker{display:none;}
.st-number form{display:grid;gap:10px;margin-top:12px;}
.st-number input[type=tel]{width:100%;min-height:46px;box-sizing:border-box;font-size:16px;}
@media (min-width:761px){.st-number{flex:0 1 auto;}}
.st-time{border-left:4px solid var(--st-leaf);background:var(--st-mint2);padding:8px 14px;border-radius:0 10px 10px 0;}
';
wp_update_custom_css_post( $ss_css );
$ss_topt = (array) get_option( 'tutor_option', array() );
$ss_topt['color_preset_type'] = 'custom';
$ss_topt['tutor_primary_color'] = '#1f5c36';
$ss_topt['tutor_primary_hover_color'] = '#174a2b';
update_option( 'tutor_option', $ss_topt );

update_option( 'safetrade_staff_css', '.st-staff{max-width:1200px}.st-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 18px}.st-kpi{background:#174a2b;color:#e6f1e2;border-radius:12px;padding:14px;display:flex;flex-direction:column;gap:4px}.st-kpi__n{font-size:28px;color:#fff;line-height:1.1;font-weight:700}.st-table{border-collapse:collapse;width:100%;background:#fff}.st-table th,.st-table td{border-bottom:1px solid #e1ebdc;padding:8px 10px;text-align:left}.st-table thead th{background:#e8f2e3}.st-bar{display:inline-block;width:70px;height:8px;background:#e1ebdc;border-radius:9px;overflow:hidden;vertical-align:middle}.st-bar span{display:block;height:100%;background:#5f9e4a}.st-tabs{display:flex;gap:8px;margin:12px 0}.st-tabs a{background:#e8f2e3;border-radius:99px;padding:6px 12px;text-decoration:none;color:#174a2b;font-weight:600}.st-subs{display:grid;grid-template-columns:1fr 1fr;gap:12px}.st-sub{background:#fff;border:1px solid #dbe8d4;border-radius:10px;padding:12px}.st-sub.is-waiting{border-left:5px solid #c4623e}.st-sub.is-graded{border-left:5px solid #5f9e4a}.st-grade{display:grid;gap:6px}.st-grade input,.st-grade textarea,.st-form-grid input{width:100%}.st-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;max-width:700px}.st-btn{background:#1f5c36;color:#fff;border:0;border-radius:99px;padding:9px 16px;font-weight:600;cursor:pointer}.st-btn--light{background:#e8f2e3;color:#174a2b}.st-export-row{display:flex;gap:10px}.st-badge{background:#e8f2e3;border-radius:99px;padding:2px 8px;font-size:12px}.st-small{color:#5b6b60;font-size:12px}.st-ok{background:#e3f3dc;padding:8px 12px;border-left:4px solid #5f9e4a}.st-err{background:#fbe9e2;padding:8px 12px;border-left:4px solid #c4623e}.st-training{display:grid;grid-template-columns:1fr 1fr;gap:16px}.st-video-card{background:#fff;border:1px solid #dbe8d4;border-radius:10px;padding:12px}.st-video-card video{width:100%}.st-scroll{overflow-x:auto}
.st-filter:not([hidden]){display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0}
.st-filter input[type=search]{max-width:100%;width:290px;border:1px solid #91aa9d;background:white;border-radius:7px;padding:10px 14px;font-size:16px}
.st-filter label{font-weight:600}
.st-filter span{font-size:.9rem;color:#466057}
.st-staff section{margin-bottom:40px;scroll-margin-top:120px}
.st-staff .st-scroll{border:1px solid #dae4de;border-radius:10px;background:white}
.st-staff .st-table{margin:0;border:0;font-variant-numeric:tabular-nums}
.st-staff .st-table th,.st-staff .st-table td{padding:13px 14px;border:0;border-bottom:1px solid #e3eae4}
.st-staff .st-table tr:hover td{background:#f4f8f3}
.st-table--learners tr[hidden]{display:none}
.st-table--learners tr>:first-child{position:sticky;left:0;box-shadow:2px 0 4px #103f3410;white-space:normal;min-width:140px}
.st-table--learners td:first-child{background:white}
.st-staff .st-kpi{border-radius:10px;background:#103f34;padding:20px;font-size:.9rem}
.st-staff .st-kpi:last-child{background:#fff0cf;color:#643b13}
.st-staff .st-kpi__n{font:600 2.25rem/1.15 system-ui;letter-spacing:-.04em}
.st-staff .st-kpi:last-child .st-kpi__n{color:#643b13}
.st-staff .st-tabs{flex-wrap:wrap}
.st-staff .st-tabs a{border-radius:6px}
.st-staff .st-tabs a:hover{background:#103f34;color:white}
@media(max-width:800px){
.st-staff .st-tabs{position:static}
.st-staff .st-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}
.st-staff .st-kpi{padding:14px;overflow-wrap:anywhere}
.st-staff .st-subs,.st-staff .st-training{grid-template-columns:minmax(0,1fr)}
.st-staff .st-table--learners tr>:first-child{min-width:110px;max-width:130px;overflow-wrap:anywhere}
}
.st-staff section[hidden]{display:none!important}
.st-staff .st-tabs a[aria-current]{background:#103f34;color:#fff!important}
.st-staff .st-kpi:last-child a{color:#643b13}
.st-staff .st-tabs{position:static;border-bottom:1px solid #d9e4df;padding-bottom:14px}
.st-staff .st-bar{width:clamp(70px,12vw,160px);height:10px}
.st-staff .st-bar span{background:#157053}
/* Assessment status badges (activity and assessment are shown apart) */
.st-badge--submitted{background:#e3eae4;color:#103f34}
.st-badge--awaiting{background:#fff0cf;color:#643b13}
.st-badge--passed,.st-badge--marked{background:#dcefd5;color:#1d5a2c}
.st-badge--resubmit{background:#fbe2d8;color:#8a3215}
.st-sub.is-resubmit{border-left-color:#c4623e}
.st-sub.is-awaiting{border-left-color:#e2a72e}
.academy .ac-row em .st-badge{margin-left:6px;font-style:normal;white-space:normal}
.academy .ac-row.is-resubmit{background:#fdf3ee}
.ac-unit.is-resubmit summary b{background:#fbe2d8;color:#8a3215}
.ac-legend{display:grid;gap:8px;margin:0 0 16px;padding:14px 16px;list-style:none;border:1px solid #dae4de;border-radius:10px;background:#fff;font-size:.9rem;color:#355046}
.ac-legend li{margin:0}
.ac-legend .st-badge{margin-right:6px}
.st-resubmit{margin:0 0 14px}
/* Several photos: previews before upload, thumbnails after */
.st-previews,.st-thumbs{display:grid;grid-template-columns:repeat(auto-fill,minmax(96px,1fr));gap:10px;margin:8px 0 12px;padding:0;list-style:none}
.st-previews:empty{display:none}
.st-previews li,.st-thumbs li{margin:0;min-width:0}
.st-previews li{display:flex;flex-direction:column;gap:4px;padding:6px;border:1px solid #dae4de;border-radius:10px;background:#fff}
.st-previews img,.st-thumbs img{display:block;width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px;background:#e3eae4}
.st-previews .st-small{font-size:.75rem;line-height:1.3;overflow-wrap:anywhere}
.st-remove{align-self:flex-start;border:1px solid #c4623e;background:#fff;color:#8a3215;border-radius:6px;padding:3px 10px;font-size:.78rem;font-weight:600;cursor:pointer}
.st-remove:hover,.st-remove:focus{background:#fbe2d8;color:#8a3215}
.st-sublist .st-thumbs{max-width:440px}
/* Staff overview charts, real figures from the course records */
.st-charts{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:14px;margin:18px 0 22px}
.st-chart{margin:0;padding:18px;border:1px solid #dae4de;border-radius:10px;background:#fff;min-width:0}
.st-chart h3{margin:0;font-size:1.05rem;color:#103f34}
.st-chart figcaption p{margin:4px 0 16px;font-size:.82rem;line-height:1.4;color:#466057}
.st-hbars{display:grid;gap:12px;margin:0;padding:0;list-style:none}
.st-hbars li{display:grid;grid-template-columns:1fr auto;align-items:center;gap:5px 10px;margin:0}
.st-hbars__label{font-size:.86rem;color:#1f3a30}
.st-hbars__val{font-weight:700;font-size:.92rem;color:#103f34;font-variant-numeric:tabular-nums;white-space:nowrap}
.st-hbars__track{grid-column:1/-1;position:relative;height:12px;border-radius:99px;background:#e3eae4}
.st-hbars__track>span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,#103f34,#157053)}
.st-hbars__track>span.is-below{background:linear-gradient(90deg,#b4552f,#c4623e)}
.st-passline{position:absolute;top:-4px;bottom:-4px;width:3px;margin-left:-1px;border-radius:2px;background:#e2a72e}
.st-chart__key{display:flex;align-items:center;gap:8px;margin:14px 0 0;font-size:.8rem;color:#643b13}
.st-passkey{display:inline-block;width:3px;height:14px;border-radius:2px;background:#e2a72e}
.st-cols{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);gap:12px;align-items:end;margin:0;padding:0;list-style:none}
.st-cols li{display:flex;flex-direction:column;align-items:center;gap:6px;margin:0;min-width:0}
.st-cols__val{font-weight:700;font-size:.85rem;color:#103f34;white-space:nowrap}
.st-cols__bar{display:flex;align-items:flex-end;width:100%;max-width:56px;height:130px;border-radius:8px;background:#f1f6f2}
.st-cols__bar>span{display:block;width:100%;border-radius:8px;background:linear-gradient(180deg,#e2a72e,#c98f1c)}
.st-cols__label{font-size:.78rem;color:#466057;text-align:center}
.st-stack{display:flex;height:22px;border-radius:99px;overflow:hidden;background:#e3eae4;gap:2px}
.st-stack>span{display:block;min-width:6px}
.st-legend{display:grid;gap:8px;margin:14px 0 0;padding:0;list-style:none}
.st-legend li{display:grid;grid-template-columns:auto 1fr auto;align-items:center;gap:10px;margin:0;font-size:.86rem;color:#1f3a30}
.st-legend i{display:inline-block;width:12px;height:12px;border-radius:3px}
.st-legend b{font-variant-numeric:tabular-nums;color:#103f34;white-space:nowrap}
.st-k0{background:#cfdcd4}.st-k1{background:#7fb39a}.st-k2{background:#157053}.st-k3{background:#103f34}
.st-kwait{background:#e2a72e}.st-kpass{background:#157053}.st-kredo{background:#c4623e}
.st-table-title{margin:6px 0 10px;font-size:1.05rem}
.st-sublist li>strong{display:block;margin-bottom:4px}
' );

/* -------------------------------------------------------------------------
 * 8. Staff account, staff training videos list
 * ---------------------------------------------------------------------- */

$ss_staff = wp_insert_user( array( 'user_login' => 'staff', 'user_pass' => 'SafeTrade2026!', 'user_email' => 'staff@safetrade.example', 'first_name' => 'Meno staff', 'last_name' => '(demo account)', 'display_name' => 'Meno staff (demo account)', 'role' => 'safetrade_staff' ) );

update_option(
	'safetrade_staff_videos',
	array(
		array( 'slug' => 'staff-01-enrol-learners', 'title' => 'Enrol learners', 'desc' => 'Add a learner, send them their login and correct a number.' ),
		array( 'slug' => 'staff-02-update-a-lesson', 'title' => 'Add or update a lesson', 'desc' => 'Open the course builder, edit a lesson and add a video and worksheet.' ),
		array( 'slug' => 'staff-03-set-up-a-quiz', 'title' => 'Set up a quiz', 'desc' => 'Add a quiz to a module, write questions and set the pass mark.' ),
		array( 'slug' => 'staff-04-review-assignments', 'title' => 'Review assignments', 'desc' => 'Look at the photos, use the marking points and leave feedback.' ),
		array( 'slug' => 'staff-05-export-progress-report', 'title' => 'Follow progress', 'desc' => 'See who needs help, confirm finished learners and download the report.' ),
	)
);

/* -------------------------------------------------------------------------
 * 9. Demo learners with seeded activity (clearly marked as demo data)
 * ---------------------------------------------------------------------- */

$ss_day   = DAY_IN_SECONDS;
$ss_hour  = HOUR_IN_SECONDS;
$ss_learners = array(
	// login => first name, business, enrolled days ago, plan per module: array( lesson done, quiz scores list (percent of 5 questions), assignment: '' | 'sent' | marks, minutes ).
	'selma'   => array( 'Selma', 'Demo business: kapana stand', 12, array( 1 => array( 1, array( 80 ), 8, 24 ), 2 => array( 1, array( 100 ), 'sent', 27 ), 3 => array( 1, array(), '', 9 ) ) ),
	'petrus'  => array( 'Petrus', 'Demo business: home bakery', 4, array( 1 => array( 1, array( 60 ), '', 15 ) ) ),
	'hilma'   => array( 'Hilma', 'Demo business: catering', 20, array( 1 => array( 1, array( 100 ), 9, 22 ), 2 => array( 1, array( 80 ), 8, 25 ), 3 => array( 1, array( 80 ), 9, 19 ), 4 => array( 1, array( 100 ), 10, 21 ) ) ),
	'tomas'   => array( 'Tomas', 'Demo business: tuck shop', 15, array( 1 => array( 1, array( 80 ), 7, 18 ), 2 => array( 1, array( 60, 100 ), 8, 31 ), 3 => array( 1, array( 80 ), 'sent', 20 ), 4 => array( 1, array(), '', 7 ) ) ),
	'aina'    => array( 'Aina', 'Demo business: food truck', 8, array( 1 => array( 1, array( 100 ), 'sent', 26 ), 2 => array( 1, array(), '', 11 ) ) ),
	'kaarina' => array( 'Kaarina', 'Demo business: fruit and vegetable stall', 1, array() ),
	'david'   => array( 'David', 'Demo business: small restaurant', 10, array( 1 => array( 1, array( 80 ), 6, 17 ), 2 => array( 1, array( 60 ), '', 21 ) ) ),
	'martha'  => array( 'Martha', 'Demo business: school meals kitchen', 18, array( 1 => array( 1, array( 100 ), 9, 20 ), 2 => array( 1, array( 100 ), 9, 23 ), 3 => array( 1, array( 80 ), 8, 18 ), 4 => array( 1, array( 80 ), 9, 24 ) ) ),
);
// What each learner sent in: files from media/samples, their note and Meno's feedback. All fictional, see media/samples/SOURCES.md.
$ss_samples = json_decode( '{"selma-1": {"files": ["selma-1.jpg"], "note": "I sell kapana with my cousin. Now he takes the money and I only touch the meat. I also use a separate board for the raw meat.", "feedback": "Splitting the money and the meat between two people is a very good change. Next time add a photo of the new board, and wash your hands every time you change tasks."}, "selma-2": {"files": ["selma-2.jpg"], "note": "On Wednesday the fridge was at 8 degrees. The door did not close well. I learned to check the door seal, not only the number."}, "hilma-1": {"files": ["hilma-1.jpg", "hilma-1-soap.jpg"], "note": "We are four people, so everyone must know which knife is for raw meat. The red handle makes it easy. We also moved the soap next to the sink.", "feedback": "Clear worksheet and two changes that your whole team can follow. The photo shows the soap. Please add one of the red knife next time."}, "hilma-2": {"files": ["hilma-2.jpg", "hilma-2-fridge.jpg"], "note": "The fridge was too full after a wedding order and went up to 7 degrees. We learned to leave space for the cold air. The photo is after we moved things.", "feedback": "Complete log, and you found the reason for the warm reading. Next time, write down the temperature again after you fixed it, so you know it worked."}, "hilma-3": {"files": ["hilma-3.jpg", "hilma-3-tomatoes.jpg"], "note": "One delivery of frozen chicken was soft, so we sent it back. The driver was not happy but the supplier replaced it. The tomatoes from the market were firm and clean.", "feedback": "Sending back soft frozen chicken was the right decision, well done. Keep this sheet, it helps you when you talk to the supplier."}, "hilma-4": {"files": ["hilma-4.jpg", "hilma-4-file.jpg"], "note": "All our sheets from Modules 1 to 3 are now in one file in the kitchen, see the photo. This month we make an allergen list and buy a second thermometer.", "feedback": "Everything is in one place and your two actions are practical. Your kitchen is ready to show an inspector."}, "tomas-1": {"files": ["tomas-1.jpg", "tomas-1-fridge.jpg"], "note": "Got a bin with a lid. Raw chicken now goes on the bottom shelf. The photo is from before the delivery, the juice moves up.", "feedback": "Two good changes. Next time take the photo with the chicken in its new place and show the bin too. Also tell us why raw chicken must be at the bottom."}, "tomas-2": {"files": ["tomas-2.jpg"], "note": "Thursday the pies were 58, so I heated them again. Now I check them before the lunch rush.", "feedback": "Good that you heated the pies again and wrote it down. Thaw frozen food in the fridge, that line is still open on your sheet."}, "tomas-3": {"files": ["tomas-3.jpg"], "note": "One tin had a bad dent so I took it back. I did not sell fresh fruit this week."}, "aina-1": {"files": ["aina-1.jpg", "aina-1-board.jpg"], "note": "My truck has no tap. I now fill a water can with a small tap every morning and keep soap next to it. I also have two boards now. The photo is the new board, only for vegetables."}, "david-1": {"files": ["david-1.jpg"], "note": "We have paper towels at the sink now.", "feedback": "The paper towels are a good change. You passed, but one change is missing. Start with a separate board for raw meat, that is the biggest risk on your sheet."}, "martha-1": {"files": ["martha-1.jpg", "martha-1-boxes.jpg"], "note": "We cook for 120 children, so I did the check with Elina. Everybody washes hands after the rubbish now. Cooked food goes in closed boxes, see the photo.", "feedback": "Excellent. The whole team is part of it and both changes are easy to keep up. Only a photo of the soap at the back door is missing."}, "martha-2": {"files": ["martha-2.jpg"], "note": "We had a power cut on Friday. We kept the fridge closed, moved the milk and threw away one open tray of rice.", "feedback": "You handled the power cut very well, and throwing away the rice was right. Add the time of each reading next week."}, "martha-3": {"files": ["martha-3.jpg"], "note": "Two milk packs were close to the date. We used them first the same morning. Now we check dates before the driver leaves.", "feedback": "Good checks on four deliveries. Milk that is still inside its date is fine to use, so you can tick that last line."}, "martha-4": {"files": ["martha-4.jpg"], "note": "The file is in the kitchen office. First action: a complaints book. Second action: training for the two new helpers.", "feedback": "Very complete, and you were honest about the missing complaints record. Please start that book this week."}}', true );

$ss_choices_for = function ( $questions, $pct ) {
	$right = (int) round( count( $questions ) * $pct / 100 );
	$out   = array();
	foreach ( $questions as $i => $q ) {
		$out[] = $i < $right ? $q['correct_idx'] : ( 0 === $q['correct_idx'] ? 1 : 0 );
	}
	return $out;
};

foreach ( $ss_learners as $ss_login => $ss_L ) {
	$ss_uid = wp_insert_user( array( 'user_login' => $ss_login, 'user_pass' => 'SafeServe2026!', 'user_email' => $ss_login . '@safetrade.example', 'first_name' => $ss_L[0], 'last_name' => '(demo learner)', 'display_name' => $ss_L[0] . ' (demo learner)', 'nickname' => $ss_L[0], 'role' => 'subscriber' ) );
	if ( is_wp_error( $ss_uid ) ) {
		throw new Exception( 'Could not create learner ' . $ss_login . ': ' . $ss_uid->get_error_message() );
	}
	update_user_meta( $ss_uid, '_st_business', $ss_L[1] );
	$ss_t = $ss_now - $ss_L[2] * $ss_day + 9 * $ss_hour;
	safetrade_enrol( $ss_course_id, $ss_uid, $ss_t );
	foreach ( $ss_L[3] as $ss_n => $ss_plan ) {
		$ss_b = $ss_built[ $ss_n ];
		$ss_t += (int) ( 0.9 * $ss_day ) + 3 * $ss_hour;
		$ss_t  = min( $ss_t, $ss_now - 2 * $ss_hour );
		update_user_meta( $ss_uid, '_st_time_' . $ss_b['topic'], $ss_plan[3] * 60 + 37 );
		if ( $ss_plan[0] ) {
			safetrade_complete_lesson( $ss_b['lesson'], $ss_uid, $ss_t );
		}
		foreach ( $ss_plan[1] as $ss_k => $ss_pct ) {
			$GLOBALS['st_attempt_minutes'] = 4 + ( $ss_k + $ss_n ) % 4;
			safetrade_record_attempt( $ss_course_id, $ss_b['quiz'], $ss_b['qq'], $ss_uid, $ss_choices_for( $ss_b['qq'], $ss_pct ), $ss_t + ( 40 + 30 * $ss_k ) * MINUTE_IN_SECONDS );
		}
		if ( '' !== $ss_plan[2] ) {
			$ss_work = $ss_samples[ $ss_login . '-' . $ss_n ];
			$ss_sub  = wp_insert_post( array( 'post_type' => 'st_submission', 'post_status' => 'publish', 'post_author' => $ss_uid, 'post_title' => $ss_L[0] . ' | Module ' . $ss_n, 'post_date' => wp_date( 'Y-m-d H:i:s', $ss_t + 2 * $ss_hour ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $ss_t + 2 * $ss_hour ) ) );
			$ss_atts = array();
			foreach ( $ss_work['files'] as $ss_file ) {
				$ss_bytes = (string) @file_get_contents( wp_get_upload_dir()['basedir'] . '/safe-trade-media/samples/' . $ss_file );
				$ss_att   = $ss_bytes ? safetrade_add_media( 'sample-' . $ss_file, $ss_bytes, 'Sample work, fictional learner', $ss_sub ) : 0;
				if ( $ss_att ) {
					$ss_atts[] = $ss_att;
				}
			}
			update_post_meta( $ss_sub, '_st_lesson', $ss_b['assign'] );
			update_post_meta( $ss_sub, '_st_file', $ss_atts[0] ?? 0 );
			update_post_meta( $ss_sub, '_st_files', $ss_atts );
			update_post_meta( $ss_sub, '_st_note', $ss_work['note'] );
			update_post_meta( $ss_sub, '_st_sample', 1 );
			if ( 'sent' === $ss_plan[2] ) {
				update_post_meta( $ss_sub, '_st_status', 'submitted' );
			} else {
				update_post_meta( $ss_sub, '_st_status', 'graded' );
				update_post_meta( $ss_sub, '_st_marks', (int) $ss_plan[2] );
				update_post_meta( $ss_sub, '_st_feedback', $ss_work['feedback'] );
				update_post_meta( $ss_sub, '_st_graded_at', $ss_t + $ss_day );
			}
		}
		update_user_meta( $ss_uid, '_st_last_seen', $ss_t + 3 * $ss_hour );
	}
	st_sync_learner( $ss_uid );
	if ( 'hilma' === $ss_login ) {
		// One finished learner has the completion record already, the other (Martha) is waiting for staff to confirm it.
		st_record_confirm( $ss_uid, $ss_staff, time() - 2 * $ss_day );
	}
}

/* -------------------------------------------------------------------------
 * 10. Finish
 * ---------------------------------------------------------------------- */

if ( ! get_option( 'tutor_wizard' ) ) {
	update_option( 'tutor_wizard', 'active' );
}
if ( defined( 'TUTOR_VERSION' ) ) {
	update_option( 'tutor-new-feature', TUTOR_VERSION );
}
global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
update_option( 'rewrite_rules', '' );
flush_rewrite_rules( false );
if ( class_exists( '\Tutor\Cache\TutorCache' ) && method_exists( '\Tutor\Cache\TutorCache', 'flush' ) ) {
	\Tutor\Cache\TutorCache::flush();
}
wp_cache_flush();
update_option( 'safetrade_demo_installed', array( 'time' => time(), 'course_id' => $ss_course_id ) );
echo "SAFE TRADE demo content created. Course ID {$ss_course_id}.\n";
