<?php
declare(strict_types=1);
require_once __DIR__.'/config/app.php';
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params(['httponly'=>true,'secure'=>$isHttps,'samesite'=>'Lax','path'=>'/']);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__.'/config/constants.php';
require_once __DIR__.'/core/Helpers.php';
require_once __DIR__.'/core/Security.php';
require_once __DIR__.'/core/Auth.php';
require_once __DIR__.'/config/database.php';
