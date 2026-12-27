<?php
declare(strict_types=1);

function fi_reviews_migrations(): array {
  return [
    '001_reviews' => static function (PDO $pdo, string $driver, string $prefix): void {
      $idCol = $driver === 'mysql'
        ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY'
        : 'INTEGER PRIMARY KEY AUTOINCREMENT';
      $t = $prefix . 'reviews';
      $pdo->exec("CREATE TABLE IF NOT EXISTS {$t} (
        id {$idCol},
        target_type VARCHAR(24) NOT NULL,
        target_id VARCHAR(180) NOT NULL,
        author_name VARCHAR(120) NOT NULL,
        author_contact VARCHAR(160) NOT NULL DEFAULT '',
        rating TINYINT NOT NULL DEFAULT 5,
        body TEXT NOT NULL,
        admin_reply TEXT NOT NULL,
        reply_at VARCHAR(40) NOT NULL DEFAULT '',
        verified_buyer TINYINT NOT NULL DEFAULT 0,
        status VARCHAR(24) NOT NULL DEFAULT 'pending',
        ip_hash VARCHAR(64) NOT NULL DEFAULT '',
        created_at VARCHAR(40) NOT NULL
      )");
    },
    '002_reviews_reply_at' => static function (PDO $pdo, string $driver, string $prefix): void {
      $t = $prefix . 'reviews';
      try {
        $pdo->query("SELECT reply_at FROM {$t} LIMIT 1");
      } catch (Throwable $e) {
        try {
          $pdo->exec("ALTER TABLE {$t} ADD COLUMN reply_at VARCHAR(40) NOT NULL DEFAULT ''");
        } catch (Throwable $e2) {
          // Column may already exist under concurrent migration
        }
      }
    },
  ];
}

fi_db_register_migrations('reviews', fi_reviews_migrations());

/** Validate review target_id (supports Persian/Unicode blog slugs as well as ASCII product/post IDs). */
function fi_reviews_valid_target_id(string $targetId): bool {
  if ($targetId === '' || !mb_check_encoding($targetId, 'UTF-8')) return false;
  if (mb_strlen($targetId, 'UTF-8') > 180) return false;
  if (str_contains($targetId, '..') || preg_match('/[\x00-\x1F\x7F\s\/\\\\]/u', $targetId)) return false;
  return preg_match('/^[\p{L}\p{N}\x{200C}_-]{1,180}$/u', $targetId) === 1;
}

/** Validate and normalize an ISO-8601 date string to canonical UTC (gmdate('c')), or '' if invalid. */
function fi_reviews_normalize_iso_date(mixed $val): string {
  if (!is_string($val)) return '';
  $s = trim(str_replace("\0", '', $val));
  if ($s === '' || strlen($s) > 40) return '';
  if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)?$/', $s)) {
    return '';
  }
  try {
    $dt = new DateTimeImmutable($s);
    $ts = $dt->getTimestamp();
    $year = (int)gmdate('Y', $ts);
    if ($year < 2000 || $year > 2100) return '';
    return gmdate('c', $ts);
  } catch (Throwable $e) {
    return '';
  }
}

function fi_reviews_pdo(string $root = FASTILIE_ROOT): ?PDO {
  if (!fi_db_is_sql($root)) return null;
  $pdo = fi_db($root);
  if ($pdo === null) return null;
  $t = fi_db_table('reviews', $root);
  try {
    $pdo->query("SELECT reply_at FROM {$t} LIMIT 1");
  } catch (Throwable $e) {
    fi_db_migrate($root);
    try {
      $pdo->query("SELECT reply_at FROM {$t} LIMIT 1");
    } catch (Throwable $e2) {
      try {
        $pdo->exec("ALTER TABLE {$t} ADD COLUMN reply_at VARCHAR(40) NOT NULL DEFAULT ''");
      } catch (Throwable $e3) {}
    }
  }
  return $pdo;
}

function fi_reviews_json_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/modules/reviews/reviews.json';
}

function fi_reviews_read_json(string $root = FASTILIE_ROOT): array {
  $raw = @file_get_contents(fi_reviews_json_path($root));
  if ($raw === false || $raw === '') return [];
  $dec = json_decode($raw, true);
  return is_array($dec) ? array_values($dec) : [];
}

function fi_reviews_write_json(array $items, string $root = FASTILIE_ROOT): bool {
  $path = fi_reviews_json_path($root);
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

function fi_reviews_rate_ok(string $ipHash, string $root = FASTILIE_ROOT): bool {
  $dir = rtrim($root, '/') . '/storage/modules/reviews/rate';
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  $path = $dir . '/' . substr($ipHash, 0, 24) . '.json';
  $now = time();
  $hits = [];
  if (is_file($path)) {
    $dec = json_decode((string)@file_get_contents($path), true);
    if (is_array($dec)) {
      $hits = array_values(array_filter($dec, static fn($ts) => is_int($ts) && ($now - $ts) < 3600));
    }
  }
  if (count($hits) >= 5) return false;
  $hits[] = $now;
  @file_put_contents($path, json_encode($hits), LOCK_EX);
  @chmod($path, 0600);
  return true;
}

function fi_reviews_is_verified_buyer(string $targetType, string $targetId, string $contact, string $root = FASTILIE_ROOT): bool {
  if ($targetType !== 'product' || trim($contact) === '' || !fi_db_is_sql($root)) return false;
  $pdo = fi_db($root);
  if ($pdo === null) return false;
  $tOrders = fi_db_table('shop_orders', $root);
  $tItems = fi_db_table('shop_order_items', $root);
  $tProd = fi_db_table('shop_products', $root);
  try {
    $st = $pdo->prepare("SELECT 1 FROM {$tOrders} o
      JOIN {$tItems} i ON i.order_id = o.id
      JOIN {$tProd} p ON p.id = i.product_id
      WHERE o.payment_status = 'paid'
        AND (o.customer_mobile = :c1 OR o.customer_email = :c2)
        AND (p.slug = :tid OR CAST(p.id AS CHAR) = :tid2)
      LIMIT 1");
    $st->execute([':c1' => $contact, ':c2' => $contact, ':tid' => $targetId, ':tid2' => $targetId]);
    return (bool)$st->fetchColumn();
  } catch (Throwable $e) {
    return false;
  }
}

/** Submit a new review (public callers always get status=pending and current timestamp; trusted internal calls may pass custom created_at). */
function fi_reviews_submit(array $in, string $root = FASTILIE_ROOT, bool $skipRateLimit = false): array {
  // Honeypot anti-spam
  if (trim((string)($in['website'] ?? '')) !== '') {
    return ['ok' => false, 'error' => 'spam_detected', 'message' => 'درخواست نامعتبر است.'];
  }
  $targetType = strtolower(trim((string)($in['target_type'] ?? 'product')));
  if (!in_array($targetType, ['product', 'post'], true)) {
    return ['ok' => false, 'error' => 'invalid_target', 'message' => 'نوع هدف دیدگاه نامعتبر است.'];
  }
  $targetId = trim((string)($in['target_id'] ?? ''));
  if (str_contains($targetId, '%')) {
    $dec = rawurldecode($targetId);
    if (mb_check_encoding($dec, 'UTF-8')) $targetId = trim($dec);
  }
  if (!fi_reviews_valid_target_id($targetId)) {
    return ['ok' => false, 'error' => 'invalid_target_id', 'message' => 'شناسه محصول یا نوشته نامعتبر است.'];
  }
  $author = mb_substr(trim(strip_tags((string)($in['author_name'] ?? ''))), 0, 120);
  $contact = mb_substr(trim((string)($in['author_contact'] ?? '')), 0, 160);
  $body = mb_substr(trim(strip_tags((string)($in['body'] ?? ''))), 0, 2000);
  $rating = (int)($in['rating'] ?? 5);
  if ($targetType === 'product') {
    $rating = max(1, min(5, $rating));
  } else {
    $rating = max(0, min(5, $rating));
  }

  if (mb_strlen($author) < 2 || mb_strlen($body) < 4) {
    return ['ok' => false, 'error' => 'invalid_input', 'message' => 'نام و متن دیدگاه (حداقل ۴ کاراکتر) الزامی است.'];
  }

  $ipHash = hash('sha256', fi_client_ip($root) . '|fi_rev');
  if (!$skipRateLimit && !fi_reviews_rate_ok($ipHash, $root)) {
    return ['ok' => false, 'error' => 'rate_limited', 'message' => 'تعداد دیدگاه‌های ارسالی شما بیش از حد مجاز است. لطفاً بعداً تلاش کنید.'];
  }

  $verified = fi_reviews_is_verified_buyer($targetType, $targetId, $contact, $root) ? 1 : 0;
  $now = gmdate('c');
  if ($skipRateLimit && !empty($in['created_at'])) {
    $customDate = fi_reviews_normalize_iso_date($in['created_at']);
    if ($customDate !== '') $now = $customDate;
  }
  $pdo = fi_reviews_pdo($root);

  if ($pdo !== null) {
    $t = fi_db_table('reviews', $root);
    $st = $pdo->prepare("INSERT INTO {$t} (target_type, target_id, author_name, author_contact, rating, body, admin_reply, reply_at, verified_buyer, status, ip_hash, created_at)
      VALUES (:tt, :tid, :an, :ac, :r, :b, '', '', :vb, 'pending', :ip, :cr)");
    $st->execute([
      ':tt' => $targetType, ':tid' => $targetId, ':an' => $author, ':ac' => $contact,
      ':r' => $rating, ':b' => $body, ':vb' => $verified, ':ip' => $ipHash, ':cr' => $now,
    ]);
    $id = (int)$pdo->lastInsertId();
  } else {
    $id = 0;
    fi_with_lock('reviews_json', static function () use ($targetType, $targetId, $author, $contact, $rating, $body, $verified, $ipHash, $now, $root, &$id): void {
      $all = fi_reviews_read_json($root);
      $maxId = 0;
      foreach ($all as $row) $maxId = max($maxId, (int)($row['id'] ?? 0));
      $id = $maxId + 1;
      array_unshift($all, [
        'id' => $id, 'target_type' => $targetType, 'target_id' => $targetId,
        'author_name' => $author, 'author_contact' => $contact, 'rating' => $rating,
        'body' => $body, 'admin_reply' => '', 'reply_at' => '', 'verified_buyer' => $verified,
        'status' => 'pending', 'ip_hash' => $ipHash, 'created_at' => $now,
      ]);
      fi_reviews_write_json($all, $root);
    }, $root);
  }

  return [
    'ok' => true,
    'id' => $id,
    'verified_buyer' => $verified === 1,
    'message' => 'دیدگاه شما ثبت شد و پس از تأیید مدیر نمایش داده می‌شود.',
  ];
}

function fi_reviews_list(array $filters = [], bool $publicOnly = true, string $root = FASTILIE_ROOT): array {
  $pdo = fi_reviews_pdo($root);
  $rows = [];
  if ($pdo !== null) {
    $t = fi_db_table('reviews', $root);
    $where = ['1=1'];
    $params = [];
    if ($publicOnly) $where[] = "status = 'approved'";
    elseif (!empty($filters['status'])) { $where[] = 'status = :st'; $params[':st'] = (string)$filters['status']; }
    if (!empty($filters['target_type'])) { $where[] = 'target_type = :tt'; $params[':tt'] = (string)$filters['target_type']; }
    if (!empty($filters['target_id'])) { $where[] = 'target_id = :tid'; $params[':tid'] = (string)$filters['target_id']; }
    $st = $pdo->prepare("SELECT * FROM {$t} WHERE " . implode(' AND ', $where) . " ORDER BY created_at DESC, id DESC LIMIT 200");
    $st->execute($params);
    $rows = $st->fetchAll() ?: [];
  } else {
    foreach (fi_reviews_read_json($root) as $r) {
      if ($publicOnly && ($r['status'] ?? '') !== 'approved') continue;
      if (!$publicOnly && !empty($filters['status']) && ($r['status'] ?? '') !== $filters['status']) continue;
      if (!empty($filters['target_type']) && ($r['target_type'] ?? '') !== $filters['target_type']) continue;
      if (!empty($filters['target_id']) && ($r['target_id'] ?? '') !== $filters['target_id']) continue;
      $rows[] = $r;
    }
    usort($rows, static function (array $a, array $b): int {
      $cmp = strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
      if ($cmp !== 0) return $cmp;
      return ((int)($b['id'] ?? 0)) <=> ((int)($a['id'] ?? 0));
    });
  }

  $nowTs = time();
  $sum = 0;
  $ratedCount = 0;
  $out = [];
  foreach ($rows as $r) {
    $createdAt = (string)($r['created_at'] ?? '');
    if ($publicOnly && $createdAt !== '') {
      $cts = strtotime($createdAt);
      if ($cts !== false && $cts > $nowTs) {
        continue; // Drip-feed: hide scheduled future reviews until created_at arrives
      }
    }
    $reply = (string)($r['admin_reply'] ?? '');
    $replyAt = (string)($r['reply_at'] ?? '');
    if ($publicOnly && $reply !== '' && $replyAt !== '') {
      $rts = strtotime($replyAt);
      if ($rts !== false && $rts > $nowTs) {
        $reply = '';
        $replyAt = ''; // Drip-feed: hide scheduled future admin reply until reply_at arrives
      }
    }
    $rt = (int)($r['rating'] ?? 0);
    if ($rt > 0) { $sum += $rt; $ratedCount++; }
    $item = [
      'id' => (int)$r['id'],
      'target_type' => (string)$r['target_type'],
      'target_id' => (string)$r['target_id'],
      'author_name' => (string)$r['author_name'],
      'rating' => $rt,
      'body' => (string)$r['body'],
      'admin_reply' => $reply,
      'reply_at' => $replyAt,
      'verified_buyer' => (int)($r['verified_buyer'] ?? 0) === 1,
      'status' => (string)$r['status'],
      'created_at' => $createdAt,
    ];
    if (!$publicOnly) {
      $item['author_contact'] = (string)($r['author_contact'] ?? '');
    }
    $out[] = $item;
  }

  return [
    'items' => $out,
    'count' => count($out),
    'avg_rating' => $ratedCount > 0 ? round($sum / $ratedCount, 1) : 0.0,
  ];
}

function fi_reviews_moderate(int $id, array $in, string $root = FASTILIE_ROOT): array {
  $status = isset($in['status']) ? strtolower(trim((string)$in['status'])) : null;
  if ($status !== null && !in_array($status, ['pending', 'approved', 'rejected'], true)) {
    return ['ok' => false, 'error' => 'invalid_status'];
  }
  $reply = array_key_exists('admin_reply', $in) ? mb_substr(trim(strip_tags((string)$in['admin_reply'])), 0, 1500) : null;
  $body = array_key_exists('body', $in) ? mb_substr(trim(strip_tags((string)$in['body'])), 0, 2000) : null;
  $replyAtIn = array_key_exists('reply_at', $in) ? fi_reviews_normalize_iso_date($in['reply_at']) : null;
  $createdAtIn = array_key_exists('created_at', $in) ? fi_reviews_normalize_iso_date($in['created_at']) : null;
  $pdo = fi_reviews_pdo($root);

  if ($pdo !== null) {
    $t = fi_db_table('reviews', $root);
    $st = $pdo->prepare("SELECT * FROM {$t} WHERE id = :id LIMIT 1");
    $st->execute([':id' => $id]);
    $cur = $st->fetch();
    if (!is_array($cur)) return ['ok' => false, 'error' => 'not_found'];
    $nextReply = $reply ?? (string)($cur['admin_reply'] ?? '');
    $nextReplyAt = (string)($cur['reply_at'] ?? '');
    if ($nextReply === '') {
      $nextReplyAt = '';
    } elseif ($replyAtIn !== null && $replyAtIn !== '') {
      $nextReplyAt = $replyAtIn;
    } elseif ($nextReplyAt === '') {
      $nextReplyAt = gmdate('c');
    }
    $nextBody = ($body !== null && $body !== '') ? $body : (string)($cur['body'] ?? '');
    $nextCreated = ($createdAtIn !== null && $createdAtIn !== '') ? $createdAtIn : (string)($cur['created_at'] ?? gmdate('c'));
    $pdo->prepare("UPDATE {$t} SET status = :st, admin_reply = :rp, reply_at = :rat, body = :bd, created_at = :cr WHERE id = :id")
      ->execute([
        ':st' => $status ?? $cur['status'],
        ':rp' => $nextReply,
        ':rat' => $nextReplyAt,
        ':bd' => $nextBody,
        ':cr' => $nextCreated,
        ':id' => $id,
      ]);
  } else {
    $found = false;
    fi_with_lock('reviews_json', static function () use ($id, $status, $reply, $body, $replyAtIn, $createdAtIn, $root, &$found): void {
      $all = fi_reviews_read_json($root);
      foreach ($all as &$r) {
        if ((int)($r['id'] ?? 0) === $id) {
          if ($status !== null) $r['status'] = $status;
          if ($body !== null && $body !== '') $r['body'] = $body;
          if ($createdAtIn !== null && $createdAtIn !== '') $r['created_at'] = $createdAtIn;
          if ($reply !== null) $r['admin_reply'] = $reply;
          $curReply = (string)($r['admin_reply'] ?? '');
          if ($curReply === '') {
            $r['reply_at'] = '';
          } elseif ($replyAtIn !== null && $replyAtIn !== '') {
            $r['reply_at'] = $replyAtIn;
          } elseif (empty($r['reply_at'])) {
            $r['reply_at'] = gmdate('c');
          }
          $found = true;
          break;
        }
      }
      unset($r);
      if ($found) fi_reviews_write_json($all, $root);
    }, $root);
    if (!$found) return ['ok' => false, 'error' => 'not_found'];
  }

  fi_audit_log('review_moderated', (string)$id, ['status' => $status], $root);
  return ['ok' => true, 'message' => 'وضعیت دیدگاه ذخیره شد.'];
}

function fi_reviews_delete(int $id, string $root = FASTILIE_ROOT): array {
  $pdo = fi_reviews_pdo($root);
  if ($pdo !== null) {
    $t = fi_db_table('reviews', $root);
    $pdo->prepare("DELETE FROM {$t} WHERE id = :id")->execute([':id' => $id]);
  } else {
    fi_with_lock('reviews_json', static function () use ($id, $root): void {
      $all = array_values(array_filter(fi_reviews_read_json($root), static fn($r) => (int)($r['id'] ?? 0) !== $id));
      fi_reviews_write_json($all, $root);
    }, $root);
  }
  fi_audit_log('review_deleted', (string)$id, [], $root);
  return ['ok' => true, 'message' => 'دیدگاه حذف شد.'];
}

/** Export raw reviews rows for atomic snapshot/rollback across both JSON and SQL backends. */
function fi_reviews_export_raw(string $root = FASTILIE_ROOT): array {
  $pdo = fi_reviews_pdo($root);
  if ($pdo !== null) {
    $t = fi_db_table('reviews', $root);
    $st = $pdo->query("SELECT * FROM {$t} ORDER BY id ASC");
    return $st ? ($st->fetchAll() ?: []) : [];
  }
  return fi_reviews_read_json($root);
}

/** Restore raw reviews rows from a snapshot across both JSON and SQL backends. */
function fi_reviews_restore_raw(array $rows, string $root = FASTILIE_ROOT): bool {
  $pdo = fi_reviews_pdo($root);
  if ($pdo !== null) {
    $t = fi_db_table('reviews', $root);
    $pdo->beginTransaction();
    try {
      $pdo->exec("DELETE FROM {$t}");
      $st = $pdo->prepare("INSERT INTO {$t} (id, target_type, target_id, author_name, author_contact, rating, body, admin_reply, reply_at, verified_buyer, status, ip_hash, created_at)
        VALUES (:id, :tt, :tid, :an, :ac, :r, :b, :rp, :rat, :vb, :st, :ip, :cr)");
      foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $st->execute([
          ':id' => (int)($row['id'] ?? 0),
          ':tt' => (string)($row['target_type'] ?? 'post'),
          ':tid' => (string)($row['target_id'] ?? ''),
          ':an' => (string)($row['author_name'] ?? ''),
          ':ac' => (string)($row['author_contact'] ?? ''),
          ':r' => (int)($row['rating'] ?? 5),
          ':b' => (string)($row['body'] ?? ''),
          ':rp' => (string)($row['admin_reply'] ?? ''),
          ':rat' => (string)($row['reply_at'] ?? ''),
          ':vb' => (int)($row['verified_buyer'] ?? 0),
          ':st' => (string)($row['status'] ?? 'approved'),
          ':ip' => (string)($row['ip_hash'] ?? ''),
          ':cr' => (string)($row['created_at'] ?? gmdate('c')),
        ]);
      }
      $pdo->commit();
      return true;
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      return false;
    }
  }
  return (bool)fi_with_lock('reviews_json', static fn(): bool => fi_reviews_write_json($rows, $root), $root);
}
