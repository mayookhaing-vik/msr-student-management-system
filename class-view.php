<?php
/** VIEW one logged class (read-only) + Edit / Delete. */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
$uid = t_user_id();

$sid = (int)($_POST['session_id'] ?? $_GET['session_id'] ?? 0);
$st = $pdo->prepare("SELECT cs.* FROM class_sessions cs WHERE cs.session_id = ? AND cs.section_id IN (SELECT section_id FROM teacher_assignments WHERE user_id = ?)");
$st->execute([$sid, $uid]);
$cs = $st->fetch();
if (!$cs) { t_flash('err', 'That class was not found.'); t_redirect('class-history.php'); }
$section = t_my_section($pdo, $uid, (int)$cs['section_id']);
t_remember_year($section['year_id']);
$locked = t_section_locked($section);        // past academic year = read-only

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {   // "delete a mistake instead"
    $back = 'class-view.php?session_id=' . $sid;
    if ($locked)         { t_flash('err', 'This academic year has ended — its attendance is locked and cannot be deleted.'); t_redirect($back); }
    if (!t_csrf_ok())    { t_flash('err', 'The page expired — please try again.'); t_redirect($back); }
    [$reason, $reasonErr] = t_clean_reason($_POST['reason'] ?? '');
    if ($reasonErr)      { t_flash('err', 'Deleting needs a note for the administrator. ' . $reasonErr); t_redirect($back); }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM attendance WHERE session_id = ?')->execute([$sid]);
        $pdo->prepare('DELETE FROM class_sessions WHERE session_id = ?')->execute([$sid]);
        $label = $section['section_label'] . ' · ' . t_cut($section['school_name'], 24) . ' (' . t_date($cs['session_date'], 'j M Y') . ')';
        t_audit($pdo, $uid, 'DELETE', 'class_sessions', $sid, 'Deleted ' . $label . '. Reason: ' . $reason);
        t_notify_admins($pdo, $sid, ($_SESSION['t_full_name'] ?? 'A teacher') . ' deleted ' . $label . '. Reason: ' . $reason);
        $pdo->commit();
        t_flash('ok', 'Class of ' . t_date($cs['session_date'], 'j M Y') . ' deleted. The administrator has been notified.');
        t_redirect('class-history.php');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        t_flash('err', 'Could not delete the class. Nothing was changed.');
        t_redirect('class-view.php?session_id=' . $sid);
    }
}

$st = $pdo->prepare("SELECT st.full_name, st.student_code, a.status FROM attendance a JOIN students st ON st.student_id = a.student_id WHERE a.session_id = ? ORDER BY st.full_name");
$st->execute([$sid]);
$marks = $st->fetchAll();
$pres = 0; foreach ($marks as $m) { if ($m['status'] === 'present') { $pres++; } }

$t_title = 'Class of ' . t_date($cs['session_date'], 'j M Y'); $t_active = 'history';
$t_switch_back = 'class-history.php';
$t_crumbs = [['Home', 'home.php'], ['Attendance History', 'class-history.php'], ['View class', null]];
include __DIR__ . '/includes/t_top.php';
?>
<div class="page-head">
    <div><h1>Class of <?= t_e(t_date($cs['session_date'], 'j M Y')) ?></h1>
        <p class="desc"><?= t_e($section['school_name']) ?> · <?= t_e(t_loc_line($section)) ?> · Section <?= t_e($section['section_label']) ?> · <?= t_e(str_replace('-', ' – ', $section['year_name'])) ?></p></div>
    <div class="btn-row">
        <?php if ($locked): ?><span class="chip past lock-chip">Locked</span>
        <?php else: ?><a class="btn-ghost" href="log-class.php?session_id=<?= $sid ?>">Edit</a><?php endif; ?>
    </div>
</div>
<?php if ($locked): ?>
    <div class="note-bar"><b>Locked.</b> <?= t_e(str_replace('-', ' – ', $section['year_name'])) ?> has ended. This attendance was recorded to the administrator and can no longer be edited or deleted — you can still view it.</div>
<?php endif; ?>
<div class="kpis kpis-4">
    <div class="kpi"><div class="k-label">Date</div><div class="k-num" style="font-size:17px"><?= t_e(t_date($cs['session_date'], 'D, j M')) ?></div></div>
    <div class="kpi"><div class="k-label">Duration</div><div class="k-num"><?= (int)$cs['duration_minutes'] ?><small style="font-size:13px"> min</small></div></div>
    <div class="kpi"><div class="k-label">Present</div><div class="k-num"><?= $pres ?></div></div>
    <div class="kpi"><div class="k-label">Absent</div><div class="k-num"><?= count($marks) - $pres ?></div><div class="k-sub">Saved <?= $cs['marked_at'] ? t_e(t_date($cs['marked_at'], 'j M, H:i')) : '—' ?></div></div>
</div>
<div class="sec-label">Student attendance</div>
<div class="panel">
    <div class="cols att-view-grid"><div>Student</div><div>Student ID</div><div>Status</div></div>
    <?php foreach ($marks as $m): ?>
        <div class="t-row student-row att-view-grid">
            <div class="c-main st-name"><?= t_e($m['full_name']) ?></div>
            <div class="st-code mono" data-label="Student ID"><?= t_e($m['student_code']) ?></div>
            <div data-label="Status"><span class="chip <?= $m['status'] === 'present' ? 'status-complete' : 'status-fail' ?>"><?= $m['status'] === 'present' ? 'Present' : 'Absent' ?></span></div>
        </div>
    <?php endforeach; ?>
</div>

<?php $hist = t_class_history($pdo, $sid); ?>
<div class="sec-label" style="margin-top:22px">Record history</div>
<div class="panel">
    <?php if (!$hist): ?><div class="empty-row">No history was recorded for this class.</div><?php endif; ?>
    <?php foreach ($hist as $h): ?>
        <div class="eh-row">
            <div class="eh-when"><?= t_e(t_date($h['created_at'], 'j M Y')) ?><small><?= t_e(t_date($h['created_at'], 'H:i')) ?></small></div>
            <div><span class="chip <?= $h['action'] === 'UPDATE' ? 'plan' : 'cur' ?>"><?= $h['action'] === 'UPDATE' ? 'Edited' : 'Recorded' ?></span>
                <span class="eh-who"><?= t_e($h['full_name']) ?></span>
                <div class="eh-text"><?= t_e($h['details']) ?></div></div>
        </div>
    <?php endforeach; ?>
</div>

<?php if (!$locked): ?>
<div class="sec-label" style="margin-top:22px">Delete this class</div>
<div class="panel form-card">
    <form method="post" data-confirm="Delete this class? Its attendance marks are removed too, and the administrator is notified.">
        <?= t_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="session_id" value="<?= $sid ?>">
        <label class="f-label" for="del_reason">Only for a class that never happened. Why are you deleting it? <b>*</b></label>
        <textarea class="f-input ta" id="del_reason" name="reason" rows="2" minlength="<?= T_REASON_MIN ?>" maxlength="<?= T_REASON_MAX ?>" required placeholder="Short note for the administrator"></textarea>
        <div style="margin-top:12px"><button class="btn-ghost danger-txt" type="submit">Delete class</button></div>
    </form>
</div>
<?php endif; ?>
<?php include __DIR__ . '/includes/t_bottom.php'; ?>
