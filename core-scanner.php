<?php
declare(strict_types=1);

/**
 * Fastilie HTML Scanner & Stable DOM Selector Builder.
 * Analyzes static HTML files without requiring user-authored markers.
 */

function fi_scan_site(string $root): array {
  if (!class_exists(DOMDocument::class)) {
    return [
      'ok' => false,
      'error' => 'php_dom_missing',
      'message' => 'افزونه DOM در PHP فعال نیست؛ آن را از بخش PHP Extensions هاست فعال کنید.',
    ];
  }
  if (!is_dir($root)) {
    return [
      'ok' => false,
      'error' => 'site_folder_missing',
      'message' => 'پوشه سایت پیدا نشد. ابتدا فایل HTML یا ZIP سایت را بارگذاری کنید.',
    ];
  }

  $items = [];
  $files = [];
  $it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
  );
  $skipRe = '#(^|/)(admin|api|assets|config|storage|modules|docs|fastilie|uploads|\.git|\.github|tests|node_modules|blog|vendor|\.fastilie-[^/]+)(/|$)#i';
  $rootTrim = rtrim($root, '/');

  foreach ($it as $file) {
    if (!$file->isFile()) {
      continue;
    }
    if (!in_array(strtolower($file->getExtension()), ['html', 'htm'], true)) {
      continue;
    }
    $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($rootTrim))), '/');
    if (preg_match($skipRe, $rel)) {
      continue;
    }
    $files[] = $rel;
  }

  sort($files);
  foreach ($files as $rel) {
    $html = (string)@file_get_contents($rootTrim . '/' . $rel);
    if ($html === '') {
      continue;
    }
    foreach (fi_scan_html_string($html, $rel) as $k => $item) {
      $items[$k] = $item;
    }
  }

  if (!$items) {
    return [
      'ok' => false,
      'error' => 'no_editable_content',
      'message' => 'در فایل‌های HTML محتوای قابل‌ویرایش پیدا نشد. فایل HTML معتبر و دارای متن، تصویر یا لینک بارگذاری کنید.',
    ];
  }

  return [
    'ok' => true,
    'files' => count($files),
    'items' => array_values($items),
    'count' => count($items),
  ];
}

/** Resolve explicit semantic content key from data-fi-key if present and safe. */
function fi_scanner_explicit_key(DOMElement $node): string {
  $raw = trim((string)$node->getAttribute('data-fi-key'));
  if ($raw !== '' && preg_match('/^[a-zA-Z][a-zA-Z0-9._-]{1,79}$/', $raw)) {
    return $raw;
  }
  return '';
}

function fi_scan_html_string(string $html, string $rel): array {
  if ($html === '' || !class_exists(DOMDocument::class)) {
    return [];
  }

  $items = [];
  $dom = new DOMDocument();
  $prev = libxml_use_internal_errors(true);
  $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
  libxml_clear_errors();
  libxml_use_internal_errors($prev);
  if (!$loaded) {
    return [];
  }

  $xp = new DOMXPath($dom);
  $nodes = $xp->query('//body//*[not(self::script or self::style or self::noscript or self::svg)]');
  $inlineTags = ['span', 'strong', 'b', 'em', 'i', 'u', 'small', 'mark', 'br', 'sub', 'sup'];
  $textBlockTags = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'li', 'a', 'button', 'label', 'figcaption', 'td', 'th', 'dt', 'dd', 'blockquote'];

  if ($nodes) {
    foreach ($nodes as $node) {
      $tag = strtolower($node->nodeName);
      if ($node->childElementCount > 0) {
        if (!in_array($tag, $textBlockTags, true)) {
          continue;
        }
        $onlyInline = true;
        $hasDirectText = false;
        foreach ($node->childNodes as $ch) {
          if ($ch->nodeType === XML_TEXT_NODE && trim((string)$ch->nodeValue) !== '') {
            $hasDirectText = true;
          } elseif ($ch instanceof DOMElement && !in_array(strtolower($ch->tagName), $inlineTags, true)) {
            $onlyInline = false;
            break;
          }
        }
        if (!$onlyInline || !$hasDirectText) {
          continue;
        }
      }

      $value = trim((string)$node->textContent);
      if ($value === '' || mb_strlen($value) > 2000) {
        continue;
      }
      $selector = fi_dom_selector($node);
      $expKey = ($node instanceof DOMElement) ? fi_scanner_explicit_key($node) : '';
      $key = $expKey !== '' ? $expKey : ('t_' . substr(hash('sha256', $rel . '|' . $selector), 0, 16));
      $items[$key] = [
        'key' => $key,
        'explicit_key' => $expKey !== '',
        'kind' => 'text',
        'label' => mb_substr((string)preg_replace('/\s+/u', ' ', $value), 0, 72),
        'value' => $value,
        'file' => $rel,
        'selector' => $selector,
        'tag' => $tag,
      ];
    }
  }

  $imgs = $xp->query('//img[@src]');
  if ($imgs) {
    foreach ($imgs as $node) {
      $src = (string)$node->getAttribute('src');
      if ($src === '' || str_starts_with($src, 'data:')) {
        continue;
      }
      $selector = fi_dom_selector($node);
      $expKey = ($node instanceof DOMElement) ? fi_scanner_explicit_key($node) : '';
      $key = $expKey !== '' ? $expKey : ('i_' . substr(hash('sha256', $rel . '|' . $selector), 0, 16));
      $items[$key] = [
        'key' => $key,
        'explicit_key' => $expKey !== '',
        'kind' => 'image',
        'label' => (string)($node->getAttribute('alt') ?: basename($src)),
        'value' => $src,
        'file' => $rel,
        'selector' => $selector,
        'tag' => 'img',
      ];
    }
  }

  $links = $xp->query('//a[@href]');
  if ($links) {
    foreach ($links as $node) {
      $href = (string)$node->getAttribute('href');
      $label = trim((string)$node->textContent);
      if ($href === '' || $label === '') {
        continue;
      }
      $selector = fi_dom_selector($node);
      $key = 'l_' . substr(hash('sha256', $rel . '|' . $selector), 0, 16);
      $items[$key] = [
        'key' => $key,
        'kind' => 'link',
        'label' => mb_substr($label, 0, 72),
        'value' => $href,
        'file' => $rel,
        'selector' => $selector,
        'tag' => 'a',
      ];
    }
  }

  return $items;
}

function fi_dom_selector(DOMNode $node): string {
  $parts = [];
  $n = $node;
  while ($n instanceof DOMElement && count($parts) < 20) {
    $part = strtolower($n->tagName);
    if ($n->hasAttribute('id')) {
      $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $n->getAttribute('id'));
      if ($id !== '' && preg_match('/^[a-zA-Z]/', $id)) {
        array_unshift($parts, $part . '#' . $id);
        break;
      }
    }
    if ($n->parentNode) {
      $same = 0;
      $index = 0;
      foreach ($n->parentNode->childNodes as $sib) {
        if ($sib instanceof DOMElement && strtolower($sib->tagName) === $part) {
          $same++;
          if ($sib === $n) {
            $index = $same;
          }
        }
      }
      if ($same > 1) {
        $part .= ':nth-of-type(' . $index . ')';
      }
    }
    array_unshift($parts, $part);
    $n = $n->parentNode;
    if ($part === 'body') {
      break;
    }
  }
  return implode(' > ', $parts);
}
