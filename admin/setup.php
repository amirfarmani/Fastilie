<?php
declare(strict_types=1); require dirname(__DIR__).'/core.php'; fi_start_session();
$root=dirname(__DIR__); $admin=$root.'/storage/admin.json'; $tokenFile=$root.'/storage/setup-token.txt'; $err='';
if(is_file($admin)){http_response_code(404);exit('Setup is disabled.');}
if(!is_file($tokenFile)){ $freshToken=bin2hex(random_bytes(24)); if(@file_put_contents($tokenFile,$freshToken,LOCK_EX)===false){http_response_code(500);exit('Cannot create setup token. Check storage permissions.');} @chmod($tokenFile,0600); }
if($_SERVER['REQUEST_METHOD']==='POST'){
 $token=(string)($_POST['token']??''); $saved=trim((string)@file_get_contents($tokenFile)); $p=(string)($_POST['password']??''); $c=(string)($_POST['confirm']??'');
 if(!$saved||!hash_equals($saved,$token))$err='کلید راه‌اندازی معتبر نیست.';
 elseif(strlen($p)<8||!preg_match('/[A-Z]/',$p)||!preg_match('/[a-z]/',$p)||!preg_match('/\d/',$p)||!preg_match('/[^A-Za-z0-9]/',$p))$err='رمز باید حداقل ۸ کاراکتر و شامل حرف بزرگ، حرف کوچک، عدد و نماد باشد.';
 elseif($p!==$c)$err='تکرار رمز مطابقت ندارد.';
 else{$payload=['password_hash'=>password_hash($p,PASSWORD_DEFAULT),'created_at'=>gmdate('c')];file_put_contents($admin,json_encode($payload),LOCK_EX);chmod($admin,0600);@unlink($tokenFile);session_regenerate_id(true);$_SESSION['fi_admin']=true;$_SESSION['fi_csrf']=bin2hex(random_bytes(32));header('Location: index.php');exit;}
}
?><!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>راه‌اندازی Fastilie</title><link rel="icon" href="../assets/favicon.ico"><link rel="apple-touch-icon" href="../assets/apple-touch-icon.png"><link rel="stylesheet" href="../assets/admin.css"><body><main class="login"><form method="post"><div class="brand"><img src="../assets/logo.png" alt="Fastilie"><div class="brand-copy">FASTILIE <span>FIRST SETUP</span></div></div><h1>ساخت مدیر</h1><p>مقدار فایل storage/setup-token.txt را وارد کن.</p><?php if($err):?><p class="error"><?=htmlspecialchars($err,ENT_QUOTES,'UTF-8')?></p><?php endif;?><label>کلید راه‌اندازی<input name="token" required></label><label>رمز عبور جدید<input type="password" name="password" minlength="8" required><small>حداقل ۸ کاراکتر؛ شامل حرف بزرگ، حرف کوچک، عدد و نماد.</small></label><label>تکرار رمز عبور<input type="password" name="confirm" minlength="8" required></label><button>ساخت حساب مدیر</button></form></main></body></html>
