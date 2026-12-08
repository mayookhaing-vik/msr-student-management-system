<?php
/** Mark MY notifications as read (updates only read_at on the signed-in teacher's rows). */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && t_csrf_ok()) {
    $pdo->prepare('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL')->execute([date('Y-m-d H:i:s'), t_user_id()]);
}
t_redirect(t_safe_back($_POST['back'] ?? ''));
