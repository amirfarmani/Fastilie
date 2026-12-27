<?php
declare(strict_types=1); require dirname(__DIR__).'/core.php';
fi_require_admin(); fi_require_perm('content'); if ($_SERVER['REQUEST_METHOD']!=='POST') fi_json(['ok'=>false],405); fi_verify_csrf();
$key=(string)($_POST['key']??''); $allowed=array_merge(['favicon'],array_column(fi_config()['images']??[],'key')); foreach((fi_read()['mapping']??[]) as $__m){if(is_array($__m)&&($__m['kind']??'')==='image'&&!empty($__m['key']))$allowed[]=(string)$__m['key'];}
if (!in_array($key,$allowed,true) || !isset($_FILES['file'])) fi_json(['ok'=>false,'error'=>'invalid_upload'],400);
$f=$_FILES['file']; if ($f['error']!==UPLOAD_ERR_OK || $f['size']>8*1024*1024 || !is_uploaded_file($f['tmp_name'])) fi_json(['ok'=>false,'error'=>'file_size_or_upload'],422);
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif','image/x-icon'=>'ico','image/vnd.microsoft.icon'=>'ico'];
if (!isset($types[$mime])) fi_json(['ok'=>false,'error'=>'unsupported_type'],422);
if (!in_array($mime,['image/svg+xml','image/x-icon','image/vnd.microsoft.icon'],true) && @getimagesize($f['tmp_name'])===false) fi_json(['ok'=>false,'error'=>'invalid_image'],422);
$ext=$types[$mime]; $name=bin2hex(random_bytes(16)).'.'.$ext; $dir=FASTILIE_ROOT.'/uploads'; if (!is_dir($dir)) mkdir($dir,0755,true);
if (!move_uploaded_file($f['tmp_name'],$dir.'/'.$name)) fi_json(['ok'=>false,'error'=>'move_failed'],500);
@chmod($dir.'/'.$name,0644); $base=rtrim(dirname(dirname((string)($_SERVER['SCRIPT_NAME']??'/api/upload.php'))),'/'); $url=$base.'/uploads/'.$name;
$saved=(bool)fi_with_lock('content_json',static function() use ($key,$url): bool { $d=fi_read(); $d['images']=$d['images']??[]; $d['images'][$key]=$url; return fi_write($d); }); if (!$saved) { @unlink($dir.'/'.$name); fi_json(['ok'=>false,'error'=>'write_failed'],500); }
$dNow=fi_read();
if(!function_exists('fi_bake_content_into_html')&&is_file(dirname(__DIR__).'/html-baker.php'))require_once dirname(__DIR__).'/html-baker.php';
$baked=function_exists('fi_bake_content_into_html')?fi_bake_content_into_html($dNow,FASTILIE_ROOT):['baked_files'=>0,'baked_nodes'=>0];
fi_json(['ok'=>true,'url'=>$url,'baked'=>$baked]);
