<?php
declare(strict_types=1);
require dirname(__DIR__).'/includes/bootstrap.php';
start_admin_session();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
check_csrf();
$_SESSION=[];
$p=session_get_cookie_params();
setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'],$p['secure'],$p['httponly']);
session_destroy();
redirect('../index.php');
