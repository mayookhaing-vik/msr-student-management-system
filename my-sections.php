<?php
/** MY SECTIONS — sections of the chosen academic year, with school LOCATION, search and location filter. */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
$uid  = t_user_id();
$pick = t_pick_year($pdo, $uid);
$year = $pick['year'];
$yid  = $year ? (int)$year['year_id'] : 0;
$all  = $yid ? t_my_sections($pdo, $uid, $yid) : [];

require_once __DIR__ . '/../includes/myanmar_locations.php';
$regions = [];                                   // ALL 14 States / Regions, not only those that have sections
foreach (location_filter_options() as $r) { $regions[$r] = $r; }
$loc = (string)($_GET['location'] ?? '');
if (!isset($regions[$loc])) { $loc = ''; }
$sections = array_values(array_filter($all, function ($s) use ($loc) { return $loc === '' || t_region($s) === $loc; }));

/* SORT: by location (region A–Z → school → section) is the default; or by school name. */
$sort = ($_GET['sort'] ?? 'location') === 'school' ? 'school' : 'location';
if ($sort === 'location') { usort($sections, 't_cmp_location'); }
else { usort($sections, function ($a, $b) { return strcasecmp($a['school_name'], $b['school_name']) ?: strnatcasecmp($a['section_label'], $b['section_label']); }); }

$t_title = 'My Sections'; $t_active = 'sections';
$t_crumbs = [['Home', 'home.php'], ['My Sections', null]];
include __DIR__ . '/includes/t_top.php';
?>
<div class="page-head">
    <div>
        <div class="h1row"><h1>My Sections</h1></div>
        <p class="desc">Sections assigned to you. Open one to log a class or see its students.</p>
    </div>
</div>

<?php if ($pick['fallback'] && $pick['current']): ?>
    <div class="note-bar"><b>No sections in <?= t_e(str_replace('-', ' – ', $pick['current']['year_name'])) ?> yet.</b> Showing your most recent academic year.</div>
<?php endif; ?>

<form class="filterbar" method="get" action="my-sections.php">
    <div class="search">
        <svg class="mag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="5.5"/><path d="M15 15l4.5 4.5"/></svg>
        <input type="search" id="secSearch" placeholder="Search sections, schools or locations…" autocomplete="off" data-filter="#secRows .t-row" aria-label="Search sections">
    </div>
    <div class="select">Location:
        <select name="location" data-autosubmit aria-label="Location">
            <option value="">All locations</option>
            <?php foreach ($regions as $r): ?><option value="<?= t_e($r) ?>" <?= $loc === $r ? 'selected' : '' ?>><?= t_e($r) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="select">Sort by:
        <select name="sort" data-autosubmit aria-label="Sort sections">
            <option value="location" <?= $sort === 'location' ? 'selected' : '' ?>>Location (A–Z)</option>
            <option value="school" <?= $sort === 'school' ? 'selected' : '' ?>>School (A–Z)</option>
        </select>
    </div>
    <div class="count"><b><?= count($sections) ?></b> section<?= count($sections) === 1 ? '' : 's' ?></div>
</form>

<div class="panel">
    <div class="cols sec-grid"><div>Section</div><div>School</div><div>Type</div><div>Class type</div><div>Location</div><div>Grade</div><div>Students</div><div>Hours logged</div><div class="c-win">Course window</div><div></div></div>
    <div id="secRows">
    <?php if (!$sections): ?><div class="empty-row"><?= $loc !== '' ? 'No classes in this location.' : ($all ? 'No sections match your search.' : 'No sections are assigned to you in this academic year.') ?></div><?php endif; ?>
    <?php foreach ($sections as $s): $reg = t_region($s); $det = t_loc_detail($s); ?>
        <a class="t-row row-main sec-grid" href="class-roster.php?section_id=<?= (int)$s['section_id'] ?>"
           data-text="<?= t_e(strtolower($s['section_label'] . ' ' . $s['school_name'] . ' ' . t_loc_line($s) . ' ' . t_ctype_label($s['class_type']) . ' ' . $s['grades'])) ?>">
            <div class="c-main"><span class="sec-badge"><?= t_e($s['section_label']) ?></span></div>
            <div data-label="School" class="c-school"><div class="nm" style="margin-bottom:0"><?= t_e($s['school_name']) ?></div></div>
            <div data-label="Type"><?= t_type_chip($s['school_type']) ?></div>
            <div data-label="Class type" class="cell-loc"><?= t_e(t_ctype_label($s['class_type'])) ?></div>
            <div data-label="Location" class="cell-loc"><?php if ($reg !== '' || $det !== ''): ?><b class="loc-main"><?= t_icon('pin') ?><?= t_e($reg !== '' ? $reg : $det) ?></b><?php if ($reg !== '' && $det !== ''): ?><div class="cell-meta"><?= t_e($det) ?></div><?php endif; ?><?php else: ?>—<?php endif; ?></div>
            <div data-label="Grade" class="cell-loc"><?= t_e($s['grades'] ?: '—') ?></div>
            <div data-label="Students" class="cell-loc"><?= (int)$s['student_count'] ?></div>
            <div data-label="Hours logged"><?= t_hrs($s['logged_minutes'], $s['total_contact_hours'], $s['min_attended_hours']) ?></div>
            <div data-label="Course window" class="cell-meta c-win"><?= t_e(t_window($s)) ?></div>
            <div class="cell-chev c-go"><?= t_icon('chev') ?></div>
        </a>
    <?php endforeach; ?>
    </div>
</div>
<?php include __DIR__ . '/includes/t_bottom.php'; ?>