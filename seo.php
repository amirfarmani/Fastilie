<?php
declare(strict_types=1);
// Include this file inside the <head> of a PHP-served page: require __DIR__.'/fastilie/seo.php';
require_once __DIR__.'/core.php';
$fi=fi_read(); $s=$fi['seo']??[]; $esc=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$title=$s['title']??''; $desc=$s['description']??''; $robots=$s['robots']??'index,follow';
if($title!=='') echo '<title>'.$esc($title)."</title>\n";
if($desc!=='') echo '<meta name="description" content="'.$esc($desc).'">'."\n";
echo '<meta name="robots" content="'.$esc($robots).'">'."\n";
if(!empty($s['canonical'])&&fi_valid_url((string)$s['canonical'])) echo '<link rel="canonical" href="'.$esc($s['canonical']).'">'."\n";
$ogt=$s['og_title']??$title; $ogd=$s['og_description']??$desc;
if($ogt!=='')echo '<meta property="og:title" content="'.$esc($ogt).'">'."\n";
if($ogd!=='')echo '<meta property="og:description" content="'.$esc($ogd).'">'."\n";
$img=$fi['images']['og_image']??''; if($img!=='')echo '<meta property="og:image" content="'.$esc($img).'">'."\n";
if(!empty($s['google_site_verification']))echo '<meta name="google-site-verification" content="'.$esc($s['google_site_verification']).'">'."\n";
$ga=(string)($s['google_analytics_id']??''); if(preg_match('/^G-[A-Z0-9]+$/',$ga))echo '<script async src="https://www.googletagmanager.com/gtag/js?id='.$esc($ga).'"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","'.$esc($ga).'");</script>'."\n";
