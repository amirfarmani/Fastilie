<?php
declare(strict_types=1);
require dirname(__DIR__).'/core.php';
fi_require_admin();
if($_SERVER['REQUEST_METHOD']!=='GET')fi_json(['ok'=>false,'error'=>'method_not_allowed'],405);
$result=fi_scan_site(fi_site_root());
if(!$result['ok'])fi_json($result,422);
$d=fi_read();$d['scan']=['scanned_at'=>gmdate('c'),'files'=>$result['files'],'count'=>$result['count'],'items'=>$result['items']];
if(!fi_write($d))fi_json(['ok'=>false,'error'=>'storage_write_failed'],500);
fi_json(['ok'=>true,'scan'=>$d['scan']]);
