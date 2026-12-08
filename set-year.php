<?php
/** Switch the academic year the whole portal works in, then go back to the page you were on. */
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_require_login($pdo);
$id = (int)($_GET['year_id'] ?? 0);
$st = $pdo->prepare('SELECT year_id FROM academic_years WHERE year_id = ?');
$st->execute([$id]);
if ($st->fetchColumn()) { t_remember_year($id); }
t_redirect(t_safe_back($_GET['back'] ?? '', 'my-sections.php'));
