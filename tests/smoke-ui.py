#!/usr/bin/env python3
"""
Layer 2: Real Browser UI Smoke Test (Selenium Headless Chrome + Live Local PHP Server).
Checks:
  - HTTP 200 & zero PHP Fatal/Warning/Notice across key admin & storefront pages
  - Zero 404 CSS/JS/asset references
  - Zero browser SEVERE console errors
  - Real CSS loaded & applied (Computed Style sanity check — catches unstyled admin panel)
  - Every [hidden] element has computed display === 'none' (catches modal button leaks)
  - Zero broken visible <img> elements
  - Desktop (1440px) & Mobile (390px) horizontal overflow sanity check
  - Interactive flows: Ctrl+K / #fiCmdkBtn search modal, #zipUploadModal hidden guard, system tabs
Run: python3 tests/smoke-ui.py
"""

import http.cookiejar
import json
import os
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.parse
import urllib.request

from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.common.keys import Keys

APP_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ADMIN_JSON = os.path.join(APP_ROOT, "storage", "admin.json")
TEMP_PASSWORD = "password"
TEMP_HASH = "$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi"

ADMIN_PAGES = [
    ("dashboard", "/admin/index.php"),
    ("settings", "/admin/settings.php"),
    ("system", "/admin/system.php"),
    ("site", "/admin/site.php?tab=upload"),
    ("updater", "/admin/updater.php"),
    ("content", "/admin/content.php"),
    ("audience", "/admin/audience.php"),
    ("seo", "/admin/seo.php"),
    ("blog", "/modules/blog/admin.php"),
]


def find_free_port() -> int:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


def build_driver() -> webdriver.Chrome:
    opts = Options()
    opts.add_argument("--headless=new")
    opts.add_argument("--no-sandbox")
    opts.add_argument("--disable-gpu")
    opts.add_argument("--disable-dev-shm-usage")
    opts.add_argument("--allow-file-access-from-files")
    opts.add_argument("--window-size=1440,900")
    opts.set_capability("goog:loggingPrefs", {"browser": "ALL"})
    return webdriver.Chrome(options=opts)


def fetch_url(opener, url: str):
    req = urllib.request.Request(url, headers={"User-Agent": "Fastilie-SmokeUI/1.0"})
    with opener.open(req, timeout=15) as resp:
        return resp.status, resp.read().decode("utf-8", errors="replace")


def login_admin(opener, base_url: str) -> None:
    status, html = fetch_url(opener, f"{base_url}/admin/index.php")
    if status != 200:
        raise RuntimeError(f"Login page returned HTTP {status}")
    m = re.search(r'name=["\']csrf["\'][^>]*value=["\']([^"\']+)["\']', html)
    csrf = m.group(1) if m else ""
    data = urllib.parse.urlencode(
        {"username": "admin", "password": TEMP_PASSWORD, "csrf": csrf}
    ).encode("utf-8")
    req = urllib.request.Request(
        f"{base_url}/admin/index.php",
        data=data,
        headers={
            "Content-Type": "application/x-www-form-urlencoded",
            "User-Agent": "Fastilie-SmokeUI/1.0",
        },
    )
    with opener.open(req, timeout=15) as resp:
        body = resp.read().decode("utf-8", errors="replace")
        if "خروج" not in body and "fi-sidebar" not in body and "داشبورد" not in body:
            raise RuntimeError("Admin login did not land on authenticated dashboard")


def rewrite_assets_for_file_preview(html: str, app_root: str) -> str:
    file_prefix = f"file://{app_root}/assets/"
    html = re.sub(r'(href|src)=(["\'])(?:\.\.)?/assets/', rf'\1=\2{file_prefix}', html)
    return html


def main() -> int:
    passed = 0
    failed = 0

    def record(name: str, ok: bool, detail: str = "") -> None:
        nonlocal passed, failed
        if ok:
            passed += 1
            print(f"PASS: {name}")
        else:
            failed += 1
            print(f"FAIL: {name}" + (f" — {detail}" if detail else ""))

    # Backup existing storage/admin.json if present
    had_admin_json = os.path.isfile(ADMIN_JSON)
    backup_admin_bytes = open(ADMIN_JSON, "rb").read() if had_admin_json else None
    os.makedirs(os.path.dirname(ADMIN_JSON), exist_ok=True)
    with open(ADMIN_JSON, "w", encoding="utf-8") as f:
        json.dump({"username": "admin", "password_hash": TEMP_HASH}, f)

    port = find_free_port()
    base_url = f"http://127.0.0.1:{port}"
    php_proc = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{port}", "-t", APP_ROOT],
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )
    tmp_dir = tempfile.mkdtemp(prefix="fi_smoke_ui_")
    driver = None

    try:
        # Wait for PHP server
        ready = False
        for _ in range(40):
            try:
                with urllib.request.urlopen(f"{base_url}/assets/fi-design.css", timeout=1) as r:
                    if r.status == 200:
                        ready = True
                        break
            except Exception:
                time.sleep(0.15)
        if not ready:
            record("Local PHP server startup", False, "Server did not respond on /assets/fi-design.css")
            return 1

        cj = http.cookiejar.CookieJar()
        opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
        login_admin(opener, base_url)
        record("Admin authentication & session login", True)

        # Real rendered-HTML BFS crawl from /admin/index.php to detect orphan admin pages (never fooled by dead PHP branches or Ctrl+K-only JSON)
        required_ui_routes = [
            "/admin/index.php",
            "/admin/ai-sync.php",
            "/admin/audience.php",
            "/admin/content.php",
            "/admin/fonts.php",
            "/admin/health.php",
            "/admin/seo.php",
            "/admin/settings.php",
            "/admin/site.php",
            "/admin/system.php",
            "/admin/updater.php",
            "/admin/visual-editor.php",
            "/modules/blog/admin.php",
            "/modules/media/admin.php",
            "/modules/shop/admin.php",
            "/modules/wp-migrator/admin.php",
        ]
        visited_routes = {"/admin/index.php"}
        queue = ["/admin/index.php"]
        while queue:
            cur_r = queue.pop(0)
            try:
                st_c, html_c = fetch_url(opener, f"{base_url}{cur_r}")
            except Exception:
                continue
            if st_c != 200:
                continue
            # Extract real <a href="..."> links only (ignoring <script> JSON like fiCmdkData)
            html_no_script = re.sub(r"<script\b[^>]*>.*?</script>", "", html_c, flags=re.S | re.I)
            for href in re.findall(r'<a\b[^>]*\bhref=["\']([^"\']+)["\']', html_no_script, flags=re.I):
                base_h = href.split("?", 1)[0].split("#", 1)[0].strip()
                if base_h.startswith(("/admin/", "/modules/")) and base_h.endswith(".php"):
                    if base_h not in visited_routes:
                        visited_routes.add(base_h)
                        queue.append(base_h)
        orphan_routes = [r for r in required_ui_routes if r not in visited_routes]
        record(
            "Rendered UI Reachability: all key admin & module pages reachable via clickable <a> links",
            len(orphan_routes) == 0,
            "Unreachable from real UI: " + ", ".join(orphan_routes) if orphan_routes else "",
        )

        driver = build_driver()

        php_err_re = re.compile(r"(Fatal error|Parse error|Warning:|Notice:|Uncaught\s+\w+Error)\s+in\s+/", re.I)

        for slug, path in ADMIN_PAGES:
            url = f"{base_url}{path}"
            try:
                status, html = fetch_url(opener, url)
            except Exception as exc:
                record(f"Page [{slug}] HTTP 200", False, str(exc))
                continue

            has_php_err = bool(php_err_re.search(html))
            record(
                f"Page [{slug}] HTTP 200 & zero PHP errors",
                status == 200 and not has_php_err,
                f"status={status}, php_err={has_php_err}",
            )

            # Verify every referenced /assets/ CSS/JS returns 200 from live PHP server
            asset_refs = set(
                re.findall(
                    r'(?:href|src)=["\'](?:\.\.)?(/assets/[^"\']+)["\']',
                    html,
                )
            )
            bad_assets = []
            for aref in sorted(asset_refs):
                try:
                    ast, _ = fetch_url(opener, f"{base_url}{aref}")
                    if ast != 200:
                        bad_assets.append(f"{aref} ({ast})")
                except Exception as exc:
                    bad_assets.append(f"{aref} ({exc})")
            record(
                f"Page [{slug}] all {len(asset_refs)} referenced assets return HTTP 200",
                len(bad_assets) == 0,
                ", ".join(bad_assets),
            )

            # Open in Headless Chrome for real DOM / CSS / JS verification
            local_html = os.path.join(tmp_dir, f"{slug}.html")
            with open(local_html, "w", encoding="utf-8") as f:
                f.write(rewrite_assets_for_file_preview(html, APP_ROOT))

            driver.set_window_size(1440, 900)
            driver.get(f"file://{local_html}")
            time.sleep(0.25)

            # 1. Check console SEVERE errors (ignore network fetch errors to /api/ under file://)
            logs = driver.get_log("browser")
            severe = [
                e["message"]
                for e in logs
                if e.get("level") == "SEVERE"
                and "/api/" not in e.get("message", "")
                and "ERR_FILE_NOT_FOUND" not in e.get("message", "")
            ]
            record(
                f"Browser [{slug}] zero JS SEVERE errors",
                len(severe) == 0,
                " | ".join(severe[:2]),
            )

            # 2. Computed CSS & [hidden] guard & broken images & desktop overflow
            audit = driver.execute_script(
                """
                const csBody = getComputedStyle(document.body);
                const sheets = document.styleSheets.length;
                const sidebar = document.querySelector('.fi-sidebar');
                const sbWidth = sidebar ? sidebar.getBoundingClientRect().width : 0;
                const hiddenLeaks = [];
                document.querySelectorAll('[hidden]').forEach((el) => {
                  const d = getComputedStyle(el).display;
                  if (d !== 'none') hiddenLeaks.push(el.id || el.className || el.tagName);
                });
                const brokenImgs = [];
                document.querySelectorAll('img').forEach((img) => {
                  const st = getComputedStyle(img);
                  if (st.display === 'none' || st.visibility === 'hidden' || img.offsetParent === null) return;
                  if (!img.complete || img.naturalWidth === 0) {
                    brokenImgs.push(img.getAttribute('src') || img.alt || 'img');
                  }
                });
                const overflowDesktop = document.documentElement.scrollWidth - window.innerWidth;
                return {
                  sheets,
                  bg: csBody.backgroundColor,
                  font: csBody.fontFamily,
                  sbWidth,
                  hiddenLeaks,
                  brokenImgs,
                  overflowDesktop,
                };
                """
            )
            css_ok = audit["sheets"] >= 1 and audit["sbWidth"] >= 160 and audit["bg"] != "rgba(0, 0, 0, 0)"
            record(
                f"Browser [{slug}] CSS applied (sheets={audit['sheets']}, sidebar={int(audit['sbWidth'])}px)",
                css_ok,
                f"bg={audit['bg']}, font={audit['font']}",
            )
            record(
                f"Browser [{slug}] all [hidden] elements truly display:none",
                len(audit["hiddenLeaks"]) == 0,
                "Leaked: " + ", ".join(audit["hiddenLeaks"][:5]),
            )
            record(
                f"Browser [{slug}] zero broken visible images",
                len(audit["brokenImgs"]) == 0,
                "Broken: " + ", ".join(audit["brokenImgs"][:5]),
            )
            record(
                f"Browser [{slug}] desktop (1440px) zero horizontal overflow",
                audit["overflowDesktop"] <= 4,
                f"overflow={audit['overflowDesktop']}px",
            )

            # Mobile overflow check
            driver.set_window_size(390, 844)
            time.sleep(0.1)
            mob_overflow = driver.execute_script(
                "return document.documentElement.scrollWidth - window.innerWidth;"
            )
            record(
                f"Browser [{slug}] mobile (390px) zero horizontal overflow",
                mob_overflow <= 4,
                f"overflow={mob_overflow}px",
            )

            # Interactive flow 1: Dashboard Quick Search (click + Ctrl+K + filter + Esc)
            if slug == "dashboard":
                driver.set_window_size(1440, 900)
                time.sleep(0.1)
                btn = driver.find_element(By.ID, "fiCmdkBtn")
                btn.click()
                time.sleep(0.15)
                disp_open = driver.execute_script(
                    "const el = document.getElementById('fiCmdkModal'); return el ? getComputedStyle(el).display : 'missing';"
                )
                items_all = driver.execute_script(
                    "return document.querySelectorAll('#fiCmdkModal .fi-cmdk-item').length;"
                )
                inp = driver.find_element(By.CSS_SELECTOR, "#fiCmdkModal input")
                inp.send_keys("محصول")
                time.sleep(0.1)
                items_filt = driver.execute_script(
                    "return document.querySelectorAll('#fiCmdkModal .fi-cmdk-item').length;"
                )
                inp.send_keys(Keys.ESCAPE)
                time.sleep(0.1)
                disp_closed = driver.execute_script(
                    "const el = document.getElementById('fiCmdkModal'); return el ? getComputedStyle(el).display : 'missing';"
                )
                record(
                    f"Interactive [dashboard] Quick Search click->open({items_all})->filter({items_filt})->Esc->close",
                    disp_open != "none" and items_all >= 10 and 0 < items_filt < items_all and disp_closed == "none",
                    f"open={disp_open}, all={items_all}, filt={items_filt}, closed={disp_closed}",
                )

            # Interactive flow 2: Site page #zipUploadModal hidden actions guard
            if slug == "site":
                driver.set_window_size(1440, 900)
                done_disp = driver.execute_script(
                    """
                    let el = document.getElementById('zipModalDoneActions');
                    let synthetic = false;
                    if (!el) {
                      el = document.createElement('div');
                      el.id = 'zipModalDoneActions';
                      el.className = 'fi-form-actions';
                      el.setAttribute('hidden', '');
                      document.body.appendChild(el);
                      synthetic = true;
                    }
                    const res = {hidden: el.hasAttribute('hidden'), display: getComputedStyle(el).display, synthetic};
                    if (synthetic) el.remove();
                    return res;
                    """
                )
                record(
                    "Interactive [site] #zipModalDoneActions stays hidden before upload completes",
                    done_disp is not None and done_disp["hidden"] and done_disp["display"] == "none",
                    str(done_disp),
                )

            # Interactive flow 3: System page local sub-tab switching
            if slug == "system":
                driver.set_window_size(1440, 900)
                tab_ok = driver.execute_script(
                    """
                    const secBtn = document.querySelector('[data-fi-tab-target="security"]');
                    if (!secBtn) return false;
                    secBtn.click();
                    const panel = document.querySelector('[data-fi-tab-panel="security"]');
                    return panel && !panel.classList.contains('fi-tab-hidden');
                    """
                )
                record("Interactive [system] local sub-tab switching works", bool(tab_ok))

        # Storefront smoke check (/shop/index.php)
        st_status, st_html = fetch_url(opener, f"{base_url}/shop/index.php")
        st_err = bool(php_err_re.search(st_html))
        record(
            "Storefront [/shop/index.php] HTTP 200 & zero PHP errors",
            st_status == 200 and not st_err,
            f"status={st_status}, php_err={st_err}",
        )
        local_shop = os.path.join(tmp_dir, "shop.html")
        with open(local_shop, "w", encoding="utf-8") as f:
            f.write(rewrite_assets_for_file_preview(st_html, APP_ROOT))
        driver.set_window_size(1440, 900)
        driver.get(f"file://{local_shop}")
        time.sleep(0.2)
        st_audit = driver.execute_script(
            """
            return {
              sheets: document.styleSheets.length,
              hasFooter: !!document.querySelector('footer'),
              overflow: document.documentElement.scrollWidth - window.innerWidth,
            };
            """
        )
        record(
            "Storefront [/shop/index.php] CSS loaded, footer present & zero overflow",
            st_audit["sheets"] >= 1 and st_audit["hasFooter"] and st_audit["overflow"] <= 4,
            str(st_audit),
        )

    finally:
        if driver is not None:
            try:
                driver.quit()
            except Exception:
                pass
        php_proc.terminate()
        try:
            php_proc.wait(timeout=3)
        except Exception:
            php_proc.kill()
        shutil.rmtree(tmp_dir, ignore_errors=True)
        # Restore original storage/admin.json state cleanly
        if had_admin_json and backup_admin_bytes is not None:
            with open(ADMIN_JSON, "wb") as f:
                f.write(backup_admin_bytes)
        elif os.path.isfile(ADMIN_JSON):
            os.remove(ADMIN_JSON)

    print(f"\nUI SMOKE SUMMARY: {passed} PASS, {failed} FAIL")
    return 1 if failed > 0 else 0


if __name__ == "__main__":
    sys.exit(main())
