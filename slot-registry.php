<?php
declare(strict_types=1);

/**
 * Fastilie Extensible HTML Template Slot Registry (DOM-safe, XSS-safe by default).
 * Allows modules to register custom data-fi-slot="<name>" resolvers for AI/cloned HTML themes
 * without modifying Core or breaking existing blog/partial/banner/form/shop tokens.
 *
 * Fast-path: When no slots are registered, fi_render_registered_slots() returns immediately
 * with zero DOM parsing overhead.
 */

function &fi_slots_store(): array {
  if (function_exists('fi_app_state_store')) {
    $store = &fi_app_state_store();
    if (!isset($store['slots']) || !is_array($store['slots'])) {
      $store['slots'] = [];
    }
    return $store['slots'];
  }
  static $fallback = [];
  return $fallback;
}

function fi_register_slot(string $slotName, callable $resolver): void {
  $name = trim($slotName);
  if ($name === '' || !preg_match('/^[a-zA-Z][a-zA-Z0-9._:-]{0,63}$/', $name)) {
    return;
  }
  $slots = &fi_slots_store();
  $slots[$name] = $resolver;
}

/** Return the list of currently registered slot names. */
function fi_registered_slots(): array {
  return array_keys(fi_slots_store());
}

/** Clear all registered slots (useful for isolated unit tests). */
function fi_slots_reset(): void {
  $slots = &fi_slots_store();
  $slots = [];
}

/**
 * Render registered data-fi-slot="..." elements using DOMDocument so nested HTML stays intact.
 * - Immediately returns $html untouched when no slots are registered or attribute is absent.
 * - Escapes plain string outputs with htmlspecialchars by default (XSS-safe).
 * - Resolvers returning ['html' => '...'] inject trusted, pre-sanitized HTML fragments.
 * - Unregistered slots (such as blog's data-fi-slot) are never touched.
 */
function fi_render_registered_slots(string $html, array $context = []): string {
  $slots = fi_slots_store();
  if (empty($slots) || $html === '' || !str_contains($html, 'data-fi-slot')) {
    return $html;
  }
  if (!class_exists(DOMDocument::class)) {
    return $html;
  }
  $isFullDoc = (bool)preg_match('/<(?:!doctype|html)\b/i', $html);
  $wrapId = '__fi_slot_root__';
  $input = $isFullDoc ? $html : '<div id="' . $wrapId . '">' . $html . '</div>';

  $dom = new DOMDocument('1.0', 'UTF-8');
  $prev = libxml_use_internal_errors(true);
  $loaded = $dom->loadHTML(
    '<?xml encoding="UTF-8">' . $input,
    LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR
  );
  libxml_clear_errors();
  libxml_use_internal_errors($prev);
  if (!$loaded) {
    return $html;
  }

  $xpath = new DOMXPath($dom);
  $nodes = $xpath->query('//*[@data-fi-slot]');
  if (!$nodes || $nodes->length === 0) {
    return $html;
  }

  // Collect matching nodes first so DOM mutations don't disturb iteration order.
  $targets = [];
  foreach ($nodes as $node) {
    if (!$node instanceof DOMElement) continue;
    $slotName = trim($node->getAttribute('data-fi-slot'));
    if ($slotName !== '' && isset($slots[$slotName])) {
      $targets[] = [$node, $slotName];
    }
  }
  if (!$targets) {
    return $html;
  }

  $changed = false;
  foreach ($targets as [$el, $slotName]) {
    try {
      $res = ($slots[$slotName])($context, $el);
    } catch (Throwable $e) {
      if (function_exists('fi_log_error')) {
        fi_log_error('SLOT_RENDER_ERROR', 'Slot ' . $slotName . ' failed: ' . $e->getMessage(), ['slot' => $slotName]);
      }
      continue;
    }

    // Clear existing inner children before injecting resolved content
    while ($el->firstChild !== null) {
      $el->removeChild($el->firstChild);
    }

    if (is_array($res) && array_key_exists('html', $res)) {
      $rawHtml = (string)$res['html'];
      if ($rawHtml !== '') {
        $fragDoc = new DOMDocument('1.0', 'UTF-8');
        $prevF = libxml_use_internal_errors(true);
        $okF = $fragDoc->loadHTML(
          '<?xml encoding="UTF-8"><div id="__fi_frag__">' . $rawHtml . '</div>',
          LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR
        );
        libxml_clear_errors();
        libxml_use_internal_errors($prevF);
        if ($okF) {
          $holder = $fragDoc->getElementById('__fi_frag__');
          if ($holder !== null) {
            foreach ($holder->childNodes as $child) {
              $el->appendChild($dom->importNode($child, true));
            }
          }
        }
      }
      $changed = true;
    } else {
      $text = is_scalar($res) ? (string)$res : '';
      // Note: DOMDocument::createTextNode inherently escapes <, >, &, " on saveHTML().
      // Explicitly verify round-trip safety with ENT_SUBSTITUTE normalization.
      $safe = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $el->appendChild($dom->createTextNode(html_entity_decode($safe, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
      $changed = true;
    }
  }

  if (!$changed) {
    return $html;
  }

  // Strip temporary XML encoding processing instruction
  foreach (iterator_to_array($dom->childNodes) as $child) {
    if ($child instanceof DOMProcessingInstruction && strtolower($child->target) === 'xml') {
      $dom->removeChild($child);
    }
  }

  if ($isFullDoc) {
    return (string)$dom->saveHTML();
  }
  $root = $dom->getElementById($wrapId);
  if ($root === null) {
    return $html;
  }
  $out = '';
  foreach ($root->childNodes as $child) {
    $out .= (string)$dom->saveHTML($child);
  }
  return $out;
}
