<?php
/**
 * MatiSafe - Logout.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
do_logout();
redirect(base_url('login.php?loggedout=1'));
