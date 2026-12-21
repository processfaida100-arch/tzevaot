<?php
declare(strict_types=1);
require dirname(__DIR__).'/includes/bootstrap.php';
start_admin_session(); admin_only();
$icons=['music','book','flame','piano','violin','choir'];
$section=param('section')==='categories'?'categories':'songs';
$edit=max(0,(int)param('edit')); $error=''; $cats=[];$songs=[];$editing=null;$ready=true;
try {
    $pdo=db();
    if($_SERVER['REQUEST_METHOD']==='POST') {
        check_csrf();
        $action=post('action');$id=max(0,(int)post('id'));
        $published=post('published')==='1'?1:0;
        if($action==='save_category'){
            $section='categories';$name=post('name');$icon=post('icon');$order=max(0,min(9999,(int)post('sort_order')));
            if($name==='' || mb_strlen($name)>100 || !in_array($icon,$icons,true)) throw new InvalidArgumentException('Enter a valid category name and icon.');
            if($id){$stmt=$pdo->prepare('UPDATE catalogue_categories SET name=?,icon=?,sort_order=?,published=? WHERE id=?');$stmt->execute([$name,$icon,$order,$published,$id]);}
            else{$stmt=$pdo->prepare('INSERT INTO catalogue_categories(name,icon,sort_order,published) VALUES(?,?,?,?)');$stmt->execute([$name,$icon,$order,$published]);}
        }elseif($action==='save_song'){
            $section='songs';$title=post('title');$composer=post('composer');$cat=max(0,(int)post('category_id'));
            if($title==='' || mb_strlen($title)>200 || mb_strlen($composer)>160 || !$cat) throw new InvalidArgumentException('Enter a valid title and category.');
            $stmt=$pdo->prepare('SELECT id FROM catalogue_categories WHERE id=?');$stmt->execute([$cat]);
            if(!$stmt->fetchColumn()) throw new InvalidArgumentException('Select an existing category.');
            if($id){$stmt=$pdo->prepare('UPDATE catalogue_songs SET title=?,composer=?,category_id=?,published=? WHERE id=?');$stmt->execute([$title,$composer,$cat,$published,$id]);}
            else{$stmt=$pdo->prepare('INSERT INTO catalogue_songs(title,composer,category_id,published) VALUES(?,?,?,?)');$stmt->execute([$title,$composer,$cat,$published]);}
        }elseif(in_array($action,['toggle_song','toggle_category'],true)){
            $section=$action==='toggle_song'?'songs':'categories';$table=$section==='songs'?'catalogue_songs':'catalogue_categories';
            $stmt=$pdo->prepare('UPDATE '.$table.' SET published=1-published WHERE id=?');$stmt->execute([$id]);
        }else{throw new InvalidArgumentException('Unknown action.');}
        $_SESSION['flash']='Changes saved successfully.';
        redirect('index.php?section='.$section);
    }
} catch(InvalidArgumentException $ex){$error=$ex->getMessage();}
catch(PDOException $ex){$error='Unable to save or access data. Check the database setup and ensure category names are unique.';}
try {
    $pdo=db();
    $cats=$pdo->query('SELECT id,name,icon,sort_order,published FROM catalogue_categories ORDER BY sort_order,name')->fetchAll();
    $songs=$pdo->query('SELECT s.id,s.title,s.composer,s.category_id,s.published,c.name AS category,c.published AS category_published FROM catalogue_songs s JOIN catalogue_categories c ON c.id=s.category_id ORDER BY s.created_at DESC,s.id DESC')->fetchAll();
    if($edit){foreach(($section==='songs'?$songs:$cats) as $item) {if((int)$item['id']===$edit){$editing=$item;break;}}}
} catch(PDOException $ex){$ready=false;$error='Database unavailable. Import database/schema.sql and configure the connection.';}
$flash=$_SESSION['flash']??'';unset($_SESSION['flash']);
$live=count(array_filter($songs,fn($s)=>(int)$s['published']===1 && (int)$s['category_published']===1));
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Catalogue Dashboard | TZEVAOT</title><link rel="stylesheet" href="../assets/style.css"><link rel="stylesheet" href="../assets/admin.css"><link rel="stylesheet" href="../assets/theme.css"></head><body class="tz-workspace admin-body"><header class="admin-top"><a class="brand" href="index.php"><img src="../assets/logo.webp" alt=""><div><strong>TZEVAOT</strong><span>MUSIC ACADEMY</span></div></a><div class="admin-actions"><a href="../index.php">Public View ↗</a><span><?=e($_SESSION['username'])?></span><form action="logout.php" method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button class="outline">Logout</button></form></div></header>
<div class="admin-layout"><aside class="admin-sidebar"><div class="nav-label">PUBLIC CATALOGUE</div><a class="<?=$section==='songs'?'current':''?>" href="?section=songs"><?=icon('music')?> Music Listings</a><a class="<?=$section==='categories'?'current':''?>" href="?section=categories"><?=icon('book')?> Categories</a><p>Only published listings in published categories are visible to the public.</p></aside><main class="admin-content"><div class="breadcrumb">Admin Dashboard / Public Catalogue</div><h1><?=$section==='categories'?'Manage Categories':'Manage Music Listings'?></h1><p class="muted">Publish selected titles and metadata. No music files are uploaded or exposed.</p><div class="stats"><div class="panel"><span>Categories</span><strong><?=count($cats)?></strong></div><div class="panel"><span>All Listings</span><strong><?=count($songs)?></strong></div><div class="panel"><span>Public Listings</span><strong><?=$live?></strong></div></div>
<?php if($error):?><p class="notice" role="alert"><?=e($error)?></p><?php endif;?><?php if($flash):?><p class="success" role="status"><?=e($flash)?></p><?php endif;?>
<?php if($ready):?><div class="admin-grid"><section class="panel admin-card"><h2><?=$editing?'Edit':'Add'?> <?=$section==='categories'?'Category':'Music Listing'?></h2><form class="fields" method="post" action="?section=<?=e($section)?><?=$editing?'&amp;edit='.$editing['id']:''?>"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=e($editing['id']??0)?>"><input type="hidden" name="action" value="<?=$section==='categories'?'save_category':'save_song'?>">
<?php if($section==='categories'):?><label>Category name<input name="name" required maxlength="100" value="<?=e($editing['name']??'')?>"></label><label>Icon<select name="icon"><?php foreach($icons as $ico):?><option value="<?=e($ico)?>" <?=($editing['icon']??'music')===$ico?'selected':''?>><?=e(ucfirst($ico))?></option><?php endforeach;?></select></label><label>Display order<input type="number" name="sort_order" min="0" max="9999" value="<?=e($editing['sort_order']??0)?>"></label>
<?php else:?><label>Music title<input name="title" maxlength="200" required value="<?=e($editing['title']??'')?>"></label><label>Category<select name="category_id" required><option value="">Select category</option><?php foreach($cats as $c):?><option value="<?=$c['id']?>" <?=($editing && (int)$editing['category_id']===(int)$c['id'])?'selected':''?>><?=e($c['name'])?><?=$c['published']?'':' (hidden)'?></option><?php endforeach;?></select></label><label>Composer / Arranger<input name="composer" maxlength="160" value="<?=e($editing['composer']??'')?>"></label><?php endif;?>
<label class="check"><input type="checkbox" name="published" value="1" <?=!empty($editing['published'])?'checked':''?>> Publish to public catalogue</label><button class="primary">Save <?=$section==='categories'?'Category':'Listing'?></button><?php if($editing):?><a class="back" href="?section=<?=e($section)?>">Cancel edit</a><?php endif;?></form></section>
<section class="panel admin-card"><h2>Existing <?=$section==='categories'?'Categories':'Listings'?></h2><div class="table-scroll"><table><thead><tr><th>Name</th><?php if($section==='songs'):?><th>Category</th><?php endif;?><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach(($section==='categories'?$cats:$songs) as $row):?><tr><td><?=e($row['title']??$row['name'])?></td><?php if($section==='songs'):?><td><?=e($row['category'])?></td><?php endif;?><td><span class="status <?=$row['published']?'live':'draft'?>"><?=$row['published']?((isset($row['category_published']) && !$row['category_published'])?'Category hidden':'Published'):'Draft'?></span></td><td><div class="row-actions"><a href="?section=<?=e($section)?>&amp;edit=<?=$row['id']?>">Edit</a><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="<?=$section==='categories'?'toggle_category':'toggle_song'?>"><input type="hidden" name="id" value="<?=$row['id']?>"><button class="outline"><?=$row['published']?'Hide':'Publish'?></button></form></div></td></tr><?php endforeach;?><?php if(!($section==='categories'?$cats:$songs)):?><tr><td colspan="4" class="empty">No entries yet.</td></tr><?php endif;?></tbody></table></div></section></div><?php endif;?>
<footer class="admin-footer">Developed by Process Faida Technology and Digital Solutions</footer></main></div></body></html>
