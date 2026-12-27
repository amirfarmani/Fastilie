<?php
declare(strict_types=1);

const FASTILIE_MEDIA_MAX_BYTES = 10 * 1024 * 1024; // 10 MB
require_once __DIR__ . '/media-db.php';
require_once __DIR__ . '/media-usage.php';
require_once __DIR__ . '/media-folders.php';

function fi_media_index_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/modules/media/index.json';
}

function fi_media_ensure_uploads_guard(string $root = FASTILIE_ROOT): void {
  $upDir = rtrim($root, '/') . '/uploads';
  if (!is_dir($upDir)) @mkdir($upDir, 0755, true);
  $ht = $upDir . '/.htaccess';
  if (!is_file($ht)) {
    @file_put_contents($ht, "Options -Indexes\n<FilesMatch \"\\.(php|php\\d*|phtml|phar|cgi|pl|py|sh)$\">\n  Require all denied\n</FilesMatch>\n");
  }
}

function fi_media_read_index(string $root = FASTILIE_ROOT): array {
  if (($rows = fi_media_sql_all($root)) !== null) return $rows;
  $raw = @file_get_contents(fi_media_index_path($root));
  if ($raw === false || $raw === '') return [];
  $dec = json_decode($raw, true);
  return is_array($dec) ? array_values($dec) : [];
}

function fi_media_write_index(array $items, string $root = FASTILIE_ROOT): bool {
  $path = fi_media_index_path($root);
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) return false;
  $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
  $json = json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $path)) {
    @unlink($tmp);
    return false;
  }
  @chmod($path, 0600);
  return true;
}

/** Validate an uploaded media file and return [ok, ext, mime, sha256]. */
function fi_media_validate_file(array $file): array {
  $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
  $tmp = (string)($file['tmp_name'] ?? '');
  $size = (int)($file['size'] ?? 0);
  $origName = (string)($file['name'] ?? '');
  if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_file($tmp) || $size <= 0 || $size > FASTILIE_MEDIA_MAX_BYTES) {
    return ['ok' => false, 'error' => 'invalid_upload', 'message' => 'فایل نامعتبر یا بزرگ‌تر از ۱۰ مگابایت است.'];
  }
  if (preg_match('/\.(php\d*|phtml|phar|cgi|pl|py|sh|exe|svg)\b/i', $origName)) {
    return ['ok' => false, 'error' => 'blocked_ext', 'message' => 'پسوند این فایل به دلایل امنیتی مجاز نیست.'];
  }
  $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
  $allowed = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf'];
  if (!isset($allowed[$ext])) {
    return ['ok' => false, 'error' => 'unsupported_ext', 'message' => 'فقط فرمت‌های JPG، PNG، WebP، GIF و PDF مجاز هستند.'];
  }
  $mime = $allowed[$ext];
  if (class_exists('finfo')) {
    $fi = new finfo(FILEINFO_MIME_TYPE);
    $det = (string)$fi->file($tmp);
    if ($det !== '' && !in_array($det, array_values($allowed), true)) {
      return ['ok' => false, 'error' => 'mime_mismatch', 'message' => 'محتوای واقعی فایل با پسوند آن مطابقت ندارد.'];
    }
    if ($det !== '') $mime = $det;
  }
  $sha256 = (string)(@hash_file('sha256', $tmp) ?: '');
  return ['ok' => true, 'tmp' => $tmp, 'ext' => $ext, 'mime' => $mime, 'sha256' => $sha256];
}

/** Upload a media file safely, optionally deduplicate by SHA-256, convert to WebP, and generate a 400px thumbnail. */
function fi_media_upload(array $file, string $alt = '', bool $convertWebp = true, string $root = FASTILIE_ROOT, string $folder = 'general', bool $dedup = false): array {
  $v = fi_media_validate_file($file);
  if (empty($v['ok'])) return $v;
  $tmp = $v['tmp'];
  $ext = $v['ext'];
  $mime = $v['mime'];
  $sha256 = $v['sha256'];

  if ($dedup && $sha256 !== '') {
    $existing = fi_media_find_by_hash($sha256, $root);
    if ($existing !== null) {
      return [
        'ok' => true,
        'duplicate' => true,
        'url' => $existing['url'],
        'item' => $existing,
        'message' => 'این فایل قبلاً در کتابخانه وجود دارد — از نسخه موجود استفاده شد (بدون اشغال فضای تکراری).',
      ];
    }
  }

  fi_media_ensure_uploads_guard($root);
  $subRel = 'uploads/media/' . gmdate('Y/m');
  $destDir = rtrim($root, '/') . '/' . $subRel;
  if (!is_dir($destDir) && !@mkdir($destDir, 0755, true) && !is_dir($destDir)) {
    return ['ok' => false, 'error' => 'mkdir_failed', 'message' => 'ایجاد پوشه رسانه ناموفق بود.'];
  }

  $id = 'med_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(4));
  $finalExt = $ext === 'jpeg' ? 'jpg' : $ext;
  $filename = $id . '.' . $finalExt;
  $destAbs = $destDir . '/' . $filename;
  $thumbRel = '';
  $width = 0;
  $height = 0;
  $convertedToWebp = false;

  $isGdImage = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && function_exists('imagecreatetruecolor');
  $img = null;
  if ($isGdImage) {
    if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) $img = @imagecreatefromjpeg($tmp);
    elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) $img = @imagecreatefrompng($tmp);
    elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) $img = @imagecreatefromwebp($tmp);
  }

  if ($img !== null && $img !== false) {
    $width = imagesx($img);
    $height = imagesy($img);
    if ($convertWebp && function_exists('imagewebp') && in_array($mime, ['image/jpeg', 'image/png'], true)) {
      @imagepalettetotruecolor($img);
      @imagealphablending($img, true);
      @imagesavealpha($img, true);
      $filename = $id . '.webp';
      $destAbs = $destDir . '/' . $filename;
      if (@imagewebp($img, $destAbs, 82)) { $mime = 'image/webp'; $convertedToWebp = true; }
    }
    if (!$convertedToWebp) {
      $moved = is_uploaded_file($tmp) ? @move_uploaded_file($tmp, $destAbs) : @copy($tmp, $destAbs);
      if (!$moved) { imagedestroy($img); return ['ok' => false, 'error' => 'save_failed', 'message' => 'ذخیره فایل ناموفق بود.']; }
    }
    if ($width > 0 && $height > 0 && function_exists('imagewebp')) {
      $tw = min(400, $width);
      $th = max(1, (int)round($height * ($tw / $width)));
      $thumb = imagecreatetruecolor($tw, $th);
      @imagealphablending($thumb, false);
      @imagesavealpha($thumb, true);
      imagecopyresampled($thumb, $img, 0, 0, 0, 0, $tw, $th, $width, $height);
      $thumbName = 'thumb_' . $id . '.webp';
      if (@imagewebp($thumb, $destDir . '/' . $thumbName, 75)) $thumbRel = $subRel . '/' . $thumbName;
      imagedestroy($thumb);
    }
    imagedestroy($img);
  } else {
    $moved = is_uploaded_file($tmp) ? @move_uploaded_file($tmp, $destAbs) : @copy($tmp, $destAbs);
    if (!$moved) return ['ok' => false, 'error' => 'save_failed', 'message' => 'ذخیره فایل ناموفق بود.'];
  }
  @chmod($destAbs, 0644);
  $finalSize = (int)@filesize($destAbs);

  $item = [
    'id' => $id, 'filename' => $filename, 'rel_path' => $subRel . '/' . $filename,
    'url' => '/' . $subRel . '/' . $filename, 'thumb_rel' => $thumbRel,
    'thumb_url' => $thumbRel !== '' ? ('/' . $thumbRel) : ('/' . $subRel . '/' . $filename),
    'alt' => mb_substr(trim($alt), 0, 200), 'mime' => $mime, 'size' => $finalSize,
    'width' => $width, 'height' => $height, 'webp_converted' => $convertedToWebp,
    'folder' => fi_media_normalize_folder($folder), 'sha256' => $sha256, 'created_at' => gmdate('c'),
  ];

  if (fi_media_sql_pdo($root) !== null) {
    fi_media_sql_insert($item, $root);
  } else {
    fi_with_lock('media_index', static function () use ($item, $root): void {
      $items = fi_media_read_index($root);
      array_unshift($items, $item);
      fi_media_write_index($items, $root);
    }, $root);
  }

  fi_audit_log('media_uploaded', $item['url'], ['mime' => $mime, 'webp' => $convertedToWebp], $root);
  return ['ok' => true, 'url' => $item['url'], 'item' => $item, 'message' => 'فایل با موفقیت در کتابخانه رسانه ذخیره شد.'];
}

/** Replace an existing media file in-place keeping the exact same URL & ID so all site references stay intact. */
function fi_media_replace(string $id, array $file, string $root = FASTILIE_ROOT): array {
  $v = fi_media_validate_file($file);
  if (empty($v['ok'])) return $v;
  $target = null;
  foreach (fi_media_read_index($root) as $it) {
    if ((string)($it['id'] ?? '') === $id) { $target = $it; break; }
  }
  if ($target === null) return ['ok' => false, 'error' => 'not_found', 'message' => 'فایل مقصد پیدا نشد.'];

  $rel = ltrim((string)($target['rel_path'] ?? ''), '/');
  if ($rel === '' || !str_starts_with($rel, 'uploads/media/') || str_contains($rel, '..')) {
    return ['ok' => false, 'error' => 'invalid_path', 'message' => 'مسیر فایل مقصد نامعتبر است.'];
  }
  $rootTrim = rtrim($root, '/');
  $destAbs = $rootTrim . '/' . $rel;
  if (!is_dir(dirname($destAbs))) @mkdir(dirname($destAbs), 0755, true);

  $targetExt = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
  $tmp = $v['tmp'];
  $mime = $v['mime'];
  $width = 0;
  $height = 0;
  $thumbRel = (string)($target['thumb_rel'] ?? '');

  $isGd = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && function_exists('imagecreatetruecolor');
  $img = null;
  if ($isGd) {
    if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) $img = @imagecreatefromjpeg($tmp);
    elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) $img = @imagecreatefrompng($tmp);
    elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) $img = @imagecreatefromwebp($tmp);
  }

  if ($img !== null && $img !== false && in_array($targetExt, ['webp', 'jpg', 'jpeg', 'png'], true)) {
    $width = imagesx($img);
    $height = imagesy($img);
    $saved = false;
    if ($targetExt === 'webp' && function_exists('imagewebp')) {
      @imagepalettetotruecolor($img); @imagealphablending($img, true); @imagesavealpha($img, true);
      $saved = @imagewebp($img, $destAbs, 82);
      if ($saved) $mime = 'image/webp';
    } elseif (($targetExt === 'jpg' || $targetExt === 'jpeg') && function_exists('imagejpeg')) {
      $saved = @imagejpeg($img, $destAbs, 86);
      if ($saved) $mime = 'image/jpeg';
    } elseif ($targetExt === 'png' && function_exists('imagepng')) {
      @imagesavealpha($img, true);
      $saved = @imagepng($img, $destAbs, 6);
      if ($saved) $mime = 'image/png';
    }
    if (!$saved) { imagedestroy($img); return ['ok' => false, 'error' => 'save_failed', 'message' => 'جایگزینی فایل ناموفق بود.']; }
    if ($width > 0 && $height > 0 && function_exists('imagewebp')) {
      $tw = min(400, $width);
      $th = max(1, (int)round($height * ($tw / $width)));
      $thumb = imagecreatetruecolor($tw, $th);
      @imagealphablending($thumb, false); @imagesavealpha($thumb, true);
      imagecopyresampled($thumb, $img, 0, 0, 0, 0, $tw, $th, $width, $height);
      if ($thumbRel === '') $thumbRel = dirname($rel) . '/thumb_' . $id . '.webp';
      @imagewebp($thumb, $rootTrim . '/' . ltrim($thumbRel, '/'), 75);
      imagedestroy($thumb);
    }
    imagedestroy($img);
  } else {
    if ($targetExt !== $v['ext'] && !($targetExt === 'jpg' && $v['ext'] === 'jpeg')) {
      return ['ok' => false, 'error' => 'ext_mismatch', 'message' => 'برای حفظ آدرس فعلی، فرمت فایل جدید باید سازگار باشد.'];
    }
    $moved = is_uploaded_file($tmp) ? @move_uploaded_file($tmp, $destAbs) : @copy($tmp, $destAbs);
    if (!$moved) return ['ok' => false, 'error' => 'save_failed', 'message' => 'جایگزینی فایل ناموفق بود.'];
  }

  @chmod($destAbs, 0644);
  $fields = [
    'mime' => $mime, 'size' => (int)@filesize($destAbs), 'width' => $width, 'height' => $height,
    'thumb_rel' => $thumbRel, 'thumb_url' => $thumbRel !== '' ? ('/' . ltrim($thumbRel, '/')) : $target['url'],
    'sha256' => $v['sha256'],
  ];
  if (fi_media_sql_update_file($id, $fields, $root) === null) {
    fi_with_lock('media_index', static function () use ($id, $fields, $root): void {
      $items = fi_media_read_index($root);
      foreach ($items as &$it) {
        if ((string)($it['id'] ?? '') === $id) { $it = array_merge($it, $fields); break; }
      }
      unset($it);
      fi_media_write_index($items, $root);
    }, $root);
  }
  $updated = array_merge($target, $fields);
  fi_audit_log('media_replaced', $target['url'], ['size' => $fields['size']], $root);
  return ['ok' => true, 'url' => $updated['url'], 'item' => $updated, 'message' => 'فایل با حفظ دقیق آدرس قبلی جایگزین شد.'];
}

function fi_media_update_alt(string $id, string $alt, string $root = FASTILIE_ROOT): array {
  if (($sqlRes = fi_media_sql_update_alt($id, $alt, $root)) !== null) {
    return $sqlRes ? ['ok' => true, 'message' => 'متن جایگزین (Alt) ذخیره شد.'] : ['ok' => false, 'error' => 'not_found'];
  }
  $found = false;
  fi_with_lock('media_index', static function () use ($id, $alt, $root, &$found): void {
    $items = fi_media_read_index($root);
    foreach ($items as &$it) {
      if ((string)($it['id'] ?? '') === $id) { $it['alt'] = mb_substr(trim($alt), 0, 200); $found = true; break; }
    }
    unset($it);
    if ($found) fi_media_write_index($items, $root);
  }, $root);
  return $found ? ['ok' => true, 'message' => 'متن جایگزین (Alt) ذخیره شد.'] : ['ok' => false, 'error' => 'not_found'];
}

function fi_media_delete(string $id, string $root = FASTILIE_ROOT): array {
  $removed = null;
  if (($sqlDel = fi_media_sql_delete($id, $root)) !== null) {
    $removed = empty($sqlDel['_not_found']) ? $sqlDel : null;
  } else {
    fi_with_lock('media_index', static function () use ($id, $root, &$removed): void {
      $items = fi_media_read_index($root);
      $kept = [];
      foreach ($items as $it) {
        if ((string)($it['id'] ?? '') === $id) $removed = $it;
        else $kept[] = $it;
      }
      if ($removed !== null) fi_media_write_index($kept, $root);
    }, $root);
  }
  if ($removed === null) return ['ok' => false, 'error' => 'not_found', 'message' => 'فایل پیدا نشد.'];
  $rootTrim = rtrim($root, '/');
  foreach (['rel_path', 'thumb_rel'] as $k) {
    $rel = ltrim((string)($removed[$k] ?? ''), '/');
    if ($rel !== '' && str_starts_with($rel, 'uploads/media/') && !str_contains($rel, '..')) {
      $abs = $rootTrim . '/' . $rel;
      if (is_file($abs)) @unlink($abs);
    }
  }
  fi_audit_log('media_deleted', $id, [], $root);
  return ['ok' => true, 'message' => 'فایل از کتابخانه رسانه حذف شد.'];
}
