<?php
declare(strict_types=1);
const FASTILIE_ROOT = __DIR__;
const FASTILIE_VERSION = '0.7.0';
function fi_site_root(): string { return FASTILIE_ROOT; }
function fi_config(): array {
  static $c=null;
  if($c===null){$raw=@file_get_contents(FASTILIE_ROOT.'/config/site.json');$c=json_decode((string)$raw,true);if(!is_array($c))$c=[];}
  return $c;
}
function fi_read(): array {
  $p=FASTILIE_ROOT.'/storage/content.json';$d=json_decode((string)@file_get_contents($p),true);
  return is_array($d)?$d:['content'=>[],'images'=>[],'seo'=>[],'mapping'=>[],'scan'=>[]];
}
function fi_write(array $data): bool {
  $p=FASTILIE_ROOT.'/storage/content.json';$dir=dirname($p);
  if(!is_dir($dir)&&!@mkdir($dir,0750,true))return false;
  $tmp=$p.'.'.bin2hex(random_bytes(6)).'.tmp';$json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
  if($json===false||file_put_contents($tmp,$json,LOCK_EX)===false)return false;@chmod($tmp,0600);
  $ok=@rename($tmp,$p);if(!$ok)@unlink($tmp);return $ok;
}
function fi_json(array $data,int $status=200): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
function fi_start_session(): void {
  if(session_status()===PHP_SESSION_ACTIVE)return;$secure=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');
  session_name('fastilie_admin');session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);ini_set('session.use_strict_mode','1');session_start();
}
function fi_logged_in(): bool {fi_start_session();return ($_SESSION['fi_admin']??false)===true;}
function fi_require_admin(): void {if(!fi_logged_in())fi_json(['ok'=>false,'error'=>'unauthorized'],401);}
function fi_csrf(): string {fi_start_session();if(empty($_SESSION['fi_csrf']))$_SESSION['fi_csrf']=bin2hex(random_bytes(32));return $_SESSION['fi_csrf'];}
function fi_verify_csrf(): void {fi_start_session();$t=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');if(!$t||!hash_equals((string)($_SESSION['fi_csrf']??''),$t))fi_json(['ok'=>false,'error'=>'csrf'],403);}
function fi_valid_url(string $v): bool {return $v===''||(filter_var($v,FILTER_VALIDATE_URL)&&in_array((string)parse_url($v,PHP_URL_SCHEME),['http','https'],true));}
function fi_modules(): array {
  static $items=null;if($items!==null)return $items;$items=[];$root=FASTILIE_ROOT.'/modules';if(!is_dir($root))return $items;
  foreach(glob($root.'/*/module.json')?:[] as $manifestPath){$slug=basename(dirname($manifestPath));if(!preg_match('/^[a-z][a-z0-9_-]{1,39}$/',$slug))continue;$m=json_decode((string)@file_get_contents($manifestPath),true);if(!is_array($m)||($m['slug']??'')!==$slug)continue;$af=(string)($m['admin']??'admin.php');$pf=(string)($m['api']??'api.php');if(basename($af)!==$af||basename($pf)!==$pf)continue;if(!is_file(dirname($manifestPath).'/'.$af)||!is_file(dirname($manifestPath).'/'.$pf))continue;$items[$slug]=$m+['slug'=>$slug,'enabled'=>true];}
  ksort($items);return $items;
}
function fi_module_data_dir(string $slug): string {
  if(!preg_match('/^[a-z][a-z0-9_-]{1,39}$/',$slug)||!isset(fi_modules()[$slug]))throw new RuntimeException('Invalid module');
  $dir=FASTILIE_ROOT.'/storage/modules/'.$slug;if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))throw new RuntimeException('Cannot create module storage');return $dir;
}
function fi_require_admin_page(): void {if(!fi_logged_in()){header('Location: /admin/');exit;}}
/** Analyze an uploaded/existing static site without requiring user-authored markers or config keys. */
function fi_scan_site(string $root): array {
  if(!class_exists(DOMDocument::class))return ['ok'=>false,'error'=>'php_dom_missing','message'=>'افزونه DOM در PHP فعال نیست؛ آن را از بخش PHP Extensions هاست فعال کنید.'];
  if(!is_dir($root))return ['ok'=>false,'error'=>'site_folder_missing','message'=>'پوشه سایت پیدا نشد. ابتدا فایل HTML یا ZIP سایت را بارگذاری کنید.'];
  $items=[];$files=[];$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
  foreach($it as $file){if(!$file->isFile()||strtolower($file->getExtension())!=='html')continue;$path=$file->getPathname();$rel=ltrim(str_replace('\\','/',substr($path,strlen(rtrim($root,'/')))),'/');if(preg_match('#(^|/)(admin|api|assets|config|storage|modules|docs|fastilie|uploads|\.git|node_modules|blog|vendor)(/|$)#i',$rel))continue;$files[]=$rel;}
  sort($files);
  foreach($files as $rel){$html=(string)@file_get_contents($root.'/'.$rel);if($html==='')continue;$dom=new DOMDocument();$prev=libxml_use_internal_errors(true);$loaded=$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOWARNING|LIBXML_NOERROR);libxml_clear_errors();libxml_use_internal_errors($prev);if(!$loaded)continue;
    $xp=new DOMXPath($dom);$nodes=$xp->query('//body//*[not(self::script or self::style or self::noscript or self::svg)]');
    if($nodes)foreach($nodes as $node){if($node->childElementCount>0)continue;$value=trim((string)$node->textContent);if($value===''||mb_strlen($value)>2000)continue;$tag=strtolower($node->nodeName);$selector=fi_dom_selector($node);$key='t_'.substr(hash('sha256',$rel.'|'.$selector),0,16);$items[$key]=['key'=>$key,'kind'=>'text','label'=>mb_substr(preg_replace('/\s+/u',' ',$value),0,72),'value'=>$value,'file'=>$rel,'selector'=>$selector,'tag'=>$tag];}
    $imgs=$xp->query('//img[@src]');if($imgs)foreach($imgs as $node){$src=(string)$node->getAttribute('src');if($src===''||str_starts_with($src,'data:'))continue;$selector=fi_dom_selector($node);$key='i_'.substr(hash('sha256',$rel.'|'.$selector),0,16);$items[$key]=['key'=>$key,'kind'=>'image','label'=>(string)($node->getAttribute('alt')?:basename($src)),'value'=>$src,'file'=>$rel,'selector'=>$selector,'tag'=>'img'];}
    $links=$xp->query('//a[@href]');if($links)foreach($links as $node){$href=(string)$node->getAttribute('href');$label=trim((string)$node->textContent);if($href===''||$label==='')continue;$selector=fi_dom_selector($node);$key='l_'.substr(hash('sha256',$rel.'|'.$selector),0,16);$items[$key]=['key'=>$key,'kind'=>'link','label'=>mb_substr($label,0,72),'value'=>$href,'file'=>$rel,'selector'=>$selector,'tag'=>'a'];}
  }
  if(!$items)return ['ok'=>false,'error'=>'no_editable_content','message'=>'در فایل‌های HTML محتوای قابل‌ویرایش پیدا نشد. فایل HTML معتبر و دارای متن، تصویر یا لینک بارگذاری کنید.'];
  return ['ok'=>true,'files'=>count($files),'items'=>array_values($items),'count'=>count($items)];
}
function fi_dom_selector(DOMNode $node): string {
  $parts=[];$n=$node;
  while($n instanceof DOMElement&&count($parts)<8){
    $part=strtolower($n->tagName);
    if($n->hasAttribute('id')){
      $id=preg_replace('/[^a-zA-Z0-9_-]/','',$n->getAttribute('id'));
      if($id!==''){$parts[]=$part.'#'.$id;break;}
    }
    if($n->parentNode){$same=0;$index=0;foreach($n->parentNode->childNodes as $sib){if($sib instanceof DOMElement&&strtolower($sib->tagName)===$part){$same++;if($sib===$n)$index=$same;}}if($same>1)$part.=':nth-of-type('.$index.')';}
    array_unshift($parts,$part);$n=$n->parentNode;
  }
  return implode(' > ',$parts);
}
