<?php
/** ACADEMIC YEARS — step 1: the school year is the spine. Pick a year; everything else opens inside it. */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
$uid  = t_user_id();
$pick = t_pick_year($pdo, $uid);
$sel  = $pick['year'] ? (int)$pick['year']['year_id'] : 0;

$mine = "gs.section_id IN (SELECT section_id FROM teacher_assignments WHERE user_id = ?)";
$st = $pdo->prepare(
    "SELECT ay.*,
        (SELECT COUNT(*) FROM grade_sections gs WHERE gs.year_id = ay.year_id AND $mine) AS sec_n,
        (SELECT COUNT(DISTINCT gs.school_id) FROM grade_sections gs WHERE gs.year_id = ay.year_id AND $mine) AS school_n,
        (SELECT COUNT(*) FROM student_enrollments se JOIN students st ON st.student_id = se.student_id
           JOIN grade_sections gs ON gs.section_id = se.section_id
          WHERE gs.year_id = ay.year_id AND st.is_active = 1 AND $mine) AS stu_n,
        (SELECT COALESCE(SUM(cs.duration_minutes), 0) FROM class_sessions cs JOIN grade_sections gs ON gs.section_id = cs.section_id
          WHERE gs.year_id = ay.year_id AND $mine) AS min_n
       FROM academic_years ay ORDER BY ay.start_date DESC");
$st->execute([$uid, $uid, $uid, $uid]);
$years = $st->fetchAll();

$t_title = 'Academic Years'; $t_active = 'years';
$t_crumbs = [['Home', 'home.php'], ['Academic Years', null]];
include __DIR__ . '/includes/t_top.php';
?>
<div class="page-head">
    <div>
        <h1>Academic Years</h1>
        <p class="desc">Pick an academic year — your sections, students and classes open from here.</p>
    </div>
</div>

<div class="filterbar">
    <div class="count" style="margin-left:0"><b><?= count($years) ?></b> academic years</div>
</div>

<div class="panel">
    <div class="cols year-grid"><div>Academic year</div><div>Status</div><div>Duration</div><div>My teaching</div><div></div></div>
    <?php if (!$years): ?><div class="empty-row">No academic years exist yet. An administrator creates them.</div><?php endif; ?>
    <?php foreach ($years as $y):
        $status = t_year_status($y); $has = (int)$y['sec_n'] > 0; ?>
        <a class="year-row <?= $status === 'current' ? 'cur' : '' ?> <?= !$has ? 'dim' : '' ?>" href="set-year.php?year_id=<?= (int)$y['year_id'] ?>&amp;back=my-sections.php">
            <div class="yr-name"><?= t_e(str_replace('-', ' – ', $y['year_name'])) ?>
                <?php if ((int)$y['year_id'] === $sel): ?><span class="chip opened">Viewing</span><?php endif; ?></div>
            <div><?= t_year_chip($y) ?></div>
            <div class="yr-dates" data-label="Duration"><?= t_e(t_date($y['start_date'], 'M Y')) ?> → <?= t_e(t_date($y['end_date'], 'M Y')) ?></div>
            <div class="yr-meta">
                <?php if ($has): ?>
                    <?= (int)$y['school_n'] ?> school<?= (int)$y['school_n'] === 1 ? '' : 's' ?> · <?= (int)$y['sec_n'] ?> section<?= (int)$y['sec_n'] === 1 ? '' : 's' ?>
                    · <?= (int)$y['stu_n'] ?> students · <?= t_e(t_hours($y['min_n'])) ?> h taught
                <?php else: ?>No sections assigned to you<?php endif; ?>
            </div>
            <div class="cell-chev"><?= t_icon('chev') ?></div>
        </a>
    <?php endforeach; ?>
</div>
<p class="f-note">Everything in this portal — sections, attendance history, logging a class — follows the academic year you choose here or in the top bar.</p>
<?php include __DIR__ . '/includes/t_bottom.php'; ?>
