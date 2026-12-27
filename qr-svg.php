<?php
declare(strict_types=1);

/**
 * Pure-PHP Offline ISO/IEC 18004 QR Code SVG Generator (Byte Mode, ECC Level L, Versions 1-10).
 * Zero external dependencies, zero network calls; ideal for offline TOTP 2FA setup.
 */

function fi_qr_gf_mul(int $a, int $b): int {
  $res = 0;
  for ($i = 0; $i < 8; $i++) {
    if (($b & 1) !== 0) $res ^= $a;
    $hi = ($a & 0x80) !== 0;
    $a = ($a << 1) & 0xFF;
    if ($hi) $a ^= 0x1D;
    $b >>= 1;
  }
  return $res;
}

function fi_qr_rs_gen(int $ecCount): array {
  $g = [1];
  $alpha = 1;
  for ($i = 0; $i < $ecCount; $i++) {
    $next = array_fill(0, count($g) + 1, 0);
    for ($j = 0; $j < count($g); $j++) {
      $next[$j] ^= $g[$j];
      $next[$j + 1] ^= fi_qr_gf_mul($g[$j], $alpha);
    }
    $g = $next;
    $alpha = fi_qr_gf_mul($alpha, 2);
  }
  return $g;
}

function fi_qr_rs_encode(array $data, int $ecCount): array {
  $gen = fi_qr_rs_gen($ecCount);
  $rem = array_fill(0, $ecCount, 0);
  foreach ($data as $byte) {
    $factor = $byte ^ array_shift($rem);
    $rem[] = 0;
    if ($factor !== 0) {
      for ($j = 0; $j < $ecCount; $j++) {
        $rem[$j] ^= fi_qr_gf_mul($gen[$j + 1], $factor);
      }
    }
  }
  return $rem;
}

function fi_qr_spec(int $byteLen): array {
  // [ver, totalDataCodewords, ecPerBlock, blocks => [[count, dataWords], ...], alignCenters]
  $specs = [
    [1,  19,  7, [[1, 19]], []],
    [2,  34, 10, [[1, 34]], [6, 18]],
    [3,  55, 15, [[1, 55]], [6, 22]],
    [4,  80, 20, [[1, 80]], [6, 26]],
    [5, 108, 26, [[1, 108]], [6, 30]],
    [6, 136, 18, [[2, 68]], [6, 34]],
    [7, 156, 20, [[2, 78]], [6, 22, 38]],
    [8, 194, 24, [[2, 97]], [6, 24, 42]],
    [9, 232, 30, [[2, 116]], [6, 26, 46]],
    [10, 274, 18, [[2, 68], [2, 69]], [6, 28, 50]],
  ];
  foreach ($specs as $s) {
    $cap = $s[0] <= 9 ? ($s[1] - 2) : ($s[1] - 3);
    if ($byteLen <= $cap) return $s;
  }
  return $specs[count($specs) - 1];
}

function fi_qr_build_matrix(string $text): array {
  $bytes = array_values(unpack('C*', $text) ?: []);
  $spec = fi_qr_spec(count($bytes));
  [$ver, $totalData, $ecPerBlock, $blockGroups, $align] = $spec;
  $maxBytes = $ver <= 9 ? ($totalData - 2) : ($totalData - 3);
  if (count($bytes) > $maxBytes) {
    $bytes = array_slice($bytes, 0, $maxBytes);
  }

  // 1. Encode Byte Mode bitstream
  $bits = '0100';
  $bits .= str_pad(decbin(count($bytes)), $ver <= 9 ? 8 : 16, '0', STR_PAD_LEFT);
  foreach ($bytes as $b) {
    $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
  }
  $maxBits = $totalData * 8;
  $bits .= str_repeat('0', min(4, max(0, $maxBits - strlen($bits))));
  while (strlen($bits) % 8 !== 0) $bits .= '0';
  $codewords = [];
  for ($i = 0; $i < strlen($bits); $i += 8) {
    $codewords[] = bindec(substr($bits, $i, 8));
  }
  $padToggle = true;
  while (count($codewords) < $totalData) {
    $codewords[] = $padToggle ? 0xEC : 0x11;
    $padToggle = !$padToggle;
  }

  // 2. Split into RS blocks & interleave
  $dataBlocks = [];
  $ecBlocks = [];
  $offset = 0;
  foreach ($blockGroups as [$cnt, $dLen]) {
    for ($b = 0; $b < $cnt; $b++) {
      $blk = array_slice($codewords, $offset, $dLen);
      $offset += $dLen;
      $dataBlocks[] = $blk;
      $ecBlocks[] = fi_qr_rs_encode($blk, $ecPerBlock);
    }
  }
  $interleaved = [];
  $maxDataLen = max(array_map('count', $dataBlocks));
  for ($i = 0; $i < $maxDataLen; $i++) {
    foreach ($dataBlocks as $blk) {
      if (isset($blk[$i])) $interleaved[] = $blk[$i];
    }
  }
  for ($i = 0; $i < $ecPerBlock; $i++) {
    foreach ($ecBlocks as $blk) {
      if (isset($blk[$i])) $interleaved[] = $blk[$i];
    }
  }
  $stream = '';
  foreach ($interleaved as $cw) {
    $stream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
  }
  if ($ver >= 2 && $ver <= 6) $stream .= str_repeat('0', 7);

  // 3. Initialize matrix & function patterns
  $n = 17 + 4 * $ver;
  $m = array_fill(0, $n, array_fill(0, $n, -1)); // -1 = empty, 0 = light, 1 = dark
  $fn = array_fill(0, $n, array_fill(0, $n, false));
  $setFn = static function (int $r, int $c, int $v) use (&$m, &$fn, $n): void {
    if ($r >= 0 && $r < $n && $c >= 0 && $c < $n) { $m[$r][$c] = $v; $fn[$r][$c] = true; }
  };

  // Finder patterns + separators
  foreach ([[0, 0], [0, $n - 7], [$n - 7, 0]] as [$fr, $fc]) {
    for ($dr = -1; $dr <= 7; $dr++) {
      for ($dc = -1; $dc <= 7; $dc++) {
        $inOuter = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6);
        $dark = $inOuter && ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6 || ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4));
        $setFn($fr + $dr, $fc + $dc, $dark ? 1 : 0);
      }
    }
  }

  // Alignment patterns
  foreach ($align as $ar) {
    foreach ($align as $ac) {
      if ($fn[$ar][$ac]) continue;
      for ($dr = -2; $dr <= 2; $dr++) {
        for ($dc = -2; $dc <= 2; $dc++) {
          $dark = (max(abs($dr), abs($dc)) !== 1);
          $setFn($ar + $dr, $ac + $dc, $dark ? 1 : 0);
        }
      }
    }
  }

  // Timing patterns & dark module
  for ($i = 8; $i < $n - 8; $i++) {
    if (!$fn[6][$i]) $setFn(6, $i, ($i % 2 === 0) ? 1 : 0);
    if (!$fn[$i][6]) $setFn($i, 6, ($i % 2 === 0) ? 1 : 0);
  }
  $setFn($n - 8, 8, 1);

  // Reserve format info cells
  for ($i = 0; $i <= 8; $i++) {
    if (!$fn[8][$i]) $setFn(8, $i, 0);
    if (!$fn[$i][8]) $setFn($i, 8, 0);
  }
  for ($i = $n - 8; $i < $n; $i++) {
    if (!$fn[8][$i]) $setFn(8, $i, 0);
    if (!$fn[$i][8]) $setFn($i, 8, 0);
  }

  // Version info for V7..V10
  $verBitsMap = [7 => 0x07C94, 8 => 0x085BC, 9 => 0x09A99, 10 => 0x0A4D3];
  if (isset($verBitsMap[$ver])) {
    $vb = $verBitsMap[$ver];
    for ($i = 0; $i < 18; $i++) {
      $bit = ($vb >> $i) & 1;
      $r = intdiv($i, 3);
      $c = $n - 11 + ($i % 3);
      $setFn($r, $c, $bit);
      $setFn($c, $r, $bit);
    }
  }

  // 4. Place data bits in upward/downward zigzag
  $bitIdx = 0;
  $streamLen = strlen($stream);
  $up = true;
  for ($col = $n - 1; $col > 0; $col -= 2) {
    if ($col === 6) $col--;
    for ($step = 0; $step < $n; $step++) {
      $row = $up ? ($n - 1 - $step) : $step;
      for ($dx = 0; $dx < 2; $dx++) {
        $c = $col - $dx;
        if ($fn[$row][$c]) continue;
        $bit = ($bitIdx < $streamLen) ? (int)$stream[$bitIdx++] : 0;
        // Apply mask 0: (row + col) % 2 === 0
        if ((($row + $c) % 2) === 0) $bit ^= 1;
        $m[$row][$c] = $bit;
      }
    }
    $up = !$up;
  }

  // 5. Write format info for ECC Level L + Mask 0 (0x77C4)
  $fmt = 0x77C4;
  $f1 = [0, 1, 2, 3, 4, 5, 7, 8];
  for ($i = 0; $i < 15; $i++) {
    $bit = ($fmt >> $i) & 1;
    // Copy 1: around top-left finder
    if ($i < 6) $m[$i][8] = $bit;
    elseif ($i < 8) $m[$i + 1][8] = $bit;
    elseif ($i === 8) $m[8][7] = $bit;
    else $m[8][14 - $i] = $bit;
    // Copy 2: top-right & bottom-left
    if ($i < 8) $m[8][$n - 1 - $i] = $bit;
    else $m[$n - 15 + $i][8] = $bit;
  }
  return $m;
}

/** Generate a 100% offline, self-contained SVG QR Code string with zero external URLs. */
function fi_qr_svg(string $text, int $modulePx = 5, int $quiet = 4): string {
  $matrix = fi_qr_build_matrix($text);
  $n = count($matrix);
  $total = $n + $quiet * 2;
  $px = $total * max(2, min(12, $modulePx));
  $paths = [];
  for ($r = 0; $r < $n; $r++) {
    for ($c = 0; $c < $n; $c++) {
      if ($matrix[$r][$c] === 1) {
        $x = $c + $quiet;
        $y = $r + $quiet;
        $paths[] = "M{$x} {$y}h1v1h-1z";
      }
    }
  }
  $d = implode('', $paths);
  return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '" width="' . $px . '" height="' . $px . '" role="img" aria-label="2FA QR Code" shape-rendering="crispEdges">'
    . '<rect width="100%" height="100%" fill="#ffffff"/>'
    . '<path d="' . $d . '" fill="#111827"/>'
    . '</svg>';
}
