"""Run HTTP/browser fixtures on a disposable CI MariaDB schema."""
import atexit
import os
from pathlib import Path
import secrets
import subprocess
import time
import urllib.request

root = Path(__file__).resolve().parents[2]
out = root / "coverage-results"
if os.environ.get("POS_COVERAGE_DB") != "pos_coverage_test":
    raise SystemExit("Refusing to run outside disposable CI schema")
if (root / "web_pos/config/local.php").exists():
    raise SystemExit("Refusing to use local configuration")
out.mkdir(exist_ok=True)
url = "http://127.0.0.1:8765"
env = {**os.environ, "DB_NAME": "pos_coverage_test", "DB_HOST": "127.0.0.1",
       "DB_USER": "root", "DB_PASS": "", "APP_ENV": "test", "BASE_URL": url,
       "POS_TEST_PASSWORD": secrets.token_urlsafe(32), "POS_BASE_URL": url,
       "POS_COVERAGE_HTTP_DIR": str(out), "AI_API_URL": "http://127.0.0.1:1",
       "AI_API_KEY": "", "SMTP_USER": "", "SMTP_PASS": "", "XDEBUG_MODE": "coverage"}
# Ephemeral shift authentication for the disposable server; never overwrite local config.
fixture_config = root / "web_pos/config/local.php"
with fixture_config.open("x", encoding="utf-8") as fp:
    fp.write("<?php return ['SHIFT_PASSWORDS'=>array_fill_keys(['morning','afternoon','night'],getenv('POS_TEST_PASSWORD'))];\n")
atexit.register(lambda: fixture_config.unlink(missing_ok=True))
env.pop("SHIFT_PASSWORDS", None)
subprocess.run(["php", str(root / "tests/coverage/web_seed.php")], env=env, check=True)
with (out / "web-server.log").open("w", encoding="utf-8") as server_log:
    server = subprocess.Popen(
        ["php", "-S", "127.0.0.1:8765", "-t", str(root / "web_pos/public"),
         str(root / "tests/coverage/web_router.php")],
        cwd=root / "web_pos/public", env=env, stdout=server_log, stderr=subprocess.STDOUT)
    try:
        for attempt in range(40):
            if server.poll() is not None:
                raise RuntimeError("PHP test server failed to start")
            try:
                with urllib.request.urlopen(url + "/auth/login", timeout=10) as response:
                    if response.status == 200:
                        break
            except OSError:
                time.sleep(0.5)
        else:
            raise RuntimeError("PHP test server not ready")
        with (out / "browser-tests.txt").open("w", encoding="utf-8") as logfile:
            result = subprocess.run(["node", str(root / "tests/coverage/browser.cjs")],
                                    cwd=root, env=env, stdout=logfile, stderr=subprocess.STDOUT,
                                    timeout=900)
        print((out / "browser-tests.txt").read_text(encoding="utf-8"))
        raise SystemExit(result.returncode)
    finally:
        server.terminate()
        try:
            server.wait(timeout=15)
        except subprocess.TimeoutExpired:
            server.kill()
            server.wait()
