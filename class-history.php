<?php
/** ATTENDANCE HISTORY — classes of the chosen academic year; filter by section, LOCATION and dates. */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
$uid  = t_user_id();
$pick = t_pick_year($pdo, $uid);
$year = $pick['year'];
$yid  = $year ? (int)$year['year_id'] : 0;
$locked = $year && t_year_locked($year);     // past academic year = view only

$mySections = $yid ? t_my_sections($pdo, $uid, $yid) : [];
$validIds = array_map('intval', array_column($mySections, 'section_id'));
$secId = (int)($_GET['section_id'] ?? 0);
if (!in_array($secId, $validIds, true)) { $secId = 0; }

$regions = [];
foreach ($mySections as $m) { $r = t_region($m); if ($r !== '') { $regions[$r] = $r; } }
ksort($regions);
$loc = (string)($_GET['location'] ?? '');
if (!isset($regions[$loc])) { $loc = ''; }

$dre  = '/^\d{4}-\d{2}-\d{2}$/';
$from = preg_match($dre, (string)($_GET['from'] ?? '')) ? $_GET['from'] : '';
$to   = preg_match($dre, (string)($_GET['to'] ?? ''))   ? $_GET['to']   : '';

$rows = [];
function t_cmp_location_rows(array $a, array $b) {
    $ra = t_region($a); $rb = t_region($b);
    if (($ra === '') !== ($rb === '')) { return $ra === '' ? 1 : -1; }
    return strcasecmp($ra, $rb) ?: strcasecmp($a['school_name'], $b['school_name']);
}
if ($yid) {
    $sql = "SELECT cs.session_id, cs.session_date, cs.duration_minutes, gs.section_label, s.school_name, s.state_region, s.district, s.address,
                   (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id AND a.status = 'present') AS present_n,
                   (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id AND a.status = 'absent')  AS absent_n
              FROM class_sessions cs
              JOIN grade_sections gs ON gs.section_id = cs.section_id
              JOIN schools s ON s.school_id = gs.school_id
             WHERE gs.year_id = ? AND cs.section_id IN (SELECT section_id FROM teacher_assignments WHERE user_id = ?)";
    $p = [$yid, $uid];
    if ($secId) { $sql .= ' AND cs.section_id = ?'; $p[] = $secId; }
    if ($loc !== '') { $sql .= ' AND s.state_region = ?'; $p[] = $loc; }
    if ($from) { $sql .= ' AND cs.session_date >= ?'; $p[] = $from; }
    if ($to)   { $sql .= ' AND cs.session_date <= ?'; $p[] = $to; }
    $st = $pdo->prepare($sql . ' ORDER BY cs.session_date DESC, cs.session_id DESC LIMIT 300');
    $st->execute($p);
    $rows = $st->fetchAll();
}

/* SORT: newest first (default) or by location (region A–Z, newest first inside each region; PHP sort is stable). */
$sort = ($_GET['sort'] ?? 'date') === 'location' ? 'location' : 'date';
if ($sort === 'location') { usort($rows, 't_cmp_location_rows'); }

$t_title = 'Attendance History'; $t_active = 'history';
$t_crumbs = [['Home', 'home.php'], ['Attendance History', null]];
include __DIR__ . '/includes/t_top.php';
?>
<div class="page-head">
    <div>
        <div class="h1row"><h1>Attendance History</h1></div>
        <p class="desc">Review every class and attendance record you logged in this academic year.</p>
    </div>
</div>

<?php if ($locked): ?>
    <div class="note-bar"><b><?= t_e(str_replace('-', ' – ', $year['year_name'])) ?> has ended.</b> Its attendance was recorded to the administrator and is now locked — you can view it but not edit it.</div>
<?php elseif ($year): ?>
    <div class="note-bar">You can still edit classes of the current academic year, but every edit needs a short note — the administrator is told what changed and why.</div>
<?php endif; ?>

<form class="filterbar" method="get" action="class-history.php">
    <div class="select">Section:
        <select name="section_id" data-autosubmit aria-label="Section">
            <option value="0">All sections</option>
            <?php foreach ($mySections as $m): ?><option value="<?= (int)$m['section_id'] ?>" <?= $secId === (int)$m['section_id'] ? 'selected' : '' ?>><?= t_e($m['section_label'] . ' · ' . $m['school_name']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="select">Location:
        <select name="location" data-autosubmit aria-label="Location">
            <option value="">All locations</option>
            <?php foreach ($regions as $r): ?><option value="<?= t_e($r) ?>" <?= $loc === $r ? 'selected' : '' ?>><?= t_e($r) ?></option><?php endforeach; ?>
        </select></div>
    <div class="select">From: <input type="date" name="from" value="<?= t_e($from) ?>" data-autosubmit aria-label="From date"></div>
    <div class="select">To: <input type="date" name="to" value="<?= t_e($to) ?>" data-autosubmit aria-label="To date"></div>
    <div class="select">Sort by:
        <select name="sort" data-autosubmit aria-label="Sort classes">
            <option value="date" <?= $sort === 'date' ? 'selected' : '' ?>>Date (newest)</option>
            <option value="location" <?= $sort === 'location' ? 'selected' : '' ?>>Location (A–Z)</option>
        </select></div>
    <?php if ($secId || $loc || $from || $to || $sort !== 'date'): ?><a class="btn-ghost" href="class-history.php">Clear</a><?php endif; ?>
    <div class="count"><b><?= count($rows) ?></b> class<?= count($rows) === 1 ? '' : 'es' ?></div>
</form>

<div class="panel">
    <div class="cols hist-grid"><div>Date</div><div>Section</div><div>School</div><div>Location</div><div>Duration</div><div>Present</div><div>Absent</div><div>Actions</div></div>
    <?php if (!$rows): ?><div class="empty-row">No classes found for these filters in this academic year.</div><?php endif; ?>
    <?php foreach ($rows as $r): $reg = t_region($r); ?>
        <div class="t-row student-row hist-grid">
            <div class="c-main st-name"><?= t_e(t_date($r['session_date'], 'j M Y')) ?></div>
            <div class="st-gender" data-label="Section"><?= t_e($r['section_label']) ?></div>
            <div class="st-gender" data-label="School"><?= t_e($r['school_name']) ?></div>
            <div class="st-gender" data-label="Location"><?= $reg !== '' ? '<b class="loc-main">' . t_icon('pin') . t_e($reg) . '</b>' : '—' ?></div>
            <div class="st-gender" data-label="Duration"><?= (int)$r['duration_minutes'] ?> min</div>
            <div class="st-gender" data-label="Present"><?= (int)$r['present_n'] ?></div>
            <div class="st-gender" data-label="Absent"><?= (int)$r['absent_n'] ?></div>
            <div class="st-actions c-acts"><a class="btn-mini" href="class-view.php?session_id=<?= (int)$r['session_id'] ?>">View</a> <?php if (!$locked): ?><a class="btn-mini" href="log-class.php?session_id=<?= (int)$r['session_id'] ?>">Edit</a><?php else: ?><span class="lock-tag">Locked</span><?php endif; ?></div>
        </div>
    <?php endforeach; ?>
</div>
<?php include __DIR__ . '/includes/t_bottom.php'; ?>