<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

logoutInstituteAccount();
flashSet('inst_login_info', 'You have safely signed out of the Institute Portal.');
header('Location: ' . appUrl('institute/login.php'));
exit;
