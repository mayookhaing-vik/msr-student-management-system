<?php
/**
 * ONE LOGGED CLASS (Admin, read-only) — who taught it, when, and every student's
 * Present / Absent mark. Opened from a teacher's "Classes & attendance logged".
 */
require_once __DIR__ . '/includes/teachers_lib.php';
tt_guard();

$sid = int_param('session_id');
$c = fetch_one($pdo,
    "SELECT cs.session_id, cs.session_date, cs.duration_minutes, cs.marked_at, gs.section_id, gs.section_label, gs.year_id,
            s.school_name, s.school_type, s.state_region, s.district, s.address, ay.year_name,
            u.user_id AS teacher_id, u.full_name AS teacher_name
       FROM class_sessions cs
       JOIN grade_sections gs ON gs.section_id = cs.section_id JOIN schools s ON s.school_id = gs.school_id
       JOIN academic_years ay ON ay.year_id = gs.year_id
       LEFT JOIN teacher_assignments ta ON ta.assignment_id = cs.assignment_id
       LEFT JOIN users u ON u.user_id = ta.user_id
      WHERE cs.session_id = ?", [$sid]);
if (!$c) { not_found('That class does not exist.'); }

$st = $pdo->prepare("SELECT st.full_name, st.student_code, a.status FROM attendance a JOIN students st ON st.student_id = a.student_id WHERE a.session_id = ? ORDER BY st.full_name");
$st->execute([$sid]);
$marks = $st->fetchAll();
$pres = 0; foreach ($marks as $m) { if ($m['status'] === 'present') { $pres++; } }
$abs = count($marks) - $pres;
$rate = count($marks) ? round($pres / count($marks) * 100) : 0;

$tid = (int)($c['teacher_id'] ?? 0);
$back = $tid ? 'teacher-view.php?user_id=' . $tid . '&year_id=' . (int)$c['year_id'] : 'teachers.php?view=classes&year_id=' . (int)$c['year_id'];

$page_title = 'Class of ' . tt_date($c['session_date']);
$active     = 'teachers';
$crumbs     = [['Home', 'index.php'], ['Teachers', 'teachers.php?year_id=' . (int)$c['year_id']]];
if ($tid) { $crumbs[] = [$c['teacher_name'], $back]; }
$crumbs[]   = ['Class of ' . tt_date($c['session_date'], 'j M Y'), null];
include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="assets/css/teachers.css?v=<?= (int)@filemtime(__DIR__ . '/assets/css/teachers.css') ?>">

<div class="page-head">
    <div>
        <div class="h1row"><h1>Class of <?= e(tt_date($c['session_date'])) ?></h1><span class="head-chip"><?= e(year_label($c['year_name'])) ?></span></div>
        <div class="desc"><?= e($c['school_name']) ?> · Section <?= e($c['section_label']) ?> · <?= e(tt_loc_line($c)) ?> <?= school_chip($c['school_type']) ?></div>
    </div>
    <a class="btn-ghost" href="<?= e($back) ?>">&larr; Back</a>
</div>

<div class="kpis tt-kpis">
    <div class="kpi"><div class="k-label">Taught by</div><div class="k-num tt-k-sm"><?= $tid ? '<a href="' . e($back) . '">' . e($c['teacher_name']) . '</a>' : 'Admin / import' ?></div><div class="k-sub">saved <?= e(tt_date($c['marked_at'], 'j M, H:i')) ?></div></div>
    <div class="kpi"><div class="k-label">Duration</div><div class="k-num"><?= (int)$c['duration_minutes'] ?><small class="tt-unit"> min</small></div></div>
    <div class="kpi"><div class="k-label">Present</div><div class="k-num"><?= $pres ?></div><div class="k-sub"><?= $rate ?>% attendance</div></div>
    <div class="kpi"><div class="k-label">Absent</div><div class="k-num"><?= $abs ?></div></div>
</div>

<div class="sec-label">Student attendance</div>
<div class="panel">
    <div class="cols ac-grid"><div>Student ID</div><div>Student</div><div>Status</div></div>
    <?php if (!$marks): ?><div class="empty-row">No attendance marks were saved for this class.</div><?php endif; ?>
    <?php foreach ($marks as $m): ?>
        <div class="tt-row ac-grid student-row">
            <div class="st-code mono" data-label="Student ID"><?= e($m['student_code']) ?></div>
            <div class="c-main st-name"><?= e($m['full_name']) ?></div>
            <div data-label="Status"><span class="chip <?= $m['status'] === 'present' ? 'status-complete' : 'status-fail' ?>"><?= $m['status'] === 'present' ? 'Present' : 'Absent' ?></span></div>
        </div>
    <?php endforeach; ?>
</div>

<?php $hist = tt_class_history($pdo, $sid); ?>
<div class="sec-label" style="margin-top:22px">Record history — edits and the teacher's notes</div>
<div class="panel">
    <?php if (!$hist): ?><div class="empty-row">No history was recorded for this class.</div><?php endif; ?>
    <?php foreach ($hist as $h): ?>
        <div class="eh-row">
            <div class="eh-when"><?= e(tt_date($h['created_at'])) ?><small><?= e(tt_date($h['created_at'], 'H:i')) ?></small></div>
            <div><span class="chip <?= $h['action'] === 'UPDATE' ? 'plan' : 'cur' ?>"><?= $h['action'] === 'UPDATE' ? 'Edited' : 'Recorded' ?></span>
                <span class="eh-who"><?= e($h['full_name']) ?></span>
                <div class="eh-text"><?= e($h['details']) ?></div></div>
        </div>
    <?php endforeach; ?>
</div>

<script src="assets/js/teachers.js"></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>