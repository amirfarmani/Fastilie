<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fi_json(['ok'=>false,'error'=>'method_not_allowed'],405);
fi_verify_csrf();
$input=json_decode((string)file_get_contents('php://input'),true);
if(!is_array($input)) fi_json(['ok'=>false,'error'=>'invalid_json'],400);
$dir=fi_module_data_dir('blog');
$file=$dir.'/data.json';
$data=json_decode((string)@file_get_contents($file),true);
if(!is_array($data)) $data=['title'=>'وبلاگ','description'=>'آخرین نوشته‌ها و مطالب','posts'=>[],'generated_files'=>[]];
$action=(string)($input['action']??'');
$original=$data;
$cleanText=static function($v,int $max): string { if(!is_string($v)) throw new InvalidArgumentException('invalid_field'); $v=trim($v); if(strlen($v)>$max) throw new InvalidArgumentException('field_too_long'); return $v; };
$slugOk=static fn($s)=>is_string($s)&&preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',$s)&&strlen($s)<=80;
$e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$writeJson=static function(string $path,array $value): bool { $tmp=$path.'.'.bin2hex(random_bytes(5)).'.tmp'; $json=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT); if($json===false||file_put_contents($tmp,$json,LOCK_EX)===false)return false; @chmod($tmp,0600); if(!rename($tmp,$path)){@unlink($tmp);return false;} return true; };
$removeTree=static function(string $path) use (&$removeTree): void { if(!is_dir($path))return; foreach(scandir($path)?:[] as $name){if($name==='.'||$name==='..')continue;$p=$path.'/'.$name;if(is_link($p))@unlink($p);elseif(is_dir($p))$removeTree($p);else @unlink($p);} @rmdir($path); };
$copyTree=static function(string $src,string $dst) use (&$copyTree): bool { if(!is_dir($dst)&&!@mkdir($dst,0755,true))return false; foreach(scandir($src)?:[] as $name){if($name==='.'||$name==='..')continue;$a=$src.'/'.$name;$b=$dst.'/'.$name;if(is_link($a))continue;if(is_dir($a)){if(!$copyTree($a,$b))return false;}elseif(!@copy($a,$b))return false;}return true; };
$render=static function(array $candidate) use ($dir,$e,$removeTree,$copyTree): array {
  $siteRoot=dirname(FASTILIE_ROOT);
  $target=$siteRoot.'/blog';
  if(file_exists($target)&&(!is_dir($target)||!is_file($target.'/.fastilie-generated'))) return ['ok'=>false,'error'=>'blog_path_exists'];
  $stage=$siteRoot.'/.fastilie-blog-stage-'.bin2hex(random_bytes(5));
  if(is_dir($target)){if(!$copyTree($target,$stage)){ $removeTree($stage);return ['ok'=>false,'error'=>'stage_copy_failed']; }} elseif(!@mkdir($stage,0755,true)) return ['ok'=>false,'error'=>'stage_create_failed'];
  $previousGenerated=array_values(array_filter($candidate['generated_files']??[],fn($v)=>is_string($v)&&!str_contains($v,'..')&&!str_starts_with($v,'/')));
  $nextGenerated=['index.html'];
  foreach(($candidate['posts']??[]) as $p){if(is_array($p)&&($p['status']??'draft')==='published'&&preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',(string)($p['slug']??'')))$nextGenerated[]=$p['slug'].'/index.html';}
  foreach($nextGenerated as $relative){$existing=$target.'/'.$relative;if(is_file($existing)&&!in_array($relative,$previousGenerated,true)){$removeTree($stage);return ['ok'=>false,'error'=>'blog_page_path_conflict'];}}
  foreach($previousGenerated as $relative){$old=$stage.'/'.$relative;if(is_file($old)){@unlink($old);$parent=dirname($old);if($parent!==$stage&&is_dir($parent))@rmdir($parent);}}
  $indexTemplate=(string)@file_get_contents(__DIR__.'/templates/index.html');
  $postTemplate=(string)@file_get_contents(__DIR__.'/templates/post.html');
  if($indexTemplate===''||$postTemplate===''){ $removeTree($stage);return ['ok'=>false,'error'=>'template_missing']; }
  $title=$e($candidate['title']??'وبلاگ');$description=$e($candidate['description']??'');
  $cards='';$generated=['index.html'];
  $published=array_values(array_filter($candidate['posts']??[],fn($p)=>is_array($p)&&($p['status']??'draft')==='published'));
  usort($published,fn($a,$b)=>strcmp((string)($b['published_at']??''),(string)($a['published_at']??'')));
  foreach($published as $post){
    $slug=(string)($post['slug']??''); if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',$slug))continue;
    $url='/blog/'.$slug.'/';$cover=(string)($post['cover']??'');
    $img=$cover!==''?'<img src="'.$e($cover).'" alt="'.$e($post['title']??'').'">':'';
    $cards.='<a class="post" href="'.$url.'">'.$img.'<div class="post-content"><h2>'.$e($post['title']??'').'</h2><p>'.$e($post['excerpt']??'').'</p><div class="date">'.$e($post['published_at']??'').'</div></div></a>';
    $relative=$slug.'/index.html';$generated[]=$relative;
    $body='';foreach(preg_split('/\R/u',(string)($post['body']??''))?:[] as $paragraph){$paragraph=trim($paragraph);if($paragraph!=='')$body.='<p>'.$e($paragraph).'</p>';}
    $coverHtml=$cover!==''?'<img class="cover" src="'.$e($cover).'" alt="'.$e($post['title']??'').'">':'';
    $html=strtr($postTemplate,['{{POST_TITLE}}'=>$e($post['title']??''),'{{BLOG_TITLE}}'=>$title,'{{POST_EXCERPT}}'=>$e($post['excerpt']??''),'{{POST_DATE}}'=>$e($post['published_at']??''),'{{POST_COVER}}'=>$coverHtml,'{{POST_BODY}}'=>$body]);
    $folder=$stage.'/'.$slug;if(!is_dir($folder)&&!@mkdir($folder,0755,true)){$removeTree($stage);return ['ok'=>false,'error'=>'page_folder_failed'];}
    if(file_put_contents($folder.'/index.html',$html,LOCK_EX)===false){$removeTree($stage);return ['ok'=>false,'error'=>'page_write_failed'];}
  }
  if($cards==='')$cards='<div class="empty">هنوز مقاله‌ای منتشر نشده است.</div>';
  $html=strtr($indexTemplate,['{{BLOG_TITLE}}'=>$title,'{{BLOG_DESCRIPTION}}'=>$description,'{{BLOG_LABEL}}'=>'وبلاگ','{{POST_LIST}}'=>$cards]);
  if(file_put_contents($stage.'/index.html',$html,LOCK_EX)===false){$removeTree($stage);return ['ok'=>false,'error'=>'index_write_failed'];}
  @file_put_contents($stage.'/.fastilie-generated','Fastilie Blog Module'."\n",LOCK_EX);
  $backup=$siteRoot.'/.fastilie-blog-backup-'.bin2hex(random_bytes(5));$hadOld=is_dir($target);
  if($hadOld&&!@rename($target,$backup)){ $removeTree($stage);return ['ok'=>false,'error'=>'backup_rename_failed']; }
  if(!@rename($stage,$target)){ if($hadOld)@rename($backup,$target);$removeTree($stage);return ['ok'=>false,'error'=>'publish_failed']; }
  if($hadOld)$removeTree($backup);
  $candidate['generated_files']=$generated;
  return ['ok'=>true,'data'=>$candidate,'url'=>'/blog/'];
};
try {
 if($action==='save_settings'){
   $data['title']=$cleanText($input['title']??'وبلاگ',160);$data['description']=$cleanText($input['description']??'',500);
 } elseif($action==='save_post'){
   $id=(string)($input['id']??'');$title=$cleanText($input['title']??'',180);$slug=strtolower(trim((string)($input['slug']??'')));$excerpt=$cleanText($input['excerpt']??'',500);$body=$cleanText($input['body']??'',50000);$cover=$cleanText($input['cover']??'',1000);$status=(string)($input['status']??'draft');
   if($title===''||!$slugOk($slug)||!in_array($status,['draft','published'],true))fi_json(['ok'=>false,'error'=>'invalid_post'],422);
   if($cover!==''&&!preg_match('#^(https?://|/)[^\s]+$#i',$cover))fi_json(['ok'=>false,'error'=>'invalid_cover_url'],422);
   foreach($data['posts'] as $p){if(($p['slug']??'')===$slug&&($p['id']??'')!==$id)fi_json(['ok'=>false,'error'=>'duplicate_slug'],422);}
   $found=false;foreach($data['posts'] as &$p){if(($p['id']??'')===$id&&$id!==''){$p=array_merge($p,['title'=>$title,'slug'=>$slug,'excerpt'=>$excerpt,'body'=>$body,'cover'=>$cover,'status'=>$status,'updated_at'=>gmdate('Y-m-d')]);if($status==='published'&&!($p['published_at']??''))$p['published_at']=gmdate('Y-m-d');$found=true;break;}}unset($p);
   if(!$found){$data['posts'][]=['id'=>bin2hex(random_bytes(8)),'title'=>$title,'slug'=>$slug,'excerpt'=>$excerpt,'body'=>$body,'cover'=>$cover,'status'=>$status,'created_at'=>gmdate('Y-m-d'),'published_at'=>$status==='published'?gmdate('Y-m-d'):''];}
 } elseif($action==='delete_post'){
   $id=(string)($input['id']??'');$data['posts']=array_values(array_filter($data['posts'],fn($p)=>($p['id']??'')!==$id));
 } elseif($action!=='publish') fi_json(['ok'=>false,'error'=>'unknown_action'],400);
 if($action==='publish'){$result=$render($data);if(!$result['ok'])fi_json($result,409);$data=$result['data'];}
 elseif($action==='save_settings' || !empty($data['generated_files']) || array_filter($data['posts'],fn($p)=>($p['status']??'')==='published')){$result=$render($data);if(!$result['ok'])fi_json($result,409);$data=$result['data'];}
 if(!$writeJson($file,$data)){ if(is_file(dirname(FASTILIE_ROOT).'/blog/.fastilie-generated')) $render($original); fi_json(['ok'=>false,'error'=>'storage_write_failed'],500); }
 fi_json(['ok'=>true,'message'=>'ذخیره شد','published_url'=>'/blog/','posts'=>count($data['posts'])]);
} catch(InvalidArgumentException $ex){fi_json(['ok'=>false,'error'=>$ex->getMessage()],422);} catch(Throwable $ex){fi_json(['ok'=>false,'error'=>'module_error'],500);}
