<?php
$nested = basename(dirname($_SERVER['SCRIPT_NAME'])) === 'music-library' || basename(dirname($_SERVER['SCRIPT_NAME'])) === 'academy';
$base = $nested ? '../' : '';
$file = basename($_SERVER['SCRIPT_NAME']);
$current = basename(dirname($_SERVER['SCRIPT_NAME'])) === 'academy' ? ($page??'') : ($nested ? match($file) {'compositions.php'=>'compositions','categories.php'=>'categories','search.php'=>'music-search','music-files.php'=>match($_GET['type']??'all'){'pdf'=>'pdf','media','midi','audio'=>'media',default=>'music-search'},default=>''} : ($page??'home'));
$libraryOpen = basename(dirname($_SERVER['SCRIPT_NAME'])) === 'music-library' || in_array($current,['scores','categories'],true);
$icons=['home'=>'M3 10l9-7 9 7v10H3z M9 20v-7h6v7','music'=>'M9 18V5l12-2v13 M9 18a3 2 0 1 1-6 0 3 2 0 1 1 6 0 M21 16a3 2 0 1 1-6 0 3 2 0 1 1 6 0','folder'=>'M3 5h7l2 3h9v12H3z','file'=>'M6 3h8l4 4v14H6z M14 3v5h5 M9 13h6 M9 17h6','search'=>'M15 15l6 6 M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0','users'=>'M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2 M13 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0 M17 4a4 4 0 0 1 0 8 M18 15a4 4 0 0 1 3 4v2','calendar'=>'M3 5h18v16H3z M3 10h18 M7 3v4 M17 3v4','chart'=>'M4 20V10 M10 20V4 M16 20v-7 M22 20H2','book'=>'M3 4h7l2 2 2-2h7v16h-7l-2 2-2-2H3z M12 6v16','money'=>'M3 6h18v12H3z M15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0','external'=>'M13 3h8v8 M21 3l-9 9 M10 3H3v18h18v-7'];
$icon = static function($key) use($icons){return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="'.$icons[$key].'"/></svg>';};
$link = static function($key,$label,$url,$symbol) use($current,$base,$icon){echo '<a class="ts-link" '.($current===$key?'aria-current="page" ':'').'href="'.e($base.$url).'">'.$icon($symbol).'<span>'.e($label).'</span></a>';};
?>
<button type="button" class="ts-mobile" aria-controls="ts-sidebar" aria-expanded="false">☰ Menu</button><div class="ts-overlay" hidden></div>
<aside id="ts-sidebar" class="ts-sidebar" aria-label="Administration navigation"><nav><button type="button" class="ts-close">Close menu ×</button><p class="ts-heading">ACADEMY</p>
<?php $link('home','Dashboard','dashboard.php','home'); ?>
<button type="button" class="ts-parent" aria-controls="ts-library" aria-expanded="<?=$libraryOpen?'true':'false'?>"><?=$icon('music')?><span>Music Library</span><span class="ts-chevron" aria-hidden="true"></span></button>
<div id="ts-library" class="ts-sub" <?=$libraryOpen?'':'hidden'?>><?php
$link('compositions','My Compositions','music-library/compositions.php','music');$link('categories','Categories','music-library/categories.php','folder');$link('pdf','Music Sheets (PDF)','music-library/music-files.php?type=pdf','file');$link('media','MIDI & Media','music-library/music-files.php?type=media','music');$link('music-search','Search Music','music-library/search.php','search'); ?></div>
<p class="ts-heading">ACADEMICS</p><?php foreach(['students'=>['Students','users'],'instructors'=>['Instructors','users'],'courses'=>['Courses & Programs','book'],'schedules'=>['Class Schedule','calendar'],'assessments'=>['Assessments','file'],'instruments'=>['Instruments','music'],'enrollments'=>['Course Enrollments','book'],'attendance'=>['Attendance','calendar']] as $k=>$v)$link($k,$v[0],(in_array($k,['instruments','enrollments','attendance'])?'academy/index.php?page=':'dashboard.php?page=').$k,$v[1]); ?>
<p class="ts-heading">OPERATIONS</p><?php $link('payments','Fees & Payments','academy/index.php?page=payments','money');$link('reports','Reports','academy/index.php?page=reports','chart');$link('public','Public website','index.php','external'); ?></nav></aside>
<script src="<?=e($base)?>assets/admin-sidebar.js" defer></script>
