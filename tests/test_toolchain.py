import shutil
import subprocess
from pathlib import Path

import pytest

ROOT = Path(__file__).resolve().parents[1]


def run(command):
    return subprocess.run(command, cwd=ROOT, capture_output=True, text=True, check=False)


def test_php_source_syntax():
    php = shutil.which("php")
    if not php:
        pytest.skip("PHP CLI chưa được cài trên máy kiểm thử.")
    failures = []
    for path in (ROOT / "web_pos").rglob("*.php"):
        if path.name in {"local.php"}:
            continue
        result = run([php, "-l", str(path)])
        if result.returncode:
            failures.append(f"{path.relative_to(ROOT)}: {result.stdout} {result.stderr}")
    assert not failures, "\n".join(failures)


def test_javascript_source_syntax():
    node = shutil.which("node")
    if not node:
        pytest.skip("Node.js chưa được cài trên máy kiểm thử.")
    for relative in ["web_pos/public/js/pos.js", "web_pos/public/js/order-manage.js"]:
        result = run([node, "--check", relative])
        assert result.returncode == 0, result.stdout + result.stderr
