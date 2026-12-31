#!/usr/bin/env python3
"""
Layer 3: Feature Preservation Gate (UI Snapshot & No-Deletion Diff).
Enforces: "Screenshot = Design System, NEVER delete existing links, tabs, buttons, or form controls."

Usage:
  python3 tests/ui-snapshot-diff.py --record   # Save current UI controls as tests/ui-baseline.json
  python3 tests/ui-snapshot-diff.py --check    # Fail if any previously existing link/button/input vanished
"""

import argparse
from html.parser import HTMLParser
import http.cookiejar
import json
import os
import re
import socket
import subprocess
import sys
import time
import urllib.parse
import urllib.request

APP_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
BASELINE_PATH = os.path.join(APP_ROOT, "tests", "ui-baseline.json")
ADMIN_JSON = os.path.join(APP_ROOT, "storage", "admin.json")
TEMP_PASSWORD = "password"
TEMP_HASH = "$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi"

TRACKED_PAGES = [
    "/admin/index.php",
    "/admin/settings.php",
    "/admin/system.php",
    "/admin/site.php",
    "/admin/updater.php",
    "/admin/content.php",
    "/admin/audience.php",
    "/admin/seo.php",
    "/modules/blog/admin.php",
]


class ControlExtractor(HTMLParser):
    def __init__(self) -> None:
        super().__init__()
        self.links: set[str] = set()
        self.button_ids: set[str] = set()
        self.field_names: set[str] = set()
        self.tab_targets: set[str] = set()

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        a = {k.lower(): (v or "") for k, v in attrs}
        if tag == "a":
            href = a.get("href", "").strip()
            if href and not href.startswith("#") and not href.startswith("javascript:"):
                # Strip dynamic cache-busters like ?_t=...
                norm = re.sub(r"([?&])_t=\d+", "", href).rstrip("?&")
                self.links.add(norm)
        elif tag == "button":
            bid = a.get("id", "").strip()
            if bid:
                self.button_ids.add(bid)
            tt = a.get("data-fi-tab-target", "").strip()
            if tt:
                self.tab_targets.add(tt)
        elif tag in ("input", "select", "textarea"):
            nm = a.get("name", "").strip()
            if nm and nm != "csrf":
                self.field_names.add(nm)


def find_free_port() -> int:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


def fetch(opener, url: str) -> str:
    req = urllib.request.Request(url, headers={"User-Agent": "Fastilie-UIDiff/1.0"})
    with opener.open(req, timeout=15) as r:
        return r.read().decode("utf-8", errors="replace")


def capture_snapshot() -> dict:
    had_admin_json = os.path.isfile(ADMIN_JSON)
    backup_bytes = open(ADMIN_JSON, "rb").read() if had_admin_json else None
    os.makedirs(os.path.dirname(ADMIN_JSON), exist_ok=True)
    with open(ADMIN_JSON, "w", encoding="utf-8") as f:
        json.dump({"username": "admin", "password_hash": TEMP_HASH}, f)

    port = find_free_port()
    base = f"http://127.0.0.1:{port}"
    proc = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{port}", "-t", APP_ROOT],
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )
    try:
        for _ in range(40):
            try:
                with urllib.request.urlopen(f"{base}/assets/fi-design.css", timeout=1) as r:
                    if r.status == 200:
                        break
            except Exception:
                time.sleep(0.15)

        cj = http.cookiejar.CookieJar()
        opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
        login_html = fetch(opener, f"{base}/admin/index.php")
        m = re.search(r'name=["\']csrf["\'][^>]*value=["\']([^"\']+)["\']', login_html)
        csrf = m.group(1) if m else ""
        data = urllib.parse.urlencode(
            {"username": "admin", "password": TEMP_PASSWORD, "csrf": csrf}
        ).encode("utf-8")
        req = urllib.request.Request(
            f"{base}/admin/index.php",
            data=data,
            headers={"Content-Type": "application/x-www-form-urlencoded"},
        )
        opener.open(req, timeout=15).read()

        snap: dict[str, dict[str, list[str]]] = {}
        for path in TRACKED_PAGES:
            html = fetch(opener, f"{base}{path}")
            ext = ControlExtractor()
            ext.feed(html)
            snap[path] = {
                "links": sorted(ext.links),
                "button_ids": sorted(ext.button_ids),
                "field_names": sorted(ext.field_names),
                "tab_targets": sorted(ext.tab_targets),
            }
        return snap
    finally:
        proc.terminate()
        try:
            proc.wait(timeout=3)
        except Exception:
            proc.kill()
        if had_admin_json and backup_bytes is not None:
            with open(ADMIN_JSON, "wb") as f:
                f.write(backup_bytes)
        elif os.path.isfile(ADMIN_JSON):
            os.remove(ADMIN_JSON)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--record", action="store_true", help="Record baseline snapshot")
    ap.add_argument("--check", action="store_true", help="Check for removed UI controls against baseline")
    args = ap.parse_args()

    if not args.record and not args.check:
        args.check = True

    current = capture_snapshot()

    if args.record:
        with open(BASELINE_PATH, "w", encoding="utf-8") as f:
            json.dump(current, f, ensure_ascii=False, indent=2)
        total = sum(
            len(v["links"]) + len(v["button_ids"]) + len(v["field_names"]) + len(v["tab_targets"])
            for v in current.values()
        )
        print(f"RECORDED UI BASELINE: {len(current)} pages, {total} tracked controls -> {BASELINE_PATH}")
        return 0

    if not os.path.isfile(BASELINE_PATH):
        print("FAIL: Baseline tests/ui-baseline.json does not exist. Run with --record first.")
        return 1

    with open(BASELINE_PATH, "r", encoding="utf-8") as f:
        baseline = json.load(f)

    passed = 0
    failed = 0
    for path, base_controls in baseline.items():
        cur_controls = current.get(path, {})
        page_missing = []
        for kind in ("links", "button_ids", "field_names", "tab_targets"):
            removed = sorted(set(base_controls.get(kind, [])) - set(cur_controls.get(kind, [])))
            if removed:
                page_missing.append(f"{kind} removed: {', '.join(removed)}")
        if page_missing:
            failed += 1
            print(f"FAIL: [{path}] " + " | ".join(page_missing))
        else:
            passed += 1
            print(f"PASS: [{path}] zero UI links/buttons/fields removed")

    print(f"\nFEATURE PRESERVATION SUMMARY: {passed} PASS, {failed} FAIL")
    return 1 if failed > 0 else 0


if __name__ == "__main__":
    sys.exit(main())
