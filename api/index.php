<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
$pages=['/login.php'=>'login.php','/admin.php'=>'admin.php','/staff.php'=>'staff.php'];
if(!isset($pages[$path])){http_response_code(404);exit('Page not found.');}
require dirname(__DIR__).'/'.$pages[$path];
