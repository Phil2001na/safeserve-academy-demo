<?php
/**
 * Plugin Name: SAFE TRADE Completion Record
 * Description: When a learner has passed everything, Meno's team confirms it and the learner gets a completion record to open, print or share as a picture from the phone.
 * Author: Cantex Digital Marketing Solutions
 *
 * @package SafeTrade
 */

defined( 'ABSPATH' ) || exit;

/** The confirmation, or null: array( at, by, no ). It stops counting if a mark is changed and the course is no longer passed. */
function st_record_of( $uid ) {
	$rec = get_user_meta( $uid, '_st_record', true );
	return is_array( $rec ) && ! empty( $rec['at'] ) && st_progress_of( $uid )['percent'] >= 100 ? $rec : null;
}

/** Confirm once. Returns the record. */
function st_record_confirm( $uid, $by, $at = 0 ) {
	$rec = st_record_of( $uid );
	if ( ! $rec ) {
		$at  = $at ? $at : time();
		$rec = array( 'at' => $at, 'by' => (int) $by, 'no' => 'ST-' . wp_date( 'Y', $at ) . '-' . str_pad( (string) $uid, 4, '0', STR_PAD_LEFT ) );
		update_user_meta( $uid, '_st_record', $rec );
	}
	return $rec;
}

function st_record_url() {
	return home_url( '/?learning=record' );
}

/** Staff button under a learner who has passed everything. */
function st_record_action( $r, $post_url ) {
	if ( $r['percent'] < 100 ) {
		return '';
	}
	if ( $r['record'] ) {
		return st_whatsapp( $r['user'], st_record_message( $r['user'] ), 'Tell them on WhatsApp' );
	}
	if ( ! current_user_can( 'st_grade_assignments' ) ) {
		return '';
	}
	return '<form method="post" action="' . esc_url( $post_url ) . '"><input type="hidden" name="action" value="st_record"><input type="hidden" name="learner" value="' . (int) $r['user']->ID . '">' . wp_nonce_field( 'st_record_' . $r['user']->ID, 'st_nonce', false, false ) . '<button type="submit" class="st-btn">Confirm completion</button></form>';
}

function st_record_message( $user ) {
	return 'Hello ' . $user->first_name . ', well done. You passed all of SAFE TRADE and Meno has confirmed your completion record. Open it here:' . "\n" . st_record_url();
}

add_action(
	'admin_post_st_record',
	function () {
		$uid = absint( $_POST['learner'] ?? 0 );
		if ( ! current_user_can( 'st_grade_assignments' ) ) {
			wp_die( 'Sorry, you are not allowed to do that.', 403 );
		}
		check_admin_referer( 'st_record_' . $uid, 'st_nonce' );
		$user = get_userdata( $uid );
		if ( ! $user || ! tutor_utils()->is_enrolled( st_course_id(), $uid ) || st_progress_of( $uid )['percent'] < 100 ) {
			st_staff_say( array( 'bad' => true, 'title' => 'Not confirmed', 'text' => 'This learner has not passed every quiz and assignment yet.' ) );
		} else {
			$rec = st_record_confirm( $uid, get_current_user_id() );
			st_staff_say( array( 'user' => $uid, 'title' => $user->display_name . ' has completed SAFE TRADE', 'text' => 'Record ' . $rec['no'] . ' is confirmed. They can open it now under My learning.', 'tell' => st_record_message( $user ) ) );
		}
		wp_safe_redirect( st_staff_url( 'st-learners' ) );
		exit;
	}
);

/** The learner's own record: /?learning=record */
function st_record_page() {
	$user = wp_get_current_user();
	$plan = st_learning_plan( $user->ID, st_course_id(), $p = st_progress_of( $user->ID ) );
	$rec  = st_record_of( $user->ID );
	$biz  = get_user_meta( $user->ID, '_st_business', true );
	$back = '<a class="st-btn st-btn--light" href="' . esc_url( home_url( '/' ) ) . '">Back to My learning</a>';
	$head = '<div class="academy"><header class="ac-head"><div><small>SAFE TRADE &nbsp; / &nbsp; My learning</small><h1>Completion record</h1></div></header>';
	if ( $p['percent'] < 100 ) {
		return $head . '<p class="ac-lead">You have done ' . (int) $p['done'] . ' of ' . (int) $p['total'] . ' activities. Your record appears here when you have passed every quiz and assignment.</p><p>' . $back . '</p></div>';
	}
	$rows = array();
	foreach ( $plan as $m ) {
		$mark = '';
		foreach ( $m['steps'] as $s ) {
			if ( 'assignments' === $s['type'] && $s['assess'] ) {
				$mark = (int) $s['assess']['marks'] . ' of ' . (int) $s['assess']['total'];
			}
		}
		$rows[] = array( $m['name'], $m['quiz_score'] . '%', $mark );
	}
	$data = array(
		'name' => $user->display_name,
		'biz'  => $biz,
		'rows' => $rows,
		'date' => $rec ? wp_date( 'j F Y', $rec['at'] ) : '',
		'no'   => $rec['no'] ?? '',
		'logo' => wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' ),
		// The demo's learners are not real people. Take this line out for the live platform.
		'foot' => 'Sample record from a concept demo. Not a real qualification.',
	);
	ob_start();
	echo $head; // phpcs:ignore
	?>
	<?php if ( ! $rec ) : ?>
	<p class="st-ok" role="status"><strong>You passed everything.</strong> Meno&#8217;s team still has to confirm your record. You can share it as soon as they have.</p>
	<?php endif; ?>
	<article class="st-record">
		<?php if ( $data['logo'] ) : ?><img src="<?php echo esc_url( $data['logo'] ); ?>" alt="Meno Safe and Sustainable Foods" width="150"><?php endif; ?>
		<p class="st-record__of">SAFE TRADE: Practical food safety</p>
		<p class="st-record__name"><?php echo esc_html( $data['name'] ); ?></p>
		<?php if ( $biz ) : ?><p><?php echo esc_html( $biz ); ?></p><?php endif; ?>
		<table><thead><tr><th scope="col">Module passed</th><th scope="col">Quiz</th><th scope="col">Task</th></tr></thead><tbody>
		<?php foreach ( $rows as $row ) : ?><tr><td><?php echo esc_html( $row[0] ); ?></td><td><?php echo esc_html( $row[1] ); ?></td><td><?php echo esc_html( $row[2] ); ?></td></tr><?php endforeach; ?>
		</tbody></table>
		<p class="st-record__ok"><?php echo $rec ? 'Confirmed by Meno on ' . esc_html( $data['date'] ) . '<br>Record ' . esc_html( $rec['no'] ) : 'Waiting for Meno to confirm'; ?></p>
		<p class="st-small"><?php echo esc_html( $data['foot'] ); ?></p>
	</article>
	<p class="ac-acct st-record__do"><?php if ( $rec ) : ?><button type="button" class="st-btn" id="st-pic">Share as a picture</button> <button type="button" class="st-btn st-btn--light" onclick="print()">Print</button> <?php endif; ?><?php echo $back; // phpcs:ignore ?></p>
	<p class="st-small" id="st-pic-say" role="status"></p>
	<?php if ( $rec ) : ?>
	<script>
	(() => {
		const d = <?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ); ?>, b = document.getElementById('st-pic'), say = document.getElementById('st-pic-say');
		// Draw the picture on the phone, so it costs no data and nothing about the learner is sent anywhere.
		async function draw() {
			const c = document.createElement('canvas'), x = c.getContext('2d'), W = c.width = 1080, H = c.height = 1350, mid = W / 2;
			const F = 'Inter, system-ui, sans-serif';
			const text = (t, y, size, weight, color, max) => { do { x.font = weight + ' ' + size + 'px ' + F; } while (x.measureText(t).width > (max || 900) && --size > 20); x.fillStyle = color; x.fillText(t, mid, y); };
			x.fillStyle = '#fff'; x.fillRect(0, 0, W, H);
			x.strokeStyle = '#1f5c36'; x.lineWidth = 14; x.strokeRect(27, 27, W - 54, H - 54);
			x.strokeStyle = '#ffcc70'; x.lineWidth = 4; x.strokeRect(48, 48, W - 96, H - 96);
			x.textAlign = 'center';
			try { const i = new Image(); i.src = d.logo; await i.decode(); const w = 340, h = w * i.naturalHeight / i.naturalWidth; x.drawImage(i, mid - w / 2, 95, w, h); } catch (e) {}
			text('Completion record', 345, 44, 600, '#355046');
			text(d.name, 455, 84, 700, '#10301b');
			if (d.biz) text(d.biz, 515, 36, 400, '#355046');
			text('has completed SAFE TRADE: Practical food safety', 590, 36, 500, '#10301b');
			d.rows.forEach((r, i) => {
				const y = 690 + i * 86;
				x.fillStyle = i % 2 ? '#fff' : '#f3f8f0'; x.fillRect(100, y - 54, W - 200, 86);
				x.fillStyle = '#10301b'; x.textAlign = 'left'; x.font = '600 34px ' + F; x.fillText(r[0], 130, y);
				x.textAlign = 'right'; x.font = '400 30px ' + F; x.fillStyle = '#355046'; x.fillText('Quiz ' + r[1] + '   Task ' + r[2], W - 130, y);
			});
			x.textAlign = 'center';
			text('Confirmed by Meno on ' + d.date, 1120, 38, 700, '#1f5c36');
			text('Record ' + d.no, 1170, 32, 400, '#355046');
			text(d.foot, 1262, 26, 400, '#5a6b60');
			return new Promise(ok => c.toBlob(ok, 'image/png'));
		}
		let file; draw().then(p => { file = p && new File([p], 'safe-trade-' + d.no + '.png', { type: 'image/png' }); });
		b.addEventListener('click', async () => {
			if (!file) { say.textContent = 'This phone cannot make the picture. Take a screenshot instead.'; return; }
			if (navigator.canShare && navigator.canShare({ files: [file] })) {
				try { await navigator.share({ files: [file], title: 'SAFE TRADE completion record' }); return; } catch (e) { if (e.name === 'AbortError') return; }
			}
			const a = document.createElement('a'); a.href = URL.createObjectURL(file); a.download = file.name; a.click();
			say.textContent = 'The picture is saved in your downloads.';
		});
	})();
	</script>
	<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}
