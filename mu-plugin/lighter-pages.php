<?php
/**
 * Plugin Name: SAFE TRADE Lighter Pages
 * Description: Keeps the learner pages small for phones on prepaid data. Sends only the CSS a page can use, leaves out scripts the learner pages never call and loads the menu script on first use. Tutor LMS and Astra files are never edited.
 * Author: Cantex Digital Marketing Solutions
 * Version: 1.0
 *
 * To switch all of this off while looking into a problem, add to wp-config.php:
 *     define( 'ST_LIGHT_PAGES', false );
 */

defined( 'ABSPATH' ) || exit;

/** Pages this file works on: every learner and staff page, for everyone except administrators (they keep the full WordPress tools). */
function st_light_on() {
	static $on = null;
	if ( null !== $on ) {
		return $on;
	}
	if ( defined( 'ST_LIGHT_PAGES' ) && ! ST_LIGHT_PAGES ) {
		$on = false;
		return $on;
	}
	if ( is_admin() || is_feed() || is_embed() || is_customize_preview() || ! function_exists( 'tutor' ) || current_user_can( 'manage_options' ) || current_user_can( tutor()->instructor_role ) ) {
		$on = false;
		return $on;
	}
	$on = is_page() || is_front_page() || is_singular( array( tutor()->course_post_type, tutor()->lesson_post_type, tutor()->quiz_post_type ) );
	return $on;
}

function st_light_is_dashboard() {
	return function_exists( 'tutor_utils' ) && is_page( (int) tutor_utils()->get_option( 'tutor_dashboard_page_id' ) );
}

/** The dashboard front page. Other dashboard pages (settings, quiz attempts and so on) load extra Tutor widgets. */
function st_light_is_plain_dashboard() {
	return st_light_is_dashboard() && ! get_query_var( 'tutor_dashboard_page' );
}

/* =========================================================================
 * 1. Scripts the learner pages do not need
 * ====================================================================== */

// Priority 2: Tutor asks for the editor while scripts are being enqueued, so this has to be decided before that.
add_action(
	'wp',
	function () {
		if ( ! st_light_on() ) {
			return;
		}
		if ( is_singular( tutor()->course_post_type ) ) {
			// The question box is a plain text box. Tutor's own script reads it when TinyMCE is not there.
			add_filter( 'user_can_richedit', '__return_false' );
			add_filter( 'wp_editor_settings', function ( $s ) { return array_merge( $s, array( 'quicktags' => false, 'tinymce' => false, 'media_buttons' => false ) ); } );
			remove_action( 'wp_enqueue_editor', 'wp_enqueue_media' );
		}
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! st_light_on() ) {
			return;
		}
		// Tutor uses wp.date only to show a time in the visitor's own time zone. That took 206 KB (date plus moment).
		wp_deregister_script( 'wp-date' );
		wp_register_script( 'wp-date', false, array(), '1', true );
		wp_add_inline_script( 'wp-date', st_light_date_script() );

		// The site is in English, so there is nothing to translate: 11 KB of translation code becomes 1 KB.
		if ( 0 === strpos( determine_locale(), 'en' ) ) {
			wp_deregister_script( 'wp-i18n' );
			wp_register_script( 'wp-i18n', false, array(), '1', true );
			wp_add_inline_script( 'wp-i18n', st_light_i18n_script() );
		}

		if ( is_singular( tutor()->course_post_type ) ) {
			// Drag and drop and the editor are for course builders. The share button is hidden by the theme CSS.
			foreach ( array( 'editor', 'quicktags', 'wp-tinymce', 'wplink', 'media-upload', 'thickbox', 'jquery-ui-sortable', 'jquery-touch-punch', 'jquery-ui-autocomplete', 'tutor-social-share' ) as $h ) {
				wp_dequeue_script( $h );
			}
			// Tutor's course script mentions jQuery UI and React while loading but only uses them to build courses and pick dates.
			foreach ( array( 'tutor-script', 'tutor-frontend' ) as $h ) {
				if ( isset( wp_scripts()->registered[ $h ] ) ) {
					wp_scripts()->registered[ $h ]->deps = array_diff( wp_scripts()->registered[ $h ]->deps, array( 'wp-element' ) );
				}
			}
			wp_add_inline_script(
				'tutor-script',
				'(function($){if(!$.ui){$.ui={mouse:function(){}};$.ui.mouse.prototype={_mouseInit:function(){},_mouseDestroy:function(){}};}'
				. '["sortable","draggable","droppable"].forEach(function(n){if(!$.fn[n])$.fn[n]=function(){return this;};});'
				. 'if(!window.React){window.React=new Proxy({__SECRET_INTERNALS_DO_NOT_USE_OR_YOU_WILL_BE_FIRED:{ReactCurrentOwner:{}}},{get:function(t,k){return k in t||k==="__esModule"?t[k]:function(){return{};};}});window.ReactDOM={};}})(jQuery);',
				'before'
			);
			wp_dequeue_style( 'editor-buttons' );
			wp_dequeue_style( 'thickbox' );
			// wp_enqueue_editor() prints TinyMCE from the footer whether or not a box on the page uses it.
			if ( class_exists( '_WP_Editors', false ) ) {
				remove_action( 'wp_print_footer_scripts', array( '_WP_Editors', 'force_uncompressed_tinymce' ), 1 );
				remove_action( 'wp_print_footer_scripts', array( '_WP_Editors', 'editor_js' ), 50 );
				remove_action( 'wp_print_footer_scripts', array( '_WP_Editors', 'enqueue_scripts' ), 1 );
				remove_action( 'wp_print_footer_scripts', array( '_WP_Editors', 'print_default_editor_scripts' ), 45 );
			}
		}
	},
	10000
);

// Tutor prints its list of paid add ons (about 8 KB of text) into every page. Learner pages never read it.
add_filter(
	'tutor_localize_data',
	function ( $data ) {
		if ( ! is_admin() && ! wp_doing_ajax() && did_action( 'wp' ) && st_light_on() && is_array( $data ) ) {
			$data['addons_data'] = array();
		}
		return $data;
	},
	99
);

/** A small stand in for wp.i18n on an English site: returns the text it is given and fills in %s and %d. */
function st_light_i18n_script() {
	return <<<'JS'
(function(){
function same(t){return t;}
function many(one,more,n){return n===1?one:more;}
function sprintf(f){var a=arguments,i=0;if(Array.isArray(a[1]))a=[f].concat(a[1]);
	return String(f).replace(/%(?:(\d+)\$)?([%sdf])/g,function(all,pos,c){if(c==="%")return"%";var v=a[pos?+pos:++i];return c==="d"?String(parseInt(v,10)):c==="f"?String(parseFloat(v)):String(v);});}
window.wp=window.wp||{};
wp.i18n={__:same,_x:same,_n:many,_nx:many,sprintf:sprintf,isRTL:function(){return document.documentElement.dir==="rtl";},hasTranslation:function(){return false;},setLocaleData:function(){},addLocaleData:function(){},getLocaleData:function(){return{};},resetLocaleData:function(){},subscribe:function(){return function(){};}};
})();
JS;
}

/** A small stand in for the parts of wp.date that Tutor calls. Same PHP style format letters. */
function st_light_date_script() {
	return <<<'JS'
(function(){
var settings={formats:{date:"j F Y",time:"H:i"},timezone:{}};
var pad=function(n){return(n<10?"0":"")+n;};
function format(f,value,tz){
	var d=value instanceof Date?value:(value?new Date(value):new Date());
	if(typeof tz!=="string"||!tz)tz=settings.timezone&&settings.timezone.string||undefined;
	function parts(o){o.timeZone=tz;try{return new Intl.DateTimeFormat("en-US",o).formatToParts(d);}catch(e){delete o.timeZone;return new Intl.DateTimeFormat("en-US",o).formatToParts(d);}}
	function get(o,t){var p=parts(o);for(var i=0;i<p.length;i++)if(p[i].type===t)return p[i].value;return"";}
	var day=+get({day:"numeric"},"day"),mon=+get({month:"numeric"},"month"),hr=+get({hour:"2-digit",hourCycle:"h23"},"hour")%24;
	var min=+get({minute:"numeric"},"minute"),sec=+get({second:"numeric"},"second");
	var map={d:pad(day),j:day,l:get({weekday:"long"},"weekday"),D:get({weekday:"short"},"weekday"),S:day%10===1&&day!==11?"st":day%10===2&&day!==12?"nd":day%10===3&&day!==13?"rd":"th",
		F:get({month:"long"},"month"),M:get({month:"short"},"month"),m:pad(mon),n:mon,Y:get({year:"numeric"},"year"),
		H:pad(hr),G:hr,h:pad(hr%12||12),g:hr%12||12,i:pad(min),s:pad(sec),a:hr<12?"am":"pm",A:hr<12?"AM":"PM"};
	map.y=String(map.Y).slice(-2);
	return String(f).replace(/\\(.)|([A-Za-z])/g,function(all,esc,c){return esc?esc:(c in map?map[c]:c);});
}
window.wp=window.wp||{};
wp.date={format:format,date:format,dateI18n:format,getSettings:function(){return settings;},setSettings:function(s){settings=s||settings;}};
})();
JS;
}

/* =========================================================================
 * 2. Astra's menu script: loaded on the first tap, not on every page view
 * ====================================================================== */

add_filter(
	'script_loader_tag',
	function ( $tag, $handle, $src ) {
		if ( 'astra-theme-js' !== $handle || is_admin() || ! st_light_on() ) {
			return $tag;
		}
		// Keep the settings printed with the script, replace only the file itself. astLayoutWidthChanged is Astra's own
		// signal to set the menu up again, needed because the page's load event has already passed by then.
		$loader = '(function(s){var asked=0,ready=0,sel=".menu-toggle,.ast-menu-toggle";'
			. 'function load(){if(asked)return;asked=1;var e=document.createElement("script");e.src=s;e.onload=function(){ready=1;document.dispatchEvent(new Event("astLayoutWidthChanged"));document.dispatchEvent(new Event("st-menu-ready"));};e.onerror=function(){asked=0;};document.head.appendChild(e);}'
			. 'document.addEventListener("click",function(ev){if(ready)return;var b=ev.target.closest&&ev.target.closest(sel);if(!b)return;ev.preventDefault();ev.stopImmediatePropagation();'
			. 'document.addEventListener("st-menu-ready",function(){b.click();},{once:true});load();},true);'
			. '["touchstart","mouseover","focusin"].forEach(function(n){document.addEventListener(n,function(ev){if(ev.target.closest&&ev.target.closest(sel))load();},{passive:true,capture:true});});'
			. 'var up=document.getElementById("ast-scroll-top");if(up){addEventListener("scroll",function(){up.style.display=pageYOffset>300?"block":"none";},{passive:true});up.addEventListener("click",function(ev){ev.preventDefault();scrollTo({top:0,behavior:"smooth"});});}'
			. 'if(matchMedia("(min-width:922px)").matches)addEventListener("load",load);'
			. '})(' . wp_json_encode( $src ) . ');';
		return preg_replace( '#<script\b[^>]*\bsrc=[^>]*>\s*</script>#', '<script>' . addcslashes( $loader, '\\$' ) . '</script>', $tag );
	},
	10,
	3
);

/* =========================================================================
 * 3. Tutor's scripts without their developer comments
 * ====================================================================== */

/** Folder for the small copies: wp-content/uploads/st-light/. Safe to delete at any time, it is rebuilt. */
function st_light_dir() {
	static $dir = null;
	if ( null === $dir ) {
		$up  = wp_get_upload_dir();
		$dir = array( 'path' => $up['basedir'] . '/st-light/', 'url' => set_url_scheme( $up['baseurl'] ) . '/st-light/' );
		if ( ! empty( $up['error'] ) || ( ! is_dir( $dir['path'] ) && ! wp_mkdir_p( $dir['path'] ) ) ) {
			$dir = false;
		} elseif ( ! file_exists( $dir['path'] . '.htaccess' ) ) {
			// On Apache hosts: send these files compressed, and let phones keep them. A changed file gets a new name.
			file_put_contents( $dir['path'] . '.htaccess', "<IfModule mod_deflate.c>\nAddOutputFilterByType DEFLATE text/css application/javascript text/javascript\n</IfModule>\n<IfModule mod_headers.c>\nHeader set Cache-Control \"public, max-age=31536000, immutable\"\n</IfModule>\n" ); // phpcs:ignore
		}
	}
	return $dir;
}

/** Write a file so that another request never sees half of it. */
function st_light_write( $name, $data ) {
	$dir = st_light_dir();
	if ( ! $dir ) {
		return false;
	}
	$tmp = $dir['path'] . uniqid( 'tmp', true );
	if ( strlen( $data ) !== @file_put_contents( $tmp, $data ) || ! @rename( $tmp, $dir['path'] . $name ) ) { // phpcs:ignore
		@unlink( $tmp ); // phpcs:ignore
		return false;
	}
	return true;
}

/** Local file behind a URL on this site, or ''. */
function st_light_file( $url ) {
	$url = strtok( html_entity_decode( (string) $url ), '?#' );
	foreach ( array( content_url( '/' ) => WP_CONTENT_DIR . '/', includes_url() => ABSPATH . WPINC . '/' ) as $base => $path ) {
		$base = preg_replace( '#^https?:#', '', $base );
		$rest = preg_replace( '#^https?:#', '', $url );
		if ( 0 === strpos( $rest, $base ) && false === strpos( $rest, '..' ) ) {
			$file = $path . substr( $rest, strlen( $base ) );
			return is_file( $file ) ? $file : '';
		}
	}
	return '';
}

/**
 * Remove whole comment blocks only: "/** ... " blocks where every line starts with a star, webpack's module notes
 * and lines that hold nothing but a // comment. Nothing inside a line of code is touched.
 */
function st_light_strip_js( $js ) {
	$out = preg_replace(
		array(
			'#/\*\*?[ \t]*\r?\n(?:[ \t]*\*(?!/)[^\n]*\n)*[ \t]*\*/#',
			'#// (?:CONCATENATED|EXTERNAL) MODULE: [^\n]*#',
			'#^[ \t]*//(?! ?[@\#])[^\n`]*$#m',
			'#(?<=[;{}])// [^\n`\'"]*$#m',
			'#/\* (?:import|binding|export default|unused pure expression or super|\.[\w.]+) \*/ ?#',
			'#^[ \t]+#m',
			'#(?<=;)\n{2,}#',
		),
		array( "\n", '', '', '', '', '', "\n" ),
		$js
	);
	return is_string( $out ) ? $out : $js;
}

add_filter(
	'script_loader_src',
	function ( $src, $handle ) {
		$ours = array( 'tutor-core', 'tutor-learning', 'tutor-dashboard', 'tutor-script', 'tutor-frontend' );
		if ( ! in_array( $handle, $ours, true ) || is_admin() || ! did_action( 'wp' ) || ! st_light_on() ) {
			return $src;
		}
		$file = st_light_file( $src );
		$dir  = $file ? st_light_dir() : false;
		if ( ! $dir ) {
			return $src;
		}
		$name = $handle . '-' . substr( md5( $src . filemtime( $file ) . filesize( $file ) . filemtime( __FILE__ ) ), 0, 12 ) . '.js';
		if ( ! is_file( $dir['path'] . $name ) ) {
			$js = (string) file_get_contents( $file );
			// These files work out where to load further parts from by looking at their own address. Give them the real one.
			$home = trailingslashit( dirname( strtok( $src, '?' ), 2 ) );
			$js   = preg_replace( '#(\br\.p=)\w\.replace\([^;]*?\)\+"\.\./"#', '$1' . addcslashes( wp_json_encode( $home ), '\\$' ), $js, 1, $moved );
			if ( ! is_string( $js ) || ( ! $moved && false !== strpos( $js, 'currentScript' ) ) || ! st_light_write( $name, st_light_strip_js( $js ) ) ) {
				return $src;
			}
		}
		return $dir['url'] . $name;
	},
	20,
	2
);

/* =========================================================================
 * 4. Only the CSS this page can use
 * ====================================================================== */

/** Split CSS into a list of array( prelude, body or null ). Comments must be gone already. */
function st_css_split( $css ) {
	$out = array();
	$len = strlen( $css );
	$pos = 0;
	while ( $pos < $len ) {
		$n = strcspn( $css, '{};', $pos );
		$q = strcspn( $css, "\"'", $pos );
		if ( $q < $n && preg_match( '/\G[^{};"\']*(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^{};"\'])*/s', $css, $m, 0, $pos ) ) {
			$n = strlen( $m[0] );
		}
		$head = trim( substr( $css, $pos, $n ) );
		$pos += $n;
		if ( $pos >= $len ) {
			break;
		}
		if ( '{' !== $css[ $pos ] ) {
			if ( '' !== $head && ';' === $css[ $pos ] ) {
				$out[] = array( $head, null );
			}
			++$pos;
			continue;
		}
		$start = ++$pos;
		$depth = 1;
		while ( $depth && preg_match( '/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[{}]/s', $css, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
			$pos    = $m[0][1] + strlen( $m[0][0] );
			$depth += '{' === $m[0][0] ? 1 : ( '}' === $m[0][0] ? -1 : 0 );
		}
		if ( $depth ) {
			$pos = $len + 1; // Unclosed block at the end of the sheet: browsers close it, so do the same.
		}
		$out[] = array( $head, trim( substr( $css, $start, $pos - 1 - $start ) ) );
	}
	return $out;
}

/** Selector list to array( selector, words that must be on the page ). */
function st_css_selectors( $list ) {
	static $seen = array();
	if ( isset( $seen[ $list ] ) ) {
		return $seen[ $list ];
	}
	$parts = array( $list );
	if ( false !== strpos( $list, ',' ) ) {
		preg_match_all( '/(?:\\\\.|\[[^\]]*\]|(\((?:[^()]++|(?1))*\))|[^,(\[\\\\])+/s', $list, $m );
		$parts = $m[0];
	}
	$out = array();
	foreach ( $parts as $sel ) {
		$sel = trim( $sel );
		// Old prefixed twins of :is(). Every browser since 2021 reads the :is() copy that follows them.
		if ( '' === $sel || false !== strpos( $sel, '-any(' ) ) {
			continue;
		}
		$s = preg_replace( '/(\((?:[^()]++|(?1))*\))/', '', $sel );
		$w = array();
		if ( preg_match_all( '/[.#]((?:\\\\.|[\w-]|[^\x00-\x7f])+)/', $s, $m ) ) {
			foreach ( $m[1] as $c ) {
				foreach ( preg_split( '/[^\w-]+/', stripslashes( $c ), -1, PREG_SPLIT_NO_EMPTY ) as $bit ) {
					$w[ $bit ] = 1;
				}
			}
		}
		if ( preg_match_all( '/\[\s*([\w-]+)/', $s, $m ) ) {
			foreach ( $m[1] as $a ) {
				$w[ $a ] = 1;
			}
		}
		if ( preg_match( '/data-tutor-theme=["\']?(\w+)/', $s, $m ) ) {
			$w[ 'theme-' . $m[1] ] = 1;
		}
		if ( preg_match_all( '/(?:^|[\s>+~])([a-zA-Z][\w-]*)/', preg_replace( '/\[[^\]]*\]/', '', $s ), $m ) ) {
			foreach ( $m[1] as $t ) {
				$w[ strtolower( $t ) ] = 1;
			}
		}
		$out[] = array( $sel, array_keys( $w ) );
	}
	$seen[ $list ] = $out;
	return $out;
}

/** Every word the selectors in this CSS ask for. */
function st_css_words( $css, &$words ) {
	foreach ( st_css_split( $css ) as $r ) {
		if ( null === $r[1] ) {
			continue;
		}
		if ( '@' !== ( $r[0][0] ?? '' ) ) {
			foreach ( st_css_selectors( $r[0] ) as $s ) {
				foreach ( $s[1] as $w ) {
					$words[ $w ] = 1;
				}
			}
		} elseif ( preg_match( '/^@(media|supports|layer|container)\b/', $r[0] ) ) {
			st_css_words( $r[1], $words );
		}
	}
}

/** CSS with only the rules whose words are all on the page. */
function st_css_keep( $css, $have ) {
	$out = '';
	foreach ( st_css_split( $css ) as $r ) {
		list( $head, $body ) = $r;
		if ( null === $body ) {
			$out .= 0 === stripos( $head, '@charset' ) ? '' : $head . ';';
			continue;
		}
		if ( '' === $body ) {
			continue;
		}
		if ( '@' === ( $head[0] ?? '' ) ) {
			if ( preg_match( '/^@(media|supports|layer|container)\b/', $head ) ) {
				$in   = st_css_keep( $body, $have );
				$out .= '' === $in ? '' : $head . '{' . $in . '}';
			} else {
				$out .= $head . '{' . $body . '}';
			}
			continue;
		}
		$ok = array();
		foreach ( st_css_selectors( $head ) as $s ) {
			foreach ( $s[1] as $w ) {
				if ( ! isset( $have[ $w ] ) ) {
					continue 2;
				}
			}
			$ok[] = $s[0];
		}
		if ( $ok ) {
			$out .= implode( ',', $ok ) . '{' . $body . '}';
		}
	}
	return $out;
}

/**
 * The same rule often comes in more than one of Tutor's files. Where a rule is repeated word for word the last copy
 * decides, so the earlier copies can go. Neighbouring rules for the same selector become one.
 */
function st_css_once( $css ) {
	$rules = st_css_split( $css );
	$last  = array();
	foreach ( $rules as $i => $r ) {
		$last[ $r[0] . '{' . $r[1] ] = $i;
	}
	$out  = '';
	$prev = null;
	foreach ( $rules as $i => $r ) {
		list( $head, $body ) = $r;
		$at = '@' === ( $head[0] ?? '' );
		if ( null === $body ) {
			$out .= $head . ';';
			$prev = null;
			continue;
		}
		if ( $last[ $head . '{' . $body ] !== $i && 0 !== strpos( $head, '@layer' ) ) {
			continue;
		}
		if ( preg_match( '/^@(media|supports)\b/', $head ) ) {
			$body = st_css_once( $body );
		}
		if ( ! $at && $head === $prev ) {
			$out = rtrim( substr( $out, 0, -1 ), ';' ) . ';' . $body . '}';
			continue;
		}
		$out .= $head . '{' . $body . '}';
		$prev = $at ? null : $head;
	}
	return $out;
}

/** Drop custom properties, animations and fonts that nothing left in the CSS or on the page refers to. */
function st_css_sweep( $css, $page ) {
	// Tutor repeats a list of fallback fonts in every rule. Not needed where the site sets a complete list in the variable.
	if ( preg_match( '/--tutor-font-family-body:[^;}]*sans-serif/', $css ) ) {
		$css = preg_replace( '/(var\(--tutor-font-family-body),\s*"Inter"\),\s*-apple-system,[^;}]*sans-serif/', '$1)', $css );
	}
	for ( $i = 0; $i < 4; $i++ ) {
		$before = strlen( $css );
		preg_match_all( '/var\(\s*(--[\w-]+)/', $css, $m );
		$used = array_flip( $m[1] ) + $page;
		$css  = preg_replace_callback(
			'/(?<=[{;])\s*(--[\w-]+)\s*:([^;{}"\']*|[^;{}]*)(?:;|(?=\}))/',
			function ( $m ) use ( $used ) {
				return isset( $used[ $m[1] ] ) || false !== strpos( $m[2], 'url(' ) ? $m[0] : '';
			},
			$css
		);
		$css = preg_replace( '/(?<=[{};])[^{};@]+\{\s*\}/', '', $css );
		if ( strlen( $css ) === $before ) {
			break;
		}
	}
	$rest = preg_replace( '/@(?:-webkit-)?keyframes\s+[\w-]+|@font-face\s*\{[^}]*\}/', '', $css );
	$css  = preg_replace_callback(
		'/@(?:-webkit-|-moz-|-o-)?keyframes\s+([\w-]+)\s*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/',
		function ( $m ) use ( $rest, $page ) {
			return preg_match( '/(?<![\w-])' . preg_quote( $m[1], '/' ) . '(?![\w-])/', $rest ) || isset( $page[ $m[1] ] ) ? $m[0] : '';
		},
		$css
	);
	return preg_replace_callback(
		'/@font-face\s*\{[^}]*\}/',
		function ( $m ) use ( $rest ) {
			return preg_match( '/font-family:\s*["\']?([^;"\'}]+)/', $m[0], $f ) && false === strpos( $rest, trim( $f[1] ) ) ? '' : $m[0];
		},
		$css
	);
}

/** One stylesheet as text: comments out, spare white space out, addresses made absolute. */
function st_css_read( $css, $base = '' ) {
	$css = preg_replace( '#("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')|/\*.*?\*/#s', '$1', $css );
	$css = preg_replace( '/\s*\n\s*/', "\n", (string) $css );
	if ( $base ) {
		$css = preg_replace_callback(
			'/url\(\s*(["\']?)(?!data:|https?:|\/|#)([^)"\']+)\1\s*\)/',
			function ( $m ) use ( $base ) {
				$url = $base . $m[2];
				while ( preg_match( '#/(?!\.\./)[^/]+/\.\./#', $url ) ) {
					$url = preg_replace( '#/(?!\.\./)[^/]+/\.\./#', '/', $url, 1 );
				}
				return 'url("' . $url . '")';
			},
			$css
		);
	}
	return $css;
}

/**
 * Words Tutor's scripts can add to a page. The scripts also carry widgets that a learner page does not show,
 * so the names of a widget count only when that widget is on the page ($tags).
 */
function st_light_script_words( $words, $tags, $all ) {
	if ( $all ) {
		return $words;
	}
	$widgets = array(
		'tutor-quiz-question', 'tutor-file-uploader', 'tutor-select', 'tutor-status-select', 'tutor-time-input', 'tutor-calendar', 'tutor-preview-card', 'tutor-discussion-card',
		'tutor-video-player', 'tutor-password', 'show-hide-btn', 'react-datepicker', 'tutor-react-datepicker', 'tutor-checkout', 'tutor-payment', 'tutor-apply-coupon', 'tutor-instructor-card',
		'tutor-icard', 'tutor-course-filter', 'tutor-bp-', 'tutor-offcanvas', 'tutor-course-single-content-wrapper', 'tutor-form-select', 'tutor-dropdown-select', 'tutor-course-sidebar-card-pick-plan', 'tutor-wp-', 'tutor-kids',
		'data-tutor-vision', 'data-tutor-contrast', 'astra-dark-mode-enable', 'plyr',
		// Astra: drop down menus and the header search box. This site's menu has neither.
		'sub-menu', 'ast-menu-toggle', 'menu-item-has-children', 'ast-header-navigation-arrow', 'ast-search', 'search-field', 'search-form',
	);
	$tags_text = ' ' . implode( ' ', array_keys( $tags ) );
	foreach ( $widgets as $w ) {
		if ( false !== strpos( $tags_text, ' ' . $w ) ) {
			continue;
		}
		foreach ( $words as $k => $one ) {
			if ( 0 === strpos( $k, $w ) ) {
				unset( $words[ $k ] );
			}
		}
	}
	return $words;
}

/** Put all stylesheets from the head into one small file. Any doubt: return the page as it was. */
function st_light_html( $html ) {
	$dir = st_light_dir();
	$end = strpos( $html, '</head>' );
	if ( ! $dir || ! $end ) {
		return $html;
	}
	$head = substr( $html, 0, $end );
	$rest = substr( $html, $end );
	if ( ! preg_match_all( '#<link\b[^>]*\brel=(["\'])stylesheet\1[^>]*>|<style\b([^>]*)>(.*?)</style>#s', $head, $found, PREG_SET_ORDER ) ) {
		return $html;
	}
	$sheets = array();
	$source = filemtime( __FILE__ ) . ( defined( 'TUTOR_VERSION' ) ? TUTOR_VERSION : '' );
	foreach ( $found as $f ) {
		if ( 0 === stripos( $f[0], '<link' ) ) {
			if ( ! preg_match( '/\bhref=(["\'])(.*?)\1/', $f[0], $m ) ) {
				return $html;
			}
			$file = st_light_file( $m[2] );
			if ( ! $file ) {
				return $html;
			}
			$media    = preg_match( '/\bmedia=(["\'])(.*?)\1/', $f[0], $mm ) ? $mm[2] : 'all';
			$sheets[] = array( 'file' => $file, 'base' => trailingslashit( dirname( strtok( html_entity_decode( $m[2] ), '?' ) ) ), 'media' => $media );
			$source  .= $m[2] . filemtime( $file ) . $media;
		} else {
			// WordPress block styles: these pages are not built from blocks.
			if ( preg_match( '/id=["\'](?:wp-block-library|global-styles|classic-theme-styles)/', $f[2] ) ) {
				continue;
			}
			$sheets[] = array( 'css' => $f[3], 'media' => preg_match( '/\bmedia=(["\'])(.*?)\1/', $f[2], $mm ) ? $mm[2] : 'all' );
			$source  .= $f[3];
		}
	}

	// Scripts whose class names count.
	$scripts = array();
	preg_match_all( '#<script\b[^>]*\bsrc=(["\'])(.*?)\1#', $html, $m );
	foreach ( $m[2] as $src ) {
		$file = st_light_file( $src );
		if ( $file && false !== strpos( $file, 'jquery' ) ) {
			continue;
		}
		if ( $file ) {
			$scripts[] = $file;
			$source   .= $src;
		}
	}
	$astra = get_template_directory() . '/assets/js/minified/frontend.min.js';
	if ( is_file( $astra ) ) {
		$scripts[] = $astra;
	}
	// Answers to a posted question arrive later as ready made HTML, so read those templates too.
	$views = array();
	if ( is_singular( tutor()->course_post_type ) ) {
		$views = array_merge( (array) glob( tutor()->path . 'views/qna/*.php' ), (array) glob( tutor()->path . 'templates/single/course/reviews*.php' ) );
	}
	if ( st_light_is_dashboard() && ! st_light_is_plain_dashboard() ) {
		$scripts = array_merge( $scripts, (array) glob( tutor()->path . 'assets/js/lazy-chunks/tutor-{select,calendar,form,time-input,file-uploader}.js', GLOB_BRACE ) );
	}
	$source = md5( $source . implode( '|', $scripts ) . implode( '|', $views ) );

	$load = function () use ( $sheets ) {
		$css = '';
		foreach ( $sheets as $s ) {
			$one  = isset( $s['file'] ) ? st_css_read( (string) file_get_contents( $s['file'] ), $s['base'] ) : st_css_read( $s['css'] );
			$css .= ( '' === $s['media'] || 'all' === $s['media'] ) ? $one . "\n" : '@media ' . $s['media'] . '{' . $one . "}\n";
		}
		return $css;
	};

	// The words this set of stylesheets asks for, and which of them the scripts know. Worked out once per set.
	$css   = null;
	$known = null;
	$index = $dir['path'] . 'words-' . $source . '.json';
	if ( is_file( $index ) ) {
		$known = json_decode( (string) file_get_contents( $index ), true );
	}
	if ( ! isset( $known['css'], $known['js'] ) ) {
		$css   = $load();
		$words = array();
		st_css_words( $css, $words );
		preg_match_all( '/(--[\w-]+)/', $css, $m );
		$words += array_fill_keys( $m[1], 1 );
		$js     = array();
		foreach ( array_merge( $scripts, $views ) as $file ) {
			preg_match_all( '/[\w-]+/', (string) file_get_contents( $file ), $m );
			$js += array_flip( $m[0] );
		}
		// "tutor-toast-" + type: a name that a script finishes at run time.
		foreach ( array_keys( $js ) as $t ) {
			$t = (string) $t;
			if ( strlen( $t ) > 8 && '-' === substr( $t, -1 ) && 'tutor-icon-' !== $t ) {
				foreach ( $words as $w => $one ) {
					if ( 0 === strpos( (string) $w, $t ) ) {
						$js[ $w ] = 1;
					}
				}
			}
		}
		$known = array( 'css' => $words, 'js' => array_intersect_key( $js, $words ) );
		st_light_write( 'words-' . $source . '.json', wp_json_encode( $known ) );
	}

	// Words on this page: everything inside tags except free text attributes, plus our own inline scripts.
	$text = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#s', '<$1>', $html );
	$text = preg_replace( '/\s(?:href|src|srcset|alt|title|value|content|placeholder|action|aria-label|d|points)=(?:"[^"]*"|\'[^\']*\')/', '', (string) $text );
	preg_match_all( '/<[a-zA-Z][^>]*>/', $text, $m );
	preg_match_all( '#<script\b(?![^>]*\b(?:src=|id=["\'][\w-]*-(?:extra|after|before|translations)))[^>]*>(.*?)</script>#s', $html, $own );
	preg_match_all( '/[\w-]+/', implode( ' ', $m[0] ) . ' ' . implode( ' ', $own[1] ), $m );
	$tags = array_intersect_key( array_flip( $m[0] ), $known['css'] );
	// Tutor's light, dark and follow my phone themes: only the one this learner uses.
	if ( preg_match( '/<html\b[^>]*\bdata-tutor-theme=["\'](\w+)/', $html, $m ) ) {
		$tags[ 'theme-' . $m[1] ] = 1;
	}
	$have = $tags + st_light_script_words( $known['js'], $tags, st_light_is_dashboard() && ! st_light_is_plain_dashboard() );
	$have = array_fill_keys( array_keys( $have ), 1 ) + array( 'html' => 1, 'body' => 1 );
	ksort( $have );

	$name = 'page-' . substr( md5( $source . implode( ',', array_keys( $have ) ) ), 0, 16 ) . '.css';
	if ( ! is_file( $dir['path'] . $name ) ) {
		$css = st_light_icon_faces( st_css_sweep( st_css_keep( null === $css ? $load() : $css, $have ), $have ) );
		$css = st_light_follow_phone( st_css_once( (string) $css ) );
		if ( strlen( (string) $css ) < 2000 || ! st_light_write( $name, $css ) ) {
			return $html;
		}
		st_light_tidy( $dir['path'] );
	}

	$first = true;
	$head  = preg_replace_callback(
		'#<link\b[^>]*\brel=(["\'])stylesheet\1[^>]*>\s*|<style\b[^>]*>.*?</style>\s*#s',
		function () use ( &$first, $dir, $name ) {
			if ( ! $first ) {
				return '';
			}
			$first = false;
			return '<link rel="stylesheet" id="st-light-css" href="' . esc_url( $dir['url'] . $name ) . '" media="all">' . "\n";
		},
		$head
	);
	if ( ! is_string( $head ) ) {
		return $html;
	}
	// The site CSS hides Tutor's large picture on the quiz page, so there is no need to send it.
	$rest = preg_replace( '#(<div class="tutor-quiz-intro-icon">).*?</svg>#s', '$1', $rest ) ?? $rest;
	// Leave out the indentation of the HTML, except where spaces count.
	$parts = preg_split( '#(<(script|style|pre|textarea)\b.*?</\2>)#s', $rest, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( is_array( $parts ) ) {
		$rest = '';
		foreach ( $parts as $i => $part ) {
			if ( 2 !== $i % 3 ) { // Every third piece is only the tag name.
				$rest .= $i % 3 ? $part : preg_replace( '/\s*\n\s*/', "\n", $part );
			}
		}
	}
	return $head . $rest;
}

/**
 * The 45 Tutor icons a learner page can show, cut from Tutor's own icon font (GPL). Any other icon still loads the full font file,
 * because each copy names the characters it holds. Used only while Tutor's font files are the ones these were cut from.
 */
function st_light_icons() {
	return array(
		'tutor-v2.woff' => array(
			'md5'  => 'dc12f664a9a35adfc7a2d96fc6a53e56',
			'has'  => 'U+E117',
			'rest' => 'U+0-1,U+20,U+E019,U+E100-E109,U+E110-E116,U+E118-E119,U+E120-E128',
			'data' => 'd09GMgABAAAAAAGMAAsAAAAAAxAAAAFCAAEAAAAAAAAAAAAAAAAAAAAAAAAAAAAABmAANBEICkxiATYCJAMGCwYABCAFgUAHIBtdAiAvBuymY5j22BojJxvztG7rWMgdXxojyMZydq+AIBTFv9GvVEFostUVlmwVoJDEurK5oXmd0taWGRKzPplpAKvgK4FXE3KzFN8NjoMJF593WnTWbYHpBQfA3QcPWTB7M1k2UMpv7EMe5C32Eotfa5FoA6zxPG5fVBpFa4AAwAKARMEILDCCWAC0aBE8j9fKN3M/AoSoVT9I0ILEAGAGAD2A7GnZpv2g5//tisLe3687pZRDe3d9+jjzsPS/tLPdaJ4vX3aePJ/3tAJQlftyJhCsPJy2X//roFvAx8BRhVbdfIEOCYK7udY1gNZ5YBwtQCBjAzAAQqWqXRMWLZ1CH4OkPhQiW7jVGJbb9HHsXdZpEp5KoVIp3QUig5yj9RZodRKVkkglUaxVSj1RJFAKtBy9gE/kWoh2PJWTSqUkwQoA',
		),
		'tutor.woff' => array(
			'md5'  => 'd040139001fa2c6c02e032f60555f839',
			'has'  => 'U+E900,U+E905,U+E907,U+E90D,U+E91D-E91E,U+E926,U+E930,U+E93E,U+E940-E941,U+E94D,U+E952,U+E957,U+E959,U+E960,U+E965,U+E96B,U+E972,U+E980,U+E983-E985,U+E99A,U+E9A4,U+E9A8,U+E9B6-E9B8,U+E9C6,U+E9CA,U+E9CE,U+E9D5,U+E9D8,U+E9DC,U+E9DF,U+E9E4,U+E9E6,U+E9E9,U+E9EE,U+E9F4,U+EA01,U+EA0E,U+EA38',
			'rest' => 'U+E901-E904,U+E906,U+E908-E90C,U+E90E-E91C,U+E91F-E925,U+E927-E92F,U+E931-E93D,U+E93F,U+E942-E94C,U+E94E-E951,U+E953-E956,U+E958,U+E95A-E95F,U+E961-E964,U+E966-E96A,U+E96C-E971,U+E973-E97F,U+E981-E982,U+E986-E999,U+E99B-E9A3,U+E9A5-E9A7,U+E9A9-E9B5,U+E9B9-E9C5,U+E9C7-E9C9,U+E9CB-E9CD,U+E9CF-E9D4,U+E9D6-E9D7,U+E9D9-E9DB,U+E9DD-E9DE,U+E9E0-E9E3,U+E9E5,U+E9E7-E9E8,U+E9EA-E9ED,U+E9EF-E9F3,U+E9F5-EA00,U+EA02-EA0D,U+EA0F-EA37,U+EA39,U+EA3B-EA3C',
			'data' => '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',
		),
	);
}

/** Put the small icon font first and tell the browser which characters are left for the full one. */
function st_light_icon_faces( $css ) {
	return preg_replace_callback(
		'#@font-face\s*\{[^}]*url\("([^"]*/assets/fonts/(tutor(?:-v2)?\.woff))"\)[^}]*\}#',
		function ( $m ) {
			$i    = st_light_icons()[ $m[2] ];
			$file = st_light_file( $m[1] );
			if ( ! $file || md5_file( $file ) !== $i['md5'] ) {
				return $m[0];
			}
			$face = '@font-face{font-family:tutor;font-weight:400;font-style:normal;font-display:block;src:url(%s)format("%s");unicode-range:%s}';
			return sprintf( $face, 'data:font/woff2;base64,' . $i['data'], 'woff2', $i['has'] ) . sprintf( $face, '"' . $m[1] . '"', 'woff', $i['rest'] );
		},
		$css
	);
}

/**
 * "Follow my phone": Tutor's script renames the theme from system to dark once the page runs on a phone in dark mode.
 * Let the dark colours answer to both names, so they stay without sending a second set.
 */
function st_light_follow_phone( $css ) {
	$out = preg_replace_callback(
		'/@media \(prefers-color-scheme:\s?dark\)\{(?:[^{}]*\{[^{}]*\})*\}/',
		function ( $m ) {
			return preg_replace( '/([^{},]*)\[data-tutor-theme=system\]([^{},]*)/', '$0,$1[data-tutor-theme=dark]$2', $m[0] );
		},
		$css
	);
	return is_string( $out ) ? $out : $css;
}

/** Keep the folder small: after a theme or plugin update the old copies are of no use. */
function st_light_tidy( $path ) {
	$files = (array) glob( $path . '*' );
	if ( count( $files ) < 150 ) {
		return;
	}
	foreach ( $files as $f ) {
		if ( filemtime( $f ) < time() - 14 * DAY_IN_SECONDS ) {
			@unlink( $f ); // phpcs:ignore
		}
	}
}

add_action(
	'template_redirect',
	function () {
		if ( ! st_light_on() || wp_doing_ajax() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			return;
		}
		ob_start(
			function ( $html ) {
				if ( strlen( (string) $html ) < 2000 ) {
					return $html;
				}
				try {
					return st_light_html( $html );
				} catch ( \Throwable $e ) {
					return $html;
				}
			}
		);
	},
	-1
);

/* =========================================================================
 * 5. Login page: 1.5 MB, mostly a password strength checker and files for the admin area
 * ====================================================================== */

add_action(
	'login_init',
	function () {
		// WordPress downloads the admin area's files in the background here. Learners never open the admin area.
		remove_action( 'login_footer', 'wp_prefetch_admin_assets', has_action( 'login_footer', 'wp_prefetch_admin_assets' ) );
		$action = sanitize_key( $_REQUEST['action'] ?? 'login' ); // phpcs:ignore
		if ( in_array( $action, array( 'rp', 'resetpass' ), true ) ) {
			return; // Choosing a new password does use the strength checker.
		}
		add_action(
			'login_enqueue_scripts',
			function () {
				wp_dequeue_script( 'user-profile' );
			},
			99
		);
		add_action(
			'login_footer',
			function () {
				wp_dequeue_script( 'user-profile' );
				// The show password button, which that script used to handle.
				echo '<script>document.querySelectorAll(".wp-hide-pw").forEach(function(b){b.classList.remove("hide-if-no-js");b.addEventListener("click",function(){var i=document.getElementById("user_pass"),s=i.type==="password",k=b.querySelector(".dashicons");i.type=s?"text":"password";b.setAttribute("aria-label",s?"Hide password":"Show password");if(k){k.classList.toggle("dashicons-visibility",!s);k.classList.toggle("dashicons-hidden",s);}});});</script>';
			},
			1
		);
	}
);
