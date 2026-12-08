<?php
/**
 * ════════════════════════════════════════════════════════════════════
 *  TEACHERS (Admin) — replaces the blank frame teachersMOK.php
 *  Two views, both scoped to ONE academic year (year dropdown, top right):
 *    ?view=teachers  (default)  teacher list  — add a teacher, open one
 *    ?view=classes              box view      — every section of the year:
 *                               which teacher teaches it, in-house / partner,
 *                               location; filter + sort
 *  ALL form posts of the module land here (assign · unassign) and bounce back with ?ok= / ?err=.
 * ════════════════════════════════════════════════════════════════════
 */
require_once __DIR__ . '/includes/teachers_lib.php';
tt_guard();

/* ══════════ 0. FORM POSTS ══════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back   = tt_safe_back(post_str('return'), 'teachers.php');
    $action = post_str('action');
    if (!tt_csrf_ok()) { redirect_msg($back, 'err', 'The page expired — please try again.'); }

    /* ---- ASSIGN a teacher to a section ---- */
    if ($action === 'assign') {
        $tid = post_int('teacher_id'); $sid = post_int('section_id');
        $t = tt_get_teacher($pdo, $tid);
        $sec = fetch_one($pdo, 'SELECT gs.section_id, gs.section_label, s.school_name FROM grade_sections gs JOIN schools s ON s.school_id = gs.school_id WHERE gs.section_id = ?', [$sid]);
        if (!$t)   { redirect_msg($back, 'err', 'Choose a teacher.'); }
        if (!$sec) { redirect_msg($back, 'err', 'Choose a section.'); }
        if ($t['account_status'] !== 'active') { redirect_msg($back, 'err', $t['full_name'] . ' is inactive — activate the account first.'); }
        if (fetch_one($pdo, 'SELECT assignment_id FROM teacher_assignments WHERE user_id = ? AND section_id = ?', [$tid, $sid])) {
            redirect_msg($back, 'err', $t['full_name'] . ' already teaches ' . $sec['section_label'] . ' at ' . $sec['school_name'] . '.');
        }
        $pdo->prepare('INSERT INTO teacher_assignments (user_id, section_id, assigned_date) VALUES (?, ?, ?)')->execute([$tid, $sid, date('Y-m-d')]);
        tt_audit($pdo, 'CREATE', 'teacher_assignments', (int)$pdo->lastInsertId(), 'Assigned ' . $t['full_name'] . ' to ' . $sec['section_label'] . ' · ' . $sec['school_name']);
        redirect_msg($back, 'ok', $t['full_name'] . ' now teaches ' . $sec['section_label'] . ' at ' . $sec['school_name'] . '.');
    }

    /* ---- UNASSIGN (blocked once the teacher has logged classes there) ---- */
    if ($action === 'unassign') {
        $aid = post_int('assignment_id');
        $a = fetch_one($pdo, 'SELECT ta.assignment_id, u.full_name, gs.section_label, s.school_name,
                                     (SELECT COUNT(*) FROM class_sessions cs WHERE cs.assignment_id = ta.assignment_id) AS used
                                FROM teacher_assignments ta JOIN users u ON u.user_id = ta.user_id
                                JOIN grade_sections gs ON gs.section_id = ta.section_id JOIN schools s ON s.school_id = gs.school_id
                               WHERE ta.assignment_id = ?', [$aid]);
        if (!$a) { redirect_msg($back, 'err', 'That assignment does not exist.'); }
        if ((int)$a['used'] > 0) {
            redirect_msg($back, 'err', $a['full_name'] . ' has logged ' . (int)$a['used'] . ' class' . ((int)$a['used'] === 1 ? '' : 'es') . ' in ' . $a['section_label'] . ' — the assignment is kept so the attendance history stays correct.');
        }
        $pdo->prepare('DELETE FROM teacher_assignments WHERE assignment_id = ?')->execute([$aid]);
        tt_audit($pdo, 'DELETE', 'teacher_assignments', $aid, 'Removed ' . $a['full_name'] . ' from ' . $a['section_label'] . ' · ' . $a['school_name']);
        redirect_msg($back, 'ok', $a['full_name'] . ' no longer teaches ' . $a['section_label'] . ' at ' . $a['school_name'] . '.');
    }

    /* ---- ACTIVATE / DEACTIVATE (accounts are never deleted) ---- */
    if ($action === 'set_status') {
        $uid = post_int('user_id'); $to = post_str('status') === 'active' ? 'active' : 'inactive';
        $t = tt_get_teacher($pdo, $uid);
        if (!$t) { redirect_msg($back, 'err', 'Teacher not found.'); }
        $pdo->prepare("UPDATE users SET account_status = ? WHERE user_id = ? AND role = 'teacher'")->execute([$to, $uid]);
        tt_audit($pdo, 'UPDATE', 'users', $uid, ($to === 'active' ? 'Activated ' : 'Deactivated ') . $t['full_name']);
        redirect_msg($back, 'ok', $t['full_name'] . ($to === 'active' ? ' is active again.' : ' was deactivated and can no longer sign in.'));
    }

    /* ---- RESET PASSWORD ---- */
    if ($action === 'reset_password') {
        $uid = post_int('user_id'); $pw = (string)($_POST['password'] ?? '');
        $t = tt_get_teacher($pdo, $uid);
        if (!$t) { redirect_msg($back, 'err', 'Teacher not found.'); }
        if (strlen($pw) < 8) { redirect_msg($back, 'err', 'The new password must be at least 8 characters.'); }
        $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ? AND role = 'teacher'")->execute([password_hash($pw, PASSWORD_DEFAULT), $uid]);
        tt_audit($pdo, 'UPDATE', 'users', $uid, 'Reset password of ' . $t['full_name']);
        redirect_msg($back, 'ok', 'New password saved for ' . $t['full_name'] . '. Share it with them securely.');
    }

    redirect_msg($back, 'err', 'Unknown action.');
}

/* ══════════ 1. READ ══════════ */
$years = tt_years($pdo);
$year  = tt_pick_year($years);
$yid   = $year ? (int)$year['year_id'] : 0;
$view  = ($_GET['view'] ?? '') === 'classes' ? 'classes' : 'teachers';

$sections = $yid ? tt_sections($pdo, $yid) : [];
$byTeach  = $yid ? tt_section_teachers($pdo, $yid) : [];
$regions  = [];                                   // ALL 14 States / Regions, not only those with schools
foreach (location_filter_options() as $r) { $regions[$r] = $r; }

$type = in_array($_GET['type'] ?? '', ['on_house', 'partner'], true) ? $_GET['type'] : '';
$loc  = isset($regions[$_GET['loc'] ?? '']) ? $_GET['loc'] : '';
$ctype = isset(tt_ctypes()[$_GET['ctype'] ?? '']) ? $_GET['ctype'] : '';

/* ---- view: TEACHERS ---- */
if ($view === 'teachers') {
    $teachers = $yid ? tt_teachers($pdo, $yid) : [];
    $places   = $yid ? tt_teacher_places($pdo, $yid) : [];
    $status = in_array($_GET['status'] ?? '', ['active', 'inactive'], true) ? $_GET['status'] : '';

    $teachers = array_values(array_filter($teachers, function ($t) use ($status, $type, $loc, $ctype, $places) {
        if ($status !== '' && $t['account_status'] !== $status) { return false; }
        if ($type !== '' || $loc !== '' || $ctype !== '') {
            $ok = false;
            foreach ($places[(int)$t['user_id']] ?? [] as $p) {
                if (($type === '' || $p['type'] === $type) && ($ctype === '' || $p['ctype'] === $ctype) && ($loc === '' || $p['region'] === $loc)) { $ok = true; break; }
            }
            if (!$ok) { return false; }
        }
        return true;
    }));
    usort($teachers, function ($a, $b) { return strcasecmp($a['full_name'], $b['full_name']); });   // always A–Z
}

/* ---- view: CLASSES (boxes) ---- */
if ($view === 'classes') {
    $tf   = (int)($_GET['teacher'] ?? 0);                    // 0 all · -1 unassigned · id
    $sort = in_array($_GET['sort'] ?? '', ['location', 'school', 'teacher', 'type', 'hours', 'recent', 'students'], true) ? $_GET['sort'] : 'location';
    $activeT = tt_active_teachers($pdo);
    $teacherOptions = [];
    foreach ($byTeach as $list) { foreach ($list as $r) { $teacherOptions[(int)$r['user_id']] = $r['full_name']; } }
    asort($teacherOptions);

    $cards = array_values(array_filter($sections, function ($s) use ($type, $loc, $ctype, $tf, $byTeach) {
        if ($type !== '' && $s['school_type'] !== $type) { return false; }
        if ($ctype !== '' && (string)$s['class_type'] !== $ctype) { return false; }
        if ($loc !== '' && tt_region($s) !== $loc) { return false; }
        $ts = $byTeach[(int)$s['section_id']] ?? [];
        if ($tf === -1 && $ts) { return false; }
        if ($tf > 0) { $has = false; foreach ($ts as $r) { if ((int)$r['user_id'] === $tf) { $has = true; } } if (!$has) { return false; } }
        return true;
    }));
    $firstTeacher = function ($s) use ($byTeach) { $t = $byTeach[(int)$s['section_id']] ?? []; return $t ? $t[0]['full_name'] : "\u{10FFFF}"; };
    usort($cards, function ($a, $b) use ($sort, $firstTeacher) {
        switch ($sort) {
            case 'school':   $c = strcasecmp($a['school_name'], $b['school_name']); break;
            case 'teacher':  $c = strcasecmp($firstTeacher($a), $firstTeacher($b)); break;
            case 'type':     $c = strcmp($a['school_type'], $b['school_type']); break;            // 'on_house' < 'partner' → in-house first
            case 'hours':    $c = $b['min_n'] <=> $a['min_n']; break;
            case 'recent':   $c = strcmp((string)$b['last_class'], (string)$a['last_class']); break;
            case 'students': $c = $b['student_n'] <=> $a['student_n']; break;
            default:         $c = strcasecmp(tt_region($a), tt_region($b));
        }
        return $c ?: (strcasecmp($a['school_name'], $b['school_name']) ?: strnatcasecmp($a['section_label'], $b['section_label']));
    });
}

$page_title = 'Teachers';
$active     = 'teachers';
$crumbs     = [['Home', 'index.php'], ['Teachers', null]];
include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="assets/css/teachers.css?v=<?= (int)@filemtime(__DIR__ . '/assets/css/teachers.css') ?>">

<div class="page-head">
    <div>
        <div class="h1row"><h1>Teachers</h1>
            <?php if ($year): ?><span class="head-chip"><?= e(year_label($year['year_name'])) ?></span><?php endif; ?></div>
        <div class="desc">Assign teachers to sections and see who teaches where — always inside one academic year.</div>
    </div>
    <div class="tt-head-right">
        <form class="year-dd" method="get" action="teachers.php">
            <input type="hidden" name="view" value="<?= e($view) ?>">
            <label class="yd-label" for="ttYear">Academic year</label>
            <select class="yd-select" id="ttYear" name="year_id" data-autosubmit>
                <?php foreach ($years as $y): ?>
                    <option value="<?= (int)$y['year_id'] ?>" <?= (int)$y['year_id'] === $yid ? 'selected' : '' ?>><?= e(year_label($y['year_name'])) ?> · <?= e(ucfirst(year_status($y))) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</div>

<div class="tt-tabs" role="tablist">
    <a class="<?= $view === 'teachers' ? 'on' : '' ?>" href="teachers.php?view=teachers&amp;year_id=<?= $yid ?>">Teacher list</a>
    <a class="<?= $view === 'classes' ? 'on' : '' ?>" href="teachers.php?view=classes&amp;year_id=<?= $yid ?>">Teaching by class</a>
</div>

<?php if (!$year): ?>
    <div class="empty-frame"><h2>No academic years yet</h2><p>Create an academic year first (Schools → Add Academic Year).</p></div>

<?php elseif ($view === 'teachers'): ?>
    <!-- ═════════ TEACHER LIST ═════════ -->
    <!-- The filter row uses the SAME grid as the table below, so every filter sits right above its column. -->
    <form class="filterbar tt-fgrid tl-grid" method="get" action="teachers.php">
        <input type="hidden" name="view" value="teachers"><input type="hidden" name="year_id" value="<?= $yid ?>">
        <div class="search">
            <svg class="mag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="5.5"/><path d="M15 15l4.5 4.5"/></svg>
            <input type="text" placeholder="Search teachers…" autocomplete="off" data-filter=".tl-row" aria-label="Search teachers">
        </div>
        <div class="select">
            <select name="status" data-autosubmit aria-label="Status"><option value="">All status</option><option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option></select></div>
        <div class="fg-gap"></div>
        <div class="select">
            <select name="type" data-autosubmit aria-label="Type"><option value="">All types</option><option value="on_house" <?= $type === 'on_house' ? 'selected' : '' ?>>On-house</option><option value="partner" <?= $type === 'partner' ? 'selected' : '' ?>>Partner</option></select></div>
        <div class="select">
            <select name="ctype" data-autosubmit aria-label="Class type"><option value="">All class types</option><?php foreach (tt_ctypes() as $k => $l): ?><option value="<?= $k ?>" <?= $ctype === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="select">
            <select name="loc" data-autosubmit aria-label="Location"><option value="">All locations</option><?php foreach ($regions as $r): ?><option value="<?= e($r) ?>" <?= $loc === $r ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select></div>
        <div class="count"><b><?= count($teachers) ?></b> teacher<?= count($teachers) === 1 ? '' : 's' ?></div>
    </form>

    <div class="panel">
        <div class="cols tl-grid"><div>Teacher</div><div>Status</div><div>Sections</div><div>Type</div><div>Class type</div><div>Location</div><div>Classes</div><div>Hours</div><div>Last class</div><div></div></div>
        <?php if (!$teachers): ?><div class="empty-row"><?= $loc !== '' ? 'No classes in this location.' : 'No teachers match these filters.' ?></div><?php endif; ?>
        <?php foreach ($teachers as $t): $pl = $places[(int)$t['user_id']] ?? []; $rg = []; $ty = []; $ct = [];
            foreach ($pl as $p) { if ($p['region'] !== '') { $rg[$p['region']] = true; } $ty[$p['type']] = true; if ($p['ctype'] !== '') { $ct[$p['ctype']] = true; } } ?>
            <!-- Shared style.css turns a.row-main into display:contents, so the GRID
                 class must live on a wrapper div (like dashboard.php rows) — not on
                 the anchor, or the 9 columns collapse into stacked blocks. -->
            <div class="tt-row tl-row tl-grid"
               data-text="<?= e(strtolower($t['full_name'] . ' ' . $t['email'] . ' ' . implode(' ', array_keys($rg)) . ' ' . implode(' ', array_map('tt_ctype_label', array_keys($ct))))) ?>">
              <a class="row-main" href="teacher-view.php?user_id=<?= (int)$t['user_id'] ?>&amp;year_id=<?= $yid ?>">
                <div class="tt-person"><span class="tt-av"><?= e(tt_initials($t['full_name'])) ?></span>
                    <div><div class="nm"><?= e($t['full_name']) ?></div><div class="cd"><?= e($t['email']) ?></div></div></div>
                <div data-label="Status"><?= tt_status_chip($t['account_status']) ?></div>
                <div data-label="Sections" class="cell-loc"><?= (int)$t['sec_n'] ?></div>
                <div data-label="Type" class="cell-loc">
                    <?php if (!$pl): ?><span class="cell-meta">—</span><?php else: ?>
                        <?php foreach (array_keys($ty) as $tp): ?><?= school_chip($tp) ?> <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div data-label="Class type" class="cell-loc">
                    <?= $ct ? e(implode(', ', array_map('tt_ctype_label', array_keys($ct)))) : '<span class="cell-meta">—</span>' ?>
                </div>
                <div data-label="Location" class="cell-loc">
                    <?php if (!$pl): ?><span class="cell-meta">Not assigned this year</span>
                    <?php elseif ($rg): ?><span class="tt-regions"><?= tt_pin() ?><?= e(implode(', ', array_keys($rg))) ?></span>
                    <?php else: ?><span class="cell-meta">—</span><?php endif; ?>
                </div>
                <div data-label="Classes" class="cell-loc"><?= (int)$t['class_n'] ?></div>
                <div data-label="Hours" class="cell-loc"><?= e(tt_h1($t['min_n'])) ?> h</div>
                <div data-label="Last class" class="cell-meta"><?= e(tt_date($t['last_class'])) ?></div>
                <div class="cell-chev c-go"><?= tt_chev() ?></div>
              </a>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <!-- ═════════ TEACHING BY CLASS (boxes) ═════════ -->
    <form class="filterbar" method="get" action="teachers.php">
        <input type="hidden" name="view" value="classes"><input type="hidden" name="year_id" value="<?= $yid ?>">
        <div class="search">
            <svg class="mag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="5.5"/><path d="M15 15l4.5 4.5"/></svg>
            <input type="text" placeholder="Search school, section or teacher…" autocomplete="off" data-filter=".tt-card" aria-label="Search classes">
        </div>
        <div class="select">Type:
            <select name="type" data-autosubmit><option value="">All</option><option value="on_house" <?= $type === 'on_house' ? 'selected' : '' ?>>On-house</option><option value="partner" <?= $type === 'partner' ? 'selected' : '' ?>>Partner</option></select></div>
        <div class="select">Class type:
            <select name="ctype" data-autosubmit><option value="">All</option><?php foreach (tt_ctypes() as $k => $l): ?><option value="<?= $k ?>" <?= $ctype === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="select">Location:
            <select name="loc" data-autosubmit><option value="">All</option><?php foreach ($regions as $r): ?><option value="<?= e($r) ?>" <?= $loc === $r ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select></div>
        <div class="select">Teacher:
            <select name="teacher" data-autosubmit><option value="0">All</option><option value="-1" <?= $tf === -1 ? 'selected' : '' ?>>Unassigned</option>
                <?php foreach ($teacherOptions as $id => $nm): ?><option value="<?= (int)$id ?>" <?= $tf === $id ? 'selected' : '' ?>><?= e($nm) ?></option><?php endforeach; ?></select></div>
        <div class="select">Sort:
            <select name="sort" data-autosubmit>
                <?php foreach (['location' => 'Location', 'school' => 'School', 'teacher' => 'Teacher', 'type' => 'Type (in-house first)', 'hours' => 'Hours logged', 'recent' => 'Latest class', 'students' => 'Students'] as $k => $l): ?>
                    <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
            </select></div>
        <div class="count"><b><?= count($cards) ?></b> class<?= count($cards) === 1 ? '' : 'es' ?></div>
    </form>

    <?php if (!$cards): ?>
        <div class="empty-frame"><h2><?= $loc !== '' ? 'No classes in this location' : 'No classes match' ?></h2><p>There are no sections for these filters in <?= e(year_label($year['year_name'])) ?>.</p></div>
    <?php else:
        $groupKey = function ($s) use ($sort) { return $sort === 'location' ? (tt_region($s) ?: 'No location') : ($sort === 'type' ? ($s['school_type'] === 'on_house' ? 'On-house (Taxila)' : 'Partner schools') : ($sort === 'school' ? $s['school_name'] : '')); };
        $prev = null; $open = false;
        foreach ($cards as $s):
            $g = $groupKey($s);
            if ($g !== $prev): if ($open) { echo '</div>'; } $open = true; $prev = $g; ?>
                <?php if ($g !== ''): ?><div class="sec-label tt-grp"><?= e($g) ?></div><?php endif; ?>
                <div class="tt-cards">
            <?php endif;
            $ts = $byTeach[(int)$s['section_id']] ?? []; ?>
            <div class="tt-card <?= $ts ? '' : 'unassigned' ?>"
                 data-text="<?= e(strtolower($s['school_name'] . ' ' . $s['section_label'] . ' ' . tt_loc_line($s) . ' ' . tt_ctype_label($s['class_type']) . ' ' . implode(' ', array_column($ts, 'full_name')))) ?>">
                <div class="tt-card-top">
                    <div class="tt-sec"><span class="sec-badge"><?= e($s['section_label']) ?></span>
                        <div><div class="nm"><?= e($s['school_name']) ?></div><div class="cd"><?= e($s['grades'] ?: '') ?><?= $s['batch_name'] ? ' · ' . e($s['batch_name']) : '' ?></div></div></div>
                    <?= school_chip($s['school_type']) ?>
                </div>
                <div class="tt-loc"><?= tt_pin() ?><b><?= e(tt_region($s) ?: '—') ?></b><span><?= e(tt_ctype_label($s['class_type'])) ?></span></div>

                <div class="tt-teachers">
                    <div class="tt-lab">Teacher<?= count($ts) > 1 ? 's' : '' ?></div>
                    <?php if (!$ts): ?><span class="tt-none">No teacher assigned yet</span><?php endif; ?>
                    <?php foreach ($ts as $r): ?>
                        <a class="tt-tchip <?= $r['account_status'] === 'active' ? '' : 'off' ?>" href="teacher-view.php?user_id=<?= (int)$r['user_id'] ?>&amp;year_id=<?= $yid ?>">
                            <span class="tt-av sm"><?= e(tt_initials($r['full_name'])) ?></span><?= e($r['full_name']) ?></a>
                    <?php endforeach; ?>
                </div>

                <?= tt_hrs($s['min_n'], $s['total_contact_hours'], $s['min_attended_hours']) ?>
                <div class="tt-foot">
                    <span><?= (int)$s['student_n'] ?> students · <?= (int)$s['class_n'] ?> classes · last <?= e(tt_date($s['last_class'], 'j M')) ?></span>
                    <button type="button" class="btn-mini js-assign" data-bs-toggle="modal" data-bs-target="#assignTeacherModal"
                            data-section="<?= (int)$s['section_id'] ?>" data-label="<?= e($s['section_label'] . ' · ' . $s['school_name']) ?>">+ Teacher</button>
                </div>
            </div>
        <?php endforeach; if ($open) { echo '</div>'; } ?>
    <?php endif; ?>
<?php endif; ?>

<!-- ═════════ MODAL: ASSIGN TEACHER TO A SECTION (opened from a box) ═════════ -->
<div class="modal fade" id="assignTeacherModal" tabindex="-1" aria-labelledby="assignTeacherTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="teachers.php">
            <?= tt_csrf_field() ?>
            <input type="hidden" name="action" value="assign"><input type="hidden" name="section_id" id="as_section" value="">
            <input type="hidden" name="return" value="<?= e(tt_self()) ?>">
            <div class="modal-header"><h5 class="modal-title" id="assignTeacherTitle">Assign a teacher</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="f-label">Section</div><div class="tt-fixed" id="as_label">—</div>
                <label class="f-label" for="as_teacher">Teacher <b>*</b></label>
                <select class="f-select" id="as_teacher" name="teacher_id" required>
                    <option value="">— choose a teacher —</option>
                    <?php foreach (($view === 'classes' ? $activeT : tt_active_teachers($pdo)) as $t): ?><option value="<?= (int)$t['user_id'] ?>"><?= e($t['full_name']) ?> (<?= e($t['email']) ?>)</option><?php endforeach; ?>
                </select>
                <p class="f-note">A section can have more than one teacher. Only active teachers can be assigned.</p>
            </div>
            <div class="modal-footer"><button type="button" class="btn-ghost" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn-primary">Assign</button></div>
        </form>
    </div>
</div>

<script src="assets/js/teachers.js"></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>