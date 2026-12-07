<?php
declare(strict_types=1); require dirname(__DIR__).'/core.php';
fi_require_admin(); if ($_SERVER['REQUEST_METHOD'] !== 'POST') fi_json(['ok'=>false],405); fi_verify_csrf();
$in=json_decode((string)file_get_contents('php://input'),true);if(!is_array($in))fi_json(['ok'=>false,'error'=>'invalid_json'],400);
$cfg=fi_config();$d=fi_read();$d['content']=$d['content']??[];$d['images']=$d['images']??[];$d['seo']=$d['seo']??[];
$allowedContent=[];$allowedImages=[];
foreach(($cfg['fields']??[]) as $f){$k=(string)($f['key']??'');if($k!=='')$allowedContent[$k]=(int)($f['max']??5000);}
foreach(($cfg['images']??[]) as $f){$k=(string)($f['key']??'');if($k!=='')$allowedImages[$k]=true;}
foreach(($d['mapping']??[]) as $m){if(!is_array($m)||empty($m['key']))continue;$k=(string)$m['key'];if(($m['kind']??'')==='image')$allowedImages[$k]=true;else $allowedContent[$k]=5000;}
foreach(($in['content']??[]) as $k=>$v){if(!isset($allowedContent[$k]))continue;if(!is_string($v)||strlen($v)>$allowedContent[$k])fi_json(['ok'=>false,'error'=>'invalid_field','field'=>$k],422);$d['content'][$k]=$v;}
foreach(($in['images']??[]) as $k=>$v){if(!isset($allowedImages[$k]))continue;if(!is_string($v)||strlen($v)>2000||!preg_match('#^(https?://|/|\.\.?/)#i',$v))fi_json(['ok'=>false,'error'=>'invalid_image_path','field'=>$k],422);$d['images'][$k]=$v;}
foreach(($cfg['fields']??[]) as $f){$k=(string)($f['key']??'');if($k===''||!array_key_exists($k,$in['content']??[]))continue;$v=$in['content'][$k];if(($f['type']??'')==='email'&&$v!==''&&!filter_var($v,FILTER_VALIDATE_EMAIL))fi_json(['ok'=>false,'error'=>'invalid_email','field'=>$k],422);}
$seoAllowed=['title','description','canonical','robots','og_title','og_description','google_site_verification','google_analytics_id'];
foreach($seoAllowed as $k)if(array_key_exists($k,$in['seo']??[])){$v=$in['seo'][$k];if(!is_string($v)||strlen($v)>5000)fi_json(['ok'=>false,'error'=>'invalid_seo'],422);$d['seo'][$k]=$v;}
if(!in_array($d['seo']['robots']??'index,follow',['index,follow','noindex,follow','index,nofollow','noindex,nofollow'],true))fi_json(['ok'=>false,'error'=>'invalid_robots'],422);
if(!fi_valid_url((string)($d['seo']['canonical']??'')))fi_json(['ok'=>false,'error'=>'invalid_canonical'],422);
if(($d['seo']['google_analytics_id']??'')!==''&&!preg_match('/^G-[A-Z0-9]+$/',$d['seo']['google_analytics_id']))fi_json(['ok'=>false,'error'=>'invalid_analytics_id'],422);
if(!fi_write($d))fi_json(['ok'=>false,'error'=>'write_failed'],500);
fi_json(['ok'=>true,'message'=>'ذخیره شد']);
