<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
redirect($user ? landing_page($user) : 'login.php');
