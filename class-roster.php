<?php
/** ONE SECTION — school card (with location + academic year) and its students. */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
$uid = t_user_id();

$section = t_my_section($pdo, $uid, (int)($_GET['section_id'] ?? 0));
if (!$section) { t_flash('err', 'That section is not assigned to you.'); t_redirect('my-sections.php'); }
t_remember_year($section['year_id']);
$locked = t_section_locked($section);          // past academic year = read-only                  // opening a section moves the portal into its academic year

$roster = t_roster($pdo, (int)$section['section_id']);
$logged = (int)$section['logged_minutes'];
$totalH = (float)$section['total_contact_hours'];
$minH   = (float)$section['min_attended_hours'];

$t_title = $section['school_name'] . ' ' . $section['section_label']; $t_active = 'sections';
$t_switch_back = 'my-sections.php';
$t_crumbs = [['Home', 'home.php'], ['My Sections', 'my-sections.php'], [$section['section_label'] . ' · ' . $section['school_name'], null]];
include __DIR__ . '/includes/t_top.php';
?>
<div class="school-card">
    <div class="sc-left">
        <div class="sc-nm"><?= t_e($section['school_name']) ?> · Section <?= t_e($section['section_label']) ?> <?= t_type_chip($section['school_type']) ?></div>
        <div class="sc-meta">
            <span><?= t_icon('pin') ?> <?= t_e(t_loc_line($section)) ?></span>
            <span><?= t_e(t_ctype_label($section['class_type'])) ?></span>
            <span><?= t_e($section['grades'] ?: '') ?><?= $section['batch_name'] ? ' · ' . t_e($section['batch_name']) : '' ?></span>
            <span><?= t_e(t_window($section)) ?></span>
            <span><?= count($roster) ?> students · <?= (int)$section['class_count'] ?> classes</span>
        </div>
        <div class="sc-hrs"><?= t_hrs($logged, $totalH, null) ?><div class="cell-meta">A student passes by attending <?= t_e(t_hours($minH * 60)) ?> h of the <?= t_e(t_hours($totalH * 60)) ?> h course.</div></div>
    </div>
    <div class="sc-right btn-row">
        <a class="btn-ghost" href="class-history.php?section_id=<?= (int)$section['section_id'] ?>">History</a>
        <?php if ($locked): ?><span class="chip past lock-chip">Locked · academic year ended</span>
        <?php else: ?><a class="btn-primary" href="log-class.php?section_id=<?= (int)$section['section_id'] ?>"><?= t_icon('plus') ?>Log a class</a><?php endif; ?>
    </div>
</div>

<div class="filterbar">
    <div class="search">
        <svg class="mag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="5.5"/><path d="M15 15l4.5 4.5"/></svg>
        <input type="search" placeholder="Search students…" autocomplete="off" data-filter="#stuRows .t-row" aria-label="Search students">
    </div>
    <div class="count"><b><?= count($roster) ?></b> students</div>
</div>

<div class="panel">
    <div class="cols stu-grid"><div>Student ID</div><div>Student</div><div>Gender</div><div>Hours attended</div><div>Absences</div><div>Status</div></div>
    <div id="stuRows">
    <?php if (!$roster): ?><div class="empty-row">No students are enrolled in this section yet.</div><?php endif; ?>
    <?php foreach ($roster as $r): [$cls, $txt] = t_student_status($r['present_min'], $logged, $section); ?>
        <div class="t-row student-row stu-grid" data-text="<?= t_e(strtolower($r['full_name'] . ' ' . $r['student_code'])) ?>">
            <div class="st-code mono" data-label="Student ID"><?= t_e($r['student_code']) ?></div>
            <div class="c-main st-name"><?= t_e($r['full_name']) ?></div>
            <div class="st-gender" data-label="Gender"><?= t_e($r['gender'] ? ucfirst($r['gender']) : '—') ?></div>
            <div data-label="Hours attended"><?= t_hrs($r['present_min'], $totalH, $minH) ?></div>
            <div class="st-gender" data-label="Absences"><?= (int)$r['absent_count'] ?></div>
            <div data-label="Status"><span class="chip <?= t_e($cls) ?>"><?= t_e($txt) ?></span></div>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<p class="f-note">Leave exceptions are approved by an administrator when the course ends; attendance here is always recorded as it happened.</p>
<?php include __DIR__ . '/includes/t_bottom.php'; ?>