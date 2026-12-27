<?php
declare(strict_types=1);
require dirname(__DIR__).'/core.php';
fi_require_admin();
fi_require_perm('site');
if($_SERVER['REQUEST_METHOD']!=='POST')fi_json(['ok'=>false,'error'=>'method_not_allowed'],405);
fi_verify_csrf();
$result=fi_site_scan_and_connect(FASTILIE_ROOT);
if(empty($result['ok']))fi_json($result,($result['error']??'')==='storage_write_failed'?500:422);
fi_json($result);
