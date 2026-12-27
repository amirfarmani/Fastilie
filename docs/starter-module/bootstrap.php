<?php
declare(strict_types=1);

/**
 * Starter Module Bootstrap (Fastilie Module Contract v1).
 * Loaded automatically by fi_modules_boot() only when this module is enabled.
 */

if (function_exists('fi_register_slot')) {
  fi_register_slot('starter-box', static function (array $ctx = []): string {
    $title = htmlspecialchars((string)($ctx['title'] ?? 'ماژول نمونه فستی‌لای'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<div class="fi-starter-box">' . $title . '</div>';
  });
}
