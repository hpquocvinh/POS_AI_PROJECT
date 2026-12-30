"""Thực thi từng PHP fixture, giữ log và độ phủ; lỗi trả mã khác 0."""
import os, pathlib, subprocess, sys, zipfile
root=pathlib.Path(__file__).resolve().parents[2]
out=root/'coverage-results'
out.mkdir(exist_ok=True)
fixtures=sorted((root/'tests').glob('verify_*.php')) + [root/'tests/coverage/database.php']
failed=False
for path in fixtures:
    env={**os.environ,'XDEBUG_MODE':'coverage','POS_COVERAGE_OUTPUT':str(out/(path.stem+'.cov.php'))}
    result=subprocess.run(['php','-d','auto_prepend_file='+str(root/'tests/coverage/php_prepend.php'),str(path)],cwd=root,env=env,capture_output=True)
    (out/(path.stem+'.stderr.txt')).write_bytes(result.stderr)
    if path.stem=='verify_report_export':
        report=out/'export-fixture.xlsx';report.write_bytes(result.stdout)
        try:
            with zipfile.ZipFile(report) as z: assert z.testzip() is None
        except Exception: failed=True
    else:
        (out/(path.stem+'.txt')).write_bytes(result.stdout); print(result.stdout.decode(errors='replace'))
    print(path.name, 'exit=',result.returncode, flush=True)
    failed|=result.returncode!=0
    if not (out/(path.stem+'.cov.php')).is_file(): failed=True
merge=subprocess.run(['php',str(root/'tests/coverage/php_merge.php'),str(out)],cwd=root)
sys.exit(int(failed or merge.returncode!=0))
