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

// Remove Google Fonts (Inter) and unused heavy assets for slow 3G connections.
add_action(
	'wp_enqueue_scripts',
	function () {
		wp_dequeue_style( 'tutor-google-fonts' );
		wp_deregister_style( 'tutor-google-fonts' );
		wp_register_style( 'tutor-google-fonts', false, array(), null );
		foreach ( wp_styles()->queue as $h ) {
			$src = isset( wp_styles()->registered[ $h ] ) ? (string) wp_styles()->registered[ $h ]->src : '';
			if ( false !== stripos( $src, 'fonts.googleapis.com' ) ) {
				wp_dequeue_style( $h );
				wp_deregister_style( $h );
			}
		}
		wp_dequeue_style( 'tutor-plyr' );
		wp_deregister_style( 'tutor-plyr' );
		wp_dequeue_script( 'tutor-plyr' );
		wp_deregister_script( 'tutor-plyr' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_dequeue_style( 'dashicons' );
		}
		if ( is_singular( 'courses' ) ) {
			foreach ( array( 'editor', 'quicktags', 'wp-tinymce', 'editor-buttons', 'wplink' ) as $eh ) {
				wp_dequeue_script( $eh );
				wp_dequeue_style( $eh );
			}
		}
		if ( is_front_page() || is_page( array( 'safe-trade', 'handover', 'user-guide', 'about', 'demo-guide', 'staff-area', 'staff-training' ) ) ) {
			foreach ( wp_scripts()->queue as $h ) {
				if ( 0 === strpos( $h, 'tutor' ) || 0 === strpos( $h, 'jquery-ui' ) ) {
					wp_dequeue_script( $h );
				}
			}
			foreach ( wp_styles()->queue as $h ) {
				if ( 0 === strpos( $h, 'tutor' ) ) {
					wp_dequeue_style( $h );
				}
			}
			wp_dequeue_style( 'wp-block-library' );
			wp_dequeue_style( 'classic-theme-styles' );
			// Nothing on these pages uses jQuery. It was about 110 KB of every visit.
			if ( ! current_user_can( 'manage_options' ) ) {
				foreach ( array( 'jquery', 'jquery-core', 'jquery-migrate', 'jquery-touch-punch' ) as $h ) {
					wp_dequeue_script( $h );
				}
			}
		}
	},
	9999
);
add_filter(
	'style_loader_tag',
	function ( $html, $handle, $href ) {
		if ( false !== stripos( (string) $href, 'fonts.googleapis.com' ) || false !== stripos( (string) $html, 'fonts.googleapis.com' ) ) {
			return '';
		}
		return $html;
	},
	9999,
	3
);
add_filter(
	'wp_resource_hints',
	function ( $urls ) {
		return array_values(
			array_filter(
				(array) $urls,
				function ( $u ) {
					$s = is_array( $u ) ? ( $u['href'] ?? '' ) : (string) $u;
					return false === stripos( $s, 'fonts.googleapis.com' ) && false === stripos( $s, 'fonts.gstatic.com' );
				}
			)
		);
	},
	9999
);
add_action(
	'wp_default_scripts',
	function ( $scripts ) {
		if ( is_admin() || empty( $scripts->registered['jquery'] ) ) {
			return;
		}
		$scripts->registered['jquery']->deps = array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) );
	}
);
add_filter(
	'wp_get_attachment_image_attributes',
	function ( $attr, $attachment ) {
		if ( isset( $attr['class'] ) && false !== strpos( $attr['class'], 'custom-logo' ) ) {
			$attr['fetchpriority'] = 'high';
			$attr['loading']       = 'eager';
		}
		return $attr;
	},
	10,
	2
);
// Phone-friendly login page: Meno palette, 16px inputs (no iOS zoom), >=44px tap targets.
add_action(
	'login_enqueue_scripts',
	function () {
		$logo = wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' );
		if ( $logo ) {
			echo '<style>body.login h1 a{width:190px;height:76px;background:url(' . esc_url( $logo ) . ') center/contain no-repeat}body.login #login{padding-top:28px}body.login h1{margin-bottom:12px}</style>';
		}
		echo '<style>html,body.login{background:#f3f8f0;overflow-x:clip;overscroll-behavior-x:none}body.login form{border-radius:16px;border:1px solid #dbe8d4;box-shadow:0 2px 12px rgba(16,48,27,.07)}body.login input[type=text],body.login input[type=password],body.login input[type=email]{font-size:16px!important;min-height:44px;border-radius:8px;border:1px solid #b6cbb2}body.login .button-primary{background:#1f5c36!important;border-color:#1f5c36!important;min-height:44px;padding:0 18px;border-radius:8px;font-size:16px;touch-action:manipulation}body.login .button-primary:hover{background:#174a2b!important}body.login #nav a,body.login #backtoblog a,body.login .wp-hide-pw{min-height:44px;display:inline-flex;align-items:center;touch-action:manipulation;color:#1f5c36}body.login #nav a,body.login #backtoblog a{min-width:44px}body.login .button-primary,body.login .wp-hide-pw,body.login .wp-tooltip__toggle{min-width:44px!important;min-height:44px!important}body.login .wp-tooltip__toggle{display:inline-flex;align-items:center;justify-content:center}body.login .forgetmenot label{display:inline-flex;align-items:center;min-height:44px}</style>';
	}
);

add_filter( 'login_headerurl', function () { return home_url( '/' ); } );
add_filter( 'login_headertext', function () { return 'Meno Safe and Sustainable Foods: SAFE TRADE'; } );

// A page that does not exist: say so and lead back, instead of a search box that finds nothing useful.
add_action(
	'wp',
	function () {
		if ( ! is_404() ) {
			return;
		}
		remove_action( 'astra_entry_content_404_page', 'astra_entry_content_404_page_template' );
		add_action(
			'astra_entry_content_404_page',
			function () {
				echo '<div class="ac-home"><h1>We can&#8217;t find that page</h1><p class="ac-lead">The link may be old or typed wrong. Your work is safe.</p><a class="st-btn" href="' . esc_url( is_user_logged_in() ? st_home_for( wp_get_current_user() ) : home_url( '/' ) ) . '">' . ( ! is_user_logged_in() ? 'Go to the home page' : ( current_user_can( 'st_view_reports' ) ? 'Go to the staff area' : 'Go to My learning' ) ) . '</a></div>';
			}
		);
	}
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
 * key: awaiting (submitted, not marked yet), replaced (the learner sent a newer version before this was marked), passed, resubmit (marked below the pass mark) or marked (no pass mark set).
 */
function st_assessment( $sub ) {
	$lid   = (int) get_post_meta( $sub->ID, '_st_lesson', true );
	$total = (int) get_post_meta( $lid, '_st_total_marks', true );
	$total = $total ? $total : 10;
	$pass  = (int) get_post_meta( $lid, '_st_pass_marks', true );
	$out   = array( 'key' => 'awaiting', 'label' => 'Awaiting review', 'marks' => null, 'total' => $total, 'pass' => $pass );
	$status = get_post_meta( $sub->ID, '_st_status', true );
	if ( 'replaced' === $status ) {
		$out['key']   = 'replaced';
		$out['label'] = 'Replaced by a newer version';
	}
	if ( 'graded' === $status ) {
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

/** The marking points of a task, read from the list under "How it is marked" on its own page, so there is one place to edit them. */
function st_marking_points( $lesson_id ) {
	$html = (string) get_post_field( 'post_content', $lesson_id );
	if ( ! preg_match( '~How it is marked\s*</h\d>\s*<ul[^>]*>(.*?)</ul>~is', $html, $m ) ) {
		return array();
	}
	preg_match_all( '~<li[^>]*>(.*?)</li>~is', $m[1], $li );
	return array_values( array_filter( array_map( function ( $t ) { return trim( html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES, 'UTF-8' ) ); }, $li[1] ) ) );
}

/** "2 marks" for the short note of a task, or ''. */
function st_note_marks( $lesson_id ) {
	foreach ( st_marking_points( $lesson_id ) as $point ) {
		if ( preg_match( '/^Short note.*?(\d+ marks?)$/i', $point, $m ) ) {
			return $m[1];
		}
	}
	return '';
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

/** Opens photos full screen on the same page, with Back and Next. Printed once. Without scripts the links still open the photo. */
function st_photo_viewer() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	return <<<'HTML'
<script>
document.addEventListener('click', e => {
	const link = e.target.closest('.st-thumbs a');
	if (!link || !window.HTMLDialogElement || e.ctrlKey || e.metaKey) return;
	e.preventDefault();
	const all = [...link.closest('.st-thumbs').querySelectorAll('a')];
	let at = all.indexOf(link);
	const box = document.createElement('dialog');
	box.className = 'st-view';
	box.innerHTML = '<div><span></span><button type="button">Close</button></div><img alt=""><div><button type="button">Back</button><button type="button">Next</button></div>';
	const img = box.querySelector('img'), [close, back, next] = box.querySelectorAll('button');
	const show = n => {
		at = Math.max(0, Math.min(all.length - 1, n));
		img.src = all[at].href;
		img.alt = box.querySelector('span').textContent = 'Photo ' + (at + 1) + ' of ' + all.length;
		back.disabled = !at;
		next.disabled = at === all.length - 1;
	};
	let x = null;
	img.addEventListener('touchstart', t => { x = t.touches.length === 1 ? t.touches[0].clientX : null; }, {passive: true});
	img.addEventListener('touchend', t => {
		const d = x === null || (window.visualViewport && visualViewport.scale > 1.05) ? 0 : t.changedTouches[0].clientX - x;
		if (Math.abs(d) > 60) show(at + (d < 0 ? 1 : -1));
	});
	back.onclick = () => show(at - 1);
	next.onclick = () => show(at + 1);
	close.onclick = () => box.close();
	box.addEventListener('close', () => { box.remove(); link.focus(); });
	document.body.append(box);
	show(at);
	box.showModal();
});
</script>
HTML;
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
			// Learners pay for their data, so their page gets the smaller preview.
			$thumb    = wp_get_attachment_image_url( $att, current_user_can( 'st_view_reports' ) ? 'medium' : 'thumbnail' );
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
		$out .= '</ul>' . st_photo_viewer();
	}
	if ( $docs ) {
		$out .= '<p>' . implode( '<br>', $docs ) . '</p>';
	}
	if ( $out && get_post_meta( $sub_id, '_st_sample', true ) ) {
		$out .= '<p class="st-small">Sample work from a fictional learner.</p>';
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
			echo '<p class="st-ok" role="status">Submitted. ' . esc_html( 1 === $sent ? 'Your file was uploaded and is' : 'Your ' . $sent . ' files were uploaded and are' ) . ' now awaiting review.</p>';
			$next = st_next_step( st_progress_of( get_current_user_id() ) );
			if ( $next ) {
				echo '<p><a class="st-btn" href="' . esc_url( st_step_url( $next ) ) . '">Go on: ' . esc_html( st_step_name( $next ) ) . '</a></p>';
			}
		}
		if ( isset( $_GET['st_error'] ) ) {
			echo '<p class="st-err" role="alert">' . esc_html( sanitize_text_field( wp_unslash( $_GET['st_error'] ) ) ) . '</p>';
		}
		$mine = st_submissions( array( 'user' => get_current_user_id(), 'lesson' => $lesson_id ) );
		if ( $mine ) {
			$latest = st_assessment( st_deciding_submission( $mine ) );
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
			echo '</ul><p>' . ( 'awaiting' === $latest['key'] ? 'Forgot a photo? Send your work again and staff will mark only the newest version.' : 'You can upload an improved version at any time.' ) . '</p>';
		}
		$max = size_format( st_max_upload() );
		// Nothing to do here at the moment: keep the form out of the way until the learner asks for it.
		$fold = $mine && 'resubmit' !== $latest['key'];
		if ( $fold ) {
			echo '<details class="st-again"' . ( isset( $_GET['st_error'] ) ? ' open' : '' ) . '><summary>' . ( 'awaiting' === $latest['key'] ? 'Send it again' : 'Send an improved version' ) . '</summary>';
		}
		?>
		<form class="st-upload" method="post" enctype="multipart/form-data" data-max="<?php echo (int) st_max_upload(); ?>" data-count="<?php echo (int) st_max_files(); ?>" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="st_submit">
			<input type="hidden" name="lesson" value="<?php echo esc_attr( $lesson_id ); ?>">
			<?php wp_nonce_field( 'st_submit_' . $lesson_id, 'st_nonce' ); ?>
			<p><label for="st-file"><strong>Your photos or file</strong> (up to <?php echo (int) st_max_files(); ?> photos, or a PDF or Word document, <?php echo esc_html( $max ); ?> each)</label><br>
			<input id="st-file" type="file" name="st_files[]" accept="image/*,.jpg,.jpeg,.png,.pdf,.docx" multiple required></p>
			<p class="st-pick" hidden><label class="st-btn st-btn--light" for="st-file">Take or choose photos</label></p>
			<p class="st-small st-upload-status" role="status" aria-live="polite"></p>
			<ul class="st-previews" aria-label="Files ready to upload"></ul>
			<p><label for="st-note"><strong>Short note</strong><?php echo st_note_marks( $lesson_id ) ? ' (' . esc_html( st_note_marks( $lesson_id ) ) . ')' : ''; ?></label><br>
			<textarea id="st-note" name="st_note" rows="3" maxlength="1500" placeholder="See the last step above. A few sentences are enough."></textarea></p>
			<p class="st-send" role="status" aria-live="polite" hidden></p>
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
			// One clear button instead of the browser's own "Choose files, no file chosen".
			const pick = form.querySelector('.st-pick');
			pick.hidden = false; input.classList.add('st-file-quiet');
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
				pick.firstChild.textContent = items.length ? 'Add more photos' : 'Take or choose photos';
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
		echo $fold ? '</details></div>' : '</div>';
		return ob_get_clean();
	}
);

add_action(
	'admin_post_st_submit',
	function () {
		$lesson_id = absint( $_POST['lesson'] ?? 0 );
		$back      = get_permalink( $lesson_id );
		$back      = $back ? $back : st_learning_url();
		$fail      = function ( $msg ) use ( $back ) {
			st_go( add_query_arg( 'st_error', rawurlencode( $msg ), $back ) . '#st-assign' );
		};
		if ( ! is_user_logged_in() ) {
			$fail( 'Please log in first.' );
		}
		check_admin_referer( 'st_submit_' . $lesson_id, 'st_nonce' );
		if ( ! $lesson_id || ! get_post_meta( $lesson_id, '_st_assignment', true ) ) {
			$fail( 'This page does not take assignments.' );
		}
		$once  = substr( sanitize_key( $_POST['st_once'] ?? '' ), 0, 40 );
		$twice = st_already_sent( get_current_user_id(), $once );
		if ( $twice ) {
			st_go( add_query_arg( 'st_submitted', max( 1, count( (array) get_post_meta( $twice, '_st_files', true ) ) ), $back ) . '#st-assign' );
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
		$older = st_submissions( array( 'user' => $user->ID, 'lesson' => $lesson_id ) );
		$atts  = array();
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
		// Staff mark only the newest version, not every try.
		foreach ( $older as $old ) {
			if ( 'submitted' === get_post_meta( $old->ID, '_st_status', true ) ) {
				update_post_meta( $old->ID, '_st_status', 'replaced' );
			}
		}
		update_user_meta( $user->ID, '_st_last_seen', time() );
		// Sending work does not complete the assignment. It counts once staff mark it at or above the pass mark.
		st_sync_learner( $user->ID );
		if ( '' !== $once ) {
			update_post_meta( $sub, '_st_once', $once );
		}
		st_go( add_query_arg( 'st_submitted', count( $atts ), $back ) . '#st-assign' );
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
		$pass_at  = (int) get_post_meta( (int) get_post_meta( $sid, '_st_lesson', true ), '_st_pass_marks', true );
		$feedback = trim( sanitize_textarea_field( wp_unslash( $_POST['feedback'] ?? '' ) ) );
		if ( '' === $feedback && $marks < $pass_at ) {
			st_staff_say( array( 'bad' => true, 'title' => 'Mark not saved yet', 'text' => 'Below ' . $pass_at . ' the learner must send the work again. Write feedback that says what to do better.' ) );
			wp_safe_redirect( st_staff_url( 'st-sub-' . $sid ) );
			exit;
		}
		update_post_meta( $sid, '_st_marks', $marks );
		update_post_meta( $sid, '_st_feedback', $feedback );
		update_post_meta( $sid, '_st_status', 'graded' );
		update_post_meta( $sid, '_st_graded_by', get_current_user_id() );
		update_post_meta( $sid, '_st_graded_at', time() );
		st_sync_learner( (int) $sub->post_author );
		$who    = get_userdata( $sub->post_author );
		$result = st_assessment( get_post( $sid ) );
		$name   = preg_replace( '/ assignment.*$/', '', get_the_title( (int) get_post_meta( $sid, '_st_lesson', true ) ) );
		$left   = 0;
		foreach ( st_submissions() as $other ) {
			$left += 'graded' === get_post_meta( $other->ID, '_st_status', true ) ? 0 : 1;
		}
		$passed = 'resubmit' !== $result['key'];
		st_staff_say(
			array(
				'title' => 'Saved: ' . ( $who ? $who->display_name : 'Learner' ) . ', ' . $marks . ' of ' . ( $total ? $total : 10 ) . ( $passed ? ', passed' : ', must send again' ),
				'text'  => $left ? $left . ' more to mark.' : 'Nothing left to mark.',
				'user'  => $who ? $who->ID : 0,
				'tell'  => $who ? 'Hello ' . $who->first_name . ', your ' . $name . ' assignment for SAFE TRADE is marked: ' . $marks . ' of ' . ( $total ? $total : 10 ) . '. ' . ( $passed ? 'You passed. Well done!' : 'Please read the feedback and send it again.' ) . "\n" . get_permalink( (int) get_post_meta( $sid, '_st_lesson', true ) ) : '',
			)
		);
		wp_safe_redirect( st_staff_url( 'st-assignments' ) );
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
		$prog        = st_progress_of( $uid, $course_id );
		$enrolled_ts = (int) strtotime( $e->post_date_gmt . ' UTC' );
		$last        = max( $enrolled_ts, (int) get_user_meta( $uid, '_st_last_seen', true ) );
		$r           = array(
			'user'      => $user,
			'enrolled'  => $enrolled_ts,
			'percent'   => $prog['percent'],
			'done'      => $prog['done'],
			'total'     => $prog['total'],
			'started'   => $prog['started'],
			'items'     => $prog['items'],
			'next'      => st_next_step( $prog ),
			'to_mark'   => 0,
			'phone'     => (string) get_user_meta( $uid, '_st_phone', true ),
			'record'    => st_record_of( $uid ),
			'biz'       => (string) get_user_meta( $uid, '_st_business', true ),
			'passed'    => array( 'quizzes' => 0, 'assignments' => 0 ),
			'time'      => array(),
			'quiz'      => array(),
			'mod_done'  => array(),
			'sub'       => 0,
			'graded'    => 0,
			'waiting'   => 0,
			'back'      => array(),
		);
		$r['assess'] = array();
		foreach ( $prog['items'] as $id => $it ) {
			if ( $it['assess'] ) {
				$r['assess'][ $id ] = $it['assess']['key'];
			}
			if ( 'done' === $it['state'] && 'lessons' !== $it['type'] ) {
				++$r['passed'][ $it['type'] ];
			}
		}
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
			foreach ( $m['lessons'] as $lid ) {
				$last = max( $last, st_tutor_ts( get_user_meta( $uid, '_tutor_completed_lesson_id_' . $lid, true ) ) );
			}
			$done = true;
			foreach ( $prog['items'] as $it ) {
				$done = $done && ( $it['module'] !== $m['n'] || 'done' === $it['state'] );
			}
			$r['mod_done'][ $m['n'] ] = $done;
		}
		foreach ( st_submissions( array( 'user' => $uid ) ) as $s ) {
			++$r['sub'];
			$status = get_post_meta( $s->ID, '_st_status', true );
			if ( 'graded' === $status ) {
				++$r['graded'];
				$lid = (int) get_post_meta( $s->ID, '_st_lesson', true );
				// Sent back at least once, and still not passed. Also when a new version is waiting for a mark.
				if ( 'resubmit' === st_assessment( $s )['key'] && 'done' !== ( $prog['items'][ $lid ]['state'] ?? '' ) ) {
					$r['back'][ $lid ] = 1;
				}
			} elseif ( 'replaced' !== $status ) {
				++$r['waiting'];
				$r['to_mark'] = $s->ID;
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
		++$summary['bands'][ $p >= 100 ? 3 : ( $p >= 50 ? 2 : ( $r['started'] ? 1 : 0 ) ) ];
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
	$cols = array( 'Learner name', 'Business', 'Username', 'Cellphone', 'Email', 'Course', 'Enrolled date (' . st_tz_label() . ')', 'Activities done', 'Total activities', 'Percent complete', 'Course completed' );
	foreach ( $modules as $m ) {
		$cols[] = 'Module ' . $m['n'] . ' time (minutes)';
	}
	$cols[] = 'Total time (minutes)';
	foreach ( $modules as $m ) {
		$cols[] = 'Module ' . $m['n'] . ' quiz best score (%)';
	}
	return array_merge( $cols, array( 'Quizzes attempted', 'Quizzes passed', 'Assignments submitted', 'Assignments marked', 'Assignments passed', 'Assignments awaiting review', 'Assignments sent back, not yet passed', 'Last activity (' . st_tz_label() . ')', 'Completion confirmed (' . st_tz_label() . ')', 'Record number' ) );
}

function st_csv_row( $r, $modules ) {
	$row = array( $r['user']->display_name, $r['biz'], $r['user']->user_login, st_phone_show( $r['phone'] ), $r['user']->user_email, get_the_title( st_course_id() ), st_date( $r['enrolled'] ), $r['done'], $r['total'], $r['percent'], $r['percent'] >= 100 ? 'Yes' : 'No' );
	foreach ( $modules as $m ) {
		$row[] = st_minutes( $r['time'][ $m['n'] ] );
	}
	$row[] = st_minutes( array_sum( $r['time'] ) );
	$att   = 0;
	foreach ( $modules as $m ) {
		$row[] = null === $r['quiz'][ $m['n'] ] ? '' : $r['quiz'][ $m['n'] ];
		$att  += null === $r['quiz'][ $m['n'] ] ? 0 : 1;
	}
	return array_merge( $row, array( $att, $r['passed']['quizzes'], $r['sub'], $r['graded'], $r['passed']['assignments'], $r['waiting'], count( $r['back'] ), st_date( $r['last'] ), st_date( $r['record']['at'] ?? 0 ), $r['record']['no'] ?? '' ) );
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

/** CSS conic-gradient donut (no JS). */
function st_donut( $pct, $caption ) {
	$pct = max( 0, min( 100, (int) round( (float) $pct ) ) );
	return '<div class="st-donut" style="--p:' . $pct . '" role="img" aria-label="' . esc_attr( $caption . ' ' . $pct . '%' ) . '"><span class="st-donut__n">' . $pct . '%</span></div>';
}

/** Accessible progress meter bar. */
function st_progress( $pct, $label = '' ) {
	$pct = max( 0, min( 100, (int) round( (float) $pct ) ) );
	return '<span class="st-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '" aria-label="' . esc_attr( $label ) . '"><span style="width:' . $pct . '%"></span></span>';
}

/** Inline SVG bar chart (no JS) for time spent per module (total cohort minutes and average per learner). */
function st_svg_bars( $mods, $rows = array() ) {
	$values = array();
	$totals = array();
	foreach ( $mods as $m ) {
		$n = (int) $m['n'];
		$tot_sec = 0;
		foreach ( $rows as $r ) {
			$tot_sec += (int) ( $r['time'][ $n ] ?? 0 );
		}
		$values[ 'Module ' . $n ] = (int) $m['avg_time'];
		$totals[ 'Module ' . $n ] = st_minutes( $tot_sec );
	}
	if ( ! $values ) {
		return '';
	}
	$max = max( 1, max( $values ) );
	$n   = count( $values );
	$w   = 340;
	$h   = 162;
	$gap = 16;
	$bw  = ( $w - $gap * ( $n + 1 ) ) / $n;
	$i   = 0;
	$svg = '';
	foreach ( $values as $label => $v ) {
		$bh   = max( 4, round( ( $h - 58 ) * $v / $max, 1 ) );
		$x    = round( $gap + $i * ( $bw + $gap ), 1 );
		$y    = round( $h - 36 - $bh, 1 );
		$cx   = round( $x + $bw / 2, 1 );
		$svg .= '<rect x="' . $x . '" y="' . $y . '" width="' . round( $bw, 1 ) . '" height="' . $bh . '" rx="6" fill="#5f9e4a"/>'
			. '<text x="' . $cx . '" y="' . round( $y - 6, 1 ) . '" text-anchor="middle" font-size="11" font-weight="700" fill="#174a2b">' . (int) $v . ' min avg</text>'
			. '<text x="' . $cx . '" y="' . ( $h - 20 ) . '" text-anchor="middle" font-size="11" font-weight="600" fill="#10301b">' . esc_html( $label ) . '</text>'
			. '<text x="' . $cx . '" y="' . ( $h - 5 ) . '" text-anchor="middle" font-size="10" fill="#3d4f43">' . (int) $totals[ $label ] . ' min total</text>';
		$i++;
	}
	return '<svg class="st-svg-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Time spent per module in minutes">' . $svg . '</svg>';
}

/** Inline SVG quiz score distribution chart (no JS) from real learner best quiz scores. */
function st_svg_quiz_dist( $rows, $modules ) {
	$bands = array(
		'Below 70%'   => array( 'n' => 0, 'color' => '#c4623e' ),
		'70% to 84%'  => array( 'n' => 0, 'color' => '#5f9e4a' ),
		'85% to 100%' => array( 'n' => 0, 'color' => '#174a2b' ),
	);
	$total_attempts = 0;
	foreach ( $rows as $r ) {
		foreach ( $modules as $m ) {
			$n = (int) $m['n'];
			if ( isset( $r['quiz'][ $n ] ) && null !== $r['quiz'][ $n ] ) {
				$q = (int) $r['quiz'][ $n ];
				++$total_attempts;
				if ( $q < 70 ) {
					++$bands['Below 70%']['n'];
				} elseif ( $q < 85 ) {
					++$bands['70% to 84%']['n'];
				} else {
					++$bands['85% to 100%']['n'];
				}
			}
		}
	}
	if ( ! $total_attempts ) {
		return '<p class="st-small">No quiz scores recorded yet.</p>';
	}
	$max = max( 1, max( array_column( $bands, 'n' ) ) );
	$w   = 340;
	$h   = 136;
	$y   = 14;
	$svg = '';
	foreach ( $bands as $label => $b ) {
		$bar_w = max( 6, round( 180 * $b['n'] / $max, 1 ) );
		$pct   = (int) round( 100 * $b['n'] / $total_attempts );
		$svg  .= '<text x="0" y="' . ( $y + 15 ) . '" font-size="11" font-weight="600" fill="#10301b">' . esc_html( $label ) . '</text>'
			. '<rect x="92" y="' . $y . '" width="180" height="22" rx="6" fill="#e8f2e3"/>'
			. '<rect x="92" y="' . $y . '" width="' . $bar_w . '" height="22" rx="6" fill="' . esc_attr( $b['color'] ) . '"/>'
			. '<text x="280" y="' . ( $y + 15 ) . '" font-size="11" font-weight="700" fill="#174a2b">' . (int) $b['n'] . ' (' . $pct . '%)</text>';
		$y += 40;
	}
	return '<svg class="st-svg-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Quiz score distribution across all learner attempts">' . $svg . '</svg>';
}

/** Charts for the staff overview, drawn from st_report() figures only (CSS and inline SVG, no JS). */
function st_staff_charts( $s, $rows = array(), $modules = array() ) {
	$mods = (array) $s['mod'];
	if ( ! $mods || ! $s['enrolled'] ) {
		return '';
	}
	$pct = function ( $v ) {
		return max( 0, min( 100, (int) round( (float) $v ) ) );
	};
	$comp_pct = $s['enrolled'] ? $pct( 100 * $s['completed'] / $s['enrolled'] ) : 0;
	$avg_pct  = $pct( $s['avg'] );

	$out  = '<div class="st-donuts">';
	$out .= '<figure class="st-chart st-donut-card">' . st_donut( $comp_pct, 'Completion rate' )
		. '<figcaption class="st-donut-meta"><h3>Completion rate</h3><p>' . (int) $s['completed'] . ' of ' . (int) $s['enrolled'] . ' enrolled learners passed all four modules</p></figcaption></figure>';
	$out .= '<figure class="st-chart st-donut-card">' . st_donut( $avg_pct, 'Average learner progress' )
		. '<figcaption class="st-donut-meta"><h3>Average learner progress</h3><p>Lessons complete, quizzes passed and assignments passed, averaged over all ' . (int) $s['enrolled'] . ' enrolled learners</p></figcaption></figure>';
	$out .= '</div>';

	$out .= '<div class="st-charts">';

	$out .= '<figure class="st-chart"><figcaption><h3>Module completion rates</h3><p>Share of enrolled learners who passed everything in each module</p></figcaption><ul class="st-hbars">';
	foreach ( $mods as $m ) {
		$v    = $pct( $m['done_rate'] );
		$out .= '<li><span class="st-hbars__label">Module ' . (int) $m['n'] . '</span><span class="st-hbars__val">' . $v . '%</span><span class="st-hbars__track" aria-hidden="true"><span style="width:' . $v . '%"></span></span></li>';
	}
	$out .= '</ul></figure>';

	$out .= '<figure class="st-chart"><figcaption><h3>Quiz score distribution</h3><p>Best quiz scores across all modules and learners</p></figcaption>' . st_svg_quiz_dist( $rows, $modules ) . '</figure>';

	$out .= '<figure class="st-chart"><figcaption><h3>Time spent per module</h3><p>Average active minutes per learner and total minutes across the cohort</p></figcaption>' . st_svg_bars( $mods, $rows ) . '</figure>';

	$pass_seen = array_filter( array_column( $mods, 'pass' ), 'is_numeric' );
	$out      .= '<figure class="st-chart"><figcaption><h3>Quiz scores by module</h3><p>Best attempt per learner, averaged per module' . ( $pass_seen ? '. The gold line marks the pass mark.' : '' ) . '</p></figcaption><ul class="st-hbars st-hbars--quiz">';
	foreach ( $mods as $m ) {
		$has  = null !== $m['avg_quiz'];
		$v    = $has ? $pct( $m['avg_quiz'] ) : 0;
		$pass = is_numeric( $m['pass'] ) ? $pct( $m['pass'] ) : null;
		$ok   = $has && ( null === $pass || $v >= $pass );
		$out .= '<li><span class="st-hbars__label">Module ' . (int) $m['n'] . '</span><span class="st-hbars__val">' . ( $has ? $v . '%' : 'No attempts yet' ) . '</span><span class="st-hbars__track" aria-hidden="true"><span class="' . ( $ok ? '' : 'is-below' ) . '" style="width:' . $v . '%"></span>' . ( null !== $pass ? '<i class="st-passline" style="left:' . $pass . '%"></i>' : '' ) . '</span></li>';
	}
	$out .= '</ul>' . ( $pass_seen ? '<p class="st-chart__key"><i class="st-passkey"></i> Pass mark ' . (int) max( $pass_seen ) . '%</p>' : '' ) . '</figure>';

	$a     = $s['assess'];
	$parts = array( 'Awaiting review' => $a['awaiting'], 'Passed' => $a['passed'], 'Resubmission required' => $a['resubmit'] );
	$cls   = array( 'st-kwait', 'st-kpass', 'st-kredo' );
	if ( $a['marked'] ) {
		$parts['Marked'] = $a['marked'];
		$cls[]           = 'st-k2';
	}
	$out .= '<figure class="st-chart"><figcaption><h3>Assignment submissions</h3><p>Latest submission status for each learner and module</p></figcaption>' . st_stack_chart( $parts, $cls, 'assignment', 'assignments' ) . '</figure>';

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

/** Why staff should look at this learner now, most pressing first. Null when all is well. */
function st_attention( $r ) {
	if ( $r['waiting'] > 0 ) {
		return array( 'text' => 1 === $r['waiting'] ? 'Sent an assignment for you to mark' : 'Sent ' . (int) $r['waiting'] . ' assignments for you to mark', 'cta' => 'Mark', 'href' => '#st-sub-' . $r['to_mark'], 'urgent' => 2 );
	}
	if ( $r['percent'] >= 100 ) {
		return $r['record'] ? null : array( 'text' => 'Passed everything. Confirm the completion record', 'cta' => 'Open', 'href' => '#st-learner-' . $r['user']->ID, 'urgent' => 1 );
	}
	$see  = array( 'cta' => 'Open', 'href' => '#st-learner-' . $r['user']->ID, 'urgent' => 1 );
	$days = $r['last'] ? (int) floor( ( time() - $r['last'] ) / DAY_IN_SECONDS ) : 0;
	foreach ( $r['items'] as $it ) {
		if ( 'failed' === $it['state'] ) {
			return $see + array( 'text' => 'Has not passed the Module ' . (int) $it['module'] . ' quiz yet, best score ' . (int) $it['score'] . '%' );
		}
	}
	if ( $days >= 7 ) {
		return $see + array( 'text' => ( $r['started'] ? 'Nothing done for ' : 'Has not started, enrolled for ' ) . $days . ' days' );
	}
	$see['urgent'] = 0;
	if ( in_array( 'resubmit', $r['assess'], true ) ) {
		return $see + array( 'text' => 'Must send an assignment again' );
	}
	return $r['started'] ? null : $see + array( 'text' => 'Enrolled, has not started yet' );
}

/** "Module 3 quiz" for the next thing a learner has to do. */
function st_step_name( $it ) {
	$names = array( 'lessons' => 'lesson', 'quizzes' => 'quiz', 'assignments' => 'assignment' );
	return $it ? 'Module ' . (int) $it['module'] . ' ' . $names[ $it['type'] ] : '';
}

/** Buttons under a learner: remind them, or give a new password. */
function st_learner_actions( $r, $post_url ) {
	$u   = $r['user'];
	$out = '';
	if ( $r['next'] ) {
		$text = 'Hello ' . $u->first_name . ', this is Meno SAFE TRADE. ' . ( $r['started'] ? 'You have done ' . (int) $r['done'] . ' of ' . (int) $r['total'] . ' activities. ' : '' ) . 'Your next step is the ' . st_step_name( $r['next'] ) . ":\n" . st_step_url( $r['next'] );
		$out .= st_whatsapp( $u, $text, 'Remind on WhatsApp' );
	}
	$out .= st_record_action( $r, $post_url );
	if ( current_user_can( 'st_enrol_learners' ) ) {
		$out .= '<form method="post" action="' . esc_url( $post_url ) . '" data-ask="' . esc_attr( 'Give ' . $u->first_name . ' a new password? The old one stops working.' ) . '"><input type="hidden" name="action" value="st_new_password"><input type="hidden" name="learner" value="' . (int) $u->ID . '">' . wp_nonce_field( 'st_new_password_' . $u->ID, 'st_nonce', false, false ) . '<button type="submit" class="st-btn st-btn--light">New password</button></form>'
			. '<details class="st-number"><summary>' . ( $r['phone'] ? 'Edit number' : 'Add a number' ) . '</summary><form method="post" action="' . esc_url( $post_url ) . '"><input type="hidden" name="action" value="st_number"><input type="hidden" name="learner" value="' . (int) $u->ID . '">' . wp_nonce_field( 'st_number_' . $u->ID, 'st_nonce', false, false ) . '<label>Cellphone number <input type="tel" name="phone" autocomplete="off" placeholder="081 123 4567" value="' . esc_attr( st_phone_show( $r['phone'] ) ) . '" required></label><button type="submit" class="st-btn">Save number</button></form></details>';
	}
	return $out ? '<div class="st-learner-card__do">' . $out . '</div>' : '';
}

/** One submission: photos, note and the form to mark it. */
function st_submission_card( $sub, $post_url ) {
	$lid    = (int) get_post_meta( $sub->ID, '_st_lesson', true );
	$total  = (int) get_post_meta( $lid, '_st_total_marks', true );
	$total  = $total ? $total : 10;
	$pass   = (int) get_post_meta( $lid, '_st_pass_marks', true );
	$done   = 'graded' === get_post_meta( $sub->ID, '_st_status', true );
	$author = get_userdata( $sub->post_author );
	$note   = get_post_meta( $sub->ID, '_st_note', true );
	$cls    = 'st-sub is-' . ( $done ? 'graded' : 'waiting' ) . ' is-' . st_assessment( $sub )['key'];
	$biz    = (string) get_user_meta( (int) $sub->post_author, '_st_business', true );
	$points = st_marking_points( $lid );
	$head   = '<strong>' . esc_html( $author ? $author->display_name : 'Learner' ) . '</strong> ' . st_status_badge( $sub ) . '<br><span class="st-small">' . ( $biz ? '<span class="st-sub__biz">' . esc_html( $biz ) . '</span><br>' : '' ) . esc_html( get_the_title( $lid ) ) . '<br>Sent ' . esc_html( get_the_date( 'j M Y, H:i', $sub ) ) . '</span>';
	$body   = st_sub_files_html( $sub->ID ) . ( $note ? '<p class="st-note">&#8220;' . esc_html( $note ) . '&#8221;</p>' : '' );
	if ( current_user_can( 'st_grade_assignments' ) ) {
		$body .= '<form method="post" action="' . esc_url( $post_url ) . '" class="st-grade"><input type="hidden" name="action" value="st_grade"><input type="hidden" name="sub" value="' . (int) $sub->ID . '">' . wp_nonce_field( 'st_grade_' . $sub->ID, 'st_nonce', false, false )
			. ( $points ? '<div class="st-points"><strong>Marking points</strong><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $points ) ) . '</li></ul></div>' : '' )
			. '<label>Marks out of ' . $total . ( $pass ? ' <span class="st-small">(' . $pass . ' or more passes)</span>' : '' ) . ' <input type="number" inputmode="numeric" name="marks" data-pass="' . $pass . '" min="0" max="' . $total . '" value="' . esc_attr( get_post_meta( $sub->ID, '_st_marks', true ) ) . '" required></label>'
			. '<label>Feedback for the learner <span class="st-small st-need" hidden>Needed below ' . $pass . ' marks: say what to do better.</span> <textarea name="feedback" rows="3">' . esc_textarea( get_post_meta( $sub->ID, '_st_feedback', true ) ) . '</textarea></label>'
			. '<button type="submit" class="st-btn">' . ( $done ? 'Update mark' : 'Save mark' ) . '</button></form>';
	}
	if ( $done ) {
		return '<details class="' . esc_attr( $cls ) . '" id="st-sub-' . (int) $sub->ID . '"><summary><span>' . $head . '</span></summary><div class="st-sub__body">' . $body . '</div></details>';
	}
	return '<article class="' . esc_attr( $cls ) . '" id="st-sub-' . (int) $sub->ID . '"><header>' . $head . '</header>' . $body . '</article>';
}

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
	<?php
	$all_q = array();
	$in_prog = 0;
	$not_started = 0;
	$needs_att = array();
	foreach ( $rep['rows'] as $r ) {
		if ( $r['started'] && $r['percent'] < 100 ) {
			++$in_prog;
		} elseif ( ! $r['started'] ) {
			++$not_started;
		}
		foreach ( $r['quiz'] as $q ) {
			if ( null !== $q ) {
				$all_q[] = (int) $q;
			}
		}
		$why = st_attention( $r );
		if ( $why ) {
			$needs_att[] = $why + array( 'name' => $r['user']->display_name );
		}
	}
	usort( $needs_att, function ( $a, $b ) { return $b['urgent'] <=> $a['urgent']; } );
	$cohort_avg_q = $all_q ? (int) round( array_sum( $all_q ) / count( $all_q ) ) : null;
	$subs         = st_submissions();
	$waiting      = array();
	$graded       = array();
	$mod_subs     = array();
	foreach ( $subs as $sub ) {
		$lid = (int) get_post_meta( $sub->ID, '_st_lesson', true );
		$tid = st_topic_of( $lid );
		$mod_subs[ $tid ] = ( $mod_subs[ $tid ] ?? 0 ) + 1;
		if ( 'submitted' !== get_post_meta( $sub->ID, '_st_status', true ) ) {
			$graded[] = $sub;
		} else {
			$waiting[] = $sub;
		}
	}
	$mod_tot_mins = array();
	foreach ( $rep['modules'] as $m ) {
		$mn = (int) $m['n'];
		$ts = 0;
		foreach ( $rep['rows'] as $r ) {
			$ts += (int) ( $r['time'][ $mn ] ?? 0 );
		}
		$mod_tot_mins[ $mn ] = st_minutes( $ts );
	}
	?>
	<?php echo st_staff_said(); // phpcs:ignore ?>
	<nav class="st-tabs" aria-label="Staff area sections"><a href="#st-overview">Overview</a><a href="#st-assignments">To mark<?php echo $waiting ? ' <b>' . count( $waiting ) . '</b>' : ''; ?></a><a href="#st-learners">Learners</a><a href="#st-enrol">Enrol</a><a href="#st-exports">Reports</a></nav>

	<section id="st-overview"><h2>Overview</h2>
	<div class="st-insights-grid">
		<div class="st-insight-card">
			<h3>Needs attention</h3>
			<?php if ( ! $needs_att ) : ?>
			<p class="st-small">All learners are on track and everything is marked.</p>
			<?php else : ?>
			<ul class="st-attention-list">
			<?php foreach ( array_slice( $needs_att, 0, 6 ) as $na ) : ?>
				<li><a class="st-attention-item<?php echo $na['urgent'] > 1 ? '' : ' is-mild'; ?>" href="<?php echo esc_attr( $na['href'] ); ?>"><span class="st-attention-item__text"><strong><?php echo esc_html( $na['name'] ); ?></strong><span><?php echo esc_html( $na['text'] ); ?></span></span><b><?php echo esc_html( $na['cta'] ); ?></b></a></li>
			<?php endforeach; ?>
			</ul>
			<?php if ( count( $needs_att ) > 6 ) : ?><p><a class="st-btn st-btn--light" href="#st-learners" data-filter="attention">See all <?php echo count( $needs_att ); ?></a></p><?php endif; ?>
			<?php endif; ?>
		</div>
		<div class="st-insight-card st-insight-card--feed">
			<h3>Recent activity</h3>
			<span class="st-small">Latest assignments sent, Windhoek time</span>
			<?php if ( ! $subs ) : ?>
			<p class="st-small">No learner submissions recorded yet.</p>
			<?php else : ?>
			<ul class="st-feed-list">
			<?php foreach ( array_slice( $subs, 0, 5 ) as $sub ) :
				$au  = get_userdata( $sub->post_author );
				$lid = (int) get_post_meta( $sub->ID, '_st_lesson', true );
			?>
				<li class="st-feed-item">
					<div><strong><?php echo esc_html( $au ? $au->display_name : 'Learner' ); ?></strong> <?php echo st_status_badge( $sub ); // phpcs:ignore ?><span class="st-feed-item__meta"><?php echo esc_html( get_the_title( $lid ) ); ?></span></div>
					<span class="st-feed-item__time"><?php echo esc_html( get_the_date( 'j M, H:i', $sub ) ); ?></span>
				</li>
			<?php endforeach; ?>
			</ul>
			<?php endif; ?>
		</div>
	</div>

	<div class="st-kpis">
		<div class="st-kpi st-kpi--v2"><span class="st-kpi__n"><?php echo (int) $s['enrolled']; ?></span><span class="st-kpi__l">Enrolled: <?php echo (int) $s['completed']; ?> finished, <?php echo (int) $in_prog; ?> busy, <?php echo (int) $not_started; ?> not started</span></div>
		<div class="st-kpi st-kpi--v2"><span class="st-kpi__n"><?php echo $s['enrolled'] ? (int) round( 100 * $s['completed'] / $s['enrolled'] ) : 0; ?>%</span><span class="st-kpi__l">Completion rate</span></div>
		<div class="st-kpi st-kpi--v2"><span class="st-kpi__n<?php echo null === $cohort_avg_q ? ' is-text' : ''; ?>"><?php echo null === $cohort_avg_q ? 'No quizzes yet' : (int) $cohort_avg_q . '%'; ?></span><span class="st-kpi__l">Average quiz score</span></div>
		<a class="st-kpi st-kpi--v2<?php echo $s['waiting'] ? ' is-alert' : ''; ?>" href="#st-assignments"><span class="st-kpi__n"><?php echo (int) $s['waiting']; ?></span><span class="st-kpi__l">To mark, of <?php echo (int) $s['submitted']; ?> assignments sent</span></a>
	</div>
	<details class="st-more" open><summary>Charts and figures per module</summary>
	<script>if(matchMedia('(max-width:760px)').matches)document.currentScript.parentNode.open=false;</script>
	<?php echo st_staff_charts( $s, $rep['rows'], $rep['modules'] ); // phpcs:ignore ?>

	<h3 class="st-table-title">Module breakdown</h3>
	<div class="st-scroll"><table class="st-table"><thead><tr><th>Module</th><th>Completion rate</th><th>Average quiz score</th><th>Time spent per module</th><th>Assignment submissions</th></tr></thead><tbody>
	<?php foreach ( $s['mod'] as $n => $m ) :
		$mid = 0;
		foreach ( $rep['modules'] as $rm ) { if ( (int) $rm['n'] === (int) $n ) { $mid = (int) $rm['id']; break; } }
	?>
		<tr>
			<td><?php echo esc_html( $m['title'] ); ?></td>
			<td><?php echo st_progress( $m['done_rate'], $m['title'] ); // phpcs:ignore ?> <?php echo (int) $m['done_rate']; ?>%</td>
			<td><?php echo null === $m['avg_quiz'] ? 'No attempts yet' : (int) $m['avg_quiz'] . '%'; ?></td>
			<td><?php echo (int) ( $mod_tot_mins[ (int) $n ] ?? 0 ); ?> min total (<?php echo (int) $m['avg_time']; ?> min avg)</td>
			<td><?php echo (int) ( $mod_subs[ $mid ] ?? 0 ); ?> sent</td>
		</tr>
	<?php endforeach; ?>
	</tbody></table></div>
	</details>
	<p class="st-small">Demo data: all learner records on this site are fictional demo accounts with seeded activity. Time is counted only while a lesson or quiz page is open and in use.</p>
	</section>

	<section id="st-learners"><h2>Learners</h2>
	<div class="st-toolbar">
		<div class="st-filter" hidden>
			<label for="st-search">Find a learner</label>
			<input id="st-search" type="search" placeholder="Name or business">
			<label for="st-sort">Sort</label>
			<select id="st-sort" class="st-sort-select">
				<option value="attention">Attention first</option>
				<option value="progress-desc">Most progress</option>
				<option value="progress-asc">Least progress</option>
				<option value="name-asc">Name A to Z</option>
				<option value="active-desc">Recently active</option>
			</select>
			<span role="status"></span>
		</div>
		<div class="st-chips" role="group" aria-label="Filter learners">
			<button type="button" class="st-chip" data-filter="all" aria-pressed="true">All</button>
			<button type="button" class="st-chip" data-filter="attention" aria-pressed="false">Needs attention</button>
			<button type="button" class="st-chip" data-filter="progress" aria-pressed="false">In progress</button>
			<button type="button" class="st-chip" data-filter="completed" aria-pressed="false">Completed</button>
			<button type="button" class="st-chip" data-filter="not-started" aria-pressed="false">Not started</button>
		</div>
	</div>
	<div class="st-learner-cards">
	<?php foreach ( $rep['rows'] as $r ) :
		$biz      = $r['biz'];
		$why      = st_attention( $r );
		$att_flag = $why ? '1' : '0';
		$bucket   = $r['percent'] >= 100 ? 'completed' : ( $r['started'] ? 'progress' : 'not-started' );
	?>
		<details class="st-learner-card" id="st-learner-<?php echo (int) $r['user']->ID; ?>" data-name="<?php echo esc_attr( strtolower( $r['user']->display_name ) ); ?>" data-search="<?php echo esc_attr( strtolower( $r['user']->display_name . ' ' . $biz ) ); ?>" data-pct="<?php echo (int) $r['percent']; ?>" data-last="<?php echo (int) $r['last']; ?>" data-att="<?php echo $att_flag; ?>" data-bucket="<?php echo esc_attr( $bucket ); ?>">
			<summary>
				<span class="st-learner-card__head"><strong><?php echo esc_html( $r['user']->display_name ); ?></strong><span class="st-learner-card__pct"><?php echo (int) $r['percent']; ?>%</span></span>
				<?php if ( $biz ) : ?><span class="st-learner-card__biz"><?php echo esc_html( $biz ); ?></span><?php endif; ?>
				<?php echo st_progress( $r['percent'], 'Progress' ); // phpcs:ignore ?>
				<span class="st-learner-card__now<?php echo $why ? ' is-att' : ''; ?>"><?php echo esc_html( $why ? $why['text'] : ( $r['next'] ? 'Next: ' . st_step_name( $r['next'] ) : ( $r['percent'] >= 100 ? 'Finished the course' : 'Waiting for a mark' ) ) ); ?></span>
			</summary>
			<dl>
				<dt>Log in with</dt><dd><?php echo esc_html( st_login_name( $r['user'] ) ); ?></dd>
				<dt>Enrolled</dt><dd><?php echo esc_html( wp_date( 'j M', $r['enrolled'] ) ); ?></dd>
				<dt>Last active</dt><dd><?php echo $r['last'] ? esc_html( wp_date( 'j M, H:i', $r['last'] ) ) : 'Not yet'; ?></dd>
				<dt>Assignments</dt><dd><?php echo (int) $r['sub']; ?> sent, <?php echo (int) $r['passed']['assignments']; ?> passed<?php echo $r['waiting'] ? ', ' . (int) $r['waiting'] . ' to mark' : ''; ?></dd>
			<?php foreach ( $rep['modules'] as $m ) :
				$n = (int) $m['n'];
				?>
				<dt>Module <?php echo $n; ?></dt><dd><?php echo null === ( $r['quiz'][ $n ] ?? null ) ? 'Quiz not taken' : 'Quiz ' . (int) $r['quiz'][ $n ] . '%'; ?>, <?php echo (int) st_minutes( $r['time'][ $n ] ?? 0 ); ?> min</dd>
			<?php endforeach; ?>
			</dl>
			<?php echo st_learner_actions( $r, $post_url ); // phpcs:ignore ?>
		</details>
	<?php endforeach; ?>
	</div>
	<div class="st-scroll st-learners-table-wrap" tabindex="0" role="region" aria-label="Learner results"><table class="st-table st-table--learners"><thead><tr><th>Learner</th><th>Enrolled</th><th>Progress</th>
	<?php foreach ( $rep['modules'] as $m ) : ?><th>M<?php echo (int) $m['n']; ?> time</th><?php endforeach; ?>
	<?php foreach ( $rep['modules'] as $m ) : ?><th>M<?php echo (int) $m['n']; ?> quiz</th><?php endforeach; ?>
	<th>Assignments</th><th>Last active</th></tr></thead><tbody>
	<?php foreach ( $rep['rows'] as $r ) :
		$biz      = $r['biz'];
		$why      = st_attention( $r );
		$att_flag = $why ? '1' : '0';
		$bucket   = $r['percent'] >= 100 ? 'completed' : ( $r['started'] ? 'progress' : 'not-started' );
	?>
		<tr data-name="<?php echo esc_attr( strtolower( $r['user']->display_name ) ); ?>" data-search="<?php echo esc_attr( strtolower( $r['user']->display_name . ' ' . $biz ) ); ?>" data-pct="<?php echo (int) $r['percent']; ?>" data-last="<?php echo (int) $r['last']; ?>" data-att="<?php echo $att_flag; ?>" data-bucket="<?php echo esc_attr( $bucket ); ?>">
		<td><a href="#st-learner-<?php echo (int) $r['user']->ID; ?>"><strong><?php echo esc_html( $r['user']->display_name ); ?></strong></a><br><span class="st-small"><?php echo esc_html( $biz ); ?></span></td>
		<td><?php echo esc_html( wp_date( 'j M', $r['enrolled'] ) ); ?></td>
		<td><span class="st-bar"><span style="width:<?php echo (int) $r['percent']; ?>%"></span></span> <?php echo (int) $r['percent']; ?>%</td>
		<?php foreach ( $rep['modules'] as $m ) : ?><td><?php echo (int) st_minutes( $r['time'][ $m['n'] ] ?? 0 ); ?> min</td><?php endforeach; ?>
		<?php foreach ( $rep['modules'] as $m ) : $q = $r['quiz'][ $m['n'] ] ?? null; ?><td><?php echo null === $q ? '<span class="st-small">not yet</span>' : (int) $q . '%'; ?></td><?php endforeach; ?>
		<td><?php echo (int) $r['sub']; ?> sent, <?php echo (int) $r['passed']['assignments']; ?> passed<?php echo $r['waiting'] ? ', ' . (int) $r['waiting'] . ' to mark' : ''; ?></td>
		<td><?php echo $r['last'] ? esc_html( wp_date( 'j M H:i', $r['last'] ) ) : '<span class="st-small">not yet</span>'; ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody></table></div>
	<p class="st-small">All times are Windhoek time.</p>
	<script>
	(() => {
		const section = document.getElementById('st-learners');
		const filter = section.querySelector('.st-filter');
		const search = filter.querySelector('input');
		const sortSel = filter.querySelector('#st-sort');
		const chips = Array.from(section.querySelectorAll('.st-chip'));
		const tbody = section.querySelector('tbody');
		const cardWrap = section.querySelector('.st-learner-cards');
		const rows = Array.from(tbody.querySelectorAll('tr'));
		const cards = Array.from(cardWrap.querySelectorAll('.st-learner-card'));
		let activeChip = 'all';

		function matches(el, q) {
			if (q && !(el.dataset.search || '').includes(q)) return false;
			if (activeChip === 'attention') return el.dataset.att === '1';
			if (activeChip !== 'all') return el.dataset.bucket === activeChip;
			return true;
		}
		function cmp(a, b, mode) {
			if (mode === 'attention' && a.dataset.att !== b.dataset.att) return (+b.dataset.att) - (+a.dataset.att);
			if (mode === 'attention') return (+a.dataset.pct) - (+b.dataset.pct);
			if (mode === 'progress-asc') return (+a.dataset.pct) - (+b.dataset.pct);
			if (mode === 'name-asc') return (a.dataset.name || '').localeCompare(b.dataset.name || '');
			if (mode === 'active-desc') return (+b.dataset.last) - (+a.dataset.last);
			return (+b.dataset.pct) - (+a.dataset.pct);
		}
		function update() {
			const q = search.value.trim().toLowerCase();
			const mode = sortSel.value;
			rows.sort((a, b) => cmp(a, b, mode));
			cards.sort((a, b) => cmp(a, b, mode));
			let count = 0;
			for (const r of rows) { r.hidden = !matches(r, q); if (!r.hidden) count++; tbody.appendChild(r); }
			for (const c of cards) { c.hidden = !matches(c, q); cardWrap.appendChild(c); }
			filter.querySelector('[role=status]').textContent = count ? count + ' of ' + rows.length + ' shown' : 'No matching learners';
		}
		filter.hidden = false;
		search.addEventListener('input', update);
		sortSel.addEventListener('change', update);
		for (const ch of chips) {
			ch.addEventListener('click', () => {
				activeChip = ch.dataset.filter;
				chips.forEach(x => x.setAttribute('aria-pressed', String(x === ch)));
				update();
			});
		}
		// "See all" on the overview opens this list with the filter already on.
		document.querySelector('.st-staff').addEventListener('click', e => {
			const a = e.target.closest('a[data-filter]');
			if (a) section.querySelector('.st-chip[data-filter="' + a.dataset.filter + '"]').click();
		});
		update();
	})();
	</script>
	</section>

	<section id="st-assignments"><h2>Assignments</h2>
	<?php if ( ! $subs ) : ?><p>No submissions yet.</p><?php else : ?>
	<h3 class="st-sub-heading">Waiting for a mark (<?php echo count( $waiting ); ?>)</h3>
	<?php if ( ! $waiting ) : ?><p class="st-small">Everything is marked.</p><?php else : ?>
	<div class="st-subs"><?php foreach ( array_reverse( $waiting ) as $sub ) { echo st_submission_card( $sub, $post_url ); } // phpcs:ignore ?></div>
	<?php endif; ?>
	<?php if ( $graded ) : ?>
	<h3 class="st-sub-heading">Marked (<?php echo count( $graded ); ?>)</h3>
	<div class="st-subs"><?php foreach ( $graded as $sub ) { echo st_submission_card( $sub, $post_url ); } // phpcs:ignore ?></div>
	<?php endif; ?>
	<?php endif; ?>
	</section>

	<section id="st-enrol"><h2>Enrol a learner</h2>
	<?php
	$typed = get_transient( st_mine( 'st_typed_' ) );
	$typed = is_array( $typed ) ? $typed : array();
	delete_transient( st_mine( 'st_typed_' ) );
	$val = function ( $k ) use ( $typed ) { return esc_attr( $typed[ $k ] ?? '' ); };
	?>
	<p>Give a cellphone number, an email address, or both. The learner logs in with it. You get a password to send to them.</p>
	<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="st-form-grid">
		<input type="hidden" name="action" value="st_enrol"><?php wp_nonce_field( 'st_enrol', 'st_nonce' ); ?>
		<label>First name <input type="text" name="first" autocomplete="off" autocapitalize="words" value="<?php echo $val( 'first' ); // phpcs:ignore ?>"></label>
		<label>Last name <input type="text" name="last" autocomplete="off" autocapitalize="words" value="<?php echo $val( 'last' ); // phpcs:ignore ?>"></label>
		<label>Cellphone number <input type="tel" name="phone" autocomplete="off" placeholder="081 123 4567" value="<?php echo $val( 'phone' ); // phpcs:ignore ?>"></label>
		<label>Email address <span class="st-small">(if they have one)</span> <input type="email" name="email" autocomplete="off" value="<?php echo $val( 'email' ); // phpcs:ignore ?>"></label>
		<label>Business name <input type="text" name="business" autocomplete="off" autocapitalize="words" value="<?php echo $val( 'business' ); // phpcs:ignore ?>"></label>
		<p><button type="submit" class="st-btn">Enrol learner</button></p>
	</form>
	</section>

	<section id="st-exports"><h2>Reports</h2>
	<div class="st-export-row">
	<form method="post" action="<?php echo esc_url( $post_url ); ?>"><input type="hidden" name="action" value="st_export_csv"><?php wp_nonce_field( 'st_export_csv', 'st_nonce' ); ?><button type="submit" class="st-btn">Download progress report (CSV)</button></form>
	<form method="post" action="<?php echo esc_url( $post_url ); ?>"><input type="hidden" name="action" value="st_export_materials"><?php wp_nonce_field( 'st_export_materials', 'st_nonce' ); ?><button type="submit" class="st-btn st-btn--light">Download course materials (ZIP)</button></form>
	</div>
	<p class="st-small">The CSV opens in Excel, Google Sheets or LibreOffice: one row per learner with enrolment, progress, completion, time per module, best quiz score per module and assignment status. The ZIP holds every lesson as a web page, quiz questions as spreadsheets, worksheets, videos and caption files, ready to share with STREAMING.</p>
	<?php if ( current_user_can( 'st_view_staff_training' ) ) : ?><p><a class="st-btn st-btn--light" href="<?php echo esc_url( home_url( '/staff-training/' ) ); ?>">Watch the staff training videos</a></p><?php endif; ?>
	</section>
    <script>
    (() => {
        const staff = document.currentScript.closest('.st-staff');
        const links = [...staff.querySelectorAll('.st-tabs a')];
        function showSection(jump) {
            // A hash can name a tab, or one learner or assignment inside a tab.
            const id = /^#st-[\w-]+$/.test(location.hash) ? location.hash : '';
            const target = id ? staff.querySelector(id) : null;
            const open = (target && target.closest('section')) || staff.querySelector(links[0].hash);
            for (const link of links) {
                const section = staff.querySelector(link.hash);
                section.hidden = section !== open;
                if (section === open) link.setAttribute('aria-current', 'location');
                else link.removeAttribute('aria-current');
            }
            if (target && target !== open) {
                if (target.tagName === 'DETAILS') target.open = true;
                // Wide screens show the table and, above it, only the learner that was opened.
                if (target.matches('.st-learner-card') && matchMedia('(min-width:761px)').matches) staff.querySelectorAll('.st-learner-card[open]').forEach(c => { c.open = c === target; });
                requestAnimationFrame(() => target.scrollIntoView());
            } else if (jump === true && staff.getBoundingClientRect().top < 0) {
                staff.scrollIntoView();
            }
        }
        // Share sheet on phones (WhatsApp, SMS and so on), copy everywhere else.
        staff.addEventListener('click', async e => {
            const b = e.target.closest('[data-share]');
            if (!b) return;
            const text = b.dataset.share, was = b.textContent;
            try {
                if (!navigator.share) throw 0;
                await navigator.share({text});
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                try { await navigator.clipboard.writeText(text); }
                catch (no) {
                    const t = document.createElement('textarea');
                    t.value = text; b.after(t); t.select(); document.execCommand('copy'); t.remove();
                }
                b.textContent = 'Copied. Paste it in a message';
                setTimeout(() => { b.textContent = was; }, 4000);
            }
        });
        staff.addEventListener('submit', e => {
            const ask = e.target.dataset.ask;
            if (ask && !confirm(ask)) e.preventDefault();
        });
        // Below the pass mark the learner has to know what to do better, so feedback is needed.
        staff.querySelectorAll('.st-grade').forEach(f => {
            const need = () => { const m = f.marks, low = m.value !== '' && +m.value < +m.dataset.pass; f.feedback.required = low; f.querySelector('.st-need').hidden = !low; };
            f.addEventListener('input', need); need();
        });
        const said = staff.querySelector('.st-said');
        showSection();
        if (said) {
            // The address names a tab, so the browser scrolls down to it. Bring the message back into view.
            const up = () => requestAnimationFrame(() => scrollTo(0, 0));
            up();
            window.addEventListener('load', () => { up(); setTimeout(up, 120); });
        }
        window.addEventListener('hashchange', () => showSection(true));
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

// Lessons stay light like the rest of the site. A phone in dark mode otherwise jumps between white and black pages, and light reads better outdoors.
add_filter( 'language_attributes', function ( $a ) { return str_replace( 'data-tutor-theme="system"', 'data-tutor-theme="light"', $a ); }, 9999 );
