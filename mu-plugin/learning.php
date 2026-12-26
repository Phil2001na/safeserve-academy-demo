<?php
defined( 'ABSPATH' ) || exit;

// A single learner's records, including the latest submission for each assignment.
function st_learning_plan( $uid, $course ) {
    global $wpdb;
    $scores = $wpdb->get_results( $wpdb->prepare(
        "SELECT quiz_id, MAX(ROUND(100 * earned_marks / NULLIF(total_marks,0))) AS score
         FROM {$wpdb->prefix}tutor_quiz_attempts WHERE user_id=%d AND course_id=%d
         AND attempt_status != 'attempt_started' GROUP BY quiz_id", $uid, $course
    ), OBJECT_K );
    $subs = array();
    foreach ( st_submissions( array( 'user' => $uid ) ) as $sub ) {
        $key = (int) get_post_meta( $sub->ID, '_st_lesson', true );
        $subs[ $key ] ??= $sub;
    }
    $plan = array();
    foreach ( st_modules( $course ) as $m ) {
        $steps = array();
        $mod_quiz = null;
        foreach ( array( 'lessons' => 'Video and reading', 'quizzes' => 'Knowledge quiz', 'assignments' => 'Practical assignment' ) as $type => $label ) {
            foreach ( $m[ $type ] as $id ) {
                $done = (bool) get_user_meta( $uid, '_tutor_completed_lesson_id_' . $id, true );
                $status = $done ? 'Complete' : 'To do';
                $assess = null;
                if ( 'quizzes' === $type ) {
                    $done = isset( $scores[ $id ] );
                    $mod_quiz = $done ? (int) $scores[ $id ]->score : null;
                    $status = $done ? 'Best score ' . $mod_quiz . '%' : 'To do';
                }
                if ( 'assignments' === $type ) {
                    // Activity (was a file sent?) and assessment (what did staff decide?) are kept apart.
                    $done = isset( $subs[ $id ] );
                    $status = $done ? 'Submitted ' . get_the_date( 'j M', $subs[ $id ] ) : 'Not submitted';
                    if ( $done ) {
                        $assess = st_assessment( $subs[ $id ] );
                        $assess['text'] = st_status_label( $subs[ $id ] );
                    }
                }
                $steps[] = compact( 'id', 'type', 'label', 'done', 'status', 'assess' );
            }
        }
        if ( ! $steps ) continue;
        $m['steps'] = $steps;
        $m['count'] = count( array_filter( array_column( $steps, 'done' ) ) );
        $m['quiz_score'] = $mod_quiz;
        $keys = array_column( array_filter( array_column( $steps, 'assess' ) ), 'key' );
        $m['resubmit'] = in_array( 'resubmit', $keys, true );
        $m['awaiting'] = in_array( 'awaiting', $keys, true );
        $m['passed']   = in_array( 'passed', $keys, true );
        $m['name'] = preg_replace( '/^Module [0-9]+: /', '', $m['title'] );
        $m['minutes'] = st_minutes( (int) get_user_meta( $uid, '_st_time_' . $m['id'], true ) );
        $plan[] = $m;
    }
    return $plan;
}

function st_learning_home( $content ) {
    if ( ! is_front_page() || ! is_main_query() || ! in_the_loop() || get_the_ID() !== get_queried_object_id()
        || ! is_user_logged_in() || ! function_exists( 'tutor_utils' ) ) return $content;
    $user = wp_get_current_user();
    $course = st_course_id();
    $preview = current_user_can( 'manage_options' ) && ! tutor_utils()->is_enrolled( $course, $user->ID );
    if ( ! $preview && ! tutor_utils()->is_enrolled( $course, $user->ID ) ) return $content;
    $plan = st_learning_plan( $user->ID, $course );
    if ( ! $plan ) return $content;
    $tabs = array( 'overview'=>'Overview', 'modules'=>'Modules', 'assignments'=>'Assignments', 'resources'=>'Resources', 'progress'=>'Progress' );
    $tab = sanitize_key( $_GET['learning'] ?? 'overview' );
    if ( ! isset( $tabs[ $tab ] ) ) $tab = 'overview';

    $next = $redo_first = null;
    $total = $finished = $total_mins = $sub_count = $pass_count = $wait_count = $mods_done = 0;
    $quiz_vals = array();
    foreach ( $plan as $module ) {
        $total += count( $module['steps'] );
        $finished += $module['count'];
        $total_mins += (int) $module['minutes'];
        if ( null !== $module['quiz_score'] ) $quiz_vals[] = (int) $module['quiz_score'];
        if ( $module['count'] === count( $module['steps'] ) && ! $module['resubmit'] ) $mods_done++;
        foreach ( $module['steps'] as $step ) {
            if ( 'assignments' === $step['type'] && $step['done'] ) {
                $sub_count++;
                $ak = $step['assess']['key'] ?? '';
                if ( 'passed' === $ak ) $pass_count++;
                if ( 'awaiting' === $ak ) $wait_count++;
            }
            if ( 'resubmit' === ( $step['assess']['key'] ?? '' ) && ! $redo_first ) $redo_first = array( $module, $step );
            if ( ! $step['done'] && ! $next ) $next = array( $module, $step );
        }
    }
    if ( $redo_first ) $next = $redo_first;
    $pct = $total ? (int) round( 100 * $finished / $total ) : 0;
    $avg_quiz = $quiz_vals ? (int) round( array_sum( $quiz_vals ) / count( $quiz_vals ) ) : null;
    $redo_next = $next && 'resubmit' === ( $next[1]['assess']['key'] ?? '' );
    $all_passed = ( $mods_done === count( $plan ) && $pass_count >= count( $plan ) );
    $photo = wp_get_attachment_url( (int) get_option( 'st_kitchen_photo' ) );
    ob_start();
    ?>
    <div class="academy">
      <header class="ac-head">
        <div>
          <small>SAFE TRADE &nbsp; / &nbsp; My learning</small>
          <h1><?php echo $preview ? 'Practical food safety' : esc_html( 'Welcome, ' . ( $user->first_name ?: $user->display_name ) ); ?></h1>
        </div>
        <?php if ( $preview ) : ?><a class="ac-preview-link" href="<?php echo esc_url( home_url('/demo-guide/') ); ?>">Administrator preview · Try a learner account ↗</a><?php endif; ?>
      </header>

      <nav aria-label="Course sections" class="ac-nav">
        <?php foreach ( $tabs as $slug => $name ) : ?>
          <a href="<?php echo esc_url( add_query_arg( 'learning', $slug, home_url('/') ) ); ?>" <?php if ( $slug === $tab ) echo 'aria-current="page"'; ?>><?php echo esc_html( $name ); ?></a>
        <?php endforeach; ?>
      </nav>

      <?php if ( 'overview' === $tab ) : ?>
      <section class="ac-hero-summary" aria-label="Your progress summary">
        <div class="ac-ring-wrap">
          <div class="st-donut st-donut--sm" style="--p:<?php echo $pct; ?>" role="img" aria-label="Course progress <?php echo $pct; ?>%"><span class="st-donut__n"><?php echo $pct; ?>%</span></div>
          <div class="ac-ring-meta">
            <strong><?php echo esc_html( $finished . ' of ' . $total . ' activities done' ); ?></strong>
            <span><?php echo esc_html( $mods_done . ' of ' . count( $plan ) . ' modules completed' ); ?></span>
          </div>
        </div>
        <div class="ac-stat-pills">
          <div class="ac-pill"><span class="ac-pill__n<?php echo null === $avg_quiz ? ' is-text' : ''; ?>"><?php echo null === $avg_quiz ? 'No quizzes yet' : esc_html( $avg_quiz . '%' ); ?></span><span class="ac-pill__l">Average quiz</span></div>
          <div class="ac-pill"><span class="ac-pill__n"><?php echo (int) $sub_count; ?> of <?php echo count( $plan ); ?></span><span class="ac-pill__l">Assignments</span></div>
          <div class="ac-pill"><span class="ac-pill__n"><?php echo (int) $total_mins; ?> min</span><span class="ac-pill__l">Time spent</span></div>
        </div>
      </section>

      <div class="ac-banner"><div>
        <small><?php echo $next ? 'Next step · Module ' . (int) $next[0]['n'] . ' of ' . count($plan) : 'All activities finished'; ?></small>
        <h2><?php echo $next ? esc_html( $next[0]['name'] ) : 'Review your work'; ?></h2>
        <?php if ( $redo_next ) : $a = $next[1]['assess']; ?>
        <p><span class="st-badge st-badge--resubmit">Resubmission required</span> <?php echo esc_html( $next[1]['label'] . ': marked ' . (int) $a['marks'] . ' of ' . (int) $a['total'] . ', pass mark ' . (int) $a['pass'] . '. Read the feedback and upload an improved version.' ); ?></p>
        <a class="st-btn" href="<?php echo esc_url( get_permalink( $next[1]['id'] ) . '#st-assign' ); ?>">Resubmit assignment &nbsp; →</a>
        <?php else : ?>
        <p><?php echo $next ? esc_html( $next[1]['label'] ) : 'Check your quiz scores and assignment feedback.'; ?></p>
        <a class="st-btn" href="<?php echo esc_url( $next ? get_permalink( $next[1]['id'] ) : add_query_arg('learning','assignments',home_url('/')) ); ?>"><?php echo $next ? ( $finished ? 'Continue learning' : 'Start learning' ) : 'View assignments'; ?> &nbsp; →</a>
        <?php endif; ?>
      </div><?php if ($photo) : ?><img src="<?php echo esc_url($photo); ?>" alt="A cook rinses tomatoes" width="760" height="760" loading="eager"><?php endif; ?></div>

      <div class="ac-cert-card<?php echo $all_passed ? ' is-ready' : ''; ?>">
        <div>
          <strong><?php echo $all_passed ? 'Completion record ready' : 'Course completion status'; ?></strong>
          <p><?php
          if ( $all_passed ) {
              echo 'All four modules and practical assignments are complete. Your SAFE TRADE training record is ready for Meno verification.';
          } elseif ( $redo_first ) {
              echo 'One assignment needs a resubmission before completion. Use the button above to upload an updated file.';
          } elseif ( $wait_count > 0 ) {
              echo esc_html( $wait_count . ( 1 === $wait_count ? ' assignment is' : ' assignments are' ) . ' awaiting review by Meno staff. You can keep working on the next module meanwhile.' );
          } else {
              $rem = max( 0, count( $plan ) - $mods_done );
              echo esc_html( $rem . ( 1 === $rem ? ' module' : ' modules' ) . ' remaining to complete all four SAFE TRADE modules and earn your completion record.' );
          }
          ?></p>
        </div>
        <a class="st-btn st-btn--light st-btn--small" href="<?php echo esc_url( add_query_arg( 'learning', 'progress', home_url('/') ) ); ?>">View progress</a>
      </div>
      <?php endif; ?>

      <?php if ( 'progress' === $tab ) : ?>
      <div class="ac-meter"><strong>Activity progress</strong><span><?php echo "$finished of $total activities · $pct%"; ?></span>
        <progress aria-label="Activities finished" value="<?php echo $finished; ?>" max="<?php echo $total; ?>"></progress></div>
      <div class="ac-stat-pills ac-stat-pills--wide">
        <div class="ac-pill"><span class="ac-pill__n"><?php echo $pct; ?>%</span><span class="ac-pill__l">Activities finished</span></div>
        <div class="ac-pill"><span class="ac-pill__n<?php echo null === $avg_quiz ? ' is-text' : ''; ?>"><?php echo null === $avg_quiz ? 'No quizzes yet' : esc_html( $avg_quiz . '%' ); ?></span><span class="ac-pill__l">Average quiz score</span></div>
        <div class="ac-pill"><span class="ac-pill__n"><?php echo (int) $pass_count; ?> passed</span><span class="ac-pill__l"><?php echo (int) $sub_count; ?> assignments sent</span></div>
        <div class="ac-pill"><span class="ac-pill__n"><?php echo (int) $total_mins; ?> min</span><span class="ac-pill__l">Total active time</span></div>
      </div>
      <?php endif; ?>

      <h2><?php echo 'overview' === $tab ? 'Module checklist' : esc_html($tabs[$tab]); ?></h2>
      <?php if ('progress' === $tab) : ?><p class="ac-lead">Counts include finished lessons, attempted quizzes and submitted assignments. Marks and passing results are shown separately.</p><?php endif; ?>

      <?php if ( 'assignments' === $tab && 0 === $sub_count ) : ?>
      <div class="ac-empty">
        <strong>No assignments uploaded yet</strong>
        <p>Each module has one short practical task you can complete in your kitchen and upload as photos or a PDF from your phone. Open Module 1 below to begin.</p>
      </div>
      <?php endif; ?>

      <?php if ( in_array( $tab, array( 'assignments', 'progress' ), true ) ) : ?>
      <ul class="ac-legend" aria-label="Assignment status key">
        <li><span class="st-badge st-badge--submitted">Submitted</span> your file arrived and counts as an activity</li>
        <li><span class="st-badge st-badge--awaiting">Awaiting review</span> staff have not marked it yet</li>
        <li><span class="st-badge st-badge--passed">Passed</span> marked at or above the pass mark</li>
        <li><span class="st-badge st-badge--resubmit">Resubmission required</span> marked below the pass mark, please upload again</li>
      </ul>
      <?php endif; ?>

      <?php foreach ( $plan as $m ) :
        $open = 'overview' !== $tab && 'modules' !== $tab || ($next && $next[0]['id'] === $m['id']);
        $done = $m['count'] === count($m['steps']) && ! $m['resubmit'];
        $m_pct = count( $m['steps'] ) ? (int) round( 100 * $m['count'] / count( $m['steps'] ) ) : 0;
        if ( $m['resubmit'] ) $state = $m['count'] . ' of ' . count($m['steps']) . ' done · Resubmit';
        elseif ( $done && $m['awaiting'] ) $state = 'Finished · Awaiting review';
        elseif ( $done ) $state = 'Finished';
        else $state = $m['count'] . ' of ' . count($m['steps']) . ' done';
        ?>
        <details class="ac-unit<?php echo $m['resubmit'] ? ' is-resubmit' : ( $done ? ' is-done' : '' ); ?>" <?php if($open) echo 'open'; ?>>
          <summary>
            <b><?php echo $m['resubmit'] ? '!' : ( $done ? '✓' : sprintf('%02d',$m['n']) ); ?></b>
            <div class="ac-unit__title">
              <strong><?php echo esc_html($m['name']); ?></strong>
              <span class="ac-unit__sub">
                <?php echo esc_html( $state ); ?>
                <?php if ( null !== $m['quiz_score'] ) : ?> · Quiz <?php echo (int) $m['quiz_score']; ?>%<?php endif; ?>
                <?php if ( $m['minutes'] > 0 ) : ?> · <?php echo (int) $m['minutes']; ?> min<?php endif; ?>
              </span>
              <span class="st-meter ac-unit__bar" aria-hidden="true"><span style="width:<?php echo $m_pct; ?>%"></span></span>
            </div>
          </summary>
          <?php if ('progress' === $tab) : ?><p class="ac-unit__time"><?php echo (int) $m['minutes']; ?> min active in this module<?php echo null !== $m['quiz_score'] ? ' · Best quiz score ' . (int) $m['quiz_score'] . '%' : ' · Quiz not attempted yet'; ?></p><?php endif; ?>
          <?php foreach ( $m['steps'] as $item ) :
            $id = $item['id'];
            if ( 'assignments' === $tab && 'assignments' !== $item['type'] ) continue;
            if ( 'resources' !== $tab ) : ?>
            <?php $redo = 'resubmit' === ( $item['assess']['key'] ?? '' ); ?>
            <a class="ac-row<?php echo $redo ? ' is-resubmit' : ''; ?>" href="<?php echo esc_url(get_permalink($id) . ( $redo ? '#st-assign' : '' )); ?>"><span><?php echo esc_html('assignments' === $tab ? get_the_title($id) : $item['label']); ?></span><em><?php echo esc_html($item['status']); ?><?php if ( $item['assess'] ) : ?> <span class="st-badge st-badge--<?php echo esc_attr( $item['assess']['key'] ); ?>"><?php echo esc_html( $item['assess']['text'] ); ?></span><?php endif; ?><?php echo $redo ? ' Resubmit' : ''; ?> ↗</em></a>
            <?php endif;
            if ( 'lessons' === $item['type'] && in_array($tab,array('overview','modules','resources'),true) ) :
              foreach ( (array) get_post_meta($id,'_tutor_attachments',true) as $file ) :
                $url = wp_get_attachment_url((int)$file);
                if (!$url) continue; ?>
                <a class="ac-row" download href="<?php echo esc_url($url); ?>"><span><?php echo esc_html(get_the_title($file)); ?></span><em>PDF ↓</em></a>
              <?php endforeach;
              if ('resources' === $tab) :
                $video = 'safe-trade-module' . $m['n'] . '.mp4';
                if (file_exists(st_media_path($video))) : ?>
                <a class="ac-row" download href="<?php echo esc_url(st_media_url($video)); ?>"><span>Captioned video</span><em><?php echo esc_html(size_format(filesize(st_media_path($video)),1)); ?> ↓</em></a>
                <?php endif; ?>
                <a class="ac-row" href="<?php echo esc_url(get_permalink($id).'#transcript'); ?>"><span>Read transcript</span><em>Open lesson ↗</em></a>
              <?php endif; endif; endforeach; ?>
        </details>
      <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
}
add_filter( 'the_content', 'st_learning_home', 99 );
// Keep staff-only tools out of the learner menu.
add_filter( 'wp_nav_menu_objects', function ( $items ) {
    if ( current_user_can( 'st_view_reports' ) ) return $items;
    return array_filter( $items, function ( $item ) {
        return ! in_array( $item->url, array( home_url('/staff-area/'), home_url('/demo-guide/') ), true );
    } );
} );

add_action( 'wp_footer', function () {
    if ( ! is_singular() ) return;
    ?>
    <script>
    (() => {
        const transcript = document.querySelector('details#transcript');
        if (!transcript) return;
        function reveal() {
            if (location.hash === '#transcript') transcript.open = true;
        }
        window.addEventListener('hashchange', reveal);
        reveal();
    })();
    </script>
    <?php
} );
