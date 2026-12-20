<?php
declare(strict_types=1);
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off']);
session_start();
header('Cache-Control: no-store');
function e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function db(bool $server=false): PDO { $c=require __DIR__.'/config.php'; return new PDO('mysql:host='.$c['host'].';port='.$c['port'].($server?'':';dbname='.$c['database']).';charset=utf8mb4',$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); }
function csrf(): string {return $_SESSION['csrf']??=bin2hex(random_bytes(32));}
function check(): void {if(!is_string($_POST['csrf']??null)||!hash_equals(csrf(),$_POST['csrf'])){http_response_code(403);exit('Invalid request. Refresh and try again.');}}
function go(string $url): never {header('Location: '.$url);exit;}
function auth(): void {if(empty($_SESSION['admin'])||time()-($_SESSION['last']??0)>1800){unset($_SESSION['admin']);go('login.php');}$_SESSION['last']=time();}
function field(string $key): string {return is_string($_POST[$key]??null)?trim($_POST[$key]):'';}
