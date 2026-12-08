<?php
require_once __DIR__ . '/config/t_config.php';
require_once __DIR__ . '/includes/t_helpers.php';
t_redirect(t_user_id() ? 'home.php' : 'signin.php');
