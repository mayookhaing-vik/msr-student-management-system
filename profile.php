<?php
/** PROFILE — read-only: account details and the schools I teach at. (No password change here — an Admin resets it.) */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
$uid = t_user_id();

$st = $pdo->prepare('SELECT user_id, email, full_name, account_status FROM users WHERE user_id = ?');
$st->execute([$uid]);
$me = $st->fetch();

$schools = [];                                       // school => [location, years...]
foreach (t_my_sections($pdo, $uid) as $s) {
    $k = (int)$s['school_id'];
    $schools[$k]['name'] = $s['school_name']; $schools[$k]['loc'] = t_loc_line($s); $schools[$k]['type'] = $s['school_type']; $schools[$k]['ctype'] = $s['class_type'];
    $schools[$k]['years'][$s['year_name']] = true;
}

$t_title = 'Profile'; $t_active = 'profile';
$t_crumbs = [['Home', 'home.php'], ['Profile', null]];
include __DIR__ . '/includes/t_top.php';
?>
<div class="page-head"><div><h1>Profile</h1><p class="desc">Your account details, and the schools you teach at.</p></div></div>

<div class="two-col">
    <div>
        <div class="sec-label">Account</div>
        <div class="panel form-card">
            <div class="kv"><span>Name</span><b><?= t_e($me['full_name']) ?></b></div>
            <div class="kv"><span>Email</span><b><?= t_e($me['email']) ?></b></div>
            <div class="kv"><span>Role</span><b>Teacher</b></div>
            <div class="kv"><span>Status</span><b><?= t_e(ucfirst($me['account_status'])) ?></b></div>
            <div class="f-note">Name, email and password are managed by an administrator.</div>
        </div>

    </div>
    <div>
        <div class="sec-label">My schools</div>
        <div class="panel">
            <?php if (!$schools): ?><div class="empty-row">No schools yet — an administrator assigns sections to you.</div><?php endif; ?>
            <?php foreach ($schools as $sc): ?>
                <div class="link-row"><div><div class="lk-t"><?= t_e($sc['name']) ?> <?= t_type_chip($sc['type']) ?></div>
                    <div class="lk-s"><?= t_icon('pin') ?> <?= t_e($sc['loc']) ?> · <?= t_e(t_ctype_label($sc['ctype'])) ?> · <?= t_e(implode(', ', array_keys($sc['years']))) ?></div></div></div>
            <?php endforeach; ?>
        </div>
    </div>

</div>
<?php include __DIR__ . '/includes/t_bottom.php'; ?>