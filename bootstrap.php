<?php
declare(strict_types=1);
function e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
require_once __DIR__ . '/includes/connection.php';
function db(bool $server = false): PDO { return tzevaot_connection($server); }
require_once __DIR__ . '/includes/session.php';
tzevaot_start_session();
header('Cache-Control: no-store');
function csrf(): string {return $_SESSION['csrf']??=bin2hex(random_bytes(32));}
function check(): void {if(!is_string($_POST['csrf']??null)||!hash_equals(csrf(),$_POST['csrf'])){http_response_code(403);exit('Invalid request. Refresh and try again.');}}
function go(string $url): never {header('Location: '.$url);exit;}
function auth(): void {if(empty($_SESSION['admin'])||time()-($_SESSION['last']??0)>1800){unset($_SESSION['admin']);go('login.php');}$_SESSION['last']=time();}
function field(string $key): string {return is_string($_POST[$key]??null)?trim($_POST[$key]):'';}
