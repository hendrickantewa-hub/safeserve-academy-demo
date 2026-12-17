<?php
/**
 * Plugin Name: SAFE TRADE Platform Tools
 * Description: Concept demo tools for the SAFE TRADE learning platform: | title separator, learner time tracking per module, assignment uploads and grading, staff reports with CSV export, learner enrolment for staff, a course materials export and the concept demo notice. Free code, no Tutor LMS Pro features.
 * Author: Cantex Digital Marketing Solutions
 * Version: 2.0
 */

defined( 'ABSPATH' ) || exit;

/* =========================================================================
 * 0. Basics
 * ====================================================================== */

function st_course_id() {
	return (int) get_option( 'safetrade_course_id', 0 );
}

function st_media_url( $file ) {
	$up = wp_get_upload_dir();
	return trailingslashit( $up['baseurl'] ) . 'safe-trade-media/' . $file;
}

function st_media_path( $file ) {
	$up = wp_get_upload_dir();
	return trailingslashit( $up['basedir'] ) . 'safe-trade-media/' . $file;
}

/** Modules (Tutor topics) of the course with their lessons, quizzes and assignments. */
function st_modules( $course_id = 0 ) {
	static $cache = array();
	$course_id = $course_id ? $course_id : st_course_id();
	if ( isset( $cache[ $course_id ] ) || ! $course_id || ! function_exists( 'tutor' ) ) {
		return $cache[ $course_id ] ?? array();
	}
	$topics = get_posts(
		array(
			'post_type'      => tutor()->topics_post_type,
			'post_parent'    => $course_id,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
			'posts_per_page' => -1,
			'post_status'    => 'any',
		)
	);
	$out = array();
	$n   = 0;
	foreach ( $topics as $topic ) {
		++$n;
		$items = get_posts(
			array(
				'post_type'      => array( tutor()->lesson_post_type, tutor()->quiz_post_type ),
				'post_parent'    => $topic->ID,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
			)
		);
		$m = array(
			'n'           => $n,
			'id'          => $topic->ID,
			'title'       => $topic->post_title,
			'lessons'     => array(),
			'assignments' => array(),
			'quizzes'     => array(),
		);
		foreach ( $items as $it ) {
			if ( tutor()->quiz_post_type === $it->post_type ) {
				$m['quizzes'][] = $it->ID;
			} elseif ( get_post_meta( $it->ID, '_st_assignment', true ) ) {
				$m['assignments'][] = $it->ID;
			} else {
				$m['lessons'][] = $it->ID;
			}
		}
		$out[] = $m;
	}
	$cache[ $course_id ] = $out;
	return $out;
}

/** Topic (module) ID for a lesson or quiz. */
function st_topic_of( $post_id ) {
	$p = get_post( $post_id );
	return $p ? (int) $p->post_parent : 0;
}

/* Roles and capabilities: platform staff can see reports, grade and enrol, without full admin rights. */
add_action(
	'init',
	function () {
		if ( get_option( 'st_caps_version' ) === '2' ) {
			return;
		}
		add_role(
			'safetrade_staff',
			'Platform staff',
			array(
				'read'                    => true,
				'st_view_reports'         => true,
				'st_grade_assignments'    => true,
				'st_enrol_learners'       => true,
				'st_view_staff_training'  => true,
			)
		);
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array( 'st_view_reports', 'st_grade_assignments', 'st_enrol_learners', 'st_view_staff_training' ) as $cap ) {
				$admin->add_cap( $cap );
			}
		}
		update_option( 'st_caps_version', '2' );
	},
	1
);

/* Skip Tutor's first visit tour popup (its sample screens show unrelated demo data). */
add_filter(
	'get_user_metadata',
	function ( $value, $object_id, $meta_key ) {
		return '_tutor_tour_completed' === $meta_key ? array( true ) : $value;
	},
	10,
	3
);

/** Friendly label for an uploaded file, with no hyphens shown. */
function st_file_label( $att_id ) {
	$path = get_attached_file( $att_id );
	$ext  = $path ? strtoupper( pathinfo( $path, PATHINFO_EXTENSION ) ) : 'FILE';
	$size = ( $path && file_exists( $path ) ) ? size_format( filesize( $path ), 0 ) : '';
	return 'Open the uploaded file (' . $ext . ( $size ? ', ' . $size : '' ) . ')';
}

/* Assignment submissions are private records. */
add_action(
	'init',
	function () {
		register_post_type(
			'st_submission',
			array(
				'labels'          => array( 'name' => 'Assignment submissions', 'singular_name' => 'Assignment submission' ),
				'public'          => false,
				'show_ui'         => false,
				'supports'        => array( 'title', 'author' ),
				'capability_type' => 'post',
			)
		);
	}
);

/* =========================================================================
 * 1. Browser tab titles use | and Tutor labels without hyphens
 * ====================================================================== */

function st_title_without_dashes( $title ) {
	if ( ! is_string( $title ) || '' === $title ) {
		return $title;
	}
	$title = str_replace( array( '&#8211;', '&#8212;', '&ndash;', '&mdash;', '&#x2013;', '&#x2014;', "\u{2013}", "\u{2014}", "\u{2012}", "\u{2015}", "\u{2212}" ), '|', $title );
	$title = preg_replace( '/\s+-\s+/', ' | ', $title );
	$title = preg_replace( '/\s*\|\s*/', ' | ', $title );
	return trim( $title );
}
add_filter( 'document_title_separator', function () { return '|'; }, PHP_INT_MAX );
add_filter(
	'gettext_tutor',
	function ( $translation, $text ) {
		if ( '%1$s - %2$s' === $text ) {
			return '%1$s | %2$s';
		}
		$relabel = array(
			'Course Title (a-z)' => 'Course Title (a to z)',
			'Course Title (z-a)' => 'Course Title (z to a)',
			'E-Mail'             => 'Email',
		);
		return $relabel[ $text ] ?? $translation;
	},
	10,
	2
);
add_filter( 'pre_get_document_title', 'st_title_without_dashes', PHP_INT_MAX );
add_filter( 'document_title', 'st_title_without_dashes', PHP_INT_MAX );
add_filter( 'document_title_parts', function ( $parts ) { return array_map( 'st_title_without_dashes', (array) $parts ); }, PHP_INT_MAX );
add_filter( 'wp_title', 'st_title_without_dashes', PHP_INT_MAX );
add_filter( 'admin_title', 'st_title_without_dashes', PHP_INT_MAX );
add_filter( 'login_title', 'st_title_without_dashes', PHP_INT_MAX );

/* =========================================================================
 * 2. Concept demo notice (top of every theme page)
 * ====================================================================== */

function st_concept_notice() {
	return '<div class="st-concept-bar" role="note">Concept demo prepared by Cantex Digital Marketing Solutions for Meno&#8217;s SAFE TRADE application.</div>';
}
add_action( 'wp_body_open', function () { echo st_concept_notice(); }, 1 ); // phpcs:ignore

/* =========================================================================
 * 2b. Lighter pages for phones and slow connections
 * ====================================================================== */

// Learners and staff do not need the WordPress toolbar (saves an icon font and keeps phones uncluttered).
add_filter( 'show_admin_bar', function ( $show ) { return current_user_can( 'manage_options' ) ? $show : false; } );

// No emoji detection script.
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );

// Pages that use no Tutor LMS features skip Tutor's scripts and styles.
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! ( is_front_page() || is_page( array( 'about', 'demo-guide', 'staff-area', 'staff-training' ) ) ) ) {
			return;
		}
		foreach ( wp_scripts()->queue as $h ) {
			if ( 0 === strpos( $h, 'tutor' ) ) {
				wp_dequeue_script( $h );
			}
		}
		foreach ( wp_styles()->queue as $h ) {
			if ( 0 === strpos( $h, 'tutor' ) ) {
				wp_dequeue_style( $h );
			}
		}
	},
	9999
);

/*
 * Tutor's score circles count up from 0 to the real result over one second (the "animated" option of its
 * Progress component). A screenshot, a slow phone or a background tab catches a passing value, so a 4 of 5
 * (80%) attempt could read 11%. Render every Tutor circle at its final value instead.
 */
add_action(
	'template_redirect',
	function () {
		if ( is_admin() || wp_doing_ajax() || ! function_exists( 'tutor' ) ) {
			return;
		}
		ob_start(
			function ( $html ) {
				if ( false === strpos( (string) $html, 'tutorStatics' ) ) {
					return $html;
				}
				return str_replace( array( '&quot;animated&quot;:true', '"animated":true' ), array( '&quot;animated&quot;:false', '"animated":false' ), $html );
			}
		);
	},
	0
);

/* =========================================================================
 * 3. Time spent per module (lesson and quiz pages, only while the page is in use)
 * ====================================================================== */

add_action(
	'wp_footer',
	function () {
		if ( ! is_user_logged_in() || ! function_exists( 'tutor' ) || ! is_singular( array( tutor()->lesson_post_type, tutor()->quiz_post_type ) ) ) {
			return;
		}
		$data = array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'st_track' ),
			'post'  => get_the_ID(),
		);
		?>
<script>
(function(){var c=<?php echo wp_json_encode( $data ); ?>;var last=Date.now(),acc=0,tick=null;
function active(){last=Date.now();}
['mousemove','keydown','scroll','touchstart','click'].forEach(function(e){document.addEventListener(e,active,{passive:true});});
function playing(){var v=document.querySelectorAll('video');for(var i=0;i<v.length;i++){if(!v[i].paused&&!v[i].ended)return true;}return false;}
function send(){if(acc<5)return;var f=new FormData();f.append('action','st_track');f.append('nonce',c.nonce);f.append('post',c.post);f.append('seconds',Math.round(acc));acc=0;
if(navigator.sendBeacon){navigator.sendBeacon(c.url,f);}else{fetch(c.url,{method:'POST',body:f,credentials:'same-origin'});}}
tick=setInterval(function(){if(document.visibilityState==='visible'&&(Date.now()-last<90000||playing())){acc+=5;}if(acc>=30)send();},5000);
document.addEventListener('visibilitychange',function(){if(document.visibilityState==='hidden')send();});
window.addEventListener('pagehide',send);})();
</script>
		<?php
	}
);

add_action(
	'wp_ajax_st_track',
	function () {
		check_ajax_referer( 'st_track', 'nonce' );
		$post_id = absint( $_POST['post'] ?? 0 );
		$secs    = min( 60, absint( $_POST['seconds'] ?? 0 ) );
		$topic   = st_topic_of( $post_id );
		if ( $topic && $secs > 0 ) {
			$key = '_st_time_' . $topic;
			update_user_meta( get_current_user_id(), $key, (int) get_user_meta( get_current_user_id(), $key, true ) + $secs );
			update_user_meta( get_current_user_id(), '_st_last_seen', time() );
		}
		wp_send_json_success();
	}
);

/* =========================================================================
 * 4. Assignment uploads (learners) and grading (staff)
 * ====================================================================== */

function st_allowed_mimes() {
	return array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'pdf'          => 'application/pdf',
		'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	);
}

function st_max_upload() {
	return min( 5 * MB_IN_BYTES, wp_max_upload_size() );
}

function st_submissions( $args = array() ) {
	$q = array(
		'post_type'      => 'st_submission',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);
	if ( ! empty( $args['user'] ) ) {
		$q['author'] = (int) $args['user'];
	}
	if ( ! empty( $args['lesson'] ) ) {
		$q['meta_query'] = array( array( 'key' => '_st_lesson', 'value' => (int) $args['lesson'] ) );
	}
	return get_posts( $q );
}

/**
 * Assessment result of one submission, kept apart from activity progress.
 * key: awaiting (submitted, not marked yet), passed, resubmit (marked below the pass mark) or marked (no pass mark set).
 */
function st_assessment( $sub ) {
	$lid   = (int) get_post_meta( $sub->ID, '_st_lesson', true );
	$total = (int) get_post_meta( $lid, '_st_total_marks', true );
	$total = $total ? $total : 10;
	$pass  = (int) get_post_meta( $lid, '_st_pass_marks', true );
	$out   = array( 'key' => 'awaiting', 'label' => 'Awaiting review', 'marks' => null, 'total' => $total, 'pass' => $pass );
	if ( 'graded' === get_post_meta( $sub->ID, '_st_status', true ) ) {
		$out['marks'] = (int) get_post_meta( $sub->ID, '_st_marks', true );
		if ( ! $pass ) {
			$out['key']   = 'marked';
			$out['label'] = 'Marked';
		} elseif ( $out['marks'] >= $pass ) {
			$out['key']   = 'passed';
			$out['label'] = 'Passed';
		} else {
			$out['key']   = 'resubmit';
			$out['label'] = 'Resubmission required';
		}
	}
	return $out;
}

function st_status_label( $sub ) {
	$a = st_assessment( $sub );
	return null === $a['marks'] ? $a['label'] : sprintf( '%s: %d of %d', $a['label'], $a['marks'], $a['total'] );
}

/** Badge markup for an assessment result. */
function st_status_badge( $sub ) {
	$a = st_assessment( $sub );
	return '<span class="st-badge st-badge--' . esc_attr( $a['key'] ) . '">' . esc_html( st_status_label( $sub ) ) . '</span>';
}

/** Every file attached to a submission (several photos or one document). */
function st_sub_files( $sub_id ) {
	$files = array_filter( array_map( 'absint', (array) get_post_meta( $sub_id, '_st_files', true ) ) );
	if ( ! $files ) {
		$one   = (int) get_post_meta( $sub_id, '_st_file', true );
		$files = $one ? array( $one ) : array();
	}
	return array_values( $files );
}

/** Photo thumbnails and file links for a submission. */
function st_sub_files_html( $sub_id ) {
	$files = st_sub_files( $sub_id );
	if ( ! $files ) {
		return '';
	}
	$photos = array();
	$docs   = array();
	foreach ( $files as $att ) {
		$url = wp_get_attachment_url( $att );
		if ( ! $url ) {
			continue;
		}
		if ( wp_attachment_is_image( $att ) ) {
			$thumb    = wp_get_attachment_image_url( $att, 'medium' );
			$photos[] = array( $att, $url, $thumb ? $thumb : $url );
		} else {
			$docs[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( st_file_label( $att ) ) . '</a>';
		}
	}
	$out = '';
	if ( $photos ) {
		$n    = count( $photos );
		$out .= '<p class="st-small">' . esc_html( 1 === $n ? '1 photo' : $n . ' photos' ) . '</p><ul class="st-thumbs">';
		foreach ( $photos as $i => $ph ) {
			$label = 'Photo ' . ( $i + 1 ) . ' of ' . $n;
			$out  .= '<li><a href="' . esc_url( $ph[1] ) . '" target="_blank" rel="noopener" title="' . esc_attr( $label ) . '"><img src="' . esc_url( $ph[2] ) . '" alt="' . esc_attr( $label ) . '" loading="lazy" width="96" height="96"></a></li>';
		}
		$out .= '</ul>';
	}
	if ( $docs ) {
		$out .= '<p>' . implode( '<br>', $docs ) . '</p>';
	}
	return $out;
}

/** Largest number of files in one submission. */
function st_max_files() {
	return 10;
}

add_shortcode(
	'safetrade_assignment',
	function ( $atts ) {
		$atts      = shortcode_atts( array( 'id' => 0 ), $atts );
		$lesson_id = (int) $atts['id'] ? (int) $atts['id'] : get_the_ID();
		ob_start();
		echo '<div class="st-assign" id="st-assign">';
		echo '<h3>Submit your assignment</h3>';
		if ( ! is_user_logged_in() ) {
			echo '<p>Please log in to upload your assignment.</p></div>';
			return ob_get_clean();
		}
		if ( isset( $_GET['st_submitted'] ) ) {
			$sent = max( 1, absint( $_GET['st_submitted'] ) );
			echo '<p class="st-ok" role="status">Submitted. ' . esc_html( 1 === $sent ? 'Your file was uploaded' : 'Your ' . $sent . ' files were uploaded' ) . ' and are now awaiting review.</p>';
		}
		if ( isset( $_GET['st_error'] ) ) {
			echo '<p class="st-err" role="alert">' . esc_html( sanitize_text_field( wp_unslash( $_GET['st_error'] ) ) ) . '</p>';
		}
		$mine = st_submissions( array( 'user' => get_current_user_id(), 'lesson' => $lesson_id ) );
		if ( $mine ) {
			$latest = st_assessment( $mine[0] );
			if ( 'resubmit' === $latest['key'] ) {
				echo '<p class="st-err st-resubmit" role="alert"><strong>Resubmission required.</strong> Your latest mark is ' . (int) $latest['marks'] . ' of ' . (int) $latest['total'] . ' and the pass mark is ' . (int) $latest['pass'] . '. Read the feedback, then upload an improved version below.</p>';
			}
			echo '<ul class="st-sublist">';
			foreach ( $mine as $s ) {
				$fb = get_post_meta( $s->ID, '_st_feedback', true );
				echo '<li><strong>Submitted ' . esc_html( get_the_date( 'j F Y, H:i', $s ) ) . '</strong> ' . st_status_badge( $s ); // phpcs:ignore
				echo st_sub_files_html( $s->ID ); // phpcs:ignore
				if ( $fb ) {
					echo '<em>Feedback: ' . esc_html( $fb ) . '</em>';
				}
				echo '</li>';
			}
			echo '</ul><p>You can upload an improved version at any time.</p>';
		}
		$max = size_format( st_max_upload() );
		?>
		<form class="st-upload" method="post" enctype="multipart/form-data" data-max="<?php echo (int) st_max_upload(); ?>" data-count="<?php echo (int) st_max_files(); ?>" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="st_submit">
			<input type="hidden" name="lesson" value="<?php echo esc_attr( $lesson_id ); ?>">
			<?php wp_nonce_field( 'st_submit_' . $lesson_id, 'st_nonce' ); ?>
			<p><label for="st-file"><strong>Your photos or file</strong> (choose several photos at once, or one PDF or Word document; up to <?php echo (int) st_max_files(); ?> files, <?php echo esc_html( $max ); ?> each)</label><br>
			<input id="st-file" type="file" name="st_files[]" accept="image/*,.jpg,.jpeg,.png,.pdf,.docx" multiple required></p>
			<p class="st-small st-upload-status" role="status" aria-live="polite"></p>
			<ul class="st-previews" aria-label="Files ready to upload"></ul>
			<p><label for="st-note"><strong>Short note</strong> (optional)</label><br>
			<textarea id="st-note" name="st_note" rows="3" maxlength="1500" placeholder="What did you change, and why?"></textarea></p>
			<p><button type="submit" class="st-btn">Upload assignment</button></p>
			<p class="st-small">Photos are made smaller on your phone before they upload, so you do not need to make a PDF. Please do not include customers&#8217; or staff faces.</p>
		</form>
		<script>
		(() => {
			const form = document.currentScript.previousElementSibling;
			const input = form.querySelector('input[type=file]');
			const list = form.querySelector('.st-previews');
			const status = form.querySelector('.st-upload-status');
			const button = form.querySelector('button[type=submit]');
			if (!window.DataTransfer || !HTMLCanvasElement.prototype.toBlob) return;
			const LONG_EDGE = 1600, QUALITY = 0.8, MAX_BYTES = +form.dataset.max, MAX_FILES = +form.dataset.count;
			let items = [];
			const size = n => n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
			async function decode(file) {
				try { return await createImageBitmap(file); } catch (e) {
					const img = new Image(); img.src = URL.createObjectURL(file);
					try { await img.decode(); return img; } catch (e2) { return null; }
				}
			}
			async function shrink(file) {
				if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file;
				const pic = await decode(file);
				if (!pic) return file;
				const w = pic.naturalWidth || pic.width, h = pic.naturalHeight || pic.height;
				const scale = Math.min(1, LONG_EDGE / Math.max(w, h));
				const canvas = document.createElement('canvas');
				canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
				const ctx = canvas.getContext('2d');
				ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
				ctx.drawImage(pic, 0, 0, canvas.width, canvas.height);
				if (pic.close) pic.close();
				const blob = await new Promise(done => canvas.toBlob(done, 'image/jpeg', QUALITY));
				if (!blob || blob.size >= file.size) return file;
				return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
			}
			function render() {
				list.replaceChildren();
				let total = 0, problem = '';
				items.forEach((it, i) => {
					total += it.file.size;
					if (it.file.size > MAX_BYTES) problem = it.file.name + ' is still larger than ' + size(MAX_BYTES) + '.';
					const li = document.createElement('li');
					if (it.url) { const img = document.createElement('img'); img.src = it.url; img.alt = 'Preview of photo ' + (i + 1); li.append(img); }
					const text = document.createElement('span');
					text.className = 'st-small';
					text.textContent = it.file.size < it.original ? 'Reduced from ' + size(it.original) + ' to ' + size(it.file.size) : it.file.name + ', ' + size(it.file.size);
					text.dataset.before = it.original; text.dataset.after = it.file.size;
					const remove = document.createElement('button');
					remove.type = 'button'; remove.className = 'st-remove'; remove.textContent = 'Remove';
					remove.setAttribute('aria-label', 'Remove file ' + (i + 1));
					remove.addEventListener('click', () => { if (it.url) URL.revokeObjectURL(it.url); items.splice(i, 1); sync(); });
					li.append(text, remove);
					list.append(li);
				});
				status.textContent = problem || (items.length ? items.length + (items.length === 1 ? ' file' : ' files') + ' ready, ' + size(total) + ' in total.' : '');
				button.disabled = !!problem;
			}
			function sync() {
				const dt = new DataTransfer();
				items.forEach(it => dt.items.add(it.file));
				input.files = dt.files;
				render();
			}
			input.addEventListener('change', async () => {
				const picked = [...input.files];
				button.disabled = true;
				status.textContent = 'Preparing your photos.';
				for (const file of picked) {
					if (items.length >= MAX_FILES) { status.textContent = 'You can send up to ' + MAX_FILES + ' files at once.'; break; }
					const out = await shrink(file);
					items.push({ file: out, original: file.size, url: out.type.startsWith('image/') ? URL.createObjectURL(out) : '' });
				}
				sync();
			});
		})();
		</script>
		<?php
		echo '</div>';
		return ob_get_clean();
	}
);

add_action(
	'admin_post_st_submit',
	function () {
		$lesson_id = absint( $_POST['lesson'] ?? 0 );
		$back      = get_permalink( $lesson_id );
		$back      = $back ? $back : home_url( '/' );
		$fail      = function ( $msg ) use ( $back ) {
			wp_safe_redirect( add_query_arg( 'st_error', rawurlencode( $msg ), $back ) . '#st-assign' );
			exit;
		};
		if ( ! is_user_logged_in() ) {
			$fail( 'Please log in first.' );
		}
		check_admin_referer( 'st_submit_' . $lesson_id, 'st_nonce' );
		if ( ! $lesson_id || ! get_post_meta( $lesson_id, '_st_assignment', true ) ) {
			$fail( 'This page does not take assignments.' );
		}
		// One entry per chosen file, from st_files[] (several photos) or the older single st_file field.
		$files = array();
		foreach ( array( 'st_files', 'st_file' ) as $field ) {
			if ( empty( $_FILES[ $field ]['name'] ) ) {
				continue;
			}
			$f = $_FILES[ $field ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			foreach ( (array) $f['name'] as $i => $name ) {
				if ( '' === (string) $name ) {
					continue;
				}
				$files[] = array(
					'name'     => is_array( $f['name'] ) ? $f['name'][ $i ] : $f['name'],
					'type'     => is_array( $f['type'] ) ? $f['type'][ $i ] : $f['type'],
					'tmp_name' => is_array( $f['tmp_name'] ) ? $f['tmp_name'][ $i ] : $f['tmp_name'],
					'error'    => (int) ( is_array( $f['error'] ) ? $f['error'][ $i ] : $f['error'] ),
					'size'     => (int) ( is_array( $f['size'] ) ? $f['size'][ $i ] : $f['size'] ),
				);
			}
		}
		if ( ! $files ) {
			$fail( 'The file did not arrive. Please choose a file and try again.' );
		}
		if ( count( $files ) > st_max_files() ) {
			$fail( 'Please send up to ' . st_max_files() . ' files at once.' );
		}
		foreach ( $files as $f ) {
			if ( $f['error'] ) {
				$fail( 'A file did not arrive. Please choose your files and try again.' );
			}
			if ( $f['size'] > st_max_upload() ) {
				$fail( 'That file is too large. Please send a smaller photo or PDF.' );
			}
			$check = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'], st_allowed_mimes() );
			if ( empty( $check['ext'] ) ) {
				$fail( 'Please upload photos (JPG or PNG), a PDF or a Word document.' );
			}
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$user = wp_get_current_user();
		$sub  = wp_insert_post(
			array(
				'post_type'   => 'st_submission',
				'post_status' => 'publish',
				'post_author' => $user->ID,
				'post_title'  => $user->display_name . ' | ' . get_the_title( $lesson_id ),
			)
		);
		$atts = array();
		foreach ( $files as $f ) {
			$_FILES['st_one'] = $f;
			$att              = media_handle_upload( 'st_one', $sub, array(), array( 'test_form' => false, 'mimes' => st_allowed_mimes() ) );
			if ( is_wp_error( $att ) ) {
				foreach ( $atts as $done ) {
					wp_delete_attachment( $done, true );
				}
				wp_delete_post( $sub, true );
				$fail( 'Upload failed: ' . $att->get_error_message() );
			}
			$atts[] = (int) $att;
		}
		unset( $_FILES['st_one'] );
		update_post_meta( $sub, '_st_lesson', $lesson_id );
		update_post_meta( $sub, '_st_file', $atts[0] );
		update_post_meta( $sub, '_st_files', $atts );
		update_post_meta( $sub, '_st_note', sanitize_textarea_field( wp_unslash( $_POST['st_note'] ?? '' ) ) );
		update_post_meta( $sub, '_st_status', 'submitted' );
		update_user_meta( $user->ID, '_st_last_seen', time() );
		// Submitting completes the assignment step in the course.
		if ( class_exists( '\Tutor\Models\LessonModel' ) && method_exists( '\Tutor\Models\LessonModel', 'mark_lesson_complete' ) ) {
			\Tutor\Models\LessonModel::mark_lesson_complete( $lesson_id, $user->ID );
		} elseif ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'mark_lesson_complete' ) ) {
			tutor_utils()->mark_lesson_complete( $lesson_id, $user->ID );
		}
		wp_safe_redirect( add_query_arg( 'st_submitted', count( $atts ), $back ) . '#st-assign' );
		exit;
	}
);

add_action(
	'admin_post_st_grade',
	function () {
		if ( ! current_user_can( 'st_grade_assignments' ) ) {
			wp_die( 'Sorry, you are not allowed to do that.', 403 );
		}
		$sid = absint( $_POST['sub'] ?? 0 );
		check_admin_referer( 'st_grade_' . $sid, 'st_nonce' );
		$sub = get_post( $sid );
		if ( ! $sub || 'st_submission' !== $sub->post_type ) {
			wp_die( 'Submission not found.' );
		}
		$total = (int) get_post_meta( (int) get_post_meta( $sid, '_st_lesson', true ), '_st_total_marks', true );
		$marks = max( 0, min( $total ? $total : 10, absint( $_POST['marks'] ?? 0 ) ) );
		update_post_meta( $sid, '_st_marks', $marks );
		update_post_meta( $sid, '_st_feedback', sanitize_textarea_field( wp_unslash( $_POST['feedback'] ?? '' ) ) );
		update_post_meta( $sid, '_st_status', 'graded' );
		update_post_meta( $sid, '_st_graded_by', get_current_user_id() );
		update_post_meta( $sid, '_st_graded_at', time() );
		$back = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		wp_safe_redirect( add_query_arg( 'st_msg', 'graded', remove_query_arg( 'st_msg', $back ) ) . '#st-assignments' );
		exit;
	}
);

/* =========================================================================
 * 5. Reporting data
 * ====================================================================== */

/**
 * Tutor saves quiz attempt times as site clock text (Windhoek wall clock) and lesson completions as
 * tutor_time(), which is Unix time plus the site offset. Reading either as UTC moved staff times two hours late.
 * These turn both into real Unix time, so wp_date() shows the same clock time the learner saw.
 */
function st_site_mysql_to_ts( $mysql ) {
	if ( ! $mysql || 0 === strpos( (string) $mysql, '0000' ) ) {
		return 0;
	}
	$d = date_create_immutable( (string) $mysql, wp_timezone() );
	return $d ? $d->getTimestamp() : 0;
}

function st_tutor_ts( $shifted ) {
	$shifted = (int) $shifted;
	if ( ! $shifted ) {
		return 0;
	}
	return $shifted - wp_timezone()->getOffset( new DateTimeImmutable( '@' . $shifted ) );
}

/** "Windhoek time, UTC+2" for labels, written without a minus sign. */
function st_tz_label() {
	$tz   = wp_timezone();
	$name = $tz->getName();
	$city = false !== strpos( $name, '/' ) ? substr( $name, strrpos( $name, '/' ) + 1 ) : $name;
	$off  = $tz->getOffset( new DateTimeImmutable( 'now', $tz ) ) / HOUR_IN_SECONDS;
	$num  = rtrim( rtrim( number_format( abs( $off ), 2, '.', '' ), '0' ), '.' );
	return str_replace( '_', ' ', $city ) . ' time, UTC' . ( $off < 0 ? ' minus ' . $num : '+' . $num );
}

function st_minutes( $secs ) {
	return (int) round( $secs / 60 );
}

function st_report() {
	global $wpdb;
	$course_id = st_course_id();
	$modules   = st_modules( $course_id );
	if ( ! $course_id || ! function_exists( 'tutor' ) ) {
		return array( 'rows' => array(), 'modules' => array(), 'summary' => array() );
	}
	$enrolments = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_author, post_date_gmt FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s AND post_parent = %d ORDER BY post_date ASC",
			tutor()->enrollment_post_type,
			'completed',
			$course_id
		)
	);
	$rows = array();
	foreach ( $enrolments as $e ) {
		$uid  = (int) $e->post_author;
		$user = get_userdata( $uid );
		if ( ! $user ) {
			continue;
		}
		$enrolled_ts = (int) strtotime( $e->post_date_gmt . ' UTC' );
		$last        = max( $enrolled_ts, (int) get_user_meta( $uid, '_st_last_seen', true ) );
		$r           = array(
			'user'      => $user,
			'enrolled'  => $enrolled_ts,
			'percent'   => (int) tutor_utils()->get_course_completed_percent( $course_id, $uid ),
			'lessons'   => 0,
			'lessons_t' => 0,
			'time'      => array(),
			'quiz'      => array(),
			'mod_done'  => array(),
			'sub'       => 0,
			'graded'    => 0,
			'waiting'   => 0,
		);
		$latest = array();
		foreach ( st_submissions( array( 'user' => $uid ) ) as $s ) {
			$latest[ (int) get_post_meta( $s->ID, '_st_lesson', true ) ] ??= st_assessment( $s )['key'];
		}
		$r['assess'] = $latest;
		$attempts = $wpdb->get_results( $wpdb->prepare( "SELECT quiz_id, total_marks, earned_marks, attempt_ended_at FROM {$wpdb->prefix}tutor_quiz_attempts WHERE user_id = %d AND course_id = %d AND attempt_status != %s", $uid, $course_id, 'attempt_started' ) );
		$best     = array();
		foreach ( $attempts as $a ) {
			$pct                   = $a->total_marks > 0 ? round( $a->earned_marks * 100 / $a->total_marks ) : 0;
			$best[ $a->quiz_id ]   = max( $best[ $a->quiz_id ] ?? 0, $pct );
			$last                  = max( $last, st_site_mysql_to_ts( $a->attempt_ended_at ) );
		}
		foreach ( $modules as $m ) {
			$r['time'][ $m['n'] ] = (int) get_user_meta( $uid, '_st_time_' . $m['id'], true );
			$q                    = null;
			foreach ( $m['quizzes'] as $qid ) {
				if ( isset( $best[ $qid ] ) ) {
					$q = max( (int) $q, (int) $best[ $qid ] );
				}
			}
			$r['quiz'][ $m['n'] ] = $q;
			$done                 = true;
			foreach ( array_merge( $m['lessons'], $m['assignments'] ) as $lid ) {
				++$r['lessons_t'];
				$ts = st_tutor_ts( get_user_meta( $uid, '_tutor_completed_lesson_id_' . $lid, true ) );
				if ( $ts ) {
					++$r['lessons'];
					$last = max( $last, $ts );
				} else {
					$done = false;
				}
			}
			foreach ( $m['quizzes'] as $qid ) {
				if ( ! isset( $best[ $qid ] ) ) {
					$done = false;
				}
			}
			foreach ( $m['assignments'] as $aid ) {
				if ( 'resubmit' === ( $latest[ $aid ] ?? '' ) ) {
					$done = false;
				}
			}
			$r['mod_done'][ $m['n'] ] = $done;
		}
		foreach ( st_submissions( array( 'user' => $uid ) ) as $s ) {
			++$r['sub'];
			if ( 'graded' === get_post_meta( $s->ID, '_st_status', true ) ) {
				++$r['graded'];
			} else {
				++$r['waiting'];
			}
			$last = max( $last, strtotime( $s->post_date_gmt . ' UTC' ) );
		}
		$r['last'] = $last;
		$rows[]    = $r;
	}
	$n       = count( $rows );
	$summary = array(
		'enrolled'   => $n,
		'completed'  => count( array_filter( $rows, function ( $r ) { return $r['percent'] >= 100; } ) ),
		'avg'        => $n ? round( array_sum( array_column( $rows, 'percent' ) ) / $n ) : 0,
		'waiting'    => array_sum( array_column( $rows, 'waiting' ) ),
		'submitted'  => array_sum( array_column( $rows, 'sub' ) ),
		'mod'        => array(),
		'assess'     => array( 'awaiting' => 0, 'passed' => 0, 'resubmit' => 0, 'marked' => 0 ),
		'bands'      => array( 0, 0, 0, 0 ),
	);
	foreach ( $rows as $r ) {
		foreach ( $r['assess'] as $key ) {
			++$summary['assess'][ $key ];
		}
		$p = (int) $r['percent'];
		++$summary['bands'][ $p >= 100 ? 3 : ( $p >= 50 ? 2 : ( $p > 0 ? 1 : 0 ) ) ];
	}
	foreach ( $modules as $m ) {
		$scores = array_filter( array_map( function ( $r ) use ( $m ) { return $r['quiz'][ $m['n'] ]; }, $rows ), function ( $v ) { return null !== $v; } );
		$times  = array_filter( array_map( function ( $r ) use ( $m ) { return $r['time'][ $m['n'] ]; }, $rows ) );
		$summary['mod'][ $m['n'] ] = array(
			'title'     => $m['title'],
			'n'         => $m['n'],
			'pass'      => st_quiz_pass_mark( $m ),
			'done_rate' => $n ? round( 100 * count( array_filter( $rows, function ( $r ) use ( $m ) { return $r['mod_done'][ $m['n'] ]; } ) ) / $n ) : 0,
			'avg_quiz'  => $scores ? round( array_sum( $scores ) / count( $scores ) ) : null,
			'avg_time'  => $times ? st_minutes( array_sum( $times ) / count( $times ) ) : 0,
		);
	}
	return array( 'rows' => $rows, 'modules' => $modules, 'summary' => $summary );
}

/** Tutor pass mark (percent) of the first quiz in a module, or null. */
function st_quiz_pass_mark( $m ) {
	$quiz = (int) ( $m['quizzes'][0] ?? 0 );
	if ( ! $quiz || ! function_exists( 'tutor_utils' ) ) {
		return null;
	}
	$v = tutor_utils()->get_quiz_option( $quiz, 'passing_grade', null );
	return is_numeric( $v ) ? (int) $v : null;
}

function st_date( $ts ) {
	return $ts ? wp_date( 'Y/m/d H:i', $ts ) : '';
}

function st_csv_columns( $modules ) {
	$cols = array( 'Learner name', 'Username', 'Email', 'Course', 'Enrolled date (' . st_tz_label() . ')', 'Lessons completed', 'Total lessons', 'Percent complete', 'Course completed' );
	foreach ( $modules as $m ) {
		$cols[] = 'Module ' . $m['n'] . ' time (minutes)';
	}
	$cols[] = 'Total time (minutes)';
	foreach ( $modules as $m ) {
		$cols[] = 'Module ' . $m['n'] . ' quiz best score (%)';
	}
	return array_merge( $cols, array( 'Quizzes attempted', 'Assignments submitted', 'Assignments marked', 'Assignments awaiting review', 'Last activity (' . st_tz_label() . ')' ) );
}

function st_csv_row( $r, $modules ) {
	$row = array( $r['user']->display_name, $r['user']->user_login, $r['user']->user_email, get_the_title( st_course_id() ), st_date( $r['enrolled'] ), $r['lessons'], $r['lessons_t'], $r['percent'], $r['percent'] >= 100 ? 'Yes' : 'No' );
	foreach ( $modules as $m ) {
		$row[] = st_minutes( $r['time'][ $m['n'] ] );
	}
	$row[] = st_minutes( array_sum( $r['time'] ) );
	$att   = 0;
	foreach ( $modules as $m ) {
		$row[] = null === $r['quiz'][ $m['n'] ] ? '' : $r['quiz'][ $m['n'] ];
		$att  += null === $r['quiz'][ $m['n'] ] ? 0 : 1;
	}
	return array_merge( $row, array( $att, $r['sub'], $r['graded'], $r['waiting'], st_date( $r['last'] ) ) );
}

function st_csv_safe( $v ) {
	$v = (string) $v;
	if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		$v = "'" . $v;
	}
	return $v;
}

add_action(
	'admin_post_st_export_csv',
	function () {
		if ( ! current_user_can( 'st_view_reports' ) ) {
			wp_die( 'Sorry, you are not allowed to access this page.', 403 );
		}
		check_admin_referer( 'st_export_csv', 'st_nonce' );
		$rep = st_report();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="safe_trade_learner_progress_' . wp_date( 'Y_m_d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, st_csv_columns( $rep['modules'] ), ',', '"', '\\' );
		foreach ( $rep['rows'] as $r ) {
			fputcsv( $out, array_map( 'st_csv_safe', st_csv_row( $r, $rep['modules'] ) ), ',', '"', '\\' );
		}
		fclose( $out );
		exit;
	}
);

/* =========================================================================
 * 6. Staff enrolment of learners
 * ====================================================================== */

add_action(
	'admin_post_st_enrol',
	function () {
		if ( ! current_user_can( 'st_enrol_learners' ) ) {
			wp_die( 'Sorry, you are not allowed to do that.', 403 );
		}
		check_admin_referer( 'st_enrol', 'st_nonce' );
		$back  = remove_query_arg( array( 'st_msg', 'st_err' ), wp_get_referer() ? wp_get_referer() : home_url( '/' ) );
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$first = sanitize_text_field( wp_unslash( $_POST['first'] ?? '' ) );
		$last  = sanitize_text_field( wp_unslash( $_POST['last'] ?? '' ) );
		$biz   = sanitize_text_field( wp_unslash( $_POST['business'] ?? '' ) );
		$user  = $email ? get_user_by( 'email', $email ) : false;
		$pass  = '';
		if ( ! $user ) {
			if ( ! is_email( $email ) || '' === $first ) {
				wp_safe_redirect( add_query_arg( 'st_err', rawurlencode( 'Please give at least a first name and a valid email address.' ), $back ) . '#st-enrol' );
				exit;
			}
			$login = sanitize_user( strtolower( $first . ( $last ? '.' . $last : '' ) ), true );
			$base  = $login ? $login : 'learner';
			$i     = 1;
			while ( username_exists( $login ) ) {
				$login = $base . ( ++$i );
			}
			$pass = wp_generate_password( 12, false );
			$uid  = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $email,
					'user_pass'    => $pass,
					'first_name'   => $first,
					'last_name'    => $last,
					'display_name' => trim( $first . ' ' . $last ),
					'role'         => 'subscriber',
				)
			);
			if ( is_wp_error( $uid ) ) {
				wp_safe_redirect( add_query_arg( 'st_err', rawurlencode( $uid->get_error_message() ), $back ) . '#st-enrol' );
				exit;
			}
			$user = get_userdata( $uid );
		}
		if ( $biz ) {
			update_user_meta( $user->ID, '_st_business', $biz );
		}
		$course = st_course_id();
		$msg    = '';
		if ( tutor_utils()->is_enrolled( $course, $user->ID ) ) {
			$msg = $user->display_name . ' is already enrolled.';
		} else {
			if ( class_exists( '\Tutor\Models\EnrollmentModel' ) ) {
				\Tutor\Models\EnrollmentModel::do_enroll( $course, 0, $user->ID );
			} else {
				tutor_utils()->do_enroll( $course, 0, $user->ID );
			}
			$msg = $user->display_name . ' is now enrolled. Username: ' . $user->user_login . ( $pass ? '. Temporary password: ' . $pass . ' (shown once; share it privately and ask the learner to change it).' : '.' );
		}
		set_transient( 'st_enrol_msg_' . get_current_user_id(), $msg, 300 );
		wp_safe_redirect( add_query_arg( 'st_msg', 'enrolled', $back ) . '#st-enrol' );
		exit;
	}
);

/* =========================================================================
 * 7. Course materials export (ZIP) for handover and STREAMING
 * ====================================================================== */

add_action(
	'admin_post_st_export_materials',
	function () {
		if ( ! current_user_can( 'st_view_reports' ) ) {
			wp_die( 'Sorry, you are not allowed to do that.', 403 );
		}
		check_admin_referer( 'st_export_materials', 'st_nonce' );
		global $wpdb;
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( 'This server cannot build ZIP files. On the live host, ZIP support is standard.' );
		}
		$tmp = wp_tempnam( 'safe-trade-materials.zip' );
		$zip = new ZipArchive();
		$zip->open( $tmp, ZipArchive::OVERWRITE );
		$course = get_post( st_course_id() );
		$index  = '<h1>' . esc_html( $course->post_title ) . '</h1>' . wpautop( $course->post_content ) . '<ol>';
		$files  = array();
		foreach ( st_modules() as $m ) {
			$dir    = sprintf( 'module-%d/', $m['n'] );
			$index .= '<li><strong>' . esc_html( $m['title'] ) . '</strong><ul>';
			foreach ( array_merge( $m['lessons'], $m['assignments'] ) as $lid ) {
				$p    = get_post( $lid );
				$name = $dir . sanitize_title( $p->post_title ) . '.html';
				$body = preg_replace( '/\[safetrade_assignment[^\]]*\]/', '<p>(Learners upload their file here on the platform.)</p>', $p->post_content );
				$zip->addFromString( $name, '<!doctype html><meta charset="utf-8"><title>' . esc_html( $p->post_title ) . '</title><h1>' . esc_html( $p->post_title ) . '</h1>' . $body );
				$index .= '<li><a href="' . esc_attr( $name ) . '">' . esc_html( $p->post_title ) . '</a></li>';
				foreach ( (array) get_post_meta( $lid, '_tutor_attachments', true ) as $aid ) {
					$f = get_attached_file( (int) $aid );
					if ( $f && file_exists( $f ) ) {
						$files[ $dir . basename( $f ) ] = $f;
					}
				}
			}
			foreach ( $m['quizzes'] as $qid ) {
				$qs  = $wpdb->get_results( $wpdb->prepare( "SELECT question_id, question_title, answer_explanation FROM {$wpdb->prefix}tutor_quiz_questions WHERE quiz_id = %d ORDER BY question_order", $qid ) );
				$csv = fopen( 'php://temp', 'w+' );
				fputcsv( $csv, array( 'Question', 'Answer options (correct marked with *)', 'Explanation' ), ',', '"', '\\' );
				foreach ( $qs as $q ) {
					$ans = $wpdb->get_results( $wpdb->prepare( "SELECT answer_title, is_correct FROM {$wpdb->prefix}tutor_quiz_question_answers WHERE belongs_question_id = %d ORDER BY answer_order", $q->question_id ) );
					$opt = implode( ' | ', array_map( function ( $a ) { return ( $a->is_correct ? '*' : '' ) . $a->answer_title; }, $ans ) );
					fputcsv( $csv, array( $q->question_title, $opt, $q->answer_explanation ), ',', '"', '\\' );
				}
				rewind( $csv );
				$name = $dir . sanitize_title( get_the_title( $qid ) ) . '.csv';
				$zip->addFromString( $name, stream_get_contents( $csv ) );
				$index .= '<li><a href="' . esc_attr( $name ) . '">' . esc_html( get_the_title( $qid ) ) . ' (questions and answers)</a></li>';
			}
			foreach ( array( 'mp4', 'vtt', 'jpg' ) as $ext ) {
				$f = st_media_path( sprintf( 'safe-trade-module%d%s.%s', $m['n'], 'jpg' === $ext ? '-poster' : '', $ext ) );
				if ( file_exists( $f ) ) {
					$files[ $dir . basename( $f ) ] = $f;
				}
			}
			$index .= '</ul></li>';
		}
		$index .= '</ol><p>Exported ' . esc_html( wp_date( 'j F Y H:i' ) ) . ' from the SAFE TRADE learning platform.</p>';
		$zip->addFromString( 'index.html', '<!doctype html><meta charset="utf-8"><title>SAFE TRADE course materials</title>' . $index );
		foreach ( $files as $name => $path ) {
			$zip->addFile( $path, $name );
		}
		$zip->close();
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="safe_trade_course_materials_' . wp_date( 'Y_m_d' ) . '.zip"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp );
		unlink( $tmp );
		exit;
	}
);

/** Charts for the staff overview, drawn from st_report() figures only. */
function st_staff_charts( $s ) {
	$mods = (array) $s['mod'];
	if ( ! $mods || ! $s['enrolled'] ) {
		return '';
	}
	$pct = function ( $v ) {
		return max( 0, min( 100, (int) round( (float) $v ) ) );
	};
	$out = '<div class="st-charts">';

	$out .= '<figure class="st-chart"><figcaption><h3>Module completion</h3><p>Share of the ' . (int) $s['enrolled'] . ' enrolled learners who finished each module</p></figcaption><ul class="st-hbars">';
	foreach ( $mods as $m ) {
		$v    = $pct( $m['done_rate'] );
		$out .= '<li><span class="st-hbars__label">Module ' . (int) $m['n'] . '</span><span class="st-hbars__val">' . $v . '%</span><span class="st-hbars__track" aria-hidden="true"><span style="width:' . $v . '%"></span></span></li>';
	}
	$out .= '</ul></figure>';

	$pass_seen = array_filter( array_column( $mods, 'pass' ), 'is_numeric' );
	$out      .= '<figure class="st-chart"><figcaption><h3>Average best quiz score</h3><p>Best attempt per learner, averaged by module' . ( $pass_seen ? '. The gold line is the pass mark.' : '' ) . '</p></figcaption><ul class="st-hbars st-hbars--quiz">';
	foreach ( $mods as $m ) {
		$has  = null !== $m['avg_quiz'];
		$v    = $has ? $pct( $m['avg_quiz'] ) : 0;
		$pass = is_numeric( $m['pass'] ) ? $pct( $m['pass'] ) : null;
		$ok   = $has && ( null === $pass || $v >= $pass );
		$out .= '<li><span class="st-hbars__label">Module ' . (int) $m['n'] . '</span><span class="st-hbars__val">' . ( $has ? $v . '%' : 'No attempts yet' ) . '</span><span class="st-hbars__track" aria-hidden="true"><span class="' . ( $ok ? '' : 'is-below' ) . '" style="width:' . $v . '%"></span>' . ( null !== $pass ? '<i class="st-passline" style="left:' . $pass . '%"></i>' : '' ) . '</span></li>';
	}
	$out .= '</ul>' . ( $pass_seen ? '<p class="st-chart__key"><i class="st-passkey"></i> Pass mark ' . (int) max( $pass_seen ) . '%</p>' : '' ) . '</figure>';

	$times = array_map( 'intval', array_column( $mods, 'avg_time' ) );
	$top   = max( 1, max( $times ) );
	$out  .= '<figure class="st-chart"><figcaption><h3>Average time per learner</h3><p>Active minutes in each module, counted while a lesson or quiz is open and in use</p></figcaption><ul class="st-cols">';
	foreach ( $mods as $m ) {
		$t    = (int) $m['avg_time'];
		$out .= '<li><span class="st-cols__val">' . $t . ' min</span><span class="st-cols__bar" aria-hidden="true"><span style="height:' . $pct( 100 * $t / $top ) . '%"></span></span><span class="st-cols__label">Module ' . (int) $m['n'] . '</span></li>';
	}
	$out .= '</ul></figure>';

	$bands = array( 'Not started', 'Under half', 'Half or more', 'Completed' );
	$out  .= '<figure class="st-chart"><figcaption><h3>Learner progress</h3><p>How far each of the ' . (int) $s['enrolled'] . ' enrolled learners is through the course</p></figcaption>' . st_stack_chart( array_combine( $bands, $s['bands'] ), array( 'st-k0', 'st-k1', 'st-k2', 'st-k3' ), 'learner', 'learners' ) . '</figure>';

	$a     = $s['assess'];
	$parts = array( 'Awaiting review' => $a['awaiting'], 'Passed' => $a['passed'], 'Resubmission required' => $a['resubmit'] );
	$cls   = array( 'st-kwait', 'st-kpass', 'st-kredo' );
	if ( $a['marked'] ) {
		$parts['Marked'] = $a['marked'];
		$cls[]           = 'st-k2';
	}
	$out .= '<figure class="st-chart"><figcaption><h3>Assignment results</h3><p>Latest submission for each learner and assignment</p></figcaption>' . st_stack_chart( $parts, $cls, 'assignment', 'assignments' ) . '</figure>';

	return $out . '</div>';
}

/** One stacked bar with a legend of counts. */
function st_stack_chart( $parts, $classes, $one, $many ) {
	$total = array_sum( $parts );
	if ( ! $total ) {
		return '<p class="st-small">Nothing to show yet.</p>';
	}
	$bar    = '<div class="st-stack" aria-hidden="true">';
	$legend = '<ul class="st-legend">';
	$i      = 0;
	foreach ( $parts as $label => $n ) {
		$c = $classes[ $i++ ];
		if ( $n ) {
			$bar .= '<span class="' . esc_attr( $c ) . '" style="flex:' . (int) $n . '"></span>';
		}
		$legend .= '<li><i class="' . esc_attr( $c ) . '"></i><span>' . esc_html( $label ) . '</span><b>' . (int) $n . ' ' . esc_html( 1 === (int) $n ? $one : $many ) . '</b></li>';
	}
	return $bar . '</div>' . $legend . '</ul>';
}

/* =========================================================================
 * 8. Staff area (front end shortcode and wp-admin page share one renderer)
 * ====================================================================== */

function st_render_staff_area() {
	if ( ! current_user_can( 'st_view_reports' ) ) {
		return '<div class="st-panel"><h2>Staff area</h2><p>This area is for authorised platform staff. Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in with a staff account</a>.</p></div>';
	}
	$rep = st_report();
	$s   = $rep['summary'];
	$post_url = admin_url( 'admin-post.php' );
	ob_start();
	?>
	<div class="st-staff">
	<nav class="st-tabs" aria-label="Staff area sections"><a href="#st-overview">Overview</a><a href="#st-learners">Learners</a><a href="#st-assignments">Assignments</a><a href="#st-enrol">Enrol learners</a><a href="#st-exports">Exports</a></nav>
	<?php if ( isset( $_GET['st_msg'] ) && 'graded' === $_GET['st_msg'] ) : ?><p class="st-ok" role="status">Mark saved. The learner sees it on the assignment page.</p><?php endif; ?>
	<section id="st-overview"><h2>Overview</h2>
	<div class="st-kpis">
		<div class="st-kpi"><span class="st-kpi__n"><?php echo (int) $s['enrolled']; ?></span><span>Learners enrolled</span></div>
		<div class="st-kpi"><span class="st-kpi__n"><?php echo (int) $s['avg']; ?>%</span><span>Average progress</span></div>
		<div class="st-kpi"><span class="st-kpi__n"><?php echo $s['enrolled'] ? (int) round( 100 * $s['completed'] / $s['enrolled'] ) : 0; ?>%</span><span>Course completion rate (<?php echo (int) $s['completed']; ?> of <?php echo (int) $s['enrolled']; ?>)</span></div>
		<div class="st-kpi"><span class="st-kpi__n"><?php echo (int) $s['waiting']; ?></span><a href="#st-assignments">Assignments awaiting review →</a></div>
	</div>
	<?php echo st_staff_charts( $s ); // phpcs:ignore ?>
	<h3 class="st-table-title">Module figures</h3>
	<div class="st-scroll"><table class="st-table"><thead><tr><th>Module</th><th>Module completion rate</th><th>Average best quiz score</th><th>Average time per learner</th></tr></thead><tbody>
	<?php foreach ( $s['mod'] as $n => $m ) : ?>
		<tr><td><?php echo esc_html( $m['title'] ); ?></td><td><span class="st-bar"><span style="width:<?php echo (int) $m['done_rate']; ?>%"></span></span> <?php echo (int) $m['done_rate']; ?>%</td><td><?php echo null === $m['avg_quiz'] ? 'No attempts yet' : (int) $m['avg_quiz'] . '%'; ?></td><td><?php echo (int) $m['avg_time']; ?> min</td></tr>
	<?php endforeach; ?>
	</tbody></table></div>
	<p class="st-small">Demo data: the learners on this site are fictional demo accounts with seeded activity. Time is counted only while a lesson or quiz page is open and in use.</p>
	</section>

	<section id="st-learners"><h2>Learners</h2>
	<div class="st-filter" hidden>
        <label for="st-search">Find a learner</label>
        <input id="st-search" type="search" placeholder="Name or business">
        <span role="status"></span>
    </div>
    <div class="st-scroll" tabindex="0" role="region" aria-label="Learner results"><table class="st-table st-table--learners"><thead><tr><th>Learner</th><th>Enrolled</th><th>Progress</th>
	<?php foreach ( $rep['modules'] as $m ) : ?><th>M<?php echo (int) $m['n']; ?> time</th><?php endforeach; ?>
	<?php foreach ( $rep['modules'] as $m ) : ?><th>M<?php echo (int) $m['n']; ?> quiz</th><?php endforeach; ?>
	<th>Assignments</th><th>Last active</th></tr></thead><tbody>
	<?php foreach ( $rep['rows'] as $r ) : ?>
		<tr><td><strong><?php echo esc_html( $r['user']->display_name ); ?></strong><br><span class="st-small"><?php echo esc_html( get_user_meta( $r['user']->ID, '_st_business', true ) ); ?></span></td>
		<td><?php echo esc_html( wp_date( 'j M', $r['enrolled'] ) ); ?></td>
		<td><span class="st-bar"><span style="width:<?php echo (int) $r['percent']; ?>%"></span></span> <?php echo (int) $r['percent']; ?>%</td>
		<?php foreach ( $rep['modules'] as $m ) : ?><td><?php echo (int) st_minutes( $r['time'][ $m['n'] ] ); ?> min</td><?php endforeach; ?>
		<?php foreach ( $rep['modules'] as $m ) : $q = $r['quiz'][ $m['n'] ]; ?><td><?php echo null === $q ? '<span class="st-muted">not yet</span>' : (int) $q . '%'; ?></td><?php endforeach; ?>
		<?php $redo = count( array_keys( $r['assess'], 'resubmit', true ) ); ?>
		<td><?php echo (int) $r['sub']; ?> sent<?php echo $r['waiting'] ? ', ' . (int) $r['waiting'] . ' to mark' : ''; ?><?php echo $redo ? ', ' . (int) $redo . ' to resubmit' : ''; ?></td>
		<td><?php echo esc_html( wp_date( 'j M H:i', $r['last'] ) ); ?></td></tr>
	<?php endforeach; ?>
	</tbody></table></div>
	<p class="st-small">All times are <?php echo esc_html( st_tz_label() ); ?>, the same clock learners see on their quiz results and in the CSV export.</p>
	<script>
    (() => {
        const section = document.getElementById('st-learners');
        const filter = section.querySelector('.st-filter');
        const search = filter.querySelector('input');
        const rows = Array.from(section.querySelectorAll('tbody tr'));
        function update() {
            const query = search.value.trim().toLowerCase();
            let count = 0;
            for (const row of rows) {
                row.hidden = !row.cells[0].textContent.toLowerCase().includes(query);
                if (!row.hidden) count++;
            }
            filter.querySelector('[role=status]').textContent = count ? count + ' of ' + rows.length + ' shown' : 'No matching learners';
        }
        filter.hidden = false;
        search.addEventListener('input', update);
        update();
    })();
    </script>
    </section>

	<section id="st-assignments"><h2>Assignments</h2>
	<?php $subs = st_submissions(); if ( ! $subs ) : ?><p>No submissions yet.</p><?php endif; ?>
	<div class="st-subs">
	<?php foreach ( $subs as $sub ) :
		$lid   = (int) get_post_meta( $sub->ID, '_st_lesson', true );
		$file  = (int) get_post_meta( $sub->ID, '_st_file', true );
		$total = (int) get_post_meta( $lid, '_st_total_marks', true );
		$total = $total ? $total : 10;
		$graded = 'graded' === get_post_meta( $sub->ID, '_st_status', true );
		$akey   = st_assessment( $sub )['key'];
		$author = get_userdata( $sub->post_author );
		?>
		<article class="st-sub <?php echo $graded ? 'is-graded' : 'is-waiting'; ?> is-<?php echo esc_attr( $akey ); ?>">
			<header><strong><?php echo esc_html( $author ? $author->display_name : 'Learner' ); ?></strong> <?php echo st_status_badge( $sub ); // phpcs:ignore ?><br>
			<span class="st-small"><?php echo esc_html( get_the_title( $lid ) ); ?> | Submitted <?php echo esc_html( get_the_date( 'j M Y H:i', $sub ) ); ?></span></header>
			<?php echo st_sub_files_html( $sub->ID ); // phpcs:ignore ?>
			<?php $note = get_post_meta( $sub->ID, '_st_note', true ); if ( $note ) : ?><p class="st-note">&#8220;<?php echo esc_html( $note ); ?>&#8221;</p><?php endif; ?>
			<?php if ( current_user_can( 'st_grade_assignments' ) ) : ?>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="st-grade">
				<input type="hidden" name="action" value="st_grade"><input type="hidden" name="sub" value="<?php echo (int) $sub->ID; ?>">
				<?php wp_nonce_field( 'st_grade_' . $sub->ID, 'st_nonce' ); ?>
				<label>Marks (out of <?php echo (int) $total; ?>) <input type="number" name="marks" min="0" max="<?php echo (int) $total; ?>" value="<?php echo esc_attr( get_post_meta( $sub->ID, '_st_marks', true ) ); ?>" required></label>
				<label>Feedback for the learner <textarea name="feedback" rows="2"><?php echo esc_textarea( get_post_meta( $sub->ID, '_st_feedback', true ) ); ?></textarea></label>
				<button type="submit" class="st-btn st-btn--small"><?php echo $graded ? 'Update mark' : 'Save mark'; ?></button>
			</form>
			<?php endif; ?>
		</article>
	<?php endforeach; ?>
	</div>
	</section>

	<section id="st-enrol"><h2>Enrol learners</h2>
	<?php
	$msg = get_transient( 'st_enrol_msg_' . get_current_user_id() );
	if ( $msg && isset( $_GET['st_msg'] ) ) {
		echo '<p class="st-ok" role="status">' . esc_html( $msg ) . '</p>';
		delete_transient( 'st_enrol_msg_' . get_current_user_id() );
	}
	if ( isset( $_GET['st_err'] ) ) {
		echo '<p class="st-err" role="alert">' . esc_html( sanitize_text_field( wp_unslash( $_GET['st_err'] ) ) ) . '</p>';
	}
	?>
	<p>Add a learner from one of the participating food businesses. If the email address already has an account, that person is simply enrolled.</p>
	<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="st-form-grid">
		<input type="hidden" name="action" value="st_enrol"><?php wp_nonce_field( 'st_enrol', 'st_nonce' ); ?>
		<label>First name <input type="text" name="first" autocomplete="off"></label>
		<label>Last name <input type="text" name="last" autocomplete="off"></label>
		<label>Email address <input type="email" name="email" required autocomplete="off"></label>
		<label>Business name <input type="text" name="business" autocomplete="off"></label>
		<p><button type="submit" class="st-btn">Enrol learner</button></p>
	</form>
	</section>

	<section id="st-exports"><h2>Exports</h2>
	<div class="st-export-row">
	<form method="post" action="<?php echo esc_url( $post_url ); ?>"><input type="hidden" name="action" value="st_export_csv"><?php wp_nonce_field( 'st_export_csv', 'st_nonce' ); ?><button type="submit" class="st-btn">Download progress report (CSV)</button></form>
	<form method="post" action="<?php echo esc_url( $post_url ); ?>"><input type="hidden" name="action" value="st_export_materials"><?php wp_nonce_field( 'st_export_materials', 'st_nonce' ); ?><button type="submit" class="st-btn st-btn--light">Download course materials (ZIP)</button></form>
	</div>
	<p class="st-small">The CSV opens in Excel, Google Sheets or LibreOffice: one row per learner with enrolment, progress, completion, time per module, best quiz score per module and assignment status. The ZIP holds every lesson as a web page, quiz questions as spreadsheets, worksheets, videos and caption files, ready to share with STREAMING.</p>
	</section>
    <script>
    (() => {
        const staff = document.currentScript.closest('.st-staff');
        const links = [...staff.querySelectorAll('.st-tabs a')];
        function showSection() {
            const current = links.find(link => link.hash === location.hash) || links[0];
            for (const link of links) {
                const section = staff.querySelector(link.hash);
                section.hidden = current !== link;
                if (current === link) link.setAttribute('aria-current', 'location');
                else link.removeAttribute('aria-current');
            }
        }
        showSection();
        window.addEventListener('hashchange', showSection);
    })();
    </script>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'safetrade_staff_area', 'st_render_staff_area' );

add_shortcode(
	'safetrade_staff_training',
	function () {
		if ( ! current_user_can( 'st_view_staff_training' ) ) {
			return '<div class="st-panel"><h2>Staff training</h2><p>These walkthrough videos are for authorised platform staff. Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in with a staff account</a>.</p></div>';
		}
		$vids = (array) get_option( 'safetrade_staff_videos', array() );
		$out  = '<div class="st-training">';
		foreach ( $vids as $i => $v ) {
			$mp4 = st_media_path( 'staff/' . $v['slug'] . '.mp4' );
			$out .= '<article class="st-video-card"><h3>' . ( $i + 1 ) . '. ' . esc_html( $v['title'] ) . '</h3>';
			if ( file_exists( $mp4 ) ) {
				$out .= '<video controls preload="none" playsinline poster="' . esc_url( st_media_url( 'staff/' . $v['slug'] . '-poster.jpg' ) ) . '"><source src="' . esc_url( st_media_url( 'staff/' . $v['slug'] . '.mp4' ) ) . '" type="video/mp4"><track kind="captions" srclang="en" label="English" src="' . esc_url( st_media_url( 'staff/' . $v['slug'] . '.vtt' ) ) . '"></video>';
				$out .= '<p class="st-small">' . esc_html( $v['desc'] ) . ' Captions are built in. Size ' . esc_html( number_format( filesize( $mp4 ) / 1000000, 1 ) ) . ' MB.</p>';
			} else {
				$out .= '<p>Video file not found on this site.</p>';
			}
			$out .= '</article>';
		}
		return $out . '</div>';
	}
);

add_action(
	'admin_menu',
	function () {
		add_menu_page( 'SAFE TRADE reports', 'SAFE TRADE', 'st_view_reports', 'safetrade-staff', function () {
			echo '<div class="wrap"><h1>SAFE TRADE staff area</h1>' . st_render_staff_area() . '</div>'; // phpcs:ignore
		}, 'dashicons-chart-bar', 3 );
		add_submenu_page( 'safetrade-staff', 'Staff training videos', 'Staff training videos', 'st_view_staff_training', 'safetrade-training', function () {
			echo '<div class="wrap"><h1>Staff training videos</h1>' . do_shortcode( '[safetrade_staff_training]' ) . '</div>'; // phpcs:ignore
		} );
	}
);
add_action(
	'admin_head',
	function () {
		$css = get_option( 'safetrade_staff_css', '' );
		if ( $css ) {
			echo '<style>' . $css . '</style>'; // phpcs:ignore
		}
	}
);
