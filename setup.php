<?php
/**
 * SafeServe Academy demo content setup.
 *
 * Builds a complete demo learning site on a FRESH WordPress install that has
 * Tutor LMS (free) active, and ideally the Astra theme active.
 *
 * What it creates:
 *   - Site title, tagline, timezone, pretty permalinks
 *   - One Tutor LMS course with 4 modules (topics), lessons, quizzes and questions
 *   - A downloadable PDF worksheet in the media library, attached to the Module 1 lesson
 *   - A Module 1 assignment (a native Tutor assignment if the Pro Assignments addon
 *     is active, otherwise an assignment lesson that works in free Tutor LMS)
 *   - Home, About and Contact pages, Home set as the front page, a primary menu
 *   - Astra footer text and light brand styling (Additional CSS)
 *   - Two demo learners, enrolled, with lesson completions and quiz attempts
 *   - A must use plugin (wp-content/mu-plugins/safeserve-demo-tools.php) that sets the
 *     browser tab title separator to | on every page and adds the admin only
 *     Tutor LMS > Export learner progress CSV download
 *
 * How it is run:
 *   - WordPress Playground: blueprint.json writes this file to /tmp and a runPHP
 *     step loads WordPress and then requires this file.
 *   - Any other fresh site: wp eval-file setup.php  (WP-CLI)
 *
 * Safe to run once: it stops early if it has already run on this site.
 *
 * Visible text rule: no dash or hyphen characters in any visible site text.
 * Hyphens only appear in code, CSS class names, slugs and URLs.
 *
 * Demo built by Cantex Digital Marketing Solutions. SafeServe Academy is a
 * fictional brand. It does not represent any real client.
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 0. Guards
 * ---------------------------------------------------------------------- */

if ( get_option( 'safeserve_demo_installed' ) ) {
	echo "SafeServe demo content already exists on this site. Nothing was changed.\n";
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

// Make sure Tutor finished its first run (tables, default options, Dashboard page).
if ( ! get_option( 'tutor_version' ) && class_exists( '\TUTOR\Tutor' ) && method_exists( '\TUTOR\Tutor', 'tutor_activate' ) ) {
	\TUTOR\Tutor::tutor_activate();
}

// Act as the site administrator so authorship and capabilities are correct.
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

// Tutor writes a title such as "Course Enrolled &ndash; date" on each enrolment.
// Keep that record title plain so no dash shows anywhere in the admin lists.
add_filter(
	'tutor_enroll_data',
	function ( $data ) {
		$data['post_title'] = 'Course enrolment';
		return $data;
	}
);

$ss_now = function_exists( 'tutor_time' ) ? tutor_time() : current_time( 'timestamp' );

/* -------------------------------------------------------------------------
 * 1. Helpers
 * ---------------------------------------------------------------------- */

/**
 * Insert a post or stop with a clear error.
 */
function safeserve_insert( array $args ) {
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
function safeserve_build_pdf( array $ops ) {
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
	$objects[] = '<< /Title (SafeServe Academy Daily Kitchen Hygiene Check) /Author (SafeServe Academy) /Creator (Demo built by Cantex Digital Marketing Solutions) >>';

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
function safeserve_add_media( $filename, $bytes, $title, $parent_id = 0 ) {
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
function safeserve_quiz_option( $question_count, $passing_grade ) {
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
function safeserve_create_quiz( $topic_id, $title, $intro, $menu_order, array $questions, $passing_grade ) {
	global $wpdb;

	$quiz_id = safeserve_insert(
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
	update_post_meta( $quiz_id, 'tutor_quiz_option', safeserve_quiz_option( count( $questions ), $passing_grade ) );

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
function safeserve_record_attempt( $course_id, $quiz_id, array $questions, $user_id, array $choices, $ended_ts ) {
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

	$started = gmdate( 'Y-m-d H:i:s', $ended_ts - 6 * MINUTE_IN_SECONDS );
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
function safeserve_complete_lesson( $lesson_id, $user_id, $ts ) {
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
function safeserve_enrol( $course_id, $user_id, $ts ) {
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

update_option( 'blogname', 'SafeServe Academy' );
update_option( 'blogdescription', 'Practical food business training for Namibia' );
update_option( 'timezone_string', 'Africa/Windhoek' );
update_option( 'date_format', 'j F Y' );
update_option( 'time_format', 'H:i' );
update_option( 'start_of_week', 1 );
// Open registration so visitors can try the Student Registration page (and Tutor shows no membership notice).
update_option( 'users_can_register', 1 );
update_option( 'default_role', 'subscriber' );
update_option( 'default_comment_status', 'closed' );

// Remove default sample content so only demo content is visible.
foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page' ) as $slug => $type ) {
	$p = get_page_by_path( $slug, OBJECT, $type );
	if ( $p ) {
		wp_delete_post( $p->ID, true );
	}
}

// WordPress also creates an unpublished Privacy Policy draft. Remove it so no default text remains.
$ss_privacy = get_post( (int) get_option( 'wp_page_for_privacy_policy' ) );
if ( $ss_privacy && 'draft' === $ss_privacy->post_status ) {
	wp_delete_post( $ss_privacy->ID, true );
	update_option( 'wp_page_for_privacy_policy', 0 );
}

// Admin shows as the course team rather than "admin" on course pages.
wp_update_user(
	array(
		'ID'           => $ss_admin_id,
		'first_name'   => 'SafeServe',
		'last_name'    => 'Academy Team',
		'display_name' => 'SafeServe Academy Team',
		'nickname'     => 'SafeServe Academy Team',
	)
);
update_user_meta( $ss_admin_id, '_tutor_profile_job_title', 'Course team' );

/* -------------------------------------------------------------------------
 * 3. Worksheet (PDF in the media library, printable page as fallback)
 * ---------------------------------------------------------------------- */

$ss_pdf_ops = array(
	array( 'fill', 0, 772, 595, 70, 0.11, 0.37, 0.27 ),
	array( 'text', 50, 812, 11, true, 'SafeServe Academy', true ),
	array( 'text', 50, 790, 20, true, 'Daily kitchen hygiene check', true ),
	array( 'text', 50, 745, 10, false, 'Module 1 worksheet: Food safety and hygiene. Print this page, or copy it into a notebook.' ),
	array( 'text', 50, 718, 10, true, 'Business name' ),
	array( 'line', 130, 716, 545, 716 ),
	array( 'text', 50, 696, 10, true, 'Date' ),
	array( 'line', 80, 694, 250, 694 ),
	array( 'text', 270, 696, 10, true, 'Checked by' ),
	array( 'line', 335, 694, 545, 694 ),
	array( 'text', 50, 664, 12, true, 'Tick each item when it is true for today' ),
);
$ss_checks = array(
	'Everyone washed hands with soap and clean water before starting work.',
	'Hands were washed again after the toilet, raw meat, rubbish and handling money.',
	'Work surfaces, chopping boards and knives were cleaned and sanitised.',
	'Raw meat, poultry and fish were kept apart from ready to eat food.',
	'Separate boards or utensils were used for raw and ready to eat food.',
	'The fridge was at or below 5 degrees Celsius (morning reading recorded).',
	'The fridge was at or below 5 degrees Celsius (afternoon reading recorded).',
	'Hot food for serving was kept piping hot, above 60 degrees Celsius.',
	'Cooked food did not stand at room temperature for more than 2 hours.',
	'Clean, safe water was used for cooking, drinks and washing food.',
	'Bins were covered and emptied, and no pests or droppings were seen.',
	'Anyone with vomiting, diarrhoea or an infected wound stayed away from food.',
);
$ss_y = 636;
foreach ( $ss_checks as $ss_line ) {
	$ss_pdf_ops[] = array( 'box', 50, $ss_y - 2, 11, 11 );
	$ss_pdf_ops[] = array( 'text', 70, $ss_y, 10, false, $ss_line );
	$ss_y        -= 24;
}
$ss_y -= 6;
$ss_pdf_ops[] = array( 'text', 50, $ss_y, 12, true, 'One thing we will improve tomorrow' );
for ( $ss_i = 1; $ss_i <= 3; $ss_i++ ) {
	$ss_pdf_ops[] = array( 'line', 50, $ss_y - 24 * $ss_i, 545, $ss_y - 24 * $ss_i );
}
$ss_pdf_ops[] = array( 'text', 50, 70, 8, false, 'General guidance only, based on the WHO Five Keys to Safer Food. Always follow the rules of your local authority.' );
$ss_pdf_ops[] = array( 'text', 50, 56, 8, false, 'SafeServe Academy is a fictional training brand. Demo built by Cantex Digital Marketing Solutions.' );

$ss_worksheet_id  = safeserve_add_media( 'safeserve-daily-kitchen-hygiene-check.pdf', safeserve_build_pdf( $ss_pdf_ops ), 'Daily kitchen hygiene check worksheet' );
$ss_worksheet_url = $ss_worksheet_id ? wp_get_attachment_url( $ss_worksheet_id ) : '';

if ( ! $ss_worksheet_url ) {
	// Fallback: a printable page with the same checklist.
	$ss_items = '';
	foreach ( $ss_checks as $ss_line ) {
		$ss_items .= '<li>&#9744; ' . esc_html( $ss_line ) . '</li>';
	}
	$ss_ws_page_id    = safeserve_insert(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Worksheet: Daily kitchen hygiene check',
			'post_name'    => 'worksheet-daily-kitchen-hygiene-check',
			'post_content' => '<p>Print this page (Ctrl + P, or Share and Print on a phone), or copy it into a notebook.</p><p><strong>Business name:</strong> ________________ <strong>Date:</strong> __________ <strong>Checked by:</strong> ________________</p><ul class="ss-checklist">' . $ss_items . '</ul><p><strong>One thing we will improve tomorrow:</strong></p><p>______________________________________________</p>',
		)
	);
	$ss_worksheet_url = get_permalink( $ss_ws_page_id );
}

/* -------------------------------------------------------------------------
 * 4. Course image (simple generated artwork, only if GD is available)
 * ---------------------------------------------------------------------- */

$ss_thumb_id = 0;
if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ) ) {
	$ss_img    = imagecreatetruecolor( 1200, 675 );
	$ss_green  = imagecolorallocate( $ss_img, 28, 94, 69 );
	$ss_leaf   = imagecolorallocate( $ss_img, 64, 145, 108 );
	$ss_cream  = imagecolorallocate( $ss_img, 246, 241, 228 );
	$ss_orange = imagecolorallocate( $ss_img, 232, 152, 58 );
	imagefilledrectangle( $ss_img, 0, 0, 1200, 675, $ss_green );
	imagefilledellipse( $ss_img, 980, 140, 520, 520, $ss_leaf );
	imagefilledellipse( $ss_img, 600, 380, 380, 380, $ss_cream );   // Plate.
	imagefilledellipse( $ss_img, 600, 380, 270, 270, $ss_green );
	imagefilledellipse( $ss_img, 600, 380, 250, 250, $ss_cream );
	imagesetthickness( $ss_img, 26 );                                 // Tick on the plate.
	imageline( $ss_img, 540, 385, 585, 430, $ss_green );
	imageline( $ss_img, 585, 430, 670, 335, $ss_green );
	imagefilledrectangle( $ss_img, 0, 615, 1200, 675, $ss_orange );
	ob_start();
	imagepng( $ss_img );
	$ss_png = ob_get_clean();
	imagedestroy( $ss_img );
	$ss_thumb_id = safeserve_add_media( 'safeserve-course-cover.png', $ss_png, 'SafeServe Academy course cover' );
}

/* -------------------------------------------------------------------------
 * 5. Course, modules, lessons, quizzes, assignment
 * ---------------------------------------------------------------------- */

$ss_cat = wp_insert_term( 'Food business', 'course-category' );
$ss_cat = is_wp_error( $ss_cat ) ? 0 : (int) $ss_cat['term_id'];

$ss_course_id = safeserve_insert(
	array(
		'post_type'    => tutor()->course_post_type,
		'post_status'  => 'publish',
		'post_author'  => $ss_admin_id,
		'post_title'   => 'Running a Safe and Successful Food Business',
		'post_name'    => 'running-a-safe-and-successful-food-business',
		'post_excerpt' => 'A short, practical course for small food businesses in Namibia: hygiene, storage, pricing, records and customer service.',
		'post_content' => '<p>This course is for owners and staff of small food businesses: kapana and street food stands, home bakers, caterers, tuck shops, food trucks and small restaurants.</p>'
			. '<p>It takes you through four practical modules. Each one has a short lesson you can read on your phone and a quick quiz. Module 1 also includes a video, a printable worksheet and a practical assignment you complete in your own kitchen.</p>'
			. '<p>Your progress is saved as you go, so you can stop and pick up again at any time from your learner dashboard.</p>'
			. '<p><em>The content is general guidance for learning purposes. Always follow the current rules of your local authority.</em></p>',
	)
);
update_post_meta( $ss_course_id, '_tutor_course_price_type', 'free' );
update_post_meta( $ss_course_id, '_tutor_course_level', 'beginner' );
update_post_meta( $ss_course_id, '_tutor_is_public_course', 'no' );
update_post_meta( $ss_course_id, '_tutor_enable_qa', 'yes' );
update_post_meta( $ss_course_id, '_course_duration', array( 'hours' => '2', 'minutes' => '0' ) );
update_post_meta( $ss_course_id, '_tutor_course_benefits', "Handle, store and serve food more safely\nKeep food cold or hot at the right temperatures\nWork out a fair selling price for a dish\nKeep simple daily records\nLook after customers and be ready for an inspection" );
update_post_meta( $ss_course_id, '_tutor_course_requirements', "A phone, tablet or computer with internet access\nAccess to the kitchen or stall where you prepare food" );
update_post_meta( $ss_course_id, '_tutor_course_target_audience', "Owners and staff of small food businesses in Namibia\nPeople planning to start a food business" );
update_post_meta( $ss_course_id, '_tutor_course_material_includes', "Four short lessons\nA printable kitchen hygiene worksheet\nFour quizzes\nA practical assignment" );
update_post_meta(
	$ss_course_id,
	'_tutor_course_settings',
	array(
		'maximum_students' => 0,
		'enable_content_drip' => 0,
	)
);
if ( $ss_cat ) {
	wp_set_object_terms( $ss_course_id, array( $ss_cat ), 'course-category' );
}
if ( $ss_thumb_id ) {
	set_post_thumbnail( $ss_course_id, $ss_thumb_id );
}
// Link the course to its instructor (Tutor normally does this on save).
if ( ! in_array( (string) $ss_course_id, get_user_meta( $ss_admin_id, '_tutor_instructor_course_id' ), true ) ) {
	add_user_meta( $ss_admin_id, '_tutor_instructor_course_id', $ss_course_id );
}

// Does this site show native Tutor assignments in the curriculum (Pro addon)?
$ss_content_types   = (array) apply_filters( 'tutor_course_contents_post_types', array( tutor()->lesson_post_type, tutor()->quiz_post_type ) );
$ss_native_assignment = in_array( tutor()->assignment_post_type, $ss_content_types, true );

$ss_topic = function ( $title, $summary, $order ) use ( $ss_course_id, $ss_admin_id ) {
	return safeserve_insert(
		array(
			'post_type'    => tutor()->topics_post_type,
			'post_status'  => 'publish',
			'post_author'  => $ss_admin_id,
			'post_title'   => $title,
			'post_content' => $summary,
			'post_parent'  => $ss_course_id,
			'menu_order'   => $order,
		)
	);
};

$ss_lesson = function ( $topic_id, $title, $slug, $content, $order ) use ( $ss_admin_id ) {
	$id = safeserve_insert(
		array(
			'post_type'    => tutor()->lesson_post_type,
			'post_status'  => 'publish',
			'post_author'  => $ss_admin_id,
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_content' => $content,
			'post_parent'  => $topic_id,
			'menu_order'   => $order,
		)
	);
	update_post_meta( $id, '_is_preview', 0 );
	return $id;
};

/* ---------- Module 1: Food safety and hygiene (fully worked) ---------- */

$ss_t1 = $ss_topic( 'Module 1: Food safety and hygiene', 'Keep food clean and safe from the moment it arrives until it is served.', 1 );

$ss_l1_content = '
<div class="ss-video" role="img" aria-label="Video placeholder" style="position:relative;aspect-ratio:16/9;max-width:100%;background:#1c5e45;border-radius:12px;display:flex;align-items:center;justify-content:center;color:#ffffff;text-align:center;padding:24px;margin:0 0 12px;">
<div><div style="width:72px;height:72px;margin:0 auto 12px;border-radius:50%;background:#e8983a;display:flex;align-items:center;justify-content:center;font-size:30px;line-height:1;">&#9654;</div>
<p style="margin:0;color:#ffffff;"><strong>Video placeholder</strong><br>Handwashing and kitchen hygiene walkthrough</p></div>
</div>
<p class="ss-caption-note" style="background:#f6f1e4;border-left:4px solid #e8983a;padding:12px 16px;"><strong>About captions:</strong> every training video on this course should have closed captions, so learners can follow without sound, in a noisy kitchen or with a hearing impairment. When the real video is added, upload a caption file (WebVTT, .vtt) with it, or switch on captions in YouTube or Vimeo, and check them for accuracy. A short written summary of the video is given below for anyone who cannot watch it.</p>

<h3>What this lesson covers</h3>
<p>Most food poisoning can be prevented with a few simple habits. This lesson follows the World Health Organization&#8217;s <em>Five Keys to Safer Food</em>, adapted for a small food business.</p>

<h3>1. Keep clean</h3>
<ul>
<li>Wash your hands with soap and clean water before handling food and often while you work.</li>
<li>Wash them again after using the toilet, touching raw meat, taking out rubbish or handling money.</li>
<li>Scrub all parts of your hands, including between your fingers and under your nails, for at least 20 seconds, then dry them on a clean towel.</li>
<li>Clean and sanitise surfaces, boards and knives, and keep insects, rats and pets away from food.</li>
</ul>

<h3>2. Separate raw and cooked</h3>
<ul>
<li>Keep raw meat, chicken and fish away from food that is ready to eat.</li>
<li>Use separate boards and knives, or wash them well between raw and ready to eat food.</li>
<li>Store raw meat on the bottom shelf of the fridge so juices cannot drip onto other food.</li>
</ul>

<h3>3. Cook thoroughly</h3>
<ul>
<li>Cook meat, chicken, eggs and fish all the way through. Juices from meat and chicken should run clear, not pink.</li>
<li>Bring soups and stews to the boil, and reheat leftovers until piping hot.</li>
</ul>

<h3>4. Keep food at safe temperatures</h3>
<ul>
<li>Do not leave cooked food at room temperature for more than 2 hours.</li>
<li>Keep the fridge at or below 5&#176;C, and keep hot food for serving above 60&#176;C.</li>
<li>Thaw frozen food in the fridge, not on the counter.</li>
</ul>

<h3>5. Use safe water and raw materials</h3>
<ul>
<li>Use clean, safe water for cooking, drinks and washing fruit and vegetables.</li>
<li>Buy from suppliers you trust and do not use food after its use by date.</li>
</ul>

<h3>Worksheet</h3>
<p>Download the <strong>Daily kitchen hygiene check</strong> and use it for one full working day. You will need it for the Module 1 assignment.</p>
<p><a class="ss-button" href="' . esc_url( $ss_worksheet_url ) . '" download style="display:inline-block;background:#e8983a;color:#1d1d1d;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:700;">Download the worksheet</a></p>
<p style="font-size:0.9em;">The worksheet is also listed under this lesson&#8217;s attached files.</p>
';

$ss_l1 = $ss_lesson( $ss_t1, 'Food safety and hygiene basics', 'food-safety-and-hygiene-basics', $ss_l1_content, 1 );
if ( $ss_worksheet_id ) {
	update_post_meta( $ss_l1, '_tutor_attachments', array( $ss_worksheet_id ) );
	wp_update_post( array( 'ID' => $ss_worksheet_id, 'post_parent' => $ss_l1 ) );
}

list( $ss_q1, $ss_q1_questions ) = safeserve_create_quiz(
	$ss_t1,
	'Module 1 quiz: Food safety and hygiene',
	'Five quick questions on the lesson. You need 70% to pass and you can try up to three times.',
	2,
	array(
		array(
			'multiple_choice',
			'When must food handlers wash their hands?',
			'Wash before handling food and every time hands may have picked up germs, such as after the toilet, raw meat or money.',
			array(
				'Only at the start of the working day',
				'Before handling food, and after the toilet, raw meat, rubbish or money',
				'Only when they look dirty',
				'Only after serving customers',
			),
			1,
		),
		array(
			'true_false',
			'Raw meat should be stored on the bottom shelf of the fridge, below ready to eat food.',
			'True. On the bottom shelf, juices from raw meat cannot drip onto food that will not be cooked again.',
			array( 'True', 'False' ),
			0,
		),
		array(
			'multiple_choice',
			'What is the longest time cooked food should stand at room temperature?',
			'Two hours. After that, cool it and put it in the fridge, or throw it away.',
			array( '30 minutes', '2 hours', '6 hours', 'A full day' ),
			1,
		),
		array(
			'multiple_choice',
			'What temperature should a fridge be kept at?',
			'At or below 5 degrees Celsius. Check and record it at least twice a day.',
			array(
				'At or below 5°C',
				'Around 10°C',
				'Around 15°C',
				'Any temperature, as long as the door stays closed',
			),
			0,
		),
		array(
			'true_false',
			'A chopping board used for raw chicken is safe for salad if you wipe it with a dry cloth.',
			'False. Wash and sanitise the board first, or use a separate board for ready to eat food.',
			array( 'True', 'False' ),
			1,
		),
	),
	70
);

$ss_assignment_brief = '<p>Put the lesson into practice in your own kitchen, stall or workspace.</p>
<h3>What to do</h3>
<ol>
<li>Use the <a href="' . esc_url( $ss_worksheet_url ) . '">Daily kitchen hygiene check</a> worksheet for one full working day.</li>
<li>Pick the two items you found hardest to tick, and make one practical change for each. For example, a separate board for raw meat, or a soap and towel station by the door.</li>
<li>Take a before and after photo of each change. Do not include customers or staff faces.</li>
<li>Write a short note (about 150 words) answering: What did you change? Why? What will you check every day from now on?</li>
</ol>
<h3>How it is marked</h3>
<ul>
<li>Completed worksheet: 4 marks</li>
<li>Two practical changes with photos: 4 marks</li>
<li>Short note: 2 marks</li>
</ul>
<p>Total 10 marks. You pass with 6 marks or more.</p>';

$ss_assign_id = 0;
if ( $ss_native_assignment ) {
	// Tutor LMS Pro Assignments addon is active: create a native assignment with file upload.
	$ss_assign_id = safeserve_insert(
		array(
			'post_type'    => tutor()->assignment_post_type,
			'post_status'  => 'publish',
			'post_author'  => $ss_admin_id,
			'post_title'   => 'Module 1 assignment: Your kitchen hygiene check',
			'post_name'    => 'module-1-assignment-kitchen-hygiene-check',
			'post_content' => $ss_assignment_brief . '<h3>How to submit</h3><p>Upload your completed worksheet, your photos and your note below.</p>',
			'post_parent'  => $ss_t1,
			'menu_order'   => 3,
		)
	);
	update_post_meta(
		$ss_assign_id,
		'assignment_option',
		array(
			'time_duration'          => array( 'value' => 0, 'time' => 'weeks' ),
			'total_mark'             => 10,
			'pass_mark'              => 6,
			'upload_files_limit'     => 5,
			'upload_file_size_limit' => 5,
		)
	);
	update_post_meta( $ss_assign_id, '_tutor_course_id_for_assignments', $ss_course_id );
	if ( $ss_worksheet_id ) {
		update_post_meta( $ss_assign_id, '_tutor_assignment_attachments', array( $ss_worksheet_id ) );
	}
} else {
	// Free Tutor LMS: the assignment is delivered as a lesson the learner marks complete.
	$ss_assign_id = $ss_lesson(
		$ss_t1,
		'Module 1 assignment: Your kitchen hygiene check',
		'module-1-assignment-kitchen-hygiene-check',
		$ss_assignment_brief . '<h3>How to submit</h3><p>Email your worksheet, photos and note to your trainer at <a href="mailto:learn@safeserve.example">learn@safeserve.example</a>, or post a short summary in the Q&amp;A tab of this course. When you have submitted, click <strong>Mark as Complete</strong>.</p>',
		3
	);
	if ( $ss_worksheet_id ) {
		update_post_meta( $ss_assign_id, '_tutor_attachments', array( $ss_worksheet_id ) );
	}
}

/* ---------- Module 2: Storage and cold chain ---------- */

$ss_t2 = $ss_topic( 'Module 2: Storage and cold chain', 'Keep chilled and frozen food cold from the supplier to the customer.', 2 );
$ss_l2 = $ss_lesson(
	$ss_t2,
	'Storing food and keeping the cold chain',
	'storing-food-and-keeping-the-cold-chain',
	'<p>The <strong>cold chain</strong> is the unbroken line of cold storage from your supplier, to your fridge or freezer, to the customer. If it breaks, germs can grow even when the food looks and smells fine.</p>
<h3>When stock arrives</h3>
<ul>
<li>Check that chilled food is cold and frozen food is hard frozen. Do not accept it if it is not.</li>
<li>Check packaging is clean and unbroken, and check use by dates.</li>
<li>Put chilled and frozen items away first, before anything else.</li>
</ul>
<h3>In storage</h3>
<ul>
<li>Fridge at or below 5&#176;C. Freezer at or below minus 18&#176;C.</li>
<li>Write the fridge and freezer temperatures down every morning and afternoon.</li>
<li>Use <strong>first in, first out</strong>: older stock goes to the front and is used first.</li>
<li>Store dry goods off the floor in sealed containers, away from cleaning products.</li>
</ul>
<h3>Transport, markets and power cuts</h3>
<ul>
<li>Carry chilled food in a cooler box with ice packs, and keep it out of the sun.</li>
<li>During a power cut, keep fridge and freezer doors closed as much as possible.</li>
<li>If you are not sure food stayed cold, throw it out. When in doubt, throw it out.</li>
</ul>',
	1
);
list( $ss_q2, $ss_q2_questions ) = safeserve_create_quiz(
	$ss_t2,
	'Module 2 quiz: Storage and cold chain',
	'Three quick questions on storage and the cold chain.',
	2,
	array(
		array(
			'multiple_choice',
			'What does first in, first out mean?',
			'Older stock is moved to the front and used before newer stock, so less food expires.',
			array(
				'Use the newest stock first because it is freshest',
				'Use older stock first and put new deliveries behind it',
				'Serve the first customer in the queue first',
				'Throw out the oldest stock every week',
			),
			1,
		),
		array(
			'multiple_choice',
			'You are taking chilled food to a market. What is the best way to carry it?',
			'A cooler box with ice packs, kept in the shade, helps keep the cold chain unbroken.',
			array(
				'In a cooler box with ice packs, out of the sun',
				'In a cardboard box in the back of the vehicle',
				'In a plastic bag so it stays dry',
				'It does not matter for short trips',
			),
			0,
		),
		array(
			'true_false',
			'You should accept a delivery of chilled chicken that arrives warm, as long as it smells fine.',
			'False. Germs that cause food poisoning usually do not change the smell. Reject chilled food that arrives warm.',
			array( 'True', 'False' ),
			1,
		),
	),
	60
);

/* ---------- Module 3: Trading, pricing and record keeping ---------- */

$ss_t3 = $ss_topic( 'Module 3: Trading, pricing and record keeping', 'Price your food so it pays, and keep simple records every day.', 3 );
$ss_l3 = $ss_lesson(
	$ss_t3,
	'Pricing your food and keeping records',
	'pricing-your-food-and-keeping-records',
	'<h3>Work out what one portion really costs</h3>
<p>Add up everything that goes into one portion:</p>
<ul>
<li><strong>Ingredients</strong>, including oil, spices and salt.</li>
<li><strong>Packaging</strong>, such as containers, serviettes and bags.</li>
<li>A share of <strong>running costs</strong>, such as gas or electricity, transport, rent or stall fees.</li>
<li>Your <strong>time</strong> and any wages you pay.</li>
</ul>
<p><em>Example only:</em> if one plate costs you N$30 in ingredients and packaging and N$10 as its share of running costs and wages, your full cost is N$40. Selling at N$55 leaves N$15 profit on each plate. Use your own numbers, and check prices nearby so you stay competitive.</p>
<h3>Keep simple daily records</h3>
<ul>
<li>Write down every sale and every expense each day, in a book or on your phone.</li>
<li>Keep supplier slips and receipts together, in date order.</li>
<li>Keep business money separate from personal money, for example in a separate account or tin.</li>
<li>At the end of each week, compare money in and money out.</li>
</ul>
<p>Good records show which items make money, help you plan stock, and are useful when you apply for a loan or deal with tax matters.</p>',
	1
);
list( $ss_q3, $ss_q3_questions ) = safeserve_create_quiz(
	$ss_t3,
	'Module 3 quiz: Trading, pricing and record keeping',
	'Three quick questions on pricing and records.',
	2,
	array(
		array(
			'multiple_choice',
			'Which list best describes the full cost of one portion?',
			'The full cost includes ingredients, packaging, a share of running costs and labour.',
			array(
				'Only the main ingredient',
				'Ingredients and packaging only',
				'Ingredients, packaging, a share of running costs and labour',
				'Whatever the business next door charges',
			),
			2,
		),
		array(
			'multiple_choice',
			'Why keep business money separate from personal money?',
			'Separating the money makes it clear whether the business is really making a profit.',
			array(
				'So you can see if the business is really making money',
				'Because cash is not allowed in a business',
				'It is only needed for large companies',
				'So you never have to keep receipts',
			),
			0,
		),
		array(
			'true_false',
			'You only need to record sales. Expenses do not need to be written down.',
			'False. Without expenses you cannot work out profit. Record both money in and money out.',
			array( 'True', 'False' ),
			1,
		),
	),
	60
);

/* ---------- Module 4: Customer service and compliance ---------- */

$ss_t4 = $ss_topic( 'Module 4: Customer service and compliance', 'Treat customers well and be ready when an inspector visits.', 4 );
$ss_l4 = $ss_lesson(
	$ss_t4,
	'Customer service and staying compliant',
	'customer-service-and-staying-compliant',
	'<h3>Customer service</h3>
<ul>
<li>Greet every customer, keep your stall or counter clean and tidy, and wear clean clothes and a hair covering.</li>
<li>If a customer asks what is in a dish, check the ingredients and answer honestly. Never guess about allergies.</li>
<li>Handle complaints calmly: listen, apologise, put it right if you can, and write down what happened so you can prevent it next time.</li>
</ul>
<h3>Compliance basics</h3>
<ul>
<li>Before you start trading, ask your local authority, through its environmental health office, which permits, health certificates or premises approvals apply to your business, and keep them up to date.</li>
<li>Keep your cleaning checklists and temperature records where you can show them during an inspection.</li>
<li>Display any certificate or permit that your local authority requires you to display.</li>
<li>Rules can differ between towns and change over time, so check again when you move, expand or change what you sell.</li>
</ul>',
	1
);
list( $ss_q4, $ss_q4_questions ) = safeserve_create_quiz(
	$ss_t4,
	'Module 4 quiz: Customer service and compliance',
	'Three quick questions on customers and compliance.',
	2,
	array(
		array(
			'multiple_choice',
			'A customer asks if a dish contains peanuts and you are not sure. What should you do?',
			'Check the ingredients and answer honestly. A wrong guess about an allergy can be dangerous.',
			array(
				'Say no, so you do not lose the sale',
				'Check the ingredients and tell them honestly',
				'Tell them to pick something else without checking',
				'Say it probably has a little, but it should be fine',
			),
			1,
		),
		array(
			'multiple_choice',
			'Who should you ask about the permits your food business needs?',
			'Your local authority, through its environmental health office, can tell you what applies where you trade.',
			array(
				'Your local authority (environmental health office)',
				'Your suppliers',
				'Your customers',
				'Nobody, small businesses never need permits',
			),
			0,
		),
		array(
			'true_false',
			'Writing down customer complaints helps you stop the same problem from happening again.',
			'True. A simple complaints record shows patterns and helps you fix the cause.',
			array( 'True', 'False' ),
			0,
		),
	),
	60
);

/* -------------------------------------------------------------------------
 * 6. Pages, front page and menu
 * ---------------------------------------------------------------------- */

$ss_course_url    = get_permalink( $ss_course_id );
$ss_dashboard_id  = (int) tutor_utils()->get_option( 'tutor_dashboard_page_id' );
$ss_dashboard_url = $ss_dashboard_id ? get_permalink( $ss_dashboard_id ) : home_url( '/dashboard/' );

$ss_p = function ( $text ) {
	return "<!-- wp:paragraph -->\n<p>{$text}</p>\n<!-- /wp:paragraph -->\n\n";
};
$ss_h = function ( $text, $level = 2 ) {
	$attrs = 2 === $level ? '' : ' {"level":' . $level . '}';
	return "<!-- wp:heading{$attrs} -->\n<h{$level} class=\"wp-block-heading\">{$text}</h{$level}>\n<!-- /wp:heading -->\n\n";
};
$ss_ul = function ( array $items ) {
	$out = "<!-- wp:list -->\n<ul class=\"wp-block-list\">";
	foreach ( $items as $item ) {
		$out .= "<!-- wp:list-item -->\n<li>{$item}</li>\n<!-- /wp:list-item -->";
	}
	return $out . "</ul>\n<!-- /wp:list -->\n\n";
};
$ss_html = function ( $html ) {
	return "<!-- wp:html -->\n{$html}\n<!-- /wp:html -->\n\n";
};

$ss_home_content =
	$ss_html(
		'<section class="ss-hero">
<p class="ss-eyebrow">SafeServe Academy</p>
<h1 class="ss-hero__title">Practical training for small food businesses in Namibia</h1>
<p class="ss-hero__lead">Learn to handle food safely, keep it at the right temperature, price it so it pays and look after your customers. Short lessons that work on your phone.</p>
<p class="ss-hero__actions"><a class="ss-button" href="' . esc_url( $ss_course_url ) . '">Start the course</a> <a class="ss-button ss-button--light" href="' . esc_url( $ss_dashboard_url ) . '">Learner dashboard</a></p>
</section>'
	)
	. $ss_h( 'Running a Safe and Successful Food Business' )
	. $ss_p( 'One free course in four short modules. Read a lesson, take a quick quiz and track your progress as you go.' )
	. $ss_html(
		'<div class="ss-cards">
<div class="ss-card"><p class="ss-card__num">Module 1</p><h3>Food safety and hygiene</h3><p>Clean hands, clean surfaces and keeping raw and cooked food apart. Includes a video, worksheet and practical assignment.</p></div>
<div class="ss-card"><p class="ss-card__num">Module 2</p><h3>Storage and cold chain</h3><p>Safe fridge and freezer temperatures, first in first out, and keeping food cold on the move.</p></div>
<div class="ss-card"><p class="ss-card__num">Module 3</p><h3>Trading, pricing and record keeping</h3><p>Work out what a portion really costs, set a fair price and keep simple daily records.</p></div>
<div class="ss-card"><p class="ss-card__num">Module 4</p><h3>Customer service and compliance</h3><p>Serve customers well, handle complaints and be ready for an inspection.</p></div>
</div>'
	)
	. $ss_h( 'How it works' )
	. $ss_ul(
		array(
			'<strong>Learn on your phone.</strong> Every lesson is short and easy to read on a small screen.',
			'<strong>Check what you know.</strong> A quick quiz after each lesson, with up to three tries.',
			'<strong>Practise in your own kitchen.</strong> A printable worksheet and a practical assignment.',
			'<strong>See your progress.</strong> Your learner dashboard shows what you have finished and what is next.',
		)
	)
	. $ss_html( '<p class="ss-hero__actions"><a class="ss-button" href="' . esc_url( $ss_course_url ) . '">View the course</a></p>' )
	. $ss_html( '<p class="ss-demo-note">SafeServe Academy is a fictional training brand created for a WordPress demo. Course content is general guidance only. Always follow the current rules of your local authority.</p>' );

$ss_about_content =
	$ss_h( 'About SafeServe Academy' )
	. $ss_p( 'SafeServe Academy offers short, practical online training for people who run or work in small food businesses in Namibia, from street food and home baking to catering and small restaurants.' )
	. $ss_p( 'Our approach is simple: plain language, short lessons that work on a phone, and practical tasks you can do in your own kitchen the same day.' )
	. $ss_h( 'Who the course is for' )
	. $ss_ul(
		array(
			'Owners and staff of small food businesses',
			'People planning to start selling food',
			'Community groups and cooperatives that prepare food for sale',
		)
	)
	. $ss_h( 'What you get' )
	. $ss_ul(
		array(
			'Four short modules with quizzes',
			'A printable daily kitchen hygiene worksheet',
			'A practical assignment you complete in your own workspace',
			'A personal dashboard that tracks your progress',
		)
	)
	. $ss_h( 'About this demo' )
	. $ss_p( 'This website is a demonstration learning site built by Cantex Digital Marketing Solutions on WordPress with the free Tutor LMS plugin and the free Astra theme. SafeServe Academy is a fictional brand. It is not a real training provider and does not represent any client.' );

$ss_contact_content =
	$ss_h( 'Contact us' )
	. $ss_p( 'Questions about the course, or about training for your team? Get in touch.' )
	. $ss_html(
		'<div class="ss-contact">
<p><strong>Email</strong><br><a href="mailto:learn@safeserve.example">learn@safeserve.example</a></p>
<p><strong>Hours</strong><br>Monday to Friday, 08:00 to 17:00</p>
<p><strong>Course questions</strong><br>Enrolled learners can also ask questions in the Q&amp;A tab of the course.</p>
</div>'
	)
	. $ss_p( '<em>This is a demo site. The email address above is a placeholder and messages are not monitored.</em>' )
	. $ss_h( 'Want a learning site like this?' )
	. $ss_p( 'This demo was built by Cantex Digital Marketing Solutions. A live version could add a contact form, a WhatsApp chat button, online payments and certificates.' );

$ss_home_id    = safeserve_insert( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Home', 'post_name' => 'home', 'post_content' => $ss_home_content, 'menu_order' => 1 ) );
$ss_about_id   = safeserve_insert( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'About', 'post_name' => 'about', 'post_content' => $ss_about_content, 'menu_order' => 2 ) );
$ss_contact_id = safeserve_insert( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contact', 'post_name' => 'contact', 'post_content' => $ss_contact_content, 'menu_order' => 3 ) );

// Astra: hide the page title on Home (the hero has its own heading) and remove sidebars.
update_post_meta( $ss_home_id, 'site-post-title', 'disabled' );
foreach ( array( $ss_home_id, $ss_about_id, $ss_contact_id ) as $ss_pid ) {
	update_post_meta( $ss_pid, 'site-sidebar-layout', 'no-sidebar' );
}

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $ss_home_id );

// Primary menu.
$ss_menu_id = wp_create_nav_menu( 'SafeServe main menu' );
if ( ! is_wp_error( $ss_menu_id ) ) {
	$ss_menu_items = array(
		array( 'Home', 'post_type', 'page', $ss_home_id ),
		array( 'Course', 'post_type', tutor()->course_post_type, $ss_course_id ),
		array( 'About', 'post_type', 'page', $ss_about_id ),
		array( 'Contact', 'post_type', 'page', $ss_contact_id ),
	);
	if ( $ss_dashboard_id ) {
		$ss_menu_items[] = array( 'Learner dashboard', 'post_type', 'page', $ss_dashboard_id );
	}
	foreach ( $ss_menu_items as $ss_pos => $ss_item ) {
		wp_update_nav_menu_item(
			$ss_menu_id,
			0,
			array(
				'menu-item-title'     => $ss_item[0],
				'menu-item-type'      => $ss_item[1],
				'menu-item-object'    => $ss_item[2],
				'menu-item-object-id' => $ss_item[3],
				'menu-item-status'    => 'publish',
				'menu-item-position'  => $ss_pos + 1,
			)
		);
	}
	$ss_locations = (array) get_theme_mod( 'nav_menu_locations', array() );
	foreach ( array_keys( get_registered_nav_menus() ) as $ss_loc ) {
		if ( in_array( $ss_loc, array( 'primary', 'mobile_menu' ), true ) ) {
			$ss_locations[ $ss_loc ] = $ss_menu_id;
		}
	}
	if ( empty( $ss_locations ) ) {
		$ss_locations['primary'] = $ss_menu_id;
	}
	set_theme_mod( 'nav_menu_locations', $ss_locations );
}

/* -------------------------------------------------------------------------
 * 7. Theme: footer text and brand styling
 * ---------------------------------------------------------------------- */

$ss_footer_text = 'Demo built by Cantex Digital Marketing Solutions';

// Astra keeps its Customizer settings in the astra-settings option.
$ss_astra                            = (array) get_option( 'astra-settings', array() );
$ss_astra['footer-copyright-editor'] = $ss_footer_text;
$ss_astra['site-sidebar-layout']     = 'no-sidebar';
$ss_astra['single-page-sidebar-layout'] = 'no-sidebar';
$ss_astra['archive-post-sidebar-layout'] = 'no-sidebar';
update_option( 'astra-settings', $ss_astra );

// Kadence fallback, in case the blueprint is switched to the Kadence theme.
if ( 'kadence' === get_template() ) {
	set_theme_mod( 'footer_html_content', $ss_footer_text );
}

$ss_css = '
:root { --ss-green:#1c5e45; --ss-leaf:#40916c; --ss-cream:#f6f1e4; --ss-orange:#e8983a; }
a { color: var(--ss-green); }
.ss-hero { background: var(--ss-green); color:#fff; border-radius:16px; padding:40px 24px; margin:0 0 32px; }
.ss-hero .ss-eyebrow { text-transform:uppercase; letter-spacing:.08em; font-size:.85rem; color:var(--ss-orange); margin:0 0 8px; font-weight:700; }
.ss-hero__title { color:#fff; font-size:clamp(1.8rem, 6vw, 2.8rem); line-height:1.15; margin:0 0 16px; }
.ss-hero__lead { font-size:1.1rem; max-width:40em; color:#f3f7f5; }
.ss-hero__actions { display:flex; flex-wrap:wrap; gap:12px; margin:20px 0 0; }
.ss-button { display:inline-block; background:var(--ss-orange); color:#1d1d1d !important; padding:12px 22px; border-radius:8px; font-weight:700; text-decoration:none !important; }
.ss-button:hover { filter:brightness(.95); }
.ss-button--light { background:#fff; color:var(--ss-green) !important; }
.ss-cards { display:grid; grid-template-columns:1fr; gap:16px; margin:16px 0 32px; }
@media (min-width:700px) { .ss-cards { grid-template-columns:1fr 1fr; } }
.ss-card { background:var(--ss-cream); border-radius:12px; padding:20px; border-top:5px solid var(--ss-leaf); }
.ss-card h3 { margin:0 0 8px; font-size:1.2rem; }
.ss-card p { margin:0; }
.ss-card .ss-card__num { font-size:.8rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--ss-green); margin-bottom:6px; }
.ss-demo-note { background:#fff8ec; border-left:4px solid var(--ss-orange); padding:12px 16px; font-size:.95rem; margin-top:32px; }
.ss-contact { background:var(--ss-cream); border-radius:12px; padding:20px; margin:16px 0; }
.ss-checklist { list-style:none; padding-left:0; }
';
wp_update_custom_css_post( $ss_css );

/* -------------------------------------------------------------------------
 * 7b. Must use plugin: | title separator and Export learner progress
 * ---------------------------------------------------------------------- */

// Written to wp-content/mu-plugins so it loads on every request and cannot be
// switched off by accident. It contains no demo content, only two features:
//   1. Browser tab titles use | instead of a dash on every page (Astra pages,
//      Tutor LMS lesson, quiz and dashboard pages, wp-admin and the login page).
//   2. Tutor LMS > Export learner progress: an admin only CSV download.
$ss_mu_code = <<<'SAFESERVE_MU'
<?php
/**
 * Plugin Name: SafeServe Demo Tools
 * Description: Uses | as the browser tab title separator on every page, and adds Export learner progress (a CSV download of free Tutor LMS progress data) for administrators.
 * Author: Cantex Digital Marketing Solutions
 * Version: 1.0
 *
 * Written by the SafeServe Academy setup.php script.
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 1. Browser tab titles: use | instead of a dash on every page
 * ---------------------------------------------------------------------- */

/**
 * Replace dash separators in a finished title with " | ".
 */
function safeserve_title_without_dashes( $title ) {
	if ( ! is_string( $title ) || '' === $title ) {
		return $title;
	}
	$title = str_replace(
		array( '&#8211;', '&#8212;', '&ndash;', '&mdash;', '&#x2013;', '&#x2014;', "\u{2013}", "\u{2014}", "\u{2012}", "\u{2015}", "\u{2212}" ),
		'|',
		$title
	);
	// A plain hyphen used as a separator (with spaces around it).
	$title = preg_replace( '/\s+-\s+/', ' | ', $title );
	// Tidy spacing around every separator.
	$title = preg_replace( '/\s*\|\s*/', ' | ', $title );
	return trim( $title );
}

// WordPress and Astra build titles with this separator.
add_filter(
	'document_title_separator',
	function () {
		return '|';
	},
	PHP_INT_MAX
);

// Tutor LMS dashboard and learning area pages set a full title of the form "%1$s - %2$s".
add_filter(
	'gettext_tutor',
	function ( $translation, $text ) {
		if ( '%1$s - %2$s' === $text ) {
			return '%1$s | %2$s';
		}
		// Tutor LMS labels that contain a hyphen, relabelled without one.
		$ss_relabel = array(
			'Course Title (a-z)' => 'Course Title (a to z)',
			'Course Title (z-a)' => 'Course Title (z to a)',
			'E-Mail'             => 'Email',
		);
		if ( isset( $ss_relabel[ $text ] ) ) {
			return $ss_relabel[ $text ];
		}
		return $translation;
	},
	10,
	2
);

// Catch every other route: titles set early (Tutor uses pre_get_document_title),
// title parts that contain a dash, and the finished title.
add_filter( 'pre_get_document_title', 'safeserve_title_without_dashes', PHP_INT_MAX );
add_filter( 'document_title', 'safeserve_title_without_dashes', PHP_INT_MAX );
add_filter(
	'document_title_parts',
	function ( $parts ) {
		return array_map( 'safeserve_title_without_dashes', (array) $parts );
	},
	PHP_INT_MAX
);
add_filter( 'wp_title', 'safeserve_title_without_dashes', PHP_INT_MAX );

// wp-admin and login screens end with "&#8212; WordPress".
add_filter( 'admin_title', 'safeserve_title_without_dashes', PHP_INT_MAX );
add_filter( 'login_title', 'safeserve_title_without_dashes', PHP_INT_MAX );

/* -------------------------------------------------------------------------
 * 2. Export learner progress (free Tutor LMS data only)
 * ---------------------------------------------------------------------- */

/**
 * Column headings for the CSV and the preview table.
 */
function safeserve_progress_columns() {
	return array(
		'Learner name',
		'Username',
		'Email',
		'Course',
		'Enrolled date',
		'Lessons completed',
		'Total lessons',
		'Percent complete',
		'Quizzes attempted',
		'Quizzes passed',
		'Last activity',
	);
}

/**
 * Turn a stored Tutor date (site local time) into "YYYY/MM/DD HH:MM".
 * Slashes rather than hyphens, so no dash shows anywhere; spreadsheets still read it as a date.
 */
function safeserve_progress_date( $local_ts ) {
	return $local_ts ? gmdate( 'Y/m/d H:i', (int) $local_ts ) : '';
}

/**
 * One row per learner per course, built from free Tutor LMS data:
 * enrolment records, lesson completion user meta, quiz attempts and
 * Tutor's own course progress calculation.
 */
function safeserve_progress_rows() {
	global $wpdb;

	if ( ! function_exists( 'tutor' ) || ! function_exists( 'tutor_utils' ) ) {
		return array();
	}

	$enrolments = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_author, post_parent, post_date
			FROM {$wpdb->posts}
			WHERE post_type = %s AND post_status = %s
			ORDER BY post_parent ASC, post_date ASC",
			tutor()->enrollment_post_type,
			'completed'
		)
	);

	$course_cache = array();
	$rows         = array();

	foreach ( $enrolments as $enrolment ) {
		$user_id   = (int) $enrolment->post_author;
		$course_id = (int) $enrolment->post_parent;
		$user      = get_userdata( $user_id );
		$course    = get_post( $course_id );
		if ( ! $user || ! $course || tutor()->course_post_type !== $course->post_type ) {
			continue;
		}

		// Lessons in the course (published items in published topics, as Tutor counts them).
		if ( ! isset( $course_cache[ $course_id ] ) ) {
			$lesson_ids = array();
			foreach ( (array) tutor_utils()->get_course_contents_by_id( $course_id ) as $item ) {
				if ( tutor()->lesson_post_type === $item->post_type ) {
					$lesson_ids[] = (int) $item->ID;
				}
			}
			$course_cache[ $course_id ] = $lesson_ids;
		}
		$lesson_ids = $course_cache[ $course_id ];

		$enrolled_ts = strtotime( $enrolment->post_date . ' UTC' );
		$last_ts     = $enrolled_ts;

		// Lessons completed: Tutor stores a timestamp per lesson in user meta.
		$completed = 0;
		foreach ( $lesson_ids as $lesson_id ) {
			$done = get_user_meta( $user_id, '_tutor_completed_lesson_id_' . $lesson_id, true );
			if ( $done ) {
				++$completed;
				if ( is_numeric( $done ) ) {
					$last_ts = max( $last_ts, (int) $done );
				}
			}
		}

		// Quizzes attempted and passed, from the quiz attempts table.
		$attempts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}tutor_quiz_attempts
				WHERE user_id = %d AND course_id = %d AND attempt_status != %s",
				$user_id,
				$course_id,
				'attempt_started'
			)
		);
		$attempted = array();
		$passed    = array();
		foreach ( $attempts as $attempt ) {
			$quiz_id               = (int) $attempt->quiz_id;
			$attempted[ $quiz_id ] = true;

			if ( isset( $attempt->result ) && '' !== (string) $attempt->result ) {
				$is_pass = ( 'pass' === $attempt->result );
			} else {
				// Older Tutor versions: compare the score with the quiz pass mark.
				$info    = maybe_unserialize( $attempt->attempt_info );
				$grade   = is_array( $info ) && isset( $info['passing_grade'] ) ? (float) $info['passing_grade'] : 0;
				$total   = (float) $attempt->total_marks;
				$is_pass = $total > 0 && ( (float) $attempt->earned_marks * 100 / $total ) >= $grade;
			}
			if ( $is_pass ) {
				$passed[ $quiz_id ] = true;
			}

			foreach ( array( $attempt->attempt_ended_at, $attempt->attempt_started_at ) as $when ) {
				if ( $when && '0000-00-00 00:00:00' !== $when ) {
					$last_ts = max( $last_ts, (int) strtotime( $when . ' UTC' ) );
				}
			}
		}

		$rows[] = array(
			$user->display_name,
			$user->user_login,
			$user->user_email,
			get_the_title( $course ),
			safeserve_progress_date( $enrolled_ts ),
			$completed,
			count( $lesson_ids ),
			(int) tutor_utils()->get_course_completed_percent( $course_id, $user_id ),
			count( $attempted ),
			count( $passed ),
			safeserve_progress_date( $last_ts ),
		);
	}

	return $rows;
}

/**
 * Stop spreadsheet formulas running from cell text (CSV injection).
 */
function safeserve_csv_safe( $value ) {
	$value = (string) $value;
	if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		$value = "'" . $value;
	}
	return $value;
}

// Admin page: under Tutor LMS when Tutor is active, otherwise under Tools.
add_action(
	'admin_menu',
	function () {
		$parent = function_exists( 'tutor' ) ? 'tutor' : 'tools.php';
		add_submenu_page(
			$parent,
			'Export learner progress',
			'Export learner progress',
			'manage_options',
			'safeserve-export-progress',
			'safeserve_render_export_page'
		);
	},
	100
);

/**
 * The admin page: a short explanation, the download button and a preview.
 */
function safeserve_render_export_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.' ), 403 );
	}
	$rows    = safeserve_progress_rows();
	$columns = safeserve_progress_columns();
	?>
	<div class="wrap">
		<h1>Export learner progress</h1>
		<p>Download a spreadsheet (CSV) with one row for each learner in each course. It uses the progress data saved by free Tutor LMS: enrolments, completed lessons and quiz attempts.</p>
		<p>Percent complete is the figure Tutor LMS shows learners, and counts lessons and quizzes together. Dates are shown as year/month/day in the site time zone.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="safeserve_export_progress">
			<?php wp_nonce_field( 'safeserve_export_progress', 'safeserve_nonce' ); ?>
			<?php submit_button( 'Download CSV', 'primary', 'submit', false ); ?>
		</form>
		<h2 style="margin-top:2em;">Preview (<?php echo esc_html( count( $rows ) ); ?> rows)</h2>
		<?php if ( ! $rows ) : ?>
			<p>No enrolled learners yet.</p>
		<?php else : ?>
			<div style="overflow-x:auto;">
				<table class="widefat striped">
					<thead><tr>
						<?php foreach ( $columns as $column ) : ?>
							<th><?php echo esc_html( $column ); ?></th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<?php foreach ( $row as $cell ) : ?>
									<td><?php echo esc_html( $cell ); ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

// The download itself: administrators only, with a nonce check.
add_action(
	'admin_post_safeserve_export_progress',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.' ), 403 );
		}
		check_admin_referer( 'safeserve_export_progress', 'safeserve_nonce' );

		$filename = 'safeserve_learner_progress_' . wp_date( 'Y_m_d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 marker so Excel shows names correctly.
		fputcsv( $out, safeserve_progress_columns(), ',', '"', '\\' );
		foreach ( safeserve_progress_rows() as $row ) {
			fputcsv( $out, array_map( 'safeserve_csv_safe', $row ), ',', '"', '\\' );
		}
		fclose( $out );
		exit;
	}
);
SAFESERVE_MU;

$ss_mu_dir = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
if ( ! wp_mkdir_p( $ss_mu_dir ) || false === file_put_contents( $ss_mu_dir . '/safeserve-demo-tools.php', $ss_mu_code . "\n" ) ) {
	echo "Warning: could not write the SafeServe Demo Tools must use plugin.\n";
}

/* -------------------------------------------------------------------------
 * 8. Demo learners, enrolments, completions and quiz attempts
 * ---------------------------------------------------------------------- */

$ss_learners = array(
	'selma'  => array( 'Selma', 'Demo Learner', 'selma@safeserve.example' ),
	'petrus' => array( 'Petrus', 'Demo Learner', 'petrus@safeserve.example' ),
);
$ss_ids = array();
foreach ( $ss_learners as $ss_login => $ss_info ) {
	$ss_uid = wp_insert_user(
		array(
			'user_login'   => $ss_login,
			'user_pass'    => 'SafeServe2026!',
			'user_email'   => $ss_info[2],
			'first_name'   => $ss_info[0],
			'last_name'    => $ss_info[1],
			'display_name' => $ss_info[0] . ' (demo learner)',
			'nickname'     => $ss_info[0],
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $ss_uid ) ) {
		throw new Exception( 'Could not create learner ' . $ss_login . ': ' . $ss_uid->get_error_message() );
	}
	$ss_ids[ $ss_login ] = (int) $ss_uid;
}

$ss_day = DAY_IN_SECONDS;

// Selma: well ahead. Module 1 done (quiz passed), Module 2 done.
$ss_sel = $ss_ids['selma'];
safeserve_enrol( $ss_course_id, $ss_sel, $ss_now - 9 * $ss_day );
safeserve_complete_lesson( $ss_l1, $ss_sel, $ss_now - 8 * $ss_day );
safeserve_record_attempt( $ss_course_id, $ss_q1, $ss_q1_questions, $ss_sel, array( 1, 0, 1, 0, 0 ), $ss_now - 8 * $ss_day + HOUR_IN_SECONDS ); // 4 of 5, pass.
if ( ! $ss_native_assignment ) {
	safeserve_complete_lesson( $ss_assign_id, $ss_sel, $ss_now - 6 * $ss_day );
}
safeserve_complete_lesson( $ss_l2, $ss_sel, $ss_now - 4 * $ss_day );
safeserve_record_attempt( $ss_course_id, $ss_q2, $ss_q2_questions, $ss_sel, array( 1, 0, 1 ), $ss_now - 4 * $ss_day + HOUR_IN_SECONDS ); // 3 of 3, pass.

// Petrus: just started. Module 1 lesson done, first quiz attempt below the pass mark.
$ss_pet = $ss_ids['petrus'];
safeserve_enrol( $ss_course_id, $ss_pet, $ss_now - 3 * $ss_day );
safeserve_complete_lesson( $ss_l1, $ss_pet, $ss_now - 2 * $ss_day );
safeserve_record_attempt( $ss_course_id, $ss_q1, $ss_q1_questions, $ss_pet, array( 1, 1, 2, 0, 1 ), $ss_now - 2 * $ss_day + HOUR_IN_SECONDS ); // 3 of 5, fail.

/* -------------------------------------------------------------------------
 * 9. Finish
 * ---------------------------------------------------------------------- */

// Skip Tutor's one time welcome redirect so wp-admin opens normally.
if ( ! get_option( 'tutor_wizard' ) ) {
	update_option( 'tutor_wizard', 'active' );
}
if ( defined( 'TUTOR_VERSION' ) ) {
	update_option( 'tutor-new-feature', TUTOR_VERSION );
}

// Pretty permalinks (Tutor dashboard sub pages need them).
global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
update_option( 'rewrite_rules', '' );
flush_rewrite_rules( false );

if ( class_exists( '\Tutor\Cache\TutorCache' ) && method_exists( '\Tutor\Cache\TutorCache', 'flush' ) ) {
	\Tutor\Cache\TutorCache::flush();
}
wp_cache_flush();

update_option(
	'safeserve_demo_installed',
	array(
		'time'      => time(),
		'course_id' => $ss_course_id,
		'home_id'   => $ss_home_id,
	)
);

echo "SafeServe Academy demo content created. Course ID {$ss_course_id}.\n";
