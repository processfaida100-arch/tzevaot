<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/public-assets/icons.php';

function query_text(string $key): string {
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}

function category_icon(string $name): string {
    $name = strtolower($name);
    foreach (['piano'=>'piano', 'violin'=>'violin', 'choir'=>'choir', 'kwaya'=>'choir',
              'worship'=>'flame', 'hymn'=>'book', 'tenzi'=>'book'] as $word=>$symbol) {
        if (str_contains($name, $word)) {
            return $symbol;
        }
    }
    return 'music';
}

function catalogue_url(int $category=0, string $query='', int $page=1): string {
    return 'index.php?' . http_build_query([
        'category'=>$category, 'q'=>$query, 'page'=>$page, 'view'=>'all'
    ]) . '#catalogue';
}

$q = query_text('q');
$cat = max(0, (int)query_text('category'));
$page = max(1, (int)query_text('page'));
$all = query_text('view') === 'all' || $cat > 0 || $q !== '';
$limit = $all ? 20 : 5;
$categories = $songs = [];
$total = $offset = 0;
$unavailable = false;

try {
    $pdo = db();
    // Both the navigation badges and the list use this public selection.
    $from = " FROM compositions s
              LEFT JOIN music_categories c ON c.category_id = s.category_id
              WHERE s.publication_status = 'published'
                AND (s.category_id IS NULL OR c.is_active = 1)";
    $values = [];
    if ($q !== '') {
        $from .= " AND (LOWER(s.title) LIKE LOWER(?) ESCAPE '!' OR LOWER(c.category_name) LIKE LOWER(?) ESCAPE '!' OR LOWER(s.composer_name) LIKE LOWER(?) ESCAPE '!')";
        $pattern = '%' . strtr($q, ['!'=>'!!', '%'=>'!%', '_'=>'!_']) . '%';
        $values = [$pattern, $pattern, $pattern];
    }
    $groups = $pdo->prepare('SELECT s.category_id, COUNT(*) AS n' . $from . ' GROUP BY s.category_id');
    $groups->execute($values);
    $counts = $groups->fetchAll(PDO::FETCH_KEY_PAIR);
    $categoryTotal = array_sum($counts);
    $categories = $pdo->query('SELECT category_id AS id, category_name AS name, donut_color
        FROM music_categories WHERE is_active = 1 ORDER BY sort_order, category_name')->fetchAll();
    foreach ($categories as $i => $category) {
        $categories[$i]['song_count'] = (int)($counts[$category['id']] ?? 0);
    }
    if ($cat > 0) {
        $from .= ' AND c.category_id = ?';
        $values[] = $cat;
    }
    $count = $pdo->prepare('SELECT COUNT(*)' . $from);
    $count->execute($values);
    $total = (int)$count->fetchColumn();
    $page = min($page, max(1, (int)ceil($total / $limit)));
    $offset = ($page - 1) * $limit;
    $list = $pdo->prepare('SELECT s.title, s.composer_name AS composer,
            c.category_name AS category, c.category_id' . $from .
            " ORDER BY s.created_at DESC, s.composition_id DESC LIMIT $limit OFFSET $offset");
    $list->execute($values);
    $songs = $list->fetchAll();
} catch (PDOException $error) {
    error_log('TZEVAOT public catalogue: ' . $error->getMessage());
    http_response_code(503);
    $unavailable = true;
}
$categoryTotal ??= 0;
$categoryCount = count($categories);
require_once __DIR__ . '/includes/category-donut-colors.php';
$stops = [];
foreach ($categories as $i => $category) {
    $start = 100 * $i / $categoryCount;
    $end = 100 * ($i + 1) / $categoryCount;
    $color = categoryDonutColor($category);
    $categories[$i]['display_color'] = $color;
    $stops[] = sprintf('%s %.6F%% %.6F%%', $color, $start, $end);
}
$ringFill = $stops ? 'conic-gradient(' . implode(', ', $stops) . ')' : '#e5ecf0';
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="description" content="Explore the Tzevaot Music Academy public music catalogue and music training in Makongo Juu, Dar es Salaam."><title>TZEVAOT Music Academy | High Sounding Psaltery</title><link rel="stylesheet" href="public-assets/style.css">
<link rel="stylesheet" href="language/switch.css">

<script defer src="language/messages.js"></script>
<script defer src="language/switch.js"></script>
<style>
.side>.category-wheel + #about:not(:target){display:none}
.category-wheel{padding:18px;color:#102f44}
.category-wheel h2{margin:0 0 14px}
.wheel-body{display:flex;align-items:center;flex-wrap:wrap;gap:18px}
.wheel-ring{display:grid;place-items:center;width:124px;height:124px;border-radius:50%;flex:none}
.wheel-center{display:grid;place-content:center;text-align:center;width:88px;height:88px;border-radius:50%;background:white}
.wheel-center strong{font:700 30px/1.1 "Segoe UI",sans-serif;font-variant-numeric:tabular-nums}
.wheel-center small{font-size:12px;color:#445e70}
.wheel-legend{flex:1 1 120px;list-style:none;padding:0;margin:0;max-height:175px;overflow:auto}
.wheel-legend li{display:flex;align-items:baseline;gap:8px;margin:4px 0}
.wheel-key{width:9px;height:9px;border-radius:50%;flex:none}
.wheel-legend a{overflow-wrap:anywhere}.wheel-legend a[aria-current=true]{font-weight:700;text-decoration:underline}
.category-wheel .wheel-sw,html[lang^=sw] .category-wheel .wheel-en{display:none}
html[lang^=sw] .category-wheel .wheel-sw{display:inline}
</style>
<style>
.tz-sticky-masthead { position:sticky; top:0; z-index:100; background:#fff; }
html { scroll-padding-top:calc(var(--tz-masthead-height, 0px) + 8px); }
.skip:focus { position:fixed; top:4px; left:4px; z-index:101; }
</style>
</head>
<body>
<a class="skip" href="#catalogue">Skip to catalogue</a>
<div class="tz-sticky-masthead" id="tz-masthead">
<div class="contact-bar"><div class="shell contact-inner"><span><?=icon('phone')?> <a href="tel:+255782117948">0782 117 948</a> / <a href="tel:+255715213333">0715 213 333</a></span><a href="mailto:abdallah.msafiri@gmail.com"><?=icon('mail')?> abdallah.msafiri@gmail.com</a><span><?=icon('pin')?> Makongo Juu, Dar es Salaam</span></div></div>
<header class="header"><div class="shell header-inner">
<a class="brand" href="index.php"><img src="public-assets/logo.webp" alt="Tzevaot emblem"><div><strong>TZEVAOT</strong><span>MUSIC ACADEMY</span><em>High Sounding Psaltery</em></div></a>
<nav aria-label="Main navigation"><a class="<?=!$all?'active':''?>" href="index.php">Home</a><a href="#about">About</a><a class="<?=$all?'active':''?>" href="<?=e(catalogue_url())?>">Music Library</a><a href="#academy">Academy</a><a href="#news">News &amp; Updates</a><a href="#contact">Contact</a></nav>
<form class="search" action="index.php" method="get"><label class="sr-only" for="q">Search music title, composer or category</label><input id="q" name="q" value="<?=e($q)?>" maxlength="150" placeholder="Search music title or category..."><input type="hidden" name="view" value="all"><button aria-label="Search"><?=icon('search')?></button></form>
</div></header>
</div>
<script>
(() => {
    const masthead = document.getElementById('tz-masthead');
    function updateScrollOffset() {
        const height = Math.ceil(masthead.getBoundingClientRect().height);
        document.documentElement.style.setProperty('--tz-masthead-height', height + 'px');
    }
    updateScrollOffset();
    if ('ResizeObserver' in window) {
        new ResizeObserver(updateScrollOffset).observe(masthead);
    } else {
        window.addEventListener('resize', updateScrollOffset);
        window.addEventListener('load', updateScrollOffset);
    }
})();
</script>
<main>
<section class="hero" aria-labelledby="hero-title"><div class="hero-photo left"></div><div class="hero-photo right"></div><div class="hero-copy"><h1 id="hero-title">TZEVAOT MUSIC ACADEMY</h1><p class="slogan"><span></span> High Sounding Psaltery <span></span></p><p><span>Music Library</span> <b>·</b> <span>Training</span> <b>·</b> <span>Instruments</span> <b>·</b> <span>Resources</span></p></div><div class="hero-edge"></div></section>
<div class="shell content">
<?php if ($unavailable): ?>
<p class="notice" role="status">Maktaba haipatikani kwa sasa. Tafadhali jaribu tena baadaye.</p>
<?php endif; ?>
<div class="layout">
<div>
<section id="catalogue" aria-labelledby="categories-title"><h2 id="categories-title"><?=icon('music')?> Music Categories</h2><div class="categories">
<a class="category <?=$cat===0?'selected':''?>" href="<?=e(catalogue_url(0,$q))?>"><?=icon('music')?><strong>All Categories</strong><span>(<?=$categoryTotal?>)</span></a>
<?php foreach($categories as $c): ?><a class="category <?=((int)$c['id']===$cat)?'selected':''?>" href="<?=e(catalogue_url((int)$c['id'],$q))?>"><?=icon(category_icon($c['name']))?><strong><?=e($c['name'])?></strong><span>(<?=e($c['song_count'])?>)</span></a><?php endforeach; ?>
</div></section>
<section class="panel catalogue"><div class="panel-head"><h2><?=icon('list')?> <?=$all?'Music Catalogue':'Recently Added'?> <small>(Preview List)</small></h2><?php if(!$all): ?><a href="<?=e(catalogue_url())?>">View More →</a><?php else: ?><a href="index.php#catalogue">Reset ↺</a><?php endif; ?></div>
<div class="preview-note"><?=icon('lock')?> Public listing only. No playback, file previews or downloads.</div>
<?php if($q!==''): ?><p class="results">Search results for “<?=e($q)?>” · <?=$total?> item(s)</p><?php endif; ?>
<div class="table-scroll"><table><thead><tr><th scope="col">#</th><th scope="col">Title (Wimbo)</th><th scope="col">Category</th><th scope="col">Composer / Arranger</th></tr></thead><tbody>
<?php foreach($songs as $i=>$s): ?><tr><td><?=$offset+$i+1?></td><td><?=e($s['title'])?></td><td><span class="tag tone-<?=((int)$s['category_id']%5)?>"><?=e($s['category'] ?? '—')?></span></td><td><?=e($s['composer'] ?: '—')?></td></tr><?php endforeach; ?>
<?php if(!$songs): ?><tr><td colspan="4" class="empty"><?= $unavailable ? "Catalogue unavailable." : "No published music entries found." ?></td></tr><?php endif; ?>
</tbody></table></div>
<?php if($all && $total>$limit): ?><div class="pagination"><?php if($page>1): ?><a href="<?=e(catalogue_url($cat,$q,$page-1))?>">← Previous</a><?php endif; ?><span>Page <?=$page?> of <?=ceil($total/$limit)?></span><?php if($page<ceil($total/$limit)): ?><a href="<?=e(catalogue_url($cat,$q,$page+1))?>">Next →</a><?php endif; ?></div><?php endif; ?>
</section>
</div>
<aside class="side">
<section class="panel category-wheel" aria-labelledby="wheel-title">
<h2 id="wheel-title" translate="no"><span class="wheel-en">Total music categories</span><span class="wheel-sw">Jumla ya makundi ya muziki</span></h2>
<?php if ($unavailable): ?>
<p translate="no"><span class="wheel-en">Category count unavailable.</span><span class="wheel-sw">Idadi ya makundi haipatikani kwa sasa.</span></p>
<?php else: ?>
<div class="wheel-body">
<div class="wheel-ring" style="background:<?=e($ringFill)?>">
<div class="wheel-center"><strong><?=$categoryCount?></strong><small translate="no"><span class="wheel-en"><?=$categoryCount === 1 ? 'category' : 'categories'?></span><span class="wheel-sw"><?=$categoryCount === 1 ? 'kundi' : 'makundi'?></span></small></div>
</div>
<?php if ($categoryCount): ?>
<ul class="wheel-legend">
<?php foreach ($categories as $i => $category): ?>
<li><span aria-hidden="true" class="wheel-key" style="background:<?=e($category['display_color'])?>"></span>
<a translate="no" href="<?=e(catalogue_url((int)$category['id'], $q))?>" <?=((int)$category['id'] === $cat) ? 'aria-current="true"' : ''?>><?=e($category['name'])?></a></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
<?php endif; ?>
</section>
<section class="panel about" id="about"><h2><?=icon('cap')?> About Tzevaot Music Academy</h2><p>Tzevaot Music Academy ni kituo cha mafunzo ya muziki na maktaba ya nyimbo (Music Library) kinacholenga kuendeleza ujuzi wa muziki wa kikanisa na kitaalamu.</p><ul><li>Maktaba ya nyimbo (Music Library)</li><li>Mafunzo ya muziki (Music Training)</li><li>Darasa za ala mbalimbali (Instruments)</li><li>Rasilimali za muziki (Music Resources)</li></ul></section>
<section class="academy panel" id="academy"><div><h2><?=icon('cap')?> Jisajili kwenye Mafunzo ya Muziki</h2><p>Jiunge na Tzevaot Music Academy na uendeleze vipaji vya muziki kwa kiwango cha kitaalamu.</p><a class="cta" href="mailto:abdallah.msafiri@gmail.com?subject=Music%20Training%20Inquiry">Pata Taarifa Zaidi →</a></div></section>
<section class="panel news" id="news"><h2>News &amp; Updates</h2><p>Wasiliana nasi kupata taarifa za ratiba, kozi na usajili wa mafunzo.</p><a href="#contact">Contact the academy →</a></section>
</aside></div></div>
</main>
<footer id="contact"><div class="shell footer-main"><a class="foot-brand" href="index.php"><img src="public-assets/logo.webp" alt=""><span><b>TZEVAOT</b><small>MUSIC ACADEMY</small></span></a><span><?=icon('phone')?> <a href="tel:+255782117948">0782 117 948</a> / <a href="tel:+255715213333">0715 213 333</a></span><a href="mailto:abdallah.msafiri@gmail.com"><?=icon('mail')?> abdallah.msafiri@gmail.com</a><span><?=icon('pin')?> Makongo Juu, Dar es Salaam</span></div><div class="footer-bottom"><div>© <?=date('Y')?> Tzevaot Music Academy. All Rights Reserved.</div><div>Developed by <strong>Process Faida Technology and Digital Solutions</strong> <span class="sep">|</span> <a class="admin-link" href="login.php"><?=icon('lock')?> Adminstrator Login</a></div></div></footer>
</body></html>
