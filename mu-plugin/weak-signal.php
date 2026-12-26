<?php
/**
 * Plugin Name: SAFE TRADE Weak Signal
 * Description: Nothing a learner did is lost when the signal drops: assignments are sent without leaving the page and sent again when the phone is back online, notes and quiz answers are kept on the phone, and messages say what to do.
 * Author: Cantex Digital Marketing Solutions
 *
 * Everything here is an addition. With scripts off, the upload form still posts in the normal way.
 *
 * @package SafeTrade
 */

defined( 'ABSPATH' ) || exit;

/** Send the learner on. The upload script asks for the address instead, so it can stay on the page if the signal drops. */
function st_go( $url ) {
	if ( ! empty( $_POST['st_quiet'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		wp_send_json( array( 'to' => $url ) );
	}
	wp_safe_redirect( $url );
	exit;
}

/** The submission that already holds this upload. Set when the answer got lost and the phone sent the same work again. */
function st_already_sent( $user_id, $once ) {
	if ( '' === $once ) {
		return 0;
	}
	$found = get_posts(
		array(
			'post_type'   => 'st_submission',
			'post_status' => 'any',
			'author'      => $user_id,
			'meta_key'    => '_st_once', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'  => $once, // phpcs:ignore WordPress.DB.SlowDBQuery
			'fields'      => 'ids',
			'numberposts' => 1,
		)
	);
	return $found ? (int) $found[0] : 0;
}

/* The upload form: send in the background, show how far it is, keep the photos when it fails. */
add_action(
	'wp_footer',
	function () {
		if ( ! is_user_logged_in() || ! is_singular() || ! get_post_meta( get_the_ID(), '_st_assignment', true ) ) {
			return;
		}
		?>
<script>
(() => {
	const form = document.querySelector('form.st-upload');
	if (!form || !window.FormData) return;
	const button = form.querySelector('button[type=submit]'), label = button.textContent;
	const note = form.querySelector('textarea'), say = form.querySelector('.st-send');
	const key = 'st-note-' + form.lesson.value + '-<?php echo (int) get_current_user_id(); ?>';
	let store = null, waiting = false, busy = false, once = '';
	try { store = window.localStorage; } catch (e) {}
	if (store && !note.value) note.value = store.getItem(key) || '';
	note.addEventListener('input', () => { try { store.setItem(key, note.value); } catch (e) {} });
	form.addEventListener('change', e => { if (e.target.type === 'file') once = ''; });
	form.addEventListener('click', e => { if (e.target.closest('.st-remove')) once = ''; });
	const tell = (text, bad) => { say.textContent = text; say.className = 'st-send ' + (bad ? 'st-err' : 'st-ok'); say.hidden = !text; };
	const free = () => { busy = false; button.disabled = false; button.textContent = label; };
	function send() {
		if (busy) return;
		busy = true; waiting = false;
		if (!once) once = Date.now().toString(36) + Math.random().toString(36).slice(2, 12);
		const data = new FormData(form);
		data.set('st_quiet', '1'); data.set('st_once', once);
		button.disabled = true; button.textContent = 'Sending…';
		tell('Sending your work. Keep this page open.');
		const x = new XMLHttpRequest();
		x.open('POST', form.getAttribute('action'));
		x.upload.onprogress = e => { if (e.lengthComputable) button.textContent = 'Sending… ' + Math.min(99, Math.round(100 * e.loaded / e.total)) + '%'; };
		x.onload = () => {
			let to = '';
			try { to = JSON.parse(x.responseText).to; } catch (e) {}
			if (!to) {
				free();
				tell(x.status >= 500 ? 'Meno’s site could not take your work just now. Your photos and note are still here. Please try again in a few minutes.' : 'You may have been logged out. Open this page again, log in and send your work once more. Your note is kept.', true);
				return;
			}
			if (to.includes('st_submitted')) { try { store.removeItem(key); } catch (e) {} }
			const same = to.split('#')[0] === location.href.split('#')[0];
			location.href = to;
			if (same) location.reload();
		};
		x.onerror = x.ontimeout = () => {
			free(); waiting = true;
			tell('No signal, so your work has not been sent yet. Your photos and note are still here. Keep this page open and we will send it when you are back online, or tap ' + label + ' to try again.', true);
		};
		x.send(data);
	}
	form.addEventListener('submit', e => { e.preventDefault(); send(); });
	window.addEventListener('online', () => { if (waiting) setTimeout(() => waiting && send(), 1500); });
	window.addEventListener('beforeunload', e => { if (busy || waiting) e.preventDefault(); });
})();
</script>
		<?php
	},
	30
);

/* Quizzes: keep the answers on the phone until they are sent, and say what to do when there is no signal. */
add_action(
	'wp_head',
	function () {
		if ( ! is_singular( 'tutor_quiz' ) || ! is_user_logged_in() ) {
			return;
		}
		?>
<script>
(() => {
	const ask = window.fetch;
	window.fetch = function () {
		return ask.apply(this, arguments).catch(e => {
			throw e instanceof TypeError ? new Error('No signal. Your answers are still here. Try again when you are back online.') : e;
		});
	};
	const start = () => {
		const form = document.querySelector('form.tutor-quiz-submission');
		if (!form || !form.querySelector('.tutor-quiz-question')) return;
		const inputs = () => [...form.querySelectorAll('input[type=radio],input[type=checkbox]')].filter(i => /^attempt\[/.test(i.name));
		const id = (inputs()[0] || {}).name, key = id && 'st-quiz-' + id.match(/\d+/)[0];
		if (!key) return;
		let store; try { store = window.localStorage; store.getItem(key); } catch (e) { return; }
		Object.keys(store).forEach(k => { if (k.startsWith('st-quiz-') && k !== key) store.removeItem(k); });
		let kept = []; try { kept = JSON.parse(store.getItem(key)) || []; } catch (e) {}
		form.addEventListener('change', () => { try { store.setItem(key, JSON.stringify(inputs().filter(i => i.checked).map(i => i.name + '=' + i.value))); } catch (e) {} });
		if (!kept.length) return;
		inputs().forEach(i => { if (kept.includes(i.name + '=' + i.value) && !i.checked) i.click(); });
		// Go to the first question without an answer.
		const seen = new Set(kept.map(k => k.split('=')[0]));
		const names = [...new Set(inputs().map(i => i.name))];
		let left = names.findIndex(n => !seen.has(n)); if (left < 0) left = names.length - 1;
		const next = () => {
			if (left-- < 1) return;
			const b = [...form.querySelectorAll('button')].find(b => b.offsetParent && /^\s*Next\s*$/.test(b.textContent) && !b.disabled);
			if (b) { b.click(); setTimeout(next, 120); }
		};
		setTimeout(next, 150);
	};
	let done = false;
	const once = () => { if (!done) { done = true; setTimeout(start, 60); } };
	document.addEventListener('alpine:initialized', once);
	window.addEventListener('load', () => setTimeout(once, 600));
})();
</script>
		<?php
	},
	1
);

/*
 * Starting and sending a quiz happens in the background, and Tutor answers with "go to the quiz page". The phone then
 * downloads that whole page, throws it away and loads it again. Answer with a short yes instead.
 */
add_filter(
	'wp_redirect',
	function ( $to ) {
		if ( 'empty' === ( $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '' ) && false !== strpos( (string) ( $_POST['tutor_action'] ?? '' ), 'quiz' ) && ! headers_sent() ) { // phpcs:ignore
			wp_send_json( array( 'success' => true ) );
		}
		return $to;
	},
	PHP_INT_MAX
);
