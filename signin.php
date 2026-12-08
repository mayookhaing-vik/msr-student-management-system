<?php
/**
 * ════════════════════════════════════════════════════════════════════
 *  SIGN IN — the ONE MSR sign-in screen (same page as the Admin panel's)
 * ════════════════════════════════════════════════════════════════════
 *  · Looks and behaves exactly like msr-admin/login.php (same markup + CSS).
 *  · Anyone with an active account can sign in here. The account's ROLE
 *    decides which portal opens:
 *        teacher                         → this portal  (home.php)
 *        super_admin · admin · umn_partner → ../msr-admin/dashboard.php
 *  · Checks name OR email + password with password_verify() against `users`.
 *  · CSRF token + small lock-out after repeated wrong attempts.
 *  · The session is shared with the Admin panel (see config/t_config.php),
 *    so signing in here also signs you in there, and vice-versa.
 */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';

const T_MAX_TRIES = 5;     // wrong attempts allowed …
const T_LOCK_SECS = 60;    // … then locked this long (per browser session)

/* Already signed in? Straight to the portal for your role. */
if (t_user_id()) { t_redirect('home.php'); }
if (!empty($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? '') === 'teacher') {            // session from the Admin login page
        $_SESSION['t_user_id']   = (int)$_SESSION['user_id'];
        $_SESSION['t_full_name'] = (string)($_SESSION['full_name'] ?? '');
        t_redirect('home.php');
    }
    t_redirect(t_portal_for_role($_SESSION['role'] ?? ''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = trim((string)($_POST['identifier'] ?? ''));
    $pw = trim((string)($_POST['password'] ?? ''));          // trim: stray space from copy-paste

    if (($_SESSION['t_lock_until'] ?? 0) > time()) {
        t_flash('err', 'Too many attempts. Please wait a minute and try again.');
        t_redirect('signin.php');
    }
    if (!t_csrf_ok()) {
        t_flash('err', 'The page expired — please try again.');
        t_redirect('signin.php');
    }
    if ($id === '' || $pw === '') {
        t_flash('err', 'Enter your name or email and your password.');
        t_redirect('signin.php');
    }

    /* Any role (no "role = teacher" filter any more); exact email match wins over a name match. */
    $st = $pdo->prepare(
        "SELECT user_id, role, full_name, password_hash, account_status
           FROM users
          WHERE LOWER(email) = LOWER(?) OR LOWER(full_name) = LOWER(?)
          ORDER BY (LOWER(email) = LOWER(?)) DESC, user_id ASC
          LIMIT 1");
    $st->execute([$id, $id, $id]);
    $u = $st->fetch();

    if ($u && $u['account_status'] !== 'active') {
        t_flash('err', 'This account is not active. Ask an administrator to enable it.');
        t_redirect('signin.php');
    }
    if (!$u || !password_verify($pw, $u['password_hash'])) {
        $_SESSION['t_fails'] = ($_SESSION['t_fails'] ?? 0) + 1;
        if ($_SESSION['t_fails'] >= T_MAX_TRIES) {
            $_SESSION['t_lock_until'] = time() + T_LOCK_SECS;
            $_SESSION['t_fails'] = 0;
        }
        t_flash('err', 'Wrong name/email or password. Try again.');
        t_redirect('signin.php');
    }

    unset($_SESSION['t_fails'], $_SESSION['t_lock_until']);
    t_start_session($u);

    if ($u['role'] === 'teacher') {
        t_flash('ok', 'Welcome back, ' . $u['full_name'] . '.');
        t_redirect('home.php');
    }
    /* Admin panel shows its welcome banner from ?ok= in the URL */
    t_redirect(t_portal_for_role($u['role']) . '?ok=' . urlencode('Welcome back, ' . $u['full_name'] . '.'));
}

$flash = t_flash_take();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · MSR SMIS</title>
    <meta name="theme-color" content="#6D001F">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/login.css?v=<?= (int)@filemtime(__DIR__ . '/assets/css/login.css') ?>">
    </head>
<body>

<div class="split">

    <!-- ══════════ LEFT BRAND PANEL (3 logo slots, same as the sidebar) ══════════ -->
    <div class="brand">
        <div class="logo-row">
            <?php $LOGO_ALT = [1 => 'University of Minnesota', 2 => 'Ramp-up to Readiness program', 3 => 'Taxila Education Group'];
            for ($i = 1; $i <= 3; $i++): $src = t_logo_src($i); ?>
                <div class="logo-slot<?= $src ? ' has-logo' : '' ?>">
                    <?php if ($src): ?><img src="<?= t_e($src) ?>" alt="<?= t_e($LOGO_ALT[$i]) ?>" class="logo-img"><?php else: ?>LOGO <?= $i ?><?php endif; ?>
                </div>
            <?php endfor; ?>
        </div>

        <div class="brand-body">
            <div class="eyebrow"><span class="dot"></span>Taxila Education Group × University of Minnesota</div>
            <div class="brand-mark"><b>MSR</b><span> SMIS</span></div>
            <div class="brand-head">A clearer path.<br>A brighter future.</div>
            <p class="brand-sub">Manage registration, attendance and certificates for the Myanmar Student Readiness program.</p>

            <div class="feat">
                <div class="chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="9" r="5"/><path d="M9.5 13.5 8 21l4-2.2L16 21l-1.5-7.5"/></svg></div>
                <span>Manage schools and students</span>
            </div>
            <div class="feat">
                <div class="chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/></svg></div>
                <span>Record and review attendance</span>
            </div>
            <div class="feat">
                <div class="chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l4 4L8 20H4v-4L15 5z"/><path d="M13 7l4 4"/></svg></div>
                <span>Issue certificates with the University of Minnesota</span>
            </div>
        </div>
    </div>

    <!-- ══════════ RIGHT LOGIN CARD ══════════ -->
    <div class="auth">
        <div class="card">

            <?php if ($flash): /* one-shot banner (failed sign-in / signed out) */ ?>
                <div class="flash <?= t_e($flash['type']) ?>"><?= t_e($flash['msg']) ?></div>
            <?php endif; ?>

            <div class="card-eyebrow">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                Your MSR workspace
            </div>
            <h3>Welcome back</h3>
            <p class="sub">Sign in to your MSR workspace.</p>

            <form method="post" action="signin.php" novalidate>
                <?= t_csrf_field() ?>

                <div class="field">
                    <label for="identifier">Name or email</label>
                    <div class="l-input">
                        <input type="text" id="identifier" name="identifier"
                               placeholder="Your name or email"
                               autocomplete="username" autocapitalize="none" spellcheck="false" autofocus>
                    </div>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="l-input pw">
                        <input type="password" id="password" name="password"
                               placeholder="Enter your password" autocomplete="current-password">
                        <button type="button" class="show" id="showBtn" aria-label="Show password">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            <span>Show</span>
                        </button>
                    </div>
                </div>

                <div class="row">
                    <span class="note">Session lasts in this tab only.<br>
                        Forgot your password? Ask an Admin to reset it.</span>
                </div>

                <button class="btn" type="submit">Sign in
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h15"/><path d="M13 6l6 6-6 6"/></svg>
                </button>
            </form>

            <p class="foot">Teacher, Admin and UMN accounts are created by an Admin.</p>
        </div>
    </div>
</div>

<script src="assets/js/teacher.js"></script>

</body>
</html>
