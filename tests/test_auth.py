#!/usr/bin/env python3
"""Authentication integration tests; isolated copy, no production database."""
import http.client
import json
import os
import re
import shutil
import socket
import subprocess
import tempfile
import time
from http.cookies import SimpleCookie
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PAGES = ["Homepage.php", "Gestione.php", "TransazioniTotali.php", "TransazioniMese.php", "TransazioniPending.php"]
PUBLIC = {"Login.php", "Logout.php", "index.php"}
PASSWORD = "Synthetic-only-password-17"
BASE = "/BudgetApp/"

def check(condition, message):
    if not condition:
        raise AssertionError(message)

def token(body):
    match = re.search(r'name="ba_csrf" value="([a-f0-9]{64})"', body)
    check(match, "Missing CSRF token")
    return match.group(1)

def run():
    php_files = sorted(p for p in ROOT.rglob("*.php") if ".git" not in p.parts)
    for path in php_files:
        subprocess.run(["php", "-l", str(path)], check=True, stdout=subprocess.DEVNULL)
    print(f"PHP lint: {len(php_files)} files")
    with tempfile.TemporaryDirectory(prefix="budgetapp-auth-") as tmp:
        tmp = Path(tmp)
        app = tmp / "www" / "BudgetApp"
        app.mkdir(parents=True)
        for directory in ("auth", "assets", "componenti", "css", "php", "scripts"):
            shutil.copytree(ROOT / directory, app / directory)
        for file in ROOT.glob("*.php"):
            shutil.copy2(file, app / file.name)
        state = tmp / "state"
        state.mkdir(mode=0o700)
        (state / "sessions").mkdir(mode=0o700)
        cfg = tmp / "auth.json"
        # This test-only endpoint never touches the DB.
        (app / "php" / "auth_probe.php").write_text(
            "<?php require_once __DIR__ . '/../auth/guard.php'; "
            "header('Content-Type: application/json'); "
            "echo json_encode(['csrf'=>ba_csrf_token()]);", encoding="utf-8"
        )
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        env = dict(os.environ, BUDGET_AUTH_CONFIG=str(cfg), BUDGET_AUTH_STATE_DIR=str(state))
        log = tmp / "server.log"
        with log.open("w+") as output:
            server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", str(tmp / "www")],
                                      env=env, stdout=output, stderr=output)
            try:
                cookie = None
                def request(path, method="GET", data=None, csrf=None, use_cookie=True):
                    nonlocal cookie
                    from urllib.parse import urlencode
                    headers = {}
                    # Explicitly simulate the secure browser cookie over the local HTTP-only test server.
                    if use_cookie and cookie:
                        headers["Cookie"] = "BudgetAppSession=" + cookie
                    if data is not None:
                        data = urlencode(data).encode()
                        headers["Content-Type"] = "application/x-www-form-urlencoded"
                    if csrf is not None:
                        headers["X-Budget-CSRF"] = csrf
                    conn = http.client.HTTPConnection("127.0.0.1", port, timeout=5)
                    try:
                        conn.request(method, BASE + path, body=data, headers=headers)
                        response = conn.getresponse()
                        body = response.read().decode("utf-8", errors="replace")
                        result_headers = {k.lower(): v for k, v in response.getheaders()}
                        for k, v in response.getheaders():
                            if k.lower() == "set-cookie":
                                jar = SimpleCookie()
                                jar.load(v)
                                if "BudgetAppSession" in jar:
                                    cookie = jar["BudgetAppSession"].value or None
                        return response.status, result_headers, body
                    finally:
                        conn.close()

                for _ in range(50):
                    try:
                        request("index.php", use_cookie=False)
                        break
                    except OSError:
                        time.sleep(.1)
                else:
                    raise RuntimeError("PHP server not ready")
                check(request("Login.php")[0] == 503, "Unconfigured login must fail closed")
                digest = subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", PASSWORD], text=True)
                cfg.write_text(json.dumps({"username": "testuser", "password_hash": digest}), encoding="utf-8")
                cfg.chmod(0o600)
                for page in PAGES:
                    status, headers, _ = request(page, use_cookie=False)
                    check(status == 303 and headers["location"] == BASE + "Login.php?next=" + page, "Page unprotected: " + page)
                endpoints = [p.relative_to(app).as_posix() for p in (app / "php").rglob("*.php")
                             if p.name not in ("db.php", "utility.php")]
                for path in endpoints:
                    for method in ("GET", "POST"):
                        status, headers, body = request(path, method, use_cookie=False)
                        check(status == 401 and "application/json" in headers["content-type"], "Endpoint unprotected: " + path)
                internal = ["query.php", "queryalter.php", "moddate.php", "gvariable.php", "php/db.php", "php/utility.php",
                            "auth/core.php", "auth/guard.php", "scripts/configure-auth.php"]
                internal += [p.relative_to(app).as_posix() for p in (app / "componenti").rglob("*.php")]
                for path in internal:
                    check(request(path, use_cookie=False)[0] == 404, "Internal script exposed: " + path)
                check(request("index.php", use_cookie=False)[0] == 303, "Index should redirect")
                status, headers, body = request("Login.php")
                check(status == 200 and "no-store" in headers["cache-control"], "Login unavailable")
                flags = headers.get("set-cookie", "").lower()
                check(all(x in flags for x in ("secure", "httponly", "samesite=lax", "path=/budgetapp/")), "Unsafe cookie flags")
                anonymous = cookie
                csrf = token(body)
                check(request("Login.php", "POST", {"username": "testuser", "password": PASSWORD})[0] == 403, "Login CSRF accepted")
                status, _, body = request("Login.php", "POST", {"username": "testuser", "password": "wrong", "ba_csrf": csrf})
                check(status == 401, "Invalid password accepted")
                status, headers, _ = request("Login.php", "POST", {"username": "testuser", "password": PASSWORD, "ba_csrf": token(body), "next": "Gestione.php"})
                check(status == 303 and headers["location"] == BASE + "Gestione.php", "Login failed or destination lost")
                check(cookie and cookie != anonymous, "Session ID not regenerated")
                authenticated = cookie
                status, _, body = request("php/auth_probe.php")
                check(status == 200, "Authenticated endpoint denied")
                csrf = json.loads(body)["csrf"]
                check(request("php/auth_probe.php", "POST")[0] == 403, "Missing POST CSRF accepted")
                check(request("php/auth_probe.php", "POST", csrf="invalid")[0] == 403, "Invalid POST CSRF accepted")
                check(request("php/auth_probe.php", "POST", csrf=csrf)[0] == 200, "Valid AJAX CSRF denied")
                check(request("php/auth_probe.php", "POST", {"ba_csrf": csrf})[0] == 200, "Native form CSRF denied")
                check(request("php/uploadcsvbudget.php", "POST")[0] == 403, "Upload without token reaches DB")
                # A missing transaction ID must never reach the database.
                for path in ("php/preleva_dati_dettagliotransamex.php", "php/insupddettamex.php"):
                    for invalid_id in ("", "0", "-1", "abc", "1 OR 1=1"):
                        data = {"idtransamex": invalid_id, "descrizioneamex": "test", "importoamex": "1.23", "newtipocartaamex": "test"}
                        check(request(path, "POST", data, csrf=csrf)[0] == 400, "Invalid Amex transaction ID accepted: " + path)
                    check(request(path, "POST", csrf=csrf)[0] == 400, "Missing Amex transaction ID accepted: " + path)
                for path in endpoints:
                    if re.match(r"php/(ins|upd|update_|dis|upload)", path):
                        check(request(path)[0] == 405, "Mutation allowed by GET: " + path)
                check(request("Logout.php")[0] == 405, "GET logout accepted")
                check(request("Logout.php", "POST")[0] == 403, "Logout without CSRF accepted")
                check(request("Logout.php", "POST", {"ba_csrf": csrf})[0] == 303, "Logout failed")
                cookie = authenticated
                check(request("php/auth_probe.php")[0] == 401, "Old cookie survives logout")

                def login(next_page="Homepage.php"):
                    _, _, body = request("Login.php")
                    return request("Login.php", "POST", {"username": "testuser", "password": PASSWORD, "ba_csrf": token(body), "next": next_page})
                status, headers, _ = login("https://example.invalid/")
                check(status == 303 and headers["location"] == BASE + "Homepage.php", "Open redirect")
                session = state / "sessions" / ("sess_" + cookie)
                raw = session.read_text()
                changed, count = re.subn(r's:4:"last";i:\d+;', f's:4:"last";i:{int(time.time()) - 1801};', raw)
                check(count == 1, "Could not simulate idle expiration")
                session.write_text(changed)
                check(request("php/auth_probe.php")[0] == 401, "Idle timeout missing")
                check(login()[0] == 303, "Re-login failed")
                session = state / "sessions" / ("sess_" + cookie)
                changed, count = re.subn(r's:7:"created";i:\d+;', f's:7:"created";i:{int(time.time()) - 43201};', session.read_text())
                check(count == 1, "Could not simulate absolute expiration")
                session.write_text(changed)
                check(request("php/auth_probe.php")[0] == 401, "Absolute timeout missing")
                check(login()[0] == 303, "Re-login after expiration failed")
                new_hash = subprocess.check_output(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", "Other-synthetic-password"], text=True)
                cfg.write_text(json.dumps({"username": "testuser", "password_hash": new_hash}), encoding="utf-8")
                check(request("php/auth_probe.php")[0] == 401, "Credential rotation does not invalidate sessions")
                for _ in range(5):
                    _, _, body = request("Login.php")
                    check(request("Login.php", "POST", {"username": "testuser", "password": "wrong", "ba_csrf": token(body)})[0] == 401, "Unexpected throttle result")
                _, _, body = request("Login.php")
                check(request("Login.php", "POST", {"username": "testuser", "password": "Other-synthetic-password", "ba_csrf": token(body)})[0] == 429, "Persistent throttle missing")
                print(f"HTTP authentication: OK ({len(PAGES)} pages, {len(endpoints)-1} actual endpoints, {len(internal)} internal scripts, login/logout, CSRF, expiry, rotation, throttle)")
            except Exception:
                output.flush()
                print(log.read_text()[-5000:])
                raise
            finally:
                server.terminate()
                try:
                    server.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    server.kill()
                    server.wait()

if __name__ == "__main__":
    run()
