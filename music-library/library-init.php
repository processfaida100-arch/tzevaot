<?php
require_once __DIR__.'/../bootstrap.php';
if(empty($_SESSION['admin']) || time()-($_SESSION['last']??0)>1800){unset($_SESSION['admin']);go('../login.php');}
$_SESSION['last']=time();
try {
$conn=db();
$q=$conn->prepare('SELECT id FROM admins WHERE username=?');$q->execute([$_SESSION['admin']]);$a=$q->fetch();if(!$a){unset($_SESSION['admin']);go('../login.php');}$libraryAdminId=(int)$a['id'];
$conn->query('SELECT category_id FROM music_categories LIMIT 1');$conn->query('SELECT composition_id FROM compositions LIMIT 1');$conn->query('SELECT music_file_id FROM music_files LIMIT 1');
} catch(Throwable $ex){error_log($ex->getMessage());http_response_code(503);exit('Music Library unavailable. Import library-upgrade.sql into the configured database and check config.php.');}
