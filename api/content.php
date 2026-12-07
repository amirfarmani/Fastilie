<?php
declare(strict_types=1); require dirname(__DIR__).'/core.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') fi_json(['ok'=>false],405);
$d = fi_read(); $c = fi_config();
fi_json(['ok'=>true,'site'=>['name'=>$c['site_name'] ?? 'Website'],'content'=>$d['content'] ?? [],'images'=>$d['images'] ?? [],'seo'=>$d['seo'] ?? [],'mapping'=>$d['mapping'] ?? []]);
