<?php
/** DASHBOARD — the current academic year at a glance. */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
$uid  = t_user_id();
$pick = t_pick_year($pdo, $uid);
$year = $pick['year'];
$yid  = $year ? (int)$year['year_id'] : 0;
$sections = $yid ? t_my_sections($pdo, $uid, $yid) : [];

$students = $minutes = $classes = 0; $totalMin = 0; $regions = []; $needToday = [];
$yearLive = $year && t_year_status($year) === 'current';
foreach ($sections as $s) {
    $students += (int)$s['student_count']; $minutes += (int)$s['logged_minutes']; $classes += (int)$s['class_count'];
    $totalMin += (int)round($s['total_contact_hours'] * 60);
    if (t_region($s) !== '') { $regions[t_region($s)] = true; }
    if ($yearLive && (int)$s['today_count'] === 0) { $needToday[] = $s; }
}

$recent = [];
if ($yid) {
    $st = $pdo->prepare(
        "SELECT cs.session_id, cs.session_date, cs.duration_minutes, gs.section_label, s.school_name,
                (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id AND a.status = 'present') AS present_n,
                (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id AND a.status = 'absent')  AS absent_n
           FROM class_sessions cs JOIN grade_sections gs ON gs.section_id = cs.section_id JOIN schools s ON s.school_id = gs.school_id
          WHERE gs.year_id = ? AND cs.section_id IN (SELECT section_id FROM teacher_assignments WHERE user_id = ?)
          ORDER BY cs.session_date DESC, cs.session_id DESC LIMIT 6");
    $st->execute([$yid, $uid]);
    $recent = $st->fetchAll();
}

$hour  = (int)date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$t_title = 'Dashboard'; $t_active = 'dashboard';
$t_crumbs = [['Home', null]];
include __DIR__ . '/includes/t_top.php';
?>
<div class="page-head">
    <div>
        <div class="h1row"><h1><?= t_e($greet) ?>, <?= t_e($_SESSION['t_full_name']) ?></h1></div>
        <p class="desc"><?= t_e(date('l, j F Y')) ?> · Showing academic year <b><?= $year ? t_e(str_replace('-', ' – ', $year['year_name'])) : '—' ?></b></p>
    </div>
    <div class="btn-row hd-year">
        <!-- the ONLY academic-year switcher in the teacher portal (same look as the Admin Teachers page) -->
        <form class="year-dd" method="get" action="set-year.php">
            <input type="hidden" name="back" value="home.php">
            <label class="yd-label" for="yrSel">Academic year</label>
            <select class="yd-select" id="yrSel" name="year_id" data-autosubmit>
                <?php foreach ($pick['options'] as $o): ?>
                    <option value="<?= (int)$o['year_id'] ?>" <?= $year && (int)$o['year_id'] === (int)$year['year_id'] ? 'selected' : '' ?>><?= t_e(t_year_label($o)) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</div>

<?php if ($pick['fallback'] && $pick['current']): ?>
    <div class="note-bar"><b>No sections in <?= t_e(str_replace('-', ' – ', $pick['current']['year_name'])) ?> yet.</b> Showing your most recent academic year — an administrator assigns sections to you.</div>
<?php endif; ?>

<div class="kpis">
    <div class="kpi gold"><div class="k-label">Academic year</div><div class="k-num"><?= $year ? t_e(str_replace('-', ' – ', $year['year_name'])) : '—' ?></div>
        <div class="k-sub"><?= $year ? t_e(ucfirst(t_year_status($year))) . ' · ' . t_e(t_date($year['start_date'], 'M Y')) . ' → ' . t_e(t_date($year['end_date'], 'M Y')) : '' ?></div></div>
    <div class="kpi"><div class="k-label">Sections</div><div class="k-num"><?= count($sections) ?></div><div class="k-sub"><?= count($regions) ?> location<?= count($regions) === 1 ? '' : 's' ?></div></div>
    <div class="kpi"><div class="k-label">Students</div><div class="k-num"><?= $students ?></div><div class="k-sub">in my sections</div></div>
    <div class="kpi"><div class="k-label">Hours taught</div><div class="k-num"><?= t_e(t_h1($minutes)) ?><small style="font-size:13px;font-weight:600;color:var(--ink-dim)"> / <?= t_e(t_hours($totalMin)) ?> h</small></div><div class="k-sub">this academic year</div></div>
    <div class="kpi"><div class="k-label">Classes logged</div><div class="k-num"><?= $classes ?></div><div class="k-sub">this academic year</div></div>
</div>

<?php if ($needToday): ?>
<div class="note-bar">
    <b>Taught a class today?</b> Nothing is logged yet for <?= t_e(date('j M')) ?> in:
    <span class="chips"><?php foreach ($needToday as $s): ?><a class="btn-ghost" href="log-class.php?section_id=<?= (int)$s['section_id'] ?>"><?= t_e($s['section_label'] . ' · ' . $s['school_name']) ?></a><?php endforeach; ?></span>
</div>
<?php endif; ?>

<div class="dash-grid">
    <div>
        <div class="sec-label">My sections this year</div>
        <div class="panel">
            <?php if (!$sections): ?><div class="empty-row">No sections assigned to you in this academic year.</div><?php endif; ?>
            <?php foreach ($sections as $s): ?>
                <a class="link-row" href="class-roster.php?section_id=<?= (int)$s['section_id'] ?>">
                    <div>
                        <div class="lk-t"><?= t_e($s['school_name']) ?> · <?= t_e($s['section_label']) ?> <?= t_type_chip($s['school_type']) ?></div>
                        <div class="lk-s"><?= t_icon('pin') ?> <?= t_e(t_loc_line($s)) ?> · <?= t_e(t_ctype_label($s['class_type'])) ?> · <?= (int)$s['student_count'] ?> students</div>
                    </div>
                    <div class="lk-hrs"><?= t_hrs($s['logged_minutes'], $s['total_contact_hours'], $s['min_attended_hours']) ?></div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <div>
        <div class="sec-label">Recent classes</div>
        <div class="panel">
            <?php if (!$recent): ?><div class="empty-row">No classes logged in this academic year yet.</div><?php endif; ?>
            <?php foreach ($recent as $r): ?>
                <div class="log-row">
                    <div class="lg-when"><?= t_e(t_date($r['session_date'], 'j M Y')) ?></div>
                    <div><span class="lg-act"><?= t_e($r['section_label']) ?></span><?= t_e($r['school_name']) ?> · <?= (int)$r['duration_minutes'] ?> min</div>
                    <div class="lg-who"><a class="lnk-dash" href="class-view.php?session_id=<?= (int)$r['session_id'] ?>"><?= (int)$r['present_n'] ?>/<?= (int)$r['present_n'] + (int)$r['absent_n'] ?> present</a></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php include __DIR__ . '/includes/t_bottom.php'; ?>