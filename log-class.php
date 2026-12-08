<?php
/**
 * LOG A CLASS (Figma): Class details (section · date · duration) + Student attendance,
 * saved together in ONE step — the v3 flow of the team's schema.
 *   · every student starts "Present"; the teacher flips absentees (Present / Absent toggle)
 *   · every enrolled student MUST carry a mark when saving (no "unmarked" rows reach the DB)
 * Writes in ONE transaction: class_sessions + attendance + audit_logs.  ?session_id= = edit mode.
 */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
$uid = t_user_id();

$sectionId = (int)($_POST['section_id'] ?? $_GET['section_id'] ?? 0);
$sessionId = (int)($_POST['session_id'] ?? $_GET['session_id'] ?? 0);

$editing = null;
if ($sessionId) {
    $st = $pdo->prepare('SELECT * FROM class_sessions WHERE session_id = ?');
    $st->execute([$sessionId]);
    $editing = $st->fetch() ?: null;
    if (!$editing) { t_flash('err', 'That class was not found.'); t_redirect('class-history.php'); }
    $sectionId = (int)$editing['section_id'];
}
if (!$sectionId) {
    $pick = t_pick_year($pdo, $uid);
    $list = $pick['year'] ? t_my_sections($pdo, $uid, (int)$pick['year']['year_id']) : [];
    if (count($list) === 1) { t_redirect('log-class.php?section_id=' . (int)$list[0]['section_id']); }
    t_flash('ok', 'Choose a section to log a class.');
    t_redirect('my-sections.php');
}

$section = t_my_section($pdo, $uid, $sectionId);          // access check: must be MY section
if (!$section) { t_flash('err', 'That section is not assigned to you.'); t_redirect('my-sections.php'); }
t_remember_year($section['year_id']);                      // the portal moves into this section's academic year
/* PAST ACADEMIC YEAR = LOCKED: attendance already recorded to the admin cannot be edited or added to any more. */
if (t_section_locked($section)) {
    t_flash('err', 'The academic year ' . str_replace('-', ' – ', $section['year_name']) . ' has ended — its attendance is locked and can no longer be '
                 . ($editing ? 'edited.' : 'added to.'));
    t_redirect($editing ? 'class-view.php?session_id=' . $sessionId : 'class-roster.php?section_id=' . $sectionId);
}
if ($editing) {                                             // (my_section above already proves ownership)
    $editing['duration_minutes'] = (int)$editing['duration_minutes'];
}

$roster      = t_roster($pdo, $sectionId);
$enrolledIds = array_map('intval', array_column($roster, 'student_id'));
$yearSecs    = t_my_sections($pdo, $uid, (int)$section['year_id']);

$today      = t_today();
$minDate    = $section['year_start'];
$maxDate    = min($today, $section['year_end']);
$totalMin   = (int)round($section['total_contact_hours'] * 60);
$notStarted = $minDate > $today;
$loggedOther = (int)$section['logged_minutes'] - ($editing ? (int)$editing['duration_minutes'] : 0);

$form = ['date' => $editing ? $editing['session_date'] : $maxDate, 'duration' => $editing ? (int)$editing['duration_minutes'] : 60,
         'status' => array_fill_keys($enrolledIds, 'present')];
if ($editing) {
    $st = $pdo->prepare('SELECT student_id, status FROM attendance WHERE session_id = ?');
    $st->execute([$sessionId]);
    foreach ($st->fetchAll() as $a) { if (isset($form['status'][(int)$a['student_id']])) { $form['status'][(int)$a['student_id']] = $a['status']; } }
}

$old    = $editing ? $form : null;      // what the class looked like BEFORE this edit
$reason = '';                           // the teacher's note to the admin (edit mode only)
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!t_csrf_ok()) { $errors[] = 'The page expired — please try again.'; }
    $date = trim((string)($_POST['session_date'] ?? ''));
    $dur  = (int)($_POST['duration'] ?? 0);
    $sent = (array)($_POST['status'] ?? []);
    $status = [];
    foreach ($enrolledIds as $id) {
        $v = $sent[$id] ?? '';
        $status[$id] = ($v === 'present' || $v === 'absent') ? $v : '';
    }
    $form = ['date' => $date, 'duration' => $dur, 'status' => array_map(function ($v) { return $v ?: 'present'; }, $status)];
    if ($editing) {                                                  // an edit MUST come with a note for the admin
        [$reason, $reasonErr] = t_clean_reason($_POST['edit_reason'] ?? '');
        if ($reasonErr) { $errors[] = $reasonErr; }
    }

    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date)  { $errors[] = 'Choose a valid class date.'; }
    elseif ($date > $today)                    { $errors[] = 'A class cannot be logged for a future date.'; }
    elseif ($date < $minDate || $date > $section['year_end']) {
        $errors[] = 'The date must fall inside the academic year (' . t_date($minDate, 'j M Y') . ' – ' . t_date($section['year_end'], 'j M Y') . ').';
    }
    if (!in_array($dur, T_DURATIONS, true))    { $errors[] = 'Pick a duration from the menu (max 2 hours).'; }
    if (!$roster)                              { $errors[] = 'This section has no students yet.'; }
    if ($notStarted)                           { $errors[] = 'This academic year has not started yet.'; }
    if (in_array('', $status, true))           { $errors[] = 'Mark every student as Present or Absent before saving.'; }
    if (!$errors && $loggedOther + $dur > $totalMin) {
        $errors[] = 'This would exceed the ' . t_hours($totalMin) . ' contact hours of the course (' . t_hours($loggedOther) . ' h already logged).';
    }

    /* what exactly did the teacher change? (shown to the admin; nothing changed = nothing to save) */
    $changes = [];
    if ($editing && !$errors) {
        if ($date !== $old['date'])                 { $changes[] = 'date ' . t_date($old['date'], 'j M') . ' → ' . t_date($date, 'j M'); }
        if ($dur !== (int)$old['duration'])         { $changes[] = 'duration ' . (int)$old['duration'] . ' → ' . $dur . ' min'; }
        $toAbs = $toPres = 0;
        foreach ($status as $stuId => $v) {
            $was = $old['status'][$stuId] ?? 'present';
            if ($was === 'present' && $v === 'absent') { $toAbs++; } elseif ($was === 'absent' && $v === 'present') { $toPres++; }
        }
        if ($toAbs)  { $changes[] = $toAbs . ' marked absent'; }
        if ($toPres) { $changes[] = $toPres . ' marked present'; }
        if (!$changes) { $errors[] = 'You have not changed anything, so there is nothing to save.'; }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $now = date('Y-m-d H:i:s');
            if ($editing) {
                $pdo->prepare('UPDATE class_sessions SET session_date = ?, duration_minutes = ?, marked_at = ? WHERE session_id = ?')
                    ->execute([$date, $dur, $now, $sessionId]);
                $sid = $sessionId;
            } else {
                $pdo->prepare('INSERT INTO class_sessions (section_id, assignment_id, session_date, duration_minutes, marked_at) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$sectionId, t_assignment_id($pdo, $uid, $sectionId), $date, $dur, $now]);
                $sid = (int)$pdo->lastInsertId();
            }
            $mark = $pdo->prepare(
                "INSERT INTO attendance (session_id, student_id, status, entry_method, marked_by, recorded_at)
                 VALUES (?, ?, ?, 'teacher_marked', ?, ?)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by), recorded_at = VALUES(recorded_at)");
            foreach ($status as $stuId => $v) { $mark->execute([$sid, $stuId, $v, $uid, $now]); }
            if ($editing) {
                $label = $section['section_label'] . ' · ' . t_cut($section['school_name'], 24) . ' (' . t_date($old['date'], 'j M Y') . ')';
                $text  = $label . ': ' . implode('; ', $changes) . '. Reason: ' . $reason;
                t_audit($pdo, $uid, 'UPDATE', 'class_sessions', $sid, 'Edited ' . $text);                       // permanent record
                t_notify_admins($pdo, $sid, ($_SESSION['t_full_name'] ?? 'A teacher') . ' edited ' . $text);   // tells the admin
            } else {
                t_audit($pdo, $uid, 'CREATE', 'class_sessions', $sid, 'Logged class ' . $dur . ' min, ' . count($status) . ' marks saved');
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $errors[] = 'Could not save the class. Nothing was changed. Please try again.';
        }
        if (!$errors) {
            $p = count(array_filter($status, function ($v) { return $v === 'present'; }));
            t_flash('ok', ($editing ? 'Class updated' : 'Class saved') . ': ' . $dur . ' min · ' . $p . ' present, ' . (count($status) - $p) . ' absent.' . ($editing ? ' The administrator has been notified of your edit.' : ''));
            t_redirect('class-roster.php?section_id=' . $sectionId);
        }
    }
}

$t_title = $editing ? 'Edit class' : 'Log a class'; $t_active = $editing ? 'history' : 'sections';
$t_switch_back = 'my-sections.php';
$t_crumbs = $editing
    ? [['Home', 'home.php'], ['Attendance History', 'class-history.php'], ['Edit class', null]]
    : [['Home', 'home.php'], ['My Sections', 'my-sections.php'], ['Log a class', null]];
include __DIR__ . '/includes/t_top.php';
$cntP = count(array_filter($form['status'], function ($v) { return $v === 'present'; }));
?>
<div class="page-head">
    <div>
        <div class="h1row"><h1><?= $editing ? 'Edit class' : 'Log a class' ?></h1></div>
        <p class="desc">Record class time and attendance together in one step · <?= t_e($section['school_name']) ?> · <?= t_e(t_loc_line($section)) ?></p>
    </div>
</div>

<?php foreach ($errors as $er): ?><div class="flash err"><?= t_e($er) ?></div><?php endforeach; ?>
<?php if ($editing): ?><div class="note-bar"><b>You are editing a class that is already recorded.</b> The administrator is notified, so you must write a short note saying why — you will find it above “Save changes”.</div><?php endif; ?>

<?php if ($notStarted): ?>
    <div class="empty-frame"><h2>This academic year has not started</h2><p>Classes can be logged from <?= t_e(t_date($minDate, 'j M Y')) ?>.</p></div>
<?php elseif (!$roster): ?>
    <div class="empty-frame"><h2>No students enrolled</h2><p>An administrator needs to add students to this section first.</p></div>
<?php else: ?>
<form method="post" action="log-class.php" id="logForm" data-logged="<?= $loggedOther ?>" data-total="<?= $totalMin ?>">
    <?= t_csrf_field() ?>
    <input type="hidden" name="section_id" value="<?= $sectionId ?>">
    <?php if ($editing): ?><input type="hidden" name="session_id" value="<?= $sessionId ?>"><?php endif; ?>

    <div class="sec-label">Class details</div>
    <div class="panel form-card">
        <div class="fgrid">
            <div><label class="f-label" for="secSel">Section</label>
                <select class="f-select" id="secSel" <?= $editing ? 'disabled' : '' ?> data-goto="log-class.php?section_id=">
                    <?php foreach ($yearSecs as $y): ?><option value="<?= (int)$y['section_id'] ?>" <?= (int)$y['section_id'] === $sectionId ? 'selected' : '' ?>><?= t_e($y['section_label'] . ' · ' . $y['school_name'] . ' (' . t_region($y) . ')') ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="f-label" for="session_date">Class date</label>
                <input class="f-input" type="date" id="session_date" name="session_date" value="<?= t_e($form['date']) ?>" min="<?= t_e($minDate) ?>" max="<?= t_e($maxDate) ?>" required></div>
            <div><label class="f-label" for="duration">Duration</label>
                <select class="f-select" id="duration" name="duration">
                    <?php foreach (T_DURATIONS as $m): ?><option value="<?= $m ?>" <?= (int)$form['duration'] === $m ? 'selected' : '' ?>><?= $m ?> min</option><?php endforeach; ?>
                </select><div class="f-note" style="margin-top:6px">Max 2 hours</div></div>
        </div>
    </div>

    <div class="note-bar" id="addsBanner" aria-live="polite"></div>

    <div class="sec-label">Student attendance</div>
    <div class="panel">
        <div class="att-top">
            <div><div class="att-sub">Mark every student before saving.</div>
                <div class="counts" aria-live="polite"><span id="cP"><?= $cntP ?></span> present / <span id="cA"><?= count($roster) - $cntP ?></span> absent / <span id="cU">0</span> unmarked</div></div>
            <div class="att-tools">
                <div class="search"><svg class="mag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="5.5"/><path d="M15 15l4.5 4.5"/></svg>
                    <input type="search" placeholder="Search students…" autocomplete="off" data-filter="#attList .att-row" aria-label="Search students"></div>
                <button type="button" class="btn-ghost" id="allPresent">All present</button>
                <button type="button" class="btn-ghost" id="allAbsent">All absent</button>
            </div>
        </div>
        <div id="attList">
            <?php foreach ($roster as $r): $sid = (int)$r['student_id']; $v = $form['status'][$sid] ?? 'present'; ?>
                <div class="att-row student-row" data-text="<?= t_e(strtolower($r['full_name'] . ' ' . $r['student_code'])) ?>">
                    <div><div class="st-name"><?= t_e($r['full_name']) ?></div><div class="st-code mono"><?= t_e($r['student_code']) ?></div></div>
                    <fieldset class="seg">
                        <legend class="sr">Attendance for <?= t_e($r['full_name']) ?></legend>
                        <label><input type="radio" name="status[<?= $sid ?>]" value="present" <?= $v === 'present' ? 'checked' : '' ?>><span>Present</span></label>
                        <label><input type="radio" name="status[<?= $sid ?>]" value="absent" <?= $v === 'absent' ? 'checked' : '' ?>><span>Absent</span></label>
                    </fieldset>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($editing): ?>
    <div class="sec-label">Reason for the edit</div>
    <div class="panel form-card">
        <label class="f-label" for="edit_reason">Why are you editing this class? <b>*</b></label>
        <textarea class="f-input ta" id="edit_reason" name="edit_reason" rows="3" minlength="<?= T_REASON_MIN ?>" maxlength="<?= T_REASON_MAX ?>" required
                  placeholder="e.g. I marked a student absent by mistake — he was present."><?= t_e($reason) ?></textarea>
        <div class="reason-meta"><span class="f-note">The administrator is notified and sees this note together with what you changed.</span>
            <span class="f-note"><span id="reasonCount">0</span> / <?= T_REASON_MAX ?></span></div>
    </div>
    <?php endif; ?>

    <div class="savebar">
        <a class="btn-ghost" href="<?= $editing ? 'class-view.php?session_id=' . $sessionId : 'my-sections.php' ?>">Cancel</a>
        <button class="btn-primary" type="submit" id="saveBtn"><?= $editing ? 'Save changes' : 'Save class' ?></button>
    </div>
</form>
<?php endif; ?>
<?php include __DIR__ . '/includes/t_bottom.php'; ?>