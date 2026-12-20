<?php
require __DIR__.'/library-init.php';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);if(!$id){http_response_code(404);exit;}
$q=$conn->prepare('SELECT * FROM music_files WHERE music_file_id=? AND is_active=1');$q->bind_param('i',$id);$q->execute();$f=$q->get_result()->fetch_assoc();
$root=realpath(dirname(__DIR__,3).'/private_storage/TZEVAOT');$path=$f&&$root?realpath($root.'/'.$f['storage_path']):false;
if(!$path||!is_file($path)||!str_starts_with($path,$root.DIRECTORY_SEPARATOR)){http_response_code(404);exit('File unavailable');}
$pdf=$f['file_type']==='sheet_pdf';header('X-Content-Type-Options: nosniff');header('Content-Type: '.($pdf?'application/pdf':'application/octet-stream'));header('Content-Length: '.filesize($path));header('Content-Disposition: '.($pdf&&!isset($_GET['download'])?'inline':'attachment')."; filename*=UTF-8''".rawurlencode($f['original_filename']));readfile($path);
