<?php
declare(strict_types=1);
require dirname(__DIR__).'/core.php';
fi_require_admin();
if($_SERVER['REQUEST_METHOD']!=='POST')fi_json(['ok'=>false,'error'=>'method_not_allowed'],405);
fi_verify_csrf();
$result=fi_scan_site(FASTILIE_ROOT);
if(empty($result['ok']))fi_json($result,422);
$byFile=[];foreach($result['items'] as $item)$byFile[$item['file']][]=$item;
foreach(array_keys($byFile) as $relative){
 $path=FASTILIE_ROOT.'/'.$relative;$html=(string)@file_get_contents($path);if($html==='')continue;
 $dom=new DOMDocument();$prev=libxml_use_internal_errors(true);$loaded=$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOWARNING|LIBXML_NOERROR);libxml_clear_errors();libxml_use_internal_errors($prev);if(!$loaded)continue;
 $exists=false;foreach($dom->getElementsByTagName('script') as $script)if(str_contains((string)$script->getAttribute('src'),'/assets/client.js')){$exists=true;break;}
 if(!$exists){$script=$dom->createElement('script');$script->setAttribute('src','/assets/client.js');$script->setAttribute('defer','defer');$body=$dom->getElementsByTagName('body')->item(0);if($body)$body->appendChild($script);}
 $out=$dom->saveHTML();if($out!==false){$tmp=$path.'.fastilie.tmp';if(file_put_contents($tmp,$out,LOCK_EX)!==false){if(!@rename($tmp,$path))@unlink($tmp);}}
}
$d=fi_read();$d['mapping']=$result['items'];$d['scan']=['scanned_at'=>gmdate('c'),'files'=>$result['files'],'count'=>$result['count']];
if(!fi_write($d))fi_json(['ok'=>false,'error'=>'storage_write_failed'],500);
fi_json(['ok'=>true,'files'=>$result['files'],'count'=>$result['count'],'items'=>$result['items']]);
