"""Chạy kiểm thử và ghi log theo từng lớp; lỗi/thiếu công cụ báo rõ."""
from pathlib import Path
import subprocess,sys,shutil,os,importlib.util
ROOT=Path(__file__).resolve().parents[1]
os.chdir(ROOT)
failed=False
def run(args):
    global failed
    print('\n>',*args,flush=True)
    r=subprocess.run(args,cwd=ROOT)
    failed|=r.returncode!=0
    return r.returncode
run([sys.executable,'-m','unittest','discover','-s','tests','-p','test_*.py','-v'])
env=os.environ.copy();env['PYTHONPATH']=str(ROOT/'ai_module')+os.pathsep+env.get('PYTHONPATH','')
if importlib.util.find_spec('coverage'):
    p=subprocess.run([sys.executable,'-m','coverage','run','--source=app','-m','unittest','discover','-s','ai_module/tests','-v'],env=env,cwd=ROOT)
    failed|=p.returncode!=0
    if p.returncode==0:
        run([sys.executable,'-m','coverage','report','-m'])
        run([sys.executable,'-m','coverage','xml'])
else:
    print('SKIP coverage: install tests/requirements-dev.txt')
    p=subprocess.run([sys.executable,'-m','unittest','discover','-s','ai_module/tests','-v'],env=env,cwd=ROOT)
    failed|=p.returncode!=0
if shutil.which('php'):
    for file in sorted((ROOT/'web_pos').rglob('*.php')):
        if file.name=='local.php': continue
        run(['php','-l',str(file)])
    run(['php','tests/verify_policy.php'])
    run(['php','tests/verify_branch_context.php'])
    run(['php','tests/verify_staff_model.php'])
    import tempfile, zipfile, xml.etree.ElementTree as ET
    with tempfile.TemporaryDirectory() as tmp:
        fixture=Path(tmp)/'report.xlsx'
        with fixture.open('wb') as dst:
            result=subprocess.run(['php','tests/verify_report_export.php'],stdout=dst,cwd=ROOT)
        try:
            assert result.returncode==0
            with zipfile.ZipFile(fixture) as z:
                assert z.testzip() is None
                for name in z.namelist(): ET.fromstring(z.read(name))
                xml=ET.fromstring(z.read('xl/worksheets/sheet1.xml')); ns={'s':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
                assert xml.find(".//s:c[@r='A4']/s:is/s:t",ns).text=='001'
                assert xml.find(".//s:c[@r='B4']/s:is/s:t",ns).text=='=2+2'
                assert xml.find(".//s:c[@r='C4']/s:v",ns).text=='123.5'
            print('PASS PHP Excel export fixture')
        except Exception as e:
            print('FAIL PHP Excel export fixture:',e);failed=True
else: print('SKIP PHP lint/policy runtime: PHP CLI unavailable')
if shutil.which('node'):
    for file in sorted((ROOT/'web_pos/public/js').glob('*.js')):run(['node','--check',str(file)])
    for file in sorted((ROOT/'tests').glob('verify_*.cjs')):run(['node',str(file)])
else: print('SKIP JS: Node unavailable')
sys.exit(int(failed))
