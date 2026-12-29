<?php
defined( 'ABSPATH' ) || exit;

// One learner's modules with their activities, for My learning. What counts as done is decided in course-rules.php.
function st_learning_plan( $uid, $course, $progress ) {
    $labels = array( 'lessons' => 'Video and reading', 'quizzes' => 'Knowledge quiz', 'assignments' => 'Practical assignment' );
    $plan = array();
    foreach ( st_modules( $course ) as $m ) {
        $steps = array();
        foreach ( $progress['items'] as $it ) {
            if ( $it['module'] !== $m['n'] ) continue;
            $it['label'] = $labels[ $it['type'] ];
            $it['done'] = 'done' === $it['state'];
            $it['status'] = $it['done'] ? 'Complete' : 'To do';
            if ( 'quizzes' === $it['type'] && null !== $it['score'] ) {
                $it['status'] = ( $it['done'] ? 'Passed, ' : 'Not passed yet, ' ) . $it['score'] . '%';
            }
            if ( 'assignments' === $it['type'] && $it['sub'] ) {
                $it['status'] = 'Sent ' . get_the_date( 'j M', $it['sub'] );
                $it['assess']['text'] = st_status_label( $it['sub'] );
            }
            $steps[] = $it;
        }
        if ( ! $steps ) continue;
        $states = array_column( $steps, 'state' );
        $scores = array_filter( array_column( $steps, 'score' ), 'is_int' );
        $m['steps'] = $steps;
        $m['count'] = count( array_keys( $states, 'done', true ) );
        $m['quiz_score'] = $scores ? max( $scores ) : null;
        $m['resubmit'] = in_array( 'resubmit', $states, true );
        $m['awaiting'] = in_array( 'awaiting', $states, true );
        $m['name'] = preg_replace( '/^Module [0-9]+: /', '', $m['title'] );
        $m['minutes'] = st_minutes( (int) get_user_meta( $uid, '_st_time_' . $m['id'], true ) );
        $plan[] = $m;
    }
    return $plan;
}

function st_learning_home( $content ) {
    if ( ! st_is_learning_page() || ! is_main_query() || ! in_the_loop() || get_the_ID() !== get_queried_object_id()
        || ! is_user_logged_in() || ! function_exists( 'tutor_utils' ) ) return $content;
    if ( 'account' === sanitize_key( $_GET['learning'] ?? '' ) ) return st_account_page();
    if ( 'record' === sanitize_key( $_GET['learning'] ?? '' ) && tutor_utils()->is_enrolled( st_course_id(), get_current_user_id() ) ) return st_record_page();
    $user = wp_get_current_user();
    $course = st_course_id();
    $preview = current_user_can( 'manage_options' ) && ! tutor_utils()->is_enrolled( $course, $user->ID );
    if ( ! $preview && ! tutor_utils()->is_enrolled( $course, $user->ID ) ) return $content;
    // Administrators see the page as visitors do, and My learning as a preview behind its own link.
    if ( $preview && ! isset( $_GET['learning'] ) ) return $content;
    $progress = st_progress_of( $user->ID, $course );
    $plan = st_learning_plan( $user->ID, $course, $progress );
    if ( ! $plan ) return $content;
    $tabs = array( 'overview'=>'Overview', 'modules'=>'Modules', 'assignments'=>'Assignments', 'resources'=>'Resources', 'progress'=>'Progress' );
    $tab = sanitize_key( $_GET['learning'] ?? 'overview' );
    if ( ! isset( $tabs[ $tab ] ) ) $tab = 'overview';

    $total = $progress['total'];
    $finished = $progress['done'];
    $wait_count = $progress['awaiting'];
    $pct = $progress['percent'];
    $total_mins = $sub_count = $pass_count = $mods_done = 0;
    $quiz_vals = array();
    foreach ( $plan as $module ) {
        $total_mins += (int) $module['minutes'];
        if ( null !== $module['quiz_score'] ) $quiz_vals[] = $module['quiz_score'];
        if ( $module['count'] === count( $module['steps'] ) ) $mods_done++;
        foreach ( $module['steps'] as $step ) {
            if ( 'assignments' !== $step['type'] || ! $step['sub'] ) continue;
            $sub_count++;
            if ( $step['done'] ) $pass_count++;
        }
    }
    // The next step as array( module, activity ).
    $step = st_next_step( $progress );
    $next = null;
    foreach ( $plan as $module ) {
        foreach ( $module['steps'] as $s ) if ( $step && $s['id'] === $step['id'] ) $next = array( $module, $s );
    }
    $redo_next = $next && 'resubmit' === $next[1]['state'];
    $quiz_again = $next && 'failed' === $next[1]['state'];
    $avg_quiz = $quiz_vals ? (int) round( array_sum( $quiz_vals ) / count( $quiz_vals ) ) : null;
    $all_passed = $total && $finished === $total;
    $record = $all_passed ? st_record_of( $user->ID ) : null;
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
          <a href="<?php echo esc_url( st_learning_url( $slug ) ); ?>" <?php if ( $slug === $tab ) echo 'aria-current="page"'; ?>><?php echo esc_html( $name ); ?></a>
        <?php endforeach; ?>
      </nav>

      <?php if ( 'overview' === $tab ) : ?>
      <section class="ac-hero-summary" aria-label="Your progress summary">
        <div class="ac-ring-wrap">
          <div class="st-donut st-donut--sm" style="--p:<?php echo $pct; ?>" role="img" aria-label="Course progress <?php echo $pct; ?>%"><span class="st-donut__n"><?php echo $pct; ?>%</span></div>
          <div class="ac-ring-meta">
            <strong><?php echo esc_html( $finished . ' of ' . $total . ' activities done' ); ?></strong>
            <span><?php echo esc_html( $mods_done . ' of ' . count( $plan ) . ' modules completed' ); ?></span>
            <?php if ( $wait_count ) : ?><span><?php echo (int) $wait_count; ?> awaiting review</span><?php endif; ?>
          </div>
        </div>
        <div class="ac-stat-pills">
          <div class="ac-pill"><span class="ac-pill__n<?php echo null === $avg_quiz ? ' is-text' : ''; ?>"><?php echo null === $avg_quiz ? 'No quizzes yet' : esc_html( $avg_quiz . '%' ); ?></span><span class="ac-pill__l">Average quiz</span></div>
          <div class="ac-pill"><span class="ac-pill__n"><?php echo (int) $pass_count; ?> of <?php echo count( $plan ); ?></span><span class="ac-pill__l">Tasks passed</span></div>
          <div class="ac-pill"><span class="ac-pill__n"><?php echo (int) $total_mins; ?> min</span><span class="ac-pill__l">Time spent</span></div>
        </div>
      </section>

      <div class="ac-banner"><div>
        <small><?php echo $next ? 'Next step · Module ' . (int) $next[0]['n'] . ' of ' . count($plan) : ( $all_passed ? 'All activities passed' : 'Nothing to do right now' ); ?></small>
        <h2><?php echo $next ? esc_html( $next[0]['name'] ) : ( $all_passed ? 'You finished SAFE TRADE' : 'Your work is with Meno' ); ?></h2>
        <?php if ( $redo_next ) : $a = $next[1]['assess']; ?>
        <p><span class="st-badge st-badge--resubmit">Resubmission required</span> <?php echo esc_html( $next[1]['label'] . ': marked ' . (int) $a['marks'] . ' of ' . (int) $a['total'] . ', pass mark ' . (int) $a['pass'] . '. Read the feedback and upload an improved version.' ); ?></p>
        <a class="st-btn" href="<?php echo esc_url( get_permalink( $next[1]['id'] ) . '#st-assign' ); ?>">Resubmit assignment &nbsp; →</a>
        <?php elseif ( $quiz_again ) : ?>
        <p>Knowledge quiz: not passed yet. See which answers were wrong and why, then try again.</p>
        <a class="st-btn" href="<?php echo esc_url( get_permalink( $next[1]['id'] ) ); ?>">Go to the quiz &nbsp; →</a>
        <?php else : ?>
        <p><?php echo $next ? esc_html( $next[1]['label'] ) : ( $all_passed ? 'Your marks and feedback are here whenever you need them.' : 'You will see the mark and feedback here when staff have checked it.' ); ?></p>
        <a class="st-btn" href="<?php echo esc_url( $next ? get_permalink( $next[1]['id'] ) : st_learning_url( 'assignments' ) ); ?>"><?php echo $next ? ( $progress['started'] ? 'Continue learning' : 'Start learning' ) : 'View assignments'; ?> &nbsp; →</a>
        <?php endif; ?>
      </div><?php if ($photo) : ?><img src="<?php echo esc_url($photo); ?>" alt="A cook rinses tomatoes" width="760" height="760" loading="eager"><?php endif; ?></div>

      <div class="ac-cert-card<?php echo $all_passed ? ' is-ready' : ''; ?>">
        <div>
          <strong><?php echo $record ? 'Your completion record is ready' : ( $all_passed ? 'You passed everything' : 'Course completion status' ); ?></strong>
          <p><?php
          if ( $all_passed ) {
              echo $record ? 'Meno has confirmed it. Open it to print it or share it as a picture.' : 'Meno&#8217;s team still has to confirm your completion record. You can already look at it.';
          } elseif ( $redo_next ) {
              echo 'One assignment needs a resubmission before completion. Use the button above to upload an updated file.';
          } elseif ( $wait_count > 0 ) {
              echo esc_html( $wait_count . ( 1 === $wait_count ? ' assignment is' : ' assignments are' ) . ' awaiting review by Meno staff. You can keep working on the next module meanwhile.' );
          } else {
              $rem = max( 0, count( $plan ) - $mods_done );
              echo esc_html( $rem . ( 1 === $rem ? ' module' : ' modules' ) . ' remaining to complete all four SAFE TRADE modules and earn your completion record.' );
          }
          ?></p>
        </div>
        <a class="st-btn st-btn--light st-btn--small" href="<?php echo esc_url( $all_passed ? st_record_url() : st_learning_url( 'progress' ) ); ?>"><?php echo $all_passed ? 'Open my record' : 'View progress'; ?></a>
      </div>
      <?php endif; ?>

      <?php if ( 'progress' === $tab ) : ?>
      <div class="ac-meter"><strong>Activity progress</strong><span><?php echo "$finished of $total activities · $pct%"; ?></span>
        <progress aria-label="Activities finished" value="<?php echo $finished; ?>" max="<?php echo $total; ?>"></progress></div>
      <div class="ac-stat-pills ac-stat-pills--wide">
        <div class="ac-pill"><span class="ac-pill__n"><?php echo $pct; ?>%</span><span class="ac-pill__l">Activities done</span></div>
        <div class="ac-pill"><span class="ac-pill__n<?php echo null === $avg_quiz ? ' is-text' : ''; ?>"><?php echo null === $avg_quiz ? 'No quizzes yet' : esc_html( $avg_quiz . '%' ); ?></span><span class="ac-pill__l">Average quiz score</span></div>
        <div class="ac-pill"><span class="ac-pill__n"><?php echo (int) $pass_count; ?> passed</span><span class="ac-pill__l"><?php echo (int) $sub_count; ?> assignments sent</span></div>
        <div class="ac-pill"><span class="ac-pill__n"><?php echo (int) $total_mins; ?> min</span><span class="ac-pill__l">Total active time</span></div>
      </div>
      <?php endif; ?>

      <h2><?php echo 'overview' === $tab ? 'Module checklist' : esc_html($tabs[$tab]); ?></h2>
      <?php if ('progress' === $tab) : ?><p class="ac-lead">An activity counts when the lesson is complete, the quiz is passed, or staff have passed your assignment.</p><?php endif; ?>

      <?php if ( 'assignments' === $tab && 0 === $sub_count ) : ?>
      <div class="ac-empty">
        <strong>No assignments uploaded yet</strong>
        <p>Each module has one short practical task you can complete in your kitchen and upload as photos or a PDF from your phone. Open Module 1 below to begin.</p>
      </div>
      <?php endif; ?>

      <?php if ( in_array( $tab, array( 'assignments', 'progress' ), true ) ) : ?>
      <ul class="ac-legend" aria-label="Assignment status key">
        <li><span class="st-badge st-badge--awaiting">Awaiting review</span> your work arrived, staff have not marked it yet</li>
        <li><span class="st-badge st-badge--passed">Passed</span> marked at or above the pass mark, so it counts as done</li>
        <li><span class="st-badge st-badge--resubmit">Resubmission required</span> marked below the pass mark, please upload again</li>
      </ul>
      <?php endif; ?>

      <?php foreach ( $plan as $m ) :
        $open = 'overview' !== $tab && 'modules' !== $tab || ($next && $next[0]['id'] === $m['id']);
        $done = $m['count'] === count($m['steps']);
        $m_pct = count( $m['steps'] ) ? (int) round( 100 * $m['count'] / count( $m['steps'] ) ) : 0;
        if ( $m['resubmit'] ) $state = $m['count'] . ' of ' . count($m['steps']) . ' done · Resubmit';
        elseif ( $m['awaiting'] ) $state = $m['count'] . ' of ' . count($m['steps']) . ' done · Awaiting review';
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
          <?php if ('progress' === $tab) : ?><p class="ac-unit__time"><?php echo (int) $m['minutes']; ?> min active in this module<?php echo null !== $m['quiz_score'] ? ' · Best quiz score ' . (int) $m['quiz_score'] . '%' : ' · No quiz yet'; ?></p><?php endif; ?>
          <?php foreach ( $m['steps'] as $item ) :
            $id = $item['id'];
            if ( 'assignments' === $tab && 'assignments' !== $item['type'] ) continue;
            if ( 'resources' !== $tab ) : ?>
            <?php $redo = 'resubmit' === ( $item['assess']['key'] ?? '' ); ?>
            <a class="ac-row<?php echo $redo ? ' is-resubmit' : ''; ?>" href="<?php echo esc_url(get_permalink($id) . ( $redo ? '#st-assign' : '' )); ?>"><span><?php echo esc_html('assignments' === $tab ? get_the_title($id) : $item['label']); ?></span><em><?php echo esc_html($item['status']); ?><?php if ( $item['assess'] ) : ?> <span class="st-badge st-badge--<?php echo esc_attr( $item['assess']['key'] ); ?>"><?php echo esc_html( $item['assess']['text'] ); ?></span><?php endif; ?><?php echo $redo ? ' Resubmit' : ''; ?> ›</em></a>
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
                <a class="ac-row" href="<?php echo esc_url(get_permalink($id).'#transcript'); ?>"><span>Read transcript</span><em>Open lesson ›</em></a>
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
        return ! in_array( $item->url, array( home_url('/staff-area/'), home_url('/handover/'), home_url('/demo-guide/') ), true );
    } );
} );

add_action( 'wp_footer', function () {
    if ( is_page( 'user-guide' ) ) echo '<script>document.querySelector("[data-print]")?.addEventListener("click",()=>print());</script>';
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

// Someone who is already logged in needs no Log in button: offer their own work instead.
add_filter( 'the_content', function ( $html ) {
    if ( ! ( st_is_learning_page() || is_front_page() ) || ! is_user_logged_in() ) return $html;
    if ( current_user_can( 'manage_options' ) ) $own = array( st_learning_url( 'overview' ), 'Preview My learning' );
    elseif ( current_user_can( 'st_view_reports' ) ) $own = array( home_url( '/staff-area/' ), 'Open the staff area' );
    else $own = array( st_learning_url(), 'Go to My learning' );
    return preg_replace( '~(<a class="st-btn st-btn--ghost" href=")[^"]*(">)Log in</a>~', '${1}' . esc_url( $own[0] ) . '${2}' . $own[1] . '</a>', $html );
}, 100 );

// The browser tab of the front page names Meno, not only the course.
add_filter( 'document_title_parts', function ( $parts ) {
    if ( is_front_page() ) return array( 'title' => 'Meno Safe & Sustainable Foods', 'site' => 'SAFE TRADE' );
    if ( st_is_learning_page() ) $parts['title'] = is_user_logged_in() && ! current_user_can( 'st_view_reports' ) ? 'My learning' : 'Food safety course';
    return $parts;
} );
