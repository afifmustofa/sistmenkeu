<?php
require_once __DIR__ . '/inc/auth.php';
if (user()) log_act('Logout');
$_SESSION = [];
session_destroy();
redirect('login.php');
