<?php
declare(strict_types=1);

/**
 * Static HTML Baker — surgically patches only the matched target element in-place
 * without round-tripping the document through DOMDocument::saveHTML(), so Alpine.js
 * (x-show="n > 1", @click, :class), Vue directives, and <script> blocks with "</div>"
 * survive 100% verbatim byte-for-byte. Always creates a backup before writing.
 */

function fi_css_selector_to_xpath(string $selector): ?string {
  $sel = trim($selector);
  if ($sel === '' || strlen($sel) > 400) return null;
  $parts = preg_split('/\s*>\s*/', $sel);
  if (!is_array($parts) || !$parts) return null;

  $xpParts = [];
  foreach ($parts as $i => $raw) {
    $part = trim($raw);
    if ($part === '') continue;
    if (!preg_match('/^([a-zA-Z0-9_-]+|\*)(?:#([a-zA-Z0-9_-]+))?(?::nth-of-type\((\d+)\))?$/', $part, $m)) {
      return null;
    }
    $seg = strtolower($m[1]);
    if (($m[2] ?? '') !== '') $seg .= "[@id='" . $m[2] . "']";
    if (isset($m[3]) && (int)$m[3] > 0) $seg .= '[' . (int)$m[3] . ']';
    $xpParts[] = ($i === 0 ? '//' : '/') . $seg;
  }
  return $xpParts ? implode('', $xpParts) : null;
}

function fi_bake_parse_selector(string $selector): ?array {
  $sel = trim($selector);
  if ($sel === '' || strlen($sel) > 400) return null;
  $rawParts = preg_split('/\s*>\s*/', $sel);
  if (!is_array($rawParts) || !$rawParts) return null;
  $parts = [];
  foreach ($rawParts as $raw) {
    $part = trim($raw);
    if ($part === '') continue;
    if (!preg_match('/^([a-zA-Z0-9_-]+|\*)(?:#([a-zA-Z0-9_-]+))?(?::nth-of-type\((\d+)\))?$/', $part, $m)) {
      return null;
    }
    $parts[] = [
      'tag' => strtolower($m[1]),
      'id' => $m[2] ?? '',
      'nth' => isset($m[3]) ? (int)$m[3] : 0,
    ];
  }
  return $parts ?: null;
}

/**
 * Quote-aware HTML scanner that records exact byte offsets of elements, ignoring
 * '>' inside quoted attribute values (e.g. x-show="n > 1") and ignoring tags inside
 * <script>, <style>, <textarea>, <title>, and HTML comments.
 */
function fi_bake_scan_html(string $html): array {
  static $voidTags = [
    'area' => true, 'base' => true, 'br' => true, 'col' => true, 'embed' => true,
    'hr' => true, 'img' => true, 'input' => true, 'link' => true, 'meta' => true,
    'param' => true, 'source' => true, 'track' => true, 'wbr' => true,
  ];
  static $rawTextTags = ['script' => true, 'style' => true, 'textarea' => true, 'title' => true];

  $len = strlen($html);
  $pos = 0;
  $nodes = [];
  $stack = [];
  $childCounts = [-1 => []]; // parentIdx => [tag => count]

  while ($pos < $len) {
    $lt = strpos($html, '<', $pos);
    if ($lt === false) break;

    if (substr_compare($html, '<!--', $lt, 4) === 0) {
      $end = strpos($html, '-->', $lt + 4);
      $pos = $end === false ? $len : $end + 3;
      continue;
    }
    if ($lt + 1 >= $len) break;
    $next = $html[$lt + 1];

    if ($next === '!' || $next === '?') {
      $gt = strpos($html, '>', $lt + 2);
      $pos = $gt === false ? $len : $gt + 1;
      continue;
    }

    // Closing tag </tag>
    if ($next === '/') {
      $gt = strpos($html, '>', $lt + 2);
      if ($gt === false) break;
      $closeTag = strtolower(trim(substr($html, $lt + 2, $gt - $lt - 2)));
      for ($s = count($stack) - 1; $s >= 0; $s--) {
        $nIdx = $stack[$s];
        if ($nodes[$nIdx]['tag'] === $closeTag) {
          $nodes[$nIdx]['close_start'] = $lt;
          $nodes[$nIdx]['close_end'] = $gt + 1;
          array_splice($stack, $s);
          break;
        }
      }
      $pos = $gt + 1;
      continue;
    }

    if (!ctype_alpha($next)) {
      $pos = $lt + 1;
      continue;
    }

    // Read tag name
    $tEnd = $lt + 1;
    while ($tEnd < $len && (ctype_alnum($html[$tEnd]) || $html[$tEnd] === '-' || $html[$tEnd] === '_')) {
      $tEnd++;
    }
    $tag = strtolower(substr($html, $lt + 1, $tEnd - $lt - 1));

    // Scan opening tag attributes respecting single & double quotes
    $i = $tEnd;
    $quote = '';
    while ($i < $len) {
      $ch = $html[$i];
      if ($quote !== '') {
        if ($ch === $quote) $quote = '';
      } else {
        if ($ch === '"' || $ch === "'") {
          $quote = $ch;
        } elseif ($ch === '>') {
          break;
        }
      }
      $i++;
    }
    if ($i >= $len) break;

    $openEnd = $i + 1;
    $openTagStr = substr($html, $lt, $openEnd - $lt);
    $selfClosing = isset($voidTags[$tag]) || (bool)preg_match('/\/\s*>$/', $openTagStr);

    // Extract id attribute (quote-aware)
    $idVal = '';
    if (preg_match('/(?:\s)id\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`\/]+))/i', $openTagStr, $im)) {
      $idVal = $im[1] !== '' ? $im[1] : ($im[2] !== '' ? $im[2] : ($im[3] ?? ''));
    }

    $parent = $stack ? $stack[count($stack) - 1] : -1;
    $childCounts[$parent][$tag] = ($childCounts[$parent][$tag] ?? 0) + 1;
    $nth = $childCounts[$parent][$tag];

    $idx = count($nodes);
    $nodes[$idx] = [
      'tag' => $tag,
      'id' => $idVal,
      'parent' => $parent,
      'nth' => $nth,
      'open_start' => $lt,
      'open_end' => $openEnd,
      'close_start' => null,
      'close_end' => null,
      'void' => $selfClosing,
    ];
    $childCounts[$idx] = [];

    if (!$selfClosing) {
      if (isset($rawTextTags[$tag])) {
        // Raw text element: scan directly to matching </tag> ignoring any other tags inside
        if (preg_match('/<\/' . preg_quote($tag, '/') . '\s*>/i', $html, $cm, PREG_OFFSET_CAPTURE, $openEnd)) {
          $nodes[$idx]['close_start'] = $cm[0][1];
          $nodes[$idx]['close_end'] = $cm[0][1] + strlen($cm[0][0]);
          $pos = $nodes[$idx]['close_end'];
          continue;
        }
        $pos = $len;
        continue;
      }
      $stack[] = $idx;
    }
    $pos = $openEnd;
  }

  return $nodes;
}

function fi_bake_node_matches_part(array $node, array $part): bool {
  if ($part['tag'] !== '*' && $node['tag'] !== $part['tag']) return false;
  if ($part['id'] !== '' && $node['id'] !== $part['id']) return false;
  if ($part['nth'] > 0 && $node['nth'] !== $part['nth']) return false;
  return true;
}

function fi_bake_find_node(array $nodes, array $selectorParts): ?array {
  $lastIdx = count($selectorParts) - 1;
  foreach ($nodes as $node) {
    if (!fi_bake_node_matches_part($node, $selectorParts[$lastIdx])) continue;
    $cur = $node;
    $ok = true;
    for ($p = $lastIdx - 1; $p >= 0; $p--) {
      if ($cur['parent'] < 0) { $ok = false; break; }
      $cur = $nodes[$cur['parent']];
      if (!fi_bake_node_matches_part($cur, $selectorParts[$p])) { $ok = false; break; }
    }
    if ($ok) return $node;
  }
  return null;
}

/**
 * Quote-aware attribute patcher on a single opening tag string (e.g. <img ...> or <a ...>).
 * Preserves all other attributes (including @click, :class, x-show="n > 1") byte-for-byte.
 */
function fi_bake_patch_open_tag_attr(string $openTag, string $attrName, string $newValue): string {
  $escaped = htmlspecialchars($newValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $len = strlen($openTag);
  $i = 1;
  while ($i < $len && (ctype_alnum($openTag[$i]) || $openTag[$i] === '-' || $openTag[$i] === '_')) $i++;

  while ($i < $len) {
    while ($i < $len && ctype_space($openTag[$i])) $i++;
    if ($i >= $len || $openTag[$i] === '>' || ($openTag[$i] === '/' && ($openTag[$i + 1] ?? '') === '>')) break;

    $nameStart = $i;
    while ($i < $len && !ctype_space($openTag[$i]) && $openTag[$i] !== '=' && $openTag[$i] !== '>' && $openTag[$i] !== '/') {
      $i++;
    }
    $name = substr($openTag, $nameStart, $i - $nameStart);
    $valEnd = $i;

    $j = $i;
    while ($j < $len && ctype_space($openTag[$j])) $j++;
    if ($j < $len && $openTag[$j] === '=') {
      $j++;
      while ($j < $len && ctype_space($openTag[$j])) $j++;
      if ($j < $len && ($openTag[$j] === '"' || $openTag[$j] === "'")) {
        $q = $openTag[$j++];
        while ($j < $len && $openTag[$j] !== $q) $j++;
        if ($j < $len) $j++;
      } else {
        while ($j < $len && !ctype_space($openTag[$j]) && $openTag[$j] !== '>') $j++;
      }
      $valEnd = $j;
    }

    if (strcasecmp($name, $attrName) === 0) {
      return substr($openTag, 0, $nameStart) . $attrName . '="' . $escaped . '"' . substr($openTag, $valEnd);
    }
    $i = max($valEnd, $i + 1);
  }

  // Attribute not present: insert right before '>' or '/>'
  if (preg_match('/(\s*\/?>)$/', $openTag, $m, PREG_OFFSET_CAPTURE)) {
    $insAt = $m[0][1];
    return substr($openTag, 0, $insAt) . ' ' . $attrName . '="' . $escaped . '"' . substr($openTag, $insAt);
  }
  return $openTag;
}

function fi_bake_content_into_html(array $data, string $root = FASTILIE_ROOT): array {
  $siteRoot = rtrim($root, '/');
  $mapping = is_array($data['mapping'] ?? null) ? $data['mapping'] : [];
  $content = is_array($data['content'] ?? null) ? $data['content'] : [];
  $images = is_array($data['images'] ?? null) ? $data['images'] : [];
  if (!$mapping) return ['ok' => true, 'baked_files' => 0, 'baked_nodes' => 0];

  $byFile = [];
  foreach ($mapping as $m) {
    if (!is_array($m)) continue;
    $key = (string)($m['key'] ?? '');
    $rel = ltrim(str_replace('\\', '/', trim((string)($m['file'] ?? ''))), '/');
    $sel = trim((string)($m['selector'] ?? ''));
    $kind = (string)($m['kind'] ?? 'text');
    if ($key === '' || $rel === '' || $sel === '' || str_contains($rel, '..')) continue;
    if (!preg_match('/\.html?$/i', $rel)) continue;
    if (preg_match('#^(admin|api|assets|config|storage|modules|tests|docs)/#i', $rel)) continue;
    if ($kind === 'image' && array_key_exists($key, $images)) {
      $byFile[$rel][] = ['kind' => 'image', 'selector' => $sel, 'value' => (string)$images[$key]];
    } elseif ($kind === 'link' && array_key_exists($key, $content)) {
      $byFile[$rel][] = ['kind' => 'link', 'selector' => $sel, 'value' => (string)$content[$key]];
    } elseif ($kind === 'text' && array_key_exists($key, $content)) {
      $byFile[$rel][] = ['kind' => 'text', 'selector' => $sel, 'value' => (string)$content[$key]];
    }
  }

  $bakedFiles = 0;
  $bakedNodes = 0;
  $backupDir = $siteRoot . '/storage/bake-backups';

  foreach ($byFile as $rel => $edits) {
    $path = $siteRoot . '/' . $rel;
    if (!is_file($path)) continue;
    $realRoot = realpath($siteRoot);
    $realPath = realpath($path);
    $normRoot = $realRoot !== false ? rtrim(str_replace('\\', '/', $realRoot), '/') : '';
    $normPath = $realPath !== false ? str_replace('\\', '/', $realPath) : '';
    if ($normRoot === '' || $normPath === '' || !str_starts_with($normPath, $normRoot . '/')) continue;

    $origHtml = (string)@file_get_contents($realPath);
    if ($origHtml === '') continue;

    $out = $origHtml;
    $changed = false;

    foreach ($edits as $ed) {
      $nodes = fi_bake_scan_html($out);
      $node = null;
      if (preg_match('/^(?:([a-z0-9]+))?\[data-fi-key=["\']?([a-zA-Z0-9_.:-]+)["\']?\]$/i', $ed['selector'], $km)) {
        $wantTag = strtolower((string)($km[1] ?? ''));
        $wantKey = (string)$km[2];
        foreach ($nodes as $cand) {
          if ($wantTag !== '' && ($cand['tag'] ?? '') !== $wantTag) continue;
          $openTag = substr($out, $cand['open_start'], $cand['open_end'] - $cand['open_start']);
          if (preg_match('/\bdata-fi-key\s*=\s*["\']' . preg_quote($wantKey, '/') . '["\']/i', $openTag)) {
            $node = $cand;
            break;
          }
        }
      } else {
        $parts = fi_bake_parse_selector($ed['selector']);
        if ($parts !== null) {
          $node = fi_bake_find_node($nodes, $parts);
        }
      }
      if ($node === null) continue;

      if ($ed['kind'] === 'image') {
        $openTag = substr($out, $node['open_start'], $node['open_end'] - $node['open_start']);
        $patched = fi_bake_patch_open_tag_attr($openTag, 'src', $ed['value']);
        $out = substr($out, 0, $node['open_start']) . $patched . substr($out, $node['open_end']);
        $changed = true;
        $bakedNodes++;
      } elseif ($ed['kind'] === 'link') {
        if (preg_match('/^(?:https?:|\/|\#|mailto:|tel:)/i', trim($ed['value']))) {
          $openTag = substr($out, $node['open_start'], $node['open_end'] - $node['open_start']);
          $patched = fi_bake_patch_open_tag_attr($openTag, 'href', $ed['value']);
          $out = substr($out, 0, $node['open_start']) . $patched . substr($out, $node['open_end']);
          $changed = true;
          $bakedNodes++;
        }
      } else {
        if ($node['void'] || $node['close_start'] === null) continue;
        $safeText = htmlspecialchars($ed['value'], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $out = substr($out, 0, $node['open_end']) . $safeText . substr($out, $node['close_start']);
        $changed = true;
        $bakedNodes++;
      }
    }

    if (!$changed) continue;

    if (!is_dir($backupDir)) @mkdir($backupDir, 0750, true);
    $safeRel = preg_replace('/[^a-zA-Z0-9._-]/', '_', $rel);
    $bkpFile = $backupDir . '/' . $safeRel . '.' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.bak';
    @file_put_contents($bkpFile, $origHtml, LOCK_EX);

    $tmp = $realPath . '.fi_bake_' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $out, LOCK_EX) !== false) {
      @chmod($tmp, 0644);
      if (@rename($tmp, $realPath)) {
        $bakedFiles++;
      } else {
        @unlink($tmp);
      }
    }
  }

  return ['ok' => true, 'baked_files' => $bakedFiles, 'baked_nodes' => $bakedNodes];
}
