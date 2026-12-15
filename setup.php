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

$ss_now = function_exists( 'tutor_time' ) ? tutor_time() : current_time( 'timestamp' );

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
			'attempts_allowed'         => 3,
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

	$started = gmdate( 'Y-m-d H:i:s', $ended_ts - ( $GLOBALS['st_attempt_minutes'] ?? 6 ) * MINUTE_IN_SECONDS );
	$ended   = gmdate( 'Y-m-d H:i:s', $ended_ts );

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
	// Same meta key Tutor uses. Set the timestamp so the history looks natural.
	update_user_meta( $user_id, '_tutor_completed_lesson_id_' . $lesson_id, $ts );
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
			'post_date'     => gmdate( 'Y-m-d H:i:s', $ts ),
			'post_date_gmt' => get_gmt_from_date( gmdate( 'Y-m-d H:i:s', $ts ) ),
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
update_option( 'users_can_register', 1 );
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
$ss_logo_green = safetrade_add_media( 'meno-logo-green.png', base64_decode( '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' ), 'Meno Safe and Sustainable Foods logo' );
$ss_logo_white = safetrade_add_media( 'meno-logo-white.png', base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAWgAAACPCAMAAADgDbFpAAAAkFBMVEUAAAD///////////////////////////////8AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAABFYLXUAAAAMHRSTlMA/AYvz0+vb48AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAADzfGFPAAAYTklEQVR42u1diZIkqwqtwvX/v/ilCgqKS1bXzJu+kRlx405353pEZDng6/WNA2D143N86Ui4Aj8eSP4IzOk/40KsRzDwesD+Ps4ALnr7Zod3D87f1xrgJMrpCI9Ifx1pEweYL5E2D9BfVhvGv5XDugfo7yLtVJzfb/dg81V5nuH8jo+S/qp+nuH8KOmvCrSJM5wvJf3g/D3FMcc5A/1A/SWgnZ0D/VjSX1Qc/v0A/TcUR1jh/Jgd3xNo+wD9Dwj0A/Tf0dAP0H9LoB+gz8EsaZMPBfqxOm5CrWO9XQofz/AGzC4EZzLWyh/DBugn1nGuhC8orY8J616o1973ozluIV11gw8D1Ccq+sH5vlVxQS31xybM8WRY7gAdh6w2cP39/odUNPx3gL7MYkbVOLCi/5KKJuLOf8kh8aZ+0H4ttIcCzSlOd0Qznw7/CamGQQt7A1/2vwvMwmq/aee3cfrFsQz7VmT6EOgTbwWMa4dJP5hziS7XhnrcuPaf0x0jlhEVwhbok6Uw85tsPbxNNvuhZqdrma76rXa7roZRI+ysu8v9hv39w6d+u/puvzeGNQHiBOj80TusQbvHIVyKWvuFoRVcWxZAbIBOJge8toaXRto70jmKRRR+nYpmJpymh4vDB3CQ/6aFc4E1uPiB7hjfLP42mAsmcFkAOboR5iCugM5SeWEYki0Bc7stT5t4W3fAMMwBfpcZXYxS40IyAJIyNlM67grorDiQwmQvtGEOA4zCufd0hqXQm99VMpPwMIHUZvJOVPcvi/QC6Kxc2GSwRX/CbDUIt333/uHxd/krebZ76XBPl8MF0GUg4rBUwWRs+zvtlkMlCgO/TKLDYP9rIl2AmDosoXxyx360AU6NvF18ddQ2/hdZ0B3RGV001fAo5MUZ0HUt68uHLqfy0G1ZL4dqtOvXAC11gSWjFNTMYFgAHU2dxJfmMcErgZId0OvlUHn0b8pOMpxx7ZrHNOIcaIFzNmGCX+KhaqelKQ1aVHFvEf7crzj29c7Uns1TnMHldOdNNUik31CeadqcUOwJ9UYr4LQLllOAGZdryGDIiwKcDxMHeAF2nb85jcKvUYpUCtCjM6MseOlWUNdFZZnTR2wRktKM+7k3CaJ0egpByzqABGtznXYy/XsZEbWaizUgjY6fPWP4A7NAVKD9vcjSZIQnH4aB6xDDlKJSIwWGhbSp6Po6ksu18z/Q0auR8VmyiLCMios1FhJaFWg/rf5uUjsCgkBbWXm7EFF1cQizIb6+Pnq6N1JUZDa/oXQZSSnZj/KYrqR4t12FrLLGKZfT20+4MGwpVA2DXBJkh9hc98HzcAM0qY0K0Pk+vgsuxamIokB7vwO6KC07Cj+8QMYcmDuM3tjIw7IzqLPLpVQO5xAGzFyVPAdB9xl7oMUU9vPMCA8cTYGOHXthtrzR5LAhbMYFxDIsvFR+cgKZzyaLkRz/Po13qzCXaQBzvVeUNKjD5qXqYBHpbKnMVhm2GOpA2/yHcYLAQnNEswNaKjye8yLftY85tAdPRshpwKwoiHHQptyKdqBgXZRWKGPvu1GPTlcbuP4yZR4U5FwBulvjdAuP5tGlw8PybAGAjSnz65XMp1O9sZnTO74TAI80+JCWXb+a6MItvF5LMR5pGfaW5h6+z8AWE2uxERMrKEKKQL/cgYVHIFxryRJo6ESnD74Q0grQblEL3E8zMSaoxQX0/SzobNMENYwMIFo5DDBtqfAfWypMuuCaHU0iGgc50pdDxO9a0eICaIFzNGgH8weUiNn1CWObkfNaYImzI3NbvJr8ZCUeFmu4g6EtHJk0djEYac0zKgu4ELcBUAI6DB6QZpVTRXR6+7BYO7k762m+iTRnyjEX+Qv9l3tay/zY7EWMvqzPLmZE/nop00a6f4ofHMnyFkIqcCebU8o+FLvSHvgh9OQwBl5VSwKXwt6Mn8sNIdp/ZB1zVVNc6vFS68YNo8BQ0+835lO7wdEpi7aALeEG6dL2fzU6yDN/JQ9/Ft9epFXxt2SEzoEWCAROzOTXUP5Yy+d7knfo9Ui7nZyC/AX6ySnfbU7CvdycmMd36u8TvpcLGpMfZs9ZNSh8Re7cZlhoUualTEY8xMew7+TKSirIJoJjetiw+TpzpKTc+k6n+InEbGnlNsMdclq7O3IkIQHs51nEqReCD1Z9TUWjl7d0MJwchED5iTSJa1wFOowDTJ55/5wKaDc+0gnqbhn5rML72bjhLhJPLh347/eOke7IwYcZ0CVMBWuRpm/zyqgEfeKKoe2wicQ96YCOi2vYJwiBHswRN1GC9WnRmOC30N04rplgaJqrEYnQ4oFbkS5/L1EVeS6b0vwv3UIkQPM60H24R3p+E4UzmJdmFooh3ZHzydPF7AOUcxQrzImPAuhOIUo5oaVQPZd9KcctrICudsfcSBj+ao1iKw4X9W8nRLq6XEoK+8PDZ/MQyIDyZhr2p2k88DXEFSYKX0MFWjoRnaAZ1ZVYA/3SgO6nwbhuu7e+VtcXDzkMVKaL9f5DQa4xkTw3wzaRRczJtUiXdROJT53MOC3JLBeF3higm0vlsAHaEdB+ZvRoaaAglHTVHVUCYd5rbYVzICHO9ih5yxpdg164joGbejjCthtEilCTAxA7oDvMQEvZDEAbFWhn7wCt2B3X3CADxL1Y5Oiy32Y2BtohkTR7tgBKyN2mQMNcc9SnhknBhjCDSaBRSwbNQpFfuFoLKQa50QJ9GGgyzGPw0G/tDhRilMbquQEWjURb3ZhIzmPxZ0gNmBKFxkyIIbajW1TuB5gkBB10jlhd9jt9HrRKBO5eDEmToFsdw7qmOB+LxW4S0xB2h7FKARZ+UKwRJgzrBPpn/he0qIGn5QKj5z7aVYAZXRCKeQ8Bj36RozfWJ2eHGq2bJVgQrC6Fd4GGgWarhsPnOrCLkVBauLxgVY3ONmIBi1PUIQglyJT+Wy8yQh/o/pbQvUEqVsWQhr7hIfPx+iidd7B145SgUwG6D2Rr9lRYhP14bDEh53zWsTViDCKqU/1T+inU7I2LA7VXTQJW+JgK0y28lsJ6wRpoL4AmxnfnGNiWZLoN9M6Z1EwZcVcuTY301ZAOjaARqtBW+W6nFzUZzTSKpjvVE+VmRdapKXrNN4beGgiFCdCHFSzPvcHW6lAk+gBoZxeB7PrHJNFVGeM8uD6y/YqYeXi/hG8kjdNkz/h1VpsWZ+7XvcaqiaYS5iPicY5J50PQLd4qR+ODxfAAaFgD3d7dB7Kgs++PWavYEo7JBikyXWB1aaqUc4nD4Zzfaejqj76mtc+ikkOEgxWJ7gxxO4RtfOhzz18BWomzd1q8d52sFq2vypjhfOFaVkSEgNY0FoKzow0zse6imbdNKKFqZHO0aMkYC1KAVtImAy9ub0drQMcfAq2VYZW70HXWAY/1CdpBXinUwHaYsXxaKGuav2QkYTkB1ayh26O8tsQ+ATrM6CqzmgSV0pA9l0opiWItKKnftoY6o/rsc96R09ZkRaTDLPRxAnQJIk5IofeA9scSPQvjVh2uJg7bipLSPMxWvUaBYztJA4QZWxZxCZM1ub7koMpn0Z4eaOtLjnlOc/4/Ab3vdxKk0F6e+D7FMqeZhm3YOAnrsBQqk9OBkvuMNbU8T3j+IR1t7C7/uYvX2btJgWmng/qNrqsT6C08NCvNa5fF6GdDBMaa+ibQO/6aEilcGYDWfphpybG8neJo1FC3HmwfrBb0VCbnGAHZlnp+EL07AXpYQVYlIt5xGvcpxglkxxgR84KUCvRA6ApKFn1IgMr5G7VyPWtutw05CZP2tpVWMiLO0JQnrxtypf5+dK9miRUss+fVFH7+rSwGDusaT51fpwHdac997737QI8khC3QUV2Gm+dcq39yfUYJ/etCnKLTjEHGbOvFp9ZEjDlZksM6AUrhWXdAlbwBtJYzBM2QXt90Yt62ewcDrLKp8GVC3rYwMzsSqabIMKte4kSqdcsffNAwsbSaO4WJqjB3eyW96P4BHwO9iYKOUjCRNoVc3FEYEfNCE4O+8IZTA9edCqZAK7aPYkIphvRQ5OXn9VrwOdCKdQOLVNZimeJlEw66fU4V5l01Vjvi+XrmzoEeYgGKaIKSINUIXhNh+olED0wxs2yRGxf1aoIPyPm7i5pG05XZb7YWaiGTrb2v08m6rKE+GaxRa3LAYSXcTaCdyusYCh0lYWxZQS3JJj4rY6I4NuE2pLZDTpNvqeSqIpvTpu/EbQJWCA62oXsNS0COPurEhSOgNy52d89leSooxWNEb2xb+MbCddQd7932voy089rpBZXlNHi5+mTAoge+kJREk/sJ0KuSAzkM2/7O4H7AwLPB7PpJrYDut5ULc/r/IDejfg9G9IajoklXbOI7QKd8PYBGe5oH9sPewDT+U5xzemD/AD8zATsNYN2qHldqcc0KT+mrVvHNCBC3gaY0HiyYZPLlD3pcLLY53ZPCjtoE+jnLVFKOlGDCADRLkFst1lv6zEYvlpBPgNb0MLeKxAscNA9V+RAnMEdz1IauuiVBj8dHsagrxaK9H1zLgnSl1zHaiMgAvSsPsFksYEaRVsgph3ukwOu+/rCH3f6aGvZ6TwVRwgaK5ugTBKZPzq+Dt9THQEFysVK11lDdOlKocJ0uOm8BfNBj/jBvpegl4VQsLDzNthslwFa2xgHStZmtZkiuTALbuhn1SMOwGN/ZpPT+inislKygrM+tHrUQTtFptnafht12PHV1HQrc2F0mtpd4TJRchsurCHHknf0JgT7slwsDF85M025aaaeOo2WNC1YCQqE+vY+BmO/a3LDmpXdRsz6KJfyGPL8+MPG2ekm7q41jsDRMwxxTeeVIz7KZHm20aYZUzHi1899r/5gTC/eHXovfA+1OdDt0xMaTFLKwZ52Wr2gEx7kUzRlRvUyUBjReoZGYOw2AP9EcR0Arlm6c9NwYm9vwzmW2mG2YNLZeML6zJredfjUiQmr7w5dOw3y4ovhz6kfQmT9dOG3eUunLQB+ojrpfRaj/Nyp9erKRhdjvgm99AV1ov5SmtyxFZ+Kn+4y1wAb0Z1EQfrA0M9aYEUmOEdzuZw33K+Fs/HcaWNZKY5aj+EJfXlAfI1pufLCljAm3tLQNhxsKDcf0rLPL9bsMDS7O7rM+afZCyhNvQe2Oq5bttFH0/1mw/9LeQz96SNFAB0XLebsaeD2b6/1I0eWeMnN6h639auDB+UczgmK5gbIq3N7ZEDaf4z7WkmzQ8ofqSvMc31f1D8h/agHf2jvP8RzP8RzP8RzP8Rz/NTvo1OnXibB/0jr7yFP5wR1hsSkH/IGo5R8xZf+GP7gk7W8/lLgWU3zgR+MNiYB79jF9RD/FJf/Uzp4pZXEnNVuxXr3+bkduVSBqN2T4mTBDtCcslZz+EjmJkilbpOxbVcOYVdk+LDUlcHBnl/PU+XW+80fuBrbMqUDKXUZNckzICaazjdPBTJj7KXlsj4qvoqzSGn8zgqVnEY+Gf1psoH4cNhqMboqzX3SJKFPIa1wSll+1JzST62yxD5fso3JAjhpghS3Qxt8kqzAtJ24N+49bU8japiizRJkoWux6q/ZEg77oiBOaM/Eg9MkiwMJCW5tUja3ZWyU4fXutHxNoDL0POjJ57evd73ugbIRAvN0A2o1nI4q5fAdNY9c6t9Z2qS16XS1g7tCW0zN+bMrhMZVQO1TpayW2P5NnVdRzKxw5QMoiW2C1jKFIQIsnD92mbaTtr+Qfh7Plsk1Aw95gKNxXTzuYYIdnug/eMb0Le3noMlmFKBPxPNe3mam72pbmb9Ctnen+laNPjYTyWxjefaP1wH+VQHmjvgAruEGg6Xf1JWgTBENbaw96tm2/V5osGmjUu7yIucbIyamRVKFNOjqxztoJK32OX4nFTfnG6bL8UjmTaAPu/W1CjH1jKPduO1IIoBH58qe8OULAzVdTMzfsbJOOxNV32KuwLMvOl12/rue5rOuTkjcxdWXJVJcqSOnHtMCkbzf4PeUU3zbULf/K6Wdr2XatOBsdE59yFic5IhWq6U6HZ2RmYYB6SYBNQXzAEqZiWJRXz++eTCWifOQ/YsECY7US0JckOt/35/TUmfAyPtIl12AiWS1JfwS+w2JbK9K8IvZD6gaQfvZZKznW3wJbptOJ+ZVx5xZrOQGRgDZRtNvpgSbhjR0FnDEAC82s8efycxwrsYibrfEiki61+wTevU1ljdNGWGl8W2vNpjpcnfpsFqdLPK8Ciex7YCyqz6fLXTc8KLsgKM1MUEebqBNFy59ptcOmIbZ1pAus94Kyufc1Y42tl4TXehtpZuYO/UraZlkGW4V1fTVqp8aeV4MjQHajBnRZLMsWfDhDk4XnyrQhWqEjiQ5IKylsYAd0YmsBTN2VI56Dv8G9c9IsjWxhbjsn5a0jTYHVBtwMK81GbK7YrsPV06Gmu85xhZCcfg5z3YFDWNprQW1FEPA+15uWMrJLjeKehKZM11ZQ00Y9z1A3NFOzHlWzE0BHMLgupMLLtnaisWIqsVkAnXUR7tqHb5TELHKgy1avGULAlcNYND6KPeu0bY2jMZ5qCkxsM8SbtojhUNRTcOe0vADFuU8HrEt34R8FKtlDyF35h8fRLpsCd/4DvWwoLnAYGoOTeegs9RdtQJercktAVxQEAt4McQK6fhIyUE1xGKEy0hHoWHqLorVUgHY089ldhl1bXH1Butq0ZQaVDOraeop7NcjWeys3flI0TWejsk4PoYUrf0qmWzrLXSLTlEs+13d02FZj694SaPCs+RRk3BMYtJhTTZbD26LqgWovOtYrJQhFURHNAodwvwvdVPZl9rXf0aUPmMIuV9PYAzZVzI23sTF+PsU6ckUk0VeV6gp1mSqlJw3apO5FfgTq/GQ3sXZepLSKRsw7PXrZOZttkOiGxdDygpEC9ItLEU38pjpc3ZHJGtdiDaiWyI5mv8pA90RzCXR2JJIERSywq95IE3F8veBZH/FQTq9xhrCsB4e2IaF1Bu8DzDDiQA+0e6hrQX5/paFaNufLktwD/RLvSKqjKkoyHYWOLuJatHsz3OscqUDDEugogK4WcqSWoHR1eqVArbOzWcWmLALNlMImwgQ15pFnRq3qJaDL7wyzOazF4Wvmk7blLFT3qmikCjQg0Dm6VzcNQP+xmLYIdOBAuwZ0HoxQq+qwzTK0yEYNRTTVYXMLgdykwYgG1Q49w+YmkuowTWmjEx1Ze5ZIEkHTdh2PxfuYeh8qWiwvLWZ0yHMszzS2bJfpFmW1btKbkZp9uwp0rI2JSfcV2+J6KgEd2nqD7yBVx6u8rHWuVblyK4GuLfq9LYaxtsWAzjME4MGErPLKYsh8LiiWTn05WsQIQuf75n4yHOs9bvWb1zzD4iS4EAlBozYOxsAw97puYFXnvGr4hUIeKOGXTvSBPYk+E2MeL9oieVQdOPjGko2Bu4pA2zgRjRcSF7Qki4/NW9L7oTlFsqereUcmJz6hWM22Bi2yHX251OQ8LUPNxZ0zDQtmSXKgA9Vip+oc6YXYvAOjF8Ut5DHm+sf8ATUOSLC48iOZi07Y0aHecQo0Ws2O6j6rZ3iNoYmKw5KMpliNR6Y6hOHvU7O0d7ME0nXBM7sqV/dHcljykBSPZt4ItxjdkW7kyrhU34gD3XyiyBwWbo3Itbd6jGilWEeRbdTKsXqAtPOvRf+Du6AK0C0TYOSJzQXHt/Gm2k7g36Nf2zSfiL2zcka5oaEb66IDD7ovtpRHoanNLWqAujUxIokW7SZo9vX7VrxnGwDluSBbyxrZ0Rdha0i/O6CLAqpNM5P49H28+jZ5LBXAHhYNdBKtbJNBQSXZTE38AnV0sAcZGv7ttI1F19+WgObnRqO5f5bZ8zXZKBpn0Lh6NBkDc2do4zfHzosYEYxkllhXbZ0c4K7N82M2xNJY+OhrvPFVk7PtPW0YcrcsTG5YmPQlw6RkqhgMb4bgUVv7g0q16rvR/gP0qEtTpahmDkjj1gr4pz4BiNWQubrF5JAzSyyU+r9SXlTukHO1rhRp5L/HiEFzKAH1EluP6TxMv9NuMZVLkJ5TblnucP1gMiMhNwbLNQtU0UQXYcA+ykonAKXiMAQZ+HeUfmm5hpwaKPYLFVSaLfPFBH4j9ihTgvCMa1Bu2adYXjx1MVSVYbKjPc7UtA/0PAW+KfZJ+h8m7J4hD3TIq3i9WvaPp7JglX+FY5IPiOczOg3A5E7Qs2eA0zgW7wBjQlU+TnwlPw/EmEALHoozxd7PHeFEZQppBYevIRer5YOhKzs86BrYJVzbTuAsc9rnnDWizAklbLgeAFTm1zHtZkbd+YT79oXjf5XOxXJa2SZ7AAAAAElFTkSuQmCC' ), 'Meno Safe and Sustainable Foods logo (white)' );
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
	array( 'lines', 'Any reading out of range: what we did', 3 ),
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

$ss_course_id = safetrade_insert(
	array(
		'post_type'    => tutor()->course_post_type,
		'post_status'  => 'publish',
		'post_author'  => $ss_admin_id,
		'post_title'   => 'SAFE TRADE: Practical food safety for small food businesses',
		'post_name'    => 'safe-trade-food-safety',
		'post_excerpt' => 'Four short modules on safe food handling for small food businesses in Namibia, made for phones: video with captions, a written lesson, a worksheet, a quiz and a practical assignment in every module.',
		'post_content' => '<p>SAFE TRADE helps small food businesses in Namibia access practical food safety training on their phones. Each module has a short captioned video, a written lesson you can read offline, a printable worksheet, a quick quiz and a practical assignment you upload from your phone.</p>'
			. '<p>Your progress is saved as you go, so you can stop and pick up where you left off at any time from <strong>My learning</strong>.</p>'
			. '<p class="st-sample-note"><strong>About this content:</strong> the lessons in this concept demo are sample content written by Cantex Digital Marketing Solutions from the World Health Organization&#8217;s <em>Five Keys to Safer Food</em>. On the live platform they are replaced by Meno&#8217;s own approved recordings and materials. Always follow the current rules of your local authority.</p>',
	)
);
update_option( 'safetrade_course_id', $ss_course_id );
update_post_meta( $ss_course_id, '_tutor_course_price_type', 'free' );
update_post_meta( $ss_course_id, '_tutor_course_level', 'beginner' );
update_post_meta( $ss_course_id, '_tutor_is_public_course', 'no' );
update_post_meta( $ss_course_id, '_tutor_enable_qa', 'yes' );
update_post_meta( $ss_course_id, '_course_duration', array( 'hours' => '2', 'minutes' => '30' ) );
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
	$html .= '<details class="st-transcript"><summary>Read the video transcript</summary><p>' . esc_html( implode( ' ', $transcript ) ) . '</p></details>';
	return $html;
};

$ss_ws_block = function ( $n ) use ( $ss_ws ) {
	if ( ! $ss_ws[ $n ]['url'] ) {
		return '';
	}
	return '<div class="st-worksheet"><p><strong>Worksheet: ' . esc_html( $ss_ws[ $n ][0] ) . '</strong><br>One printable page (PDF, ' . esc_html( size_format( strlen( $ss_ws[ $n ][2] ), 0 ) ) . '). Print it, or copy it into a notebook.</p><p><a class="st-btn" href="' . esc_url( $ss_ws[ $n ]['url'] ) . '" download>Download the worksheet</a></p></div>';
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
		'assign'  => array( 'Module 1 assignment: Your kitchen hygiene check', 'module-1-assignment-kitchen-hygiene-check', '<p>Put Module 1 into practice in your own kitchen, stall or workspace.</p><h3>What to do</h3><ol><li>Use the <strong>Daily kitchen hygiene check</strong> worksheet for one full working day.</li><li>Pick the two items you found hardest to tick, and make one practical change for each. For example, a separate board for raw meat, or a soap and towel station by the door.</li><li>Take a photo of your completed worksheet and of each change. Do not include customers&#8217; or staff faces.</li><li>Upload your photos or a PDF below, with a short note: what did you change, and why?</li></ol><h3>How it is marked</h3><ul><li>Completed worksheet: 4 marks</li><li>Two practical changes with photos: 4 marks</li><li>Short note: 2 marks</li></ul><p>Total 10 marks. You pass with 6 marks or more.</p>' ),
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
		'assign'  => array( 'Module 2 assignment: Your temperature log', 'module-2-assignment-temperature-log', '<p>Show that your food stays out of the danger zone.</p><h3>What to do</h3><ol><li>Use the <strong>Temperature log</strong> worksheet for five working days, twice a day.</li><li>If any reading is out of range, write down what you did about it.</li><li>Upload a photo or PDF of the completed log below, with a short note on what you learned.</li></ol><h3>How it is marked</h3><ul><li>Complete log for five days: 6 marks</li><li>Sensible action for any reading out of range: 2 marks</li><li>Short note: 2 marks</li></ul><p>Total 10 marks. You pass with 6 marks or more.</p>' ),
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
		'assign'  => array( 'Module 3 assignment: Your supplier and delivery check', 'module-3-assignment-supplier-check', '<p>Check what comes into your business.</p><h3>What to do</h3><ol><li>Use the <strong>Supplier and delivery check</strong> worksheet for at least three deliveries or purchases.</li><li>Tick the water and ingredient checks.</li><li>Upload a photo or PDF of the worksheet below, with a short note about any problem you found.</li></ol><h3>How it is marked</h3><ul><li>Three deliveries checked: 6 marks</li><li>Water and ingredient checks: 2 marks</li><li>Short note: 2 marks</li></ul><p>Total 10 marks. You pass with 6 marks or more.</p>' ),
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
		'assign'  => array( 'Module 4 assignment: Inspection readiness', 'module-4-assignment-inspection-readiness', '<p>Get your business ready to show an inspector, or a customer, how you keep food safe.</p><h3>What to do</h3><ol><li>Work through the <strong>Inspection readiness checklist</strong> with your team.</li><li>Put your records from Modules 1 to 3 together in one folder or file.</li><li>Upload a photo or PDF of the completed checklist below, and a short note on your two most important actions this month.</li></ol><h3>How it is marked</h3><ul><li>Completed checklist: 4 marks</li><li>Records kept together: 4 marks</li><li>Short note with two actions: 2 marks</li></ul><p>Total 10 marks. You pass with 6 marks or more.</p>' ),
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
	$ss_t  = $ss_topic( $ss_m['topic'][0], $ss_m['topic'][1], $ss_n );
	$ss_c  = $ss_video_block( $ss_n, $ss_m['video'], $ss_transcript( $ss_n ) );
	$ss_c .= '<h3 class="st-lesson-intro">In this lesson</h3>' . $ss_m['body'] . $ss_ws_block( $ss_n ) . $ss_sample_note;
	$ss_l  = $ss_lesson( $ss_t, $ss_m['lesson'][0], $ss_m['lesson'][1], $ss_c, 1 );
	if ( $ss_ws[ $ss_n ]['id'] ) {
		update_post_meta( $ss_l, '_tutor_attachments', array( $ss_ws[ $ss_n ]['id'] ) );
		wp_update_post( array( 'ID' => $ss_ws[ $ss_n ]['id'], 'post_parent' => $ss_l ) );
	}
	list( $ss_q, $ss_qq ) = safetrade_create_quiz( $ss_t, 'Module ' . $ss_n . ' quiz', 'Five quick questions on the lesson. You need 70% to pass and you can try up to three times.', 2, $ss_m['quiz'], 70 );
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
$ss_dashboard_id  = (int) tutor_utils()->get_option( 'tutor_dashboard_page_id' );
$ss_dashboard_url = $ss_dashboard_id ? get_permalink( $ss_dashboard_id ) : home_url( '/dashboard/' );
$ss_html          = function ( $html ) {
	return "<!-- wp:html -->\n{$html}\n<!-- /wp:html -->\n\n";
};

$ss_total_mb = 0;
$ss_max_mb   = 0;
foreach ( $ss_media as $ss_i ) {
	$ss_total_mb += $ss_i['size'];
	$ss_max_mb    = max( $ss_max_mb, $ss_i['size'] );
}

$ss_cards = '';
foreach ( $ss_modules as $ss_n => $ss_m ) {
	$ss_poster = file_exists( st_media_path( 'safe-trade-module' . $ss_n . '-poster.jpg' ) ) ? '<img src="' . esc_url( st_media_url( 'safe-trade-module' . $ss_n . '-poster.jpg' ) ) . '" alt="" loading="lazy" width="427" height="240">' : '';
	$ss_len    = $ss_media[ $ss_n ]['length'] ? round( $ss_media[ $ss_n ]['length'] / 60, 1 ) . ' min video' : 'Video';
	$ss_cards .= '<a class="st-card" href="' . esc_url( get_permalink( $ss_built[ $ss_n ]['lesson'] ) ) . '">' . $ss_poster . '<span class="st-card__body"><span class="st-card__num">Module ' . $ss_n . '</span><span class="st-card__title">' . esc_html( preg_replace( '/^Module \d+: /', '', $ss_m['topic'][0] ) ) . '</span><span class="st-card__meta">' . esc_html( $ss_len ) . ' | worksheet | quiz | assignment</span></span></a>';
}

$ss_home_content =
	$ss_html( '<section class="st-hero"><div class="st-hero__text"><p class="st-eyebrow">SAFE TRADE learning platform</p><h1 class="st-hero__title">Practical food safety training, made for your phone</h1><p class="st-hero__lead">Meno Safe &amp; Sustainable Foods helps small food businesses in Namibia trade safely. Watch a short captioned video, read the lesson, try the worksheet in your own kitchen and check what you know.</p><p class="st-actions"><a class="st-btn" href="' . esc_url( $ss_course_url ) . '">Start learning</a> <a class="st-btn st-btn--ghost" href="' . esc_url( $ss_dashboard_url ) . '">Resume where you left off</a></p></div>' . ( $ss_logo_white_url ? '<div class="st-hero__mark"><img src="' . esc_url( $ss_logo_white_url ) . '" alt="Meno Safe and Sustainable Foods" width="300"></div>' : '' ) . '</section>' )
	. $ss_html( '<h2 class="st-h2">Four modules, one practical course</h2><p class="st-subtitle">Based on the World Health Organization&#8217;s Five Keys to Safer Food. Each module takes about 30 minutes.</p><div class="st-cards">' . $ss_cards . '</div>' )
	. $ss_html( '<section class="st-features"><h2 class="st-h2">Built for phones and slow data</h2><div class="st-feature-grid">'
		. '<div class="st-feature"><span class="st-feature__icon" aria-hidden="true">&#9654;</span><h3>Small videos</h3><p>Each lesson video is ' . esc_html( number_format( ceil( $ss_max_mb / 100000 ) / 10, 1 ) ) . ' MB or less and only loads when you press play.</p></div>'
		. '<div class="st-feature"><span class="st-feature__icon" aria-hidden="true">CC</span><h3>Captions and transcripts</h3><p>Follow without sound in a busy kitchen, or read the transcript instead of watching.</p></div>'
		. '<div class="st-feature"><span class="st-feature__icon" aria-hidden="true">&#8595;</span><h3>Save for offline</h3><p>Download videos and worksheets once on WiFi and use them anywhere.</p></div>'
		. '<div class="st-feature"><span class="st-feature__icon" aria-hidden="true">&#10003;</span><h3>Pick up where you left off</h3><p>Your progress is saved after every lesson, quiz and assignment.</p></div>'
		. '</div></section>' )
	. $ss_html( '<section class="st-staff-teaser"><div><h2 class="st-h2">For Meno staff</h2><p>A staff area shows enrolment, progress, time spent per module, quiz scores, assignment submissions and completion rates, with a one click spreadsheet export. Staff can enrol learners, mark assignments and watch short training videos.</p></div><p><a class="st-btn" href="' . esc_url( home_url( '/staff-area/' ) ) . '">Open the staff area</a></p></section>' )
	. $ss_html( '<p class="st-demo-note">This is a concept demo. The lessons are sample content written from the WHO Five Keys to Safer Food, and the learners are fictional demo accounts. <a href="' . esc_url( home_url( '/demo-guide/' ) ) . '">See how this demo covers the SAFE TRADE brief</a>.</p>' );

$ss_about_content = $ss_html(
	'<div class="st-prose"><h2>About SAFE TRADE</h2><p>SAFE TRADE is a learning platform by Meno Safe &amp; Sustainable Foods. It helps small food businesses in Namibia access practical food safety training on their phones, so owners and staff can learn at their own pace and put each lesson into practice the same day.</p>'
	. '<h3>How learning works</h3><ol><li>Enrol, or ask Meno&#8217;s team to enrol you.</li><li>Open a module: watch the short captioned video or read the transcript.</li><li>Download the worksheet and use it in your own kitchen or stall.</li><li>Take the quiz. You can try up to three times.</li><li>Upload your assignment from your phone. Meno&#8217;s team marks it and leaves feedback.</li></ol>'
	. '<h3>Getting help</h3><p>Forgot your password? Use <a href="' . esc_url( wp_lostpassword_url() ) . '">Lost your password</a> on the login page. For anything else, Meno&#8217;s support contact details will appear here on the live platform.</p>'
	. '<h3>About this concept demo</h3><p>This site is a concept demo prepared by Cantex Digital Marketing Solutions for Meno&#8217;s SAFE TRADE application. It runs on WordPress with the free Tutor LMS plugin and the free Astra theme. The lesson content is sample content written from the World Health Organization&#8217;s <em>Five Keys to Safer Food</em>; on the live platform it is replaced by Meno&#8217;s own approved materials. All learners and their activity are fictional demo data.</p></div>'
);

$ss_rows = array(
	array( 'Website and learning page', 'Simple six item menu that works on phones; this SAFE TRADE home page; learners enrol from the course page, open all four modules and resume from My learning. The refresh of Meno&#8217;s existing website follows the same design.', array( 'Home' => home_url( '/' ), 'Course' => $ss_course_url, 'My learning' => $ss_dashboard_url ) ),
	array( 'Sample lesson', 'Module 1 is a complete lesson: captioned video with a WebVTT caption track, transcript, written lesson, worksheet, quiz and assignment upload. Video size and length are shown so data use can be checked on a phone with Meno.', array( 'Module 1 lesson' => get_permalink( $ss_built[1]['lesson'] ) ) ),
	array( 'Four modules uploaded', 'All four modules have a video with captions, a downloadable worksheet PDF, a five question quiz and an assignment that learners upload from their phone.', array( 'Course curriculum' => $ss_course_url ) ),
	array( 'Progress reporting', 'Staff area with enrolment, completion rates, time spent per module, quiz scores and assignment submissions, plus a spreadsheet (CSV) export. Visible to administrators and to a Platform staff role.', array( 'Staff area' => home_url( '/staff-area/' ) ) ),
	array( 'Testing and fixes', 'Tested on desktop and on a phone sized screen over a throttled 3G connection: page loads, video playback, a quiz and an assignment upload. Results are in the handover pack.', array() ),
	array( 'Handover', 'Administrator access, a course materials export (ZIP with lessons, quizzes, worksheets, videos and captions) for STREAMING, staff training videos, a short written guide and a list of hosting and licence renewal costs.', array( 'Staff training' => home_url( '/staff-training/' ) ) ),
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
	'<div class="st-prose"><h2>How this demo covers the SAFE TRADE brief</h2><p>Each deliverable in Meno&#8217;s call, and where to see it working.</p>' . $ss_table
	. '<h3>Extras included</h3><ul><li>Assignment uploads and marking with feedback, built with free code (no paid add on).</li><li>Time spent per module, counted only while a lesson or quiz is open and in use.</li><li>A Platform staff role, so Meno staff can see reports, mark work and enrol learners without full administrator rights.</li><li>Course materials export (ZIP) for STREAMING and for backup.</li><li>Captions burned into every video plus a separate WebVTT caption track, and a full transcript under each video.</li><li>Data use shown next to every video, videos load only on play, and a Save for offline link.</li><li>Five short staff training videos.</li></ul>'
	. '<h3>Try it</h3><table class="st-table"><thead><tr><th>Role</th><th>Username</th><th>Password</th></tr></thead><tbody><tr><td>Administrator</td><td>admin</td><td>password</td></tr><tr><td>Platform staff (Meno)</td><td>staff</td><td>SafeTrade2026!</td></tr><tr><td>Learner, halfway</td><td>selma</td><td>SafeServe2026!</td></tr><tr><td>Learner, just started</td><td>petrus</td><td>SafeServe2026!</td></tr></tbody></table>'
	. '<p class="st-small">You are logged in as admin when the demo opens. Log out from the top right to try another role. Everything resets when the page is reloaded.</p></div>'
);

$ss_pages = array(
	'home'           => array( 'Home', $ss_home_content ),
	'about'          => array( 'About', $ss_about_content ),
	'staff-area'     => array( 'Staff area', $ss_html( '[safetrade_staff_area]' ) ),
	'staff-training' => array( 'Staff training', $ss_html( '<p class="st-subtitle">Short walkthroughs for Meno staff. Each has captions built in.</p>[safetrade_staff_training]' ) ),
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
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $ss_page_ids['home'] );

$ss_menu_id = wp_create_nav_menu( 'SAFE TRADE main menu' );
if ( ! is_wp_error( $ss_menu_id ) ) {
	$ss_items = array(
		array( 'Home', 'page', $ss_page_ids['home'] ),
		array( 'Course', tutor()->course_post_type, $ss_course_id ),
		array( 'My learning', 'page', $ss_dashboard_id ),
		array( 'About', 'page', $ss_page_ids['about'] ),
		array( 'Staff area', 'page', $ss_page_ids['staff-area'] ),
		array( 'Demo guide', 'page', $ss_page_ids['demo-guide'] ),
	);
	foreach ( $ss_items as $ss_pos => $ss_it ) {
		if ( ! $ss_it[2] ) {
			continue;
		}
		wp_update_nav_menu_item( $ss_menu_id, 0, array( 'menu-item-title' => $ss_it[0], 'menu-item-type' => 'post_type', 'menu-item-object' => $ss_it[1], 'menu-item-object-id' => $ss_it[2], 'menu-item-status' => 'publish', 'menu-item-position' => $ss_pos + 1 ) );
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
.st-hero{position:relative;overflow:hidden;background:radial-gradient(circle at 85% 0%,#2c6e44 0,transparent 55%),var(--st-deep);color:#fff;border-radius:22px;padding:44px 26px 58px;margin:8px 0 36px;display:grid;gap:24px;align-items:center;}
.st-hero:after{content:"";position:absolute;left:0;right:0;bottom:0;height:16px;background:linear-gradient(135deg,transparent 33%,rgba(95,158,74,.55) 33%,rgba(95,158,74,.55) 50%,transparent 50%,transparent 83%,rgba(95,158,74,.55) 83%) 0 0/22px 22px;opacity:.8;}
@media(min-width:880px){.st-hero{grid-template-columns:1.4fr 1fr;padding:56px 48px 66px;}}
.st-eyebrow{text-transform:uppercase;letter-spacing:.12em;font-size:.78rem;font-weight:700;color:#bfe3ac;margin:0 0 10px;}
.st-hero__title{color:#fff;font-size:clamp(1.9rem,5.6vw,3rem);line-height:1.1;margin:0 0 16px;}
.st-hero__lead{font-size:1.08rem;color:#e6f1e2;max-width:36em;margin:0;}
.st-hero__mark{display:flex;justify-content:center;}
.st-hero__mark img{max-width:260px;width:70%;height:auto;opacity:.95;}
@media(max-width:879px){.st-hero__mark{display:none;}}
.st-actions{display:flex;flex-wrap:wrap;gap:12px;margin:24px 0 0;}
.st-btn,a.st-btn,button.st-btn{display:inline-block;background:var(--st-green);color:#fff!important;border:0;padding:13px 22px;border-radius:999px;font-weight:700;text-decoration:none!important;line-height:1.2;cursor:pointer;font-size:1rem;}
.st-btn:hover{background:var(--st-deep);}
.st-hero .st-btn{background:#fff;color:var(--st-deep)!important;}
.st-hero .st-btn--ghost{background:transparent;color:#fff!important;box-shadow:inset 0 0 0 2px rgba(255,255,255,.7);}
.st-btn--light{background:var(--st-mint);color:var(--st-deep)!important;}
.st-btn--small{padding:9px 16px;font-size:.9rem;}
.st-h2{font-size:clamp(1.5rem,4vw,2rem);margin:0 0 6px;}
.st-subtitle{color:#4b5d50;margin:0 0 18px;}
.st-cards{display:grid;grid-template-columns:1fr;gap:16px;margin:0 0 40px;}
@media(min-width:620px){.st-cards{grid-template-columns:1fr 1fr;}}
@media(min-width:1000px){.st-cards{grid-template-columns:repeat(4,1fr);}}
a.st-card{display:flex;flex-direction:column;background:#fff;border-radius:16px;overflow:hidden;text-decoration:none!important;color:inherit;box-shadow:0 1px 2px rgba(16,48,27,.08),0 8px 24px rgba(16,48,27,.08);transition:transform .15s ease;}
a.st-card:hover{transform:translateY(-3px);}
.st-card img{width:100%;height:auto;aspect-ratio:16/9;object-fit:cover;display:block;}
.st-card__body{display:block;padding:14px 16px 18px;}
.st-card__num{display:block;font-size:.75rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--st-clay);}
.st-card__title{display:block;font-family:Georgia,serif;font-size:1.2rem;color:var(--st-ink);margin:4px 0 6px;}
.st-card__meta{display:block;font-size:.82rem;color:#5b6b60;}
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
';
wp_update_custom_css_post( $ss_css );
$ss_topt = (array) get_option( 'tutor_option', array() );
$ss_topt['color_preset_type'] = 'custom';
$ss_topt['tutor_primary_color'] = '#1f5c36';
$ss_topt['tutor_primary_hover_color'] = '#174a2b';
update_option( 'tutor_option', $ss_topt );

update_option( 'safetrade_staff_css', '.st-staff{max-width:1200px}.st-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 18px}.st-kpi{background:#174a2b;color:#e6f1e2;border-radius:12px;padding:14px;display:flex;flex-direction:column;gap:4px}.st-kpi__n{font-size:28px;color:#fff;line-height:1.1;font-weight:700}.st-table{border-collapse:collapse;width:100%;background:#fff}.st-table th,.st-table td{border-bottom:1px solid #e1ebdc;padding:8px 10px;text-align:left}.st-table thead th{background:#e8f2e3}.st-bar{display:inline-block;width:70px;height:8px;background:#e1ebdc;border-radius:9px;overflow:hidden;vertical-align:middle}.st-bar span{display:block;height:100%;background:#5f9e4a}.st-tabs{display:flex;gap:8px;margin:12px 0}.st-tabs a{background:#e8f2e3;border-radius:99px;padding:6px 12px;text-decoration:none;color:#174a2b;font-weight:600}.st-subs{display:grid;grid-template-columns:1fr 1fr;gap:12px}.st-sub{background:#fff;border:1px solid #dbe8d4;border-radius:10px;padding:12px}.st-sub.is-waiting{border-left:5px solid #c4623e}.st-sub.is-graded{border-left:5px solid #5f9e4a}.st-grade{display:grid;gap:6px}.st-grade input,.st-grade textarea,.st-form-grid input{width:100%}.st-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;max-width:700px}.st-btn{background:#1f5c36;color:#fff;border:0;border-radius:99px;padding:9px 16px;font-weight:600;cursor:pointer}.st-btn--light{background:#e8f2e3;color:#174a2b}.st-export-row{display:flex;gap:10px}.st-badge{background:#e8f2e3;border-radius:99px;padding:2px 8px;font-size:12px}.st-small{color:#5b6b60;font-size:12px}.st-ok{background:#e3f3dc;padding:8px 12px;border-left:4px solid #5f9e4a}.st-err{background:#fbe9e2;padding:8px 12px;border-left:4px solid #c4623e}.st-training{display:grid;grid-template-columns:1fr 1fr;gap:16px}.st-video-card{background:#fff;border:1px solid #dbe8d4;border-radius:10px;padding:12px}.st-video-card video{width:100%}.st-scroll{overflow-x:auto}' );

/* -------------------------------------------------------------------------
 * 8. Staff account, staff training videos list
 * ---------------------------------------------------------------------- */

$ss_staff = wp_insert_user( array( 'user_login' => 'staff', 'user_pass' => 'SafeTrade2026!', 'user_email' => 'staff@safetrade.example', 'first_name' => 'Meno staff', 'last_name' => '(demo account)', 'display_name' => 'Meno staff (demo account)', 'role' => 'safetrade_staff' ) );

update_option(
	'safetrade_staff_videos',
	array(
		array( 'slug' => 'staff-01-enrol-learners', 'title' => 'Enrol learners', 'desc' => 'Add a learner from a participating business and share their login.' ),
		array( 'slug' => 'staff-02-update-a-lesson', 'title' => 'Add or update a lesson', 'desc' => 'Open the course builder, edit a lesson and add a video and worksheet.' ),
		array( 'slug' => 'staff-03-set-up-a-quiz', 'title' => 'Set up a quiz', 'desc' => 'Add a quiz to a module, write questions and set the pass mark.' ),
		array( 'slug' => 'staff-04-review-assignments', 'title' => 'Review assignments', 'desc' => 'Open a learner&#8217;s upload, give a mark and leave feedback.' ),
		array( 'slug' => 'staff-05-export-progress-report', 'title' => 'Export the progress report', 'desc' => 'Read the dashboard and download the spreadsheet.' ),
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
	'martha'  => array( 'Martha', 'Demo business: school meals kitchen', 18, array( 1 => array( 1, array( 100 ), 10, 20 ), 2 => array( 1, array( 100 ), 9, 23 ), 3 => array( 1, array( 80 ), 8, 18 ), 4 => array( 1, array( 80 ), 9, 24 ) ) ),
);
$ss_feedback = array( 'Good, practical changes. Keep the daily check going.', 'Clear log. Next time note the action you took for the warm reading.', 'Well done. Your photos show the change clearly.', 'A good start. Please add the second change and upload again.' );

$ss_choices_for = function ( $questions, $pct ) {
	$right = (int) round( count( $questions ) * $pct / 100 );
	$out   = array();
	foreach ( $questions as $i => $q ) {
		$out[] = $i < $right ? $q['correct_idx'] : ( 0 === $q['correct_idx'] ? 1 : 0 );
	}
	return $out;
};

$ss_fb_i = 0;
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
			$GLOBALS['st_pdf_title'] = 'Demo submission';
			$ss_sub = wp_insert_post( array( 'post_type' => 'st_submission', 'post_status' => 'publish', 'post_author' => $ss_uid, 'post_title' => $ss_L[0] . ' | Module ' . $ss_n, 'post_date' => wp_date( 'Y-m-d H:i:s', $ss_t + 2 * $ss_hour ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $ss_t + 2 * $ss_hour ) ) );
			$ss_pdf = safetrade_build_pdf( array(
				array( 'fill', 0, 772, 595, 70, 0.09, 0.29, 0.17 ),
				array( 'text', 50, 800, 18, true, 'Demo submission', true ),
				array( 'text', 50, 740, 11, false, 'Learner: ' . $ss_L[0] . ' (demo learner), ' . $ss_L[1] ),
				array( 'text', 50, 720, 11, false, 'Assignment: ' . get_the_title( $ss_b['assign'] ) ),
				array( 'text', 50, 690, 10, false, 'This file stands in for a learner' . "\u{2019}" . 's photo or PDF upload in the concept demo.' ),
			) );
			$ss_att = safetrade_add_media( 'demo_submission_' . $ss_login . '_module_' . $ss_n . '.pdf', $ss_pdf, 'Demo submission', $ss_sub );
			update_post_meta( $ss_sub, '_st_lesson', $ss_b['assign'] );
			update_post_meta( $ss_sub, '_st_file', $ss_att );
			update_post_meta( $ss_sub, '_st_note', 'Demo note: we made the changes on the worksheet and took photos.' );
			if ( 'sent' === $ss_plan[2] ) {
				update_post_meta( $ss_sub, '_st_status', 'submitted' );
			} else {
				update_post_meta( $ss_sub, '_st_status', 'graded' );
				update_post_meta( $ss_sub, '_st_marks', (int) $ss_plan[2] );
				update_post_meta( $ss_sub, '_st_feedback', $ss_feedback[ $ss_fb_i++ % count( $ss_feedback ) ] );
				update_post_meta( $ss_sub, '_st_graded_at', $ss_t + $ss_day );
			}
			safetrade_complete_lesson( $ss_b['assign'], $ss_uid, $ss_t + 2 * $ss_hour );
		}
		update_user_meta( $ss_uid, '_st_last_seen', $ss_t + 3 * $ss_hour );
	}
	if ( 4 === count( $ss_L[3] ) && ! in_array( '', array_column( $ss_L[3], 2 ), true ) && class_exists( '\Tutor\Models\CourseModel' ) && method_exists( '\Tutor\Models\CourseModel', 'mark_course_as_completed' ) ) {
		\Tutor\Models\CourseModel::mark_course_as_completed( $ss_course_id, $ss_uid );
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
