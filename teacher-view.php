<?php
/**
 * ════════════════════════════════════════════════════════════════════
 *  ONE TEACHER (Admin) — profile, assigned sections and the classes /
 *  attendance they logged, all inside the chosen academic year.
 *  Forms post to teachers.php (assign · unassign). Reset password / activate / deactivate live in Manage Users.
 * ════════════════════════════════════════════════════════════════════
 */
require_once __DIR__ . '/includes/teachers_lib.php';
tt_guard();

$uid = int_param('user_id');
$teacher = tt_get_teacher($pdo, $uid);
if (!$teacher) { not_found('That teacher does not exist.'); }

$years = tt_years($pdo);
$year  = tt_pick_year($years);
$yid   = $year ? (int)$year['year_id'] : 0;

/* my numbers for the year */
$mine = null;
foreach (tt_teachers($pdo, $yid) as $t) { if ((int)$t['user_id'] === $uid) { $mine = $t; } }

/* assigned sections */
$st = $pdo->prepare(
    "SELECT ta.assignment_id, ta.assigned_date, gs.section_id, gs.section_label, gs.total_contact_hours, gs.min_attended_hours,
            s.school_name, s.school_type, s.class_type, s.state_region, s.district, s.address, b.batch_name,
            (SELECT COUNT(*) FROM student_enrollments se JOIN students st ON st.student_id = se.student_id WHERE se.section_id = gs.section_id AND st.is_active = 1) AS student_n,
            (SELECT COALESCE(SUM(cs.duration_minutes), 0) FROM class_sessions cs WHERE cs.section_id = gs.section_id) AS min_n,
            (SELECT COUNT(*) FROM class_sessions cs WHERE cs.assignment_id = ta.assignment_id) AS my_classes
       FROM teacher_assignments ta JOIN grade_sections gs ON gs.section_id = ta.section_id
       JOIN schools s ON s.school_id = gs.school_id LEFT JOIN batches b ON b.batch_id = gs.batch_id
      WHERE ta.user_id = ? AND gs.year_id = ? ORDER BY s.school_name, gs.section_label");
$st->execute([$uid, $yid]);
$assigned = $st->fetchAll();
$assignedIds = array_map('intval', array_column($assigned, 'section_id'));
$studentSum = array_sum(array_column($assigned, 'student_n'));

/* classes logged (filters) */
$secF = int_param('section_id'); if (!in_array($secF, $assignedIds, true)) { $secF = 0; }
$dre = '/^\d{4}-\d{2}-\d{2}$/';
$from = preg_match($dre, (string)($_GET['from'] ?? '')) ? $_GET['from'] : '';
$to   = preg_match($dre, (string)($_GET['to'] ?? ''))   ? $_GET['to']   : '';
$sql = "SELECT cs.session_id, cs.session_date, cs.duration_minutes, gs.section_label, s.school_name, s.state_region, s.district, s.address,
               (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id AND a.status = 'present') AS present_n,
               (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id AND a.status = 'absent')  AS absent_n
          FROM class_sessions cs JOIN teacher_assignments ta ON ta.assignment_id = cs.assignment_id
          JOIN grade_sections gs ON gs.section_id = cs.section_id JOIN schools s ON s.school_id = gs.school_id
         WHERE ta.user_id = ? AND gs.year_id = ?";
$p = [$uid, $yid];
if ($secF) { $sql .= ' AND cs.section_id = ?'; $p[] = $secF; }
if ($from) { $sql .= ' AND cs.session_date >= ?'; $p[] = $from; }
if ($to)   { $sql .= ' AND cs.session_date <= ?'; $p[] = $to; }
$st = $pdo->prepare($sql . ' ORDER BY cs.session_date DESC, cs.session_id DESC LIMIT 200');
$st->execute($p);
$classes = $st->fetchAll();

/* sections of the year this teacher can still be assigned to */
$free = []; $teachersBySec = tt_section_teachers($pdo, $yid);
foreach (tt_sections($pdo, $yid) as $s) { if (!in_array((int)$s['section_id'], $assignedIds, true)) { $free[] = $s; } }

$page_title = $teacher['full_name'];
$active     = 'teachers';
$crumbs     = [['Home', 'index.php'], ['Teachers', 'teachers.php?year_id=' . $yid], [$teacher['full_name'], null]];
include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="assets/css/teachers.css?v=<?= (int)@filemtime(__DIR__ . '/assets/css/teachers.css') ?>">

<div class="school-card">
    <div class="sc-left">
        <div class="sc-nm"><span class="tt-av"><?= e(tt_initials($teacher['full_name'])) ?></span> <?= e($teacher['full_name']) ?> <?= tt_status_chip($teacher['account_status']) ?></div>
        <div class="sc-meta"><span><?= e($teacher['email']) ?></span><span>Teacher account since <?= e(tt_date($teacher['created_at'])) ?></span></div>
    </div>
    <div class="sc-right tt-actions">
        <form class="year-dd" method="get" action="teacher-view.php">
            <input type="hidden" name="user_id" value="<?= $uid ?>">
            <label class="yd-label" for="tvYear">Academic year</label>
            <select class="yd-select" id="tvYear" name="year_id" data-autosubmit>
                <?php foreach ($years as $y): ?><option value="<?= (int)$y['year_id'] ?>" <?= (int)$y['year_id'] === $yid ? 'selected' : '' ?>><?= e(year_label($y['year_name'])) ?> · <?= e(ucfirst(year_status($y))) ?></option><?php endforeach; ?>
            </select>
        </form>
        <div class="tt-btns">
            <button type="button" class="btn-primary" data-bs-toggle="modal" data-bs-target="#assignSectionModal"<?= $teacher['account_status'] !== 'active' ? ' disabled title="Activate the account in Manage Users first"' : '' ?>>+ Assign section</button>
        </div>
    </div>
</div>

<div class="kpis tt-kpis">
    <div class="kpi gold"><div class="k-label">Academic year</div><div class="k-num"><?= $year ? e(year_label($year['year_name'])) : '—' ?></div><div class="k-sub"><?= $year ? e(ucfirst(year_status($year))) : '' ?></div></div>
    <div class="kpi"><div class="k-label">Sections</div><div class="k-num"><?= count($assigned) ?></div><div class="k-sub">assigned this year</div></div>
    <div class="kpi"><div class="k-label">Students</div><div class="k-num"><?= (int)$studentSum ?></div><div class="k-sub">in those sections</div></div>
    <div class="kpi"><div class="k-label">Classes logged</div><div class="k-num"><?= (int)($mine['class_n'] ?? 0) ?></div><div class="k-sub">last <?= e(tt_date($mine['last_class'] ?? null)) ?></div></div>
    <div class="kpi"><div class="k-label">Hours taught</div><div class="k-num"><?= e(tt_h1($mine['min_n'] ?? 0)) ?></div><div class="k-sub">by this teacher</div></div>
</div>

<div class="sec-label">Assigned sections · <?= $year ? e(year_label($year['year_name'])) : '' ?></div>
<div class="panel">
    <div class="cols as-grid"><div>Section</div><div>School</div><div>Type</div><div>Class type</div><div>Location</div><div>Students</div><div>Hours logged</div><div>Assigned</div><div></div></div>
    <?php if (!$assigned): ?><div class="empty-row">Not assigned to any section in this academic year.</div><?php endif; ?>
    <?php foreach ($assigned as $a): $reg = tt_region($a); ?>
        <div class="tt-row as-grid">
            <div class="c-main"><span class="sec-badge"><?= e($a['section_label']) ?></span></div>
            <div data-label="School"><div class="nm"><?= e($a['school_name']) ?></div></div>
            <div data-label="Type"><?= school_chip($a['school_type']) ?></div>
            <div data-label="Class type" class="cell-loc"><?= e(tt_ctype_label($a['class_type'])) ?></div>
            <div data-label="Location" class="cell-loc"><?= $reg !== '' ? '<span class="tt-regions">' . tt_pin() . e($reg) . '</span>' : '—' ?></div>
            <div data-label="Students" class="cell-loc"><?= (int)$a['student_n'] ?></div>
            <div data-label="Hours logged"><?= tt_hrs($a['min_n'], $a['total_contact_hours'], $a['min_attended_hours']) ?></div>
            <div data-label="Assigned" class="cell-meta"><?= e(tt_date($a['assigned_date'])) ?></div>
            <div class="c-acts">
                <form method="post" action="teachers.php" data-confirm="Remove <?= e($teacher['full_name']) ?> from <?= e($a['section_label'] . ' · ' . $a['school_name']) ?>?">
                    <?= tt_csrf_field() ?><input type="hidden" name="action" value="unassign"><input type="hidden" name="assignment_id" value="<?= (int)$a['assignment_id'] ?>"><input type="hidden" name="return" value="<?= e(tt_self()) ?>">
                    <button class="btn-mini danger" type="submit" <?= (int)$a['my_classes'] > 0 ? 'disabled title="Has logged classes — kept for the attendance history"' : '' ?>>Remove</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="sec-label" style="margin-top:22px">Classes &amp; attendance logged</div>
<form class="filterbar" method="get" action="teacher-view.php">
    <input type="hidden" name="user_id" value="<?= $uid ?>"><input type="hidden" name="year_id" value="<?= $yid ?>">
    <div class="select">Section:
        <select name="section_id" data-autosubmit><option value="0">All sections</option>
            <?php foreach ($assigned as $a): ?><option value="<?= (int)$a['section_id'] ?>" <?= $secF === (int)$a['section_id'] ? 'selected' : '' ?>><?= e($a['section_label'] . ' · ' . $a['school_name']) ?></option><?php endforeach; ?></select></div>
    <div class="select">From: <input type="date" name="from" value="<?= e($from) ?>" data-autosubmit></div>
    <div class="select">To: <input type="date" name="to" value="<?= e($to) ?>" data-autosubmit></div>
    <?php if ($secF || $from || $to): ?><a class="btn-ghost" href="teacher-view.php?user_id=<?= $uid ?>&amp;year_id=<?= $yid ?>">Clear</a><?php endif; ?>
    <div class="count"><b><?= count($classes) ?></b> class<?= count($classes) === 1 ? '' : 'es' ?></div>
</form>
<div class="panel">
    <div class="cols cl-grid"><div>Date</div><div>Section</div><div>School</div><div>Location</div><div>Duration</div><div>Present</div><div>Absent</div><div></div></div>
    <?php if (!$classes): ?><div class="empty-row">No classes logged by this teacher for these filters.</div><?php endif; ?>
    <?php foreach ($classes as $c): $reg = tt_region($c); ?>
        <!-- grid on wrapper div; a.row-main is display:contents (shared style.css) -->
        <div class="tt-row cl-grid">
          <a class="row-main" href="teacher-class.php?session_id=<?= (int)$c['session_id'] ?>&amp;user_id=<?= $uid ?>&amp;year_id=<?= $yid ?>">
            <div class="c-main nm"><?= e(tt_date($c['session_date'])) ?></div>
            <div data-label="Section" class="cell-loc"><?= e($c['section_label']) ?></div>
            <div data-label="School" class="cell-loc"><?= e($c['school_name']) ?></div>
            <div data-label="Location" class="cell-loc"><?= $reg !== '' ? '<span class="tt-regions">' . tt_pin() . e($reg) . '</span>' : '—' ?></div>
            <div data-label="Duration" class="cell-loc"><?= (int)$c['duration_minutes'] ?> min</div>
            <div data-label="Present" class="cell-loc"><?= (int)$c['present_n'] ?></div>
            <div data-label="Absent" class="cell-loc"><?= (int)$c['absent_n'] ?></div>
            <div class="cell-chev c-go"><?= tt_chev() ?></div>
          </a>
        </div>
    <?php endforeach; ?>
</div>

<!-- ═════════ MODAL: ASSIGN SECTION ═════════ -->
<div class="modal fade" id="assignSectionModal" tabindex="-1" aria-labelledby="assignSecTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="teachers.php">
            <?= tt_csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="teacher_id" value="<?= $uid ?>"><input type="hidden" name="return" value="<?= e(tt_self()) ?>">
            <div class="modal-header"><h5 class="modal-title" id="assignSecTitle">Assign a section to <?= e($teacher['full_name']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="f-label">Academic year</div><div class="tt-fixed"><?= $year ? e(year_label($year['year_name'])) : '—' ?></div>
                <label class="f-label" for="as_ctype">Class type</label>
                <select class="f-select" id="as_ctype">
                    <option value="">All class types</option>
                    <?php foreach (tt_ctypes() as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?>
                </select>
                <label class="f-label" for="as_sec">Section <b>*</b></label>
                <select class="f-select" id="as_sec" name="section_id" required>
                    <option value="">— choose a section —</option>
                    <?php foreach ($free as $s): $others = array_column($teachersBySec[(int)$s['section_id']] ?? [], 'full_name'); ?>
                        <option value="<?= (int)$s['section_id'] ?>" data-ctype="<?= e((string)$s['class_type']) ?>"><?= e($s['section_label'] . ' · ' . $s['school_name'] . ' (' . (tt_region($s) ?: 'no location') . ', ' . ($s['school_type'] === 'on_house' ? 'in-house' : 'partner') . ', ' . tt_ctype_label($s['class_type']) . ')') ?><?= $others ? ' — also: ' . e(implode(', ', $others)) : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$free): ?><p class="f-note">This teacher already teaches every section of this academic year.</p><?php else: ?>
                <p class="f-note">Only sections of the selected academic year are listed. A section can have more than one teacher.</p><?php endif; ?>
            </div>
            <div class="modal-footer"><button type="button" class="btn-ghost" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn-primary">Assign</button></div>
        </form>
    </div>
</div>

<script src="assets/js/teachers.js"></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>