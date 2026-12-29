"""Quét nhanh tệp mã nguồn công khai; chỉ in vị trí/nhóm dấu hiệu, không in giá trị."""
import re, sys
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
patterns={
 'private-key':re.compile(r'-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----'),
 'github-token':re.compile(r'\b(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,})\b'),
 'aws-key-id':re.compile(r'\bAKIA[0-9A-Z]{16}\b'),
 'literal-secret':re.compile(r'''(?i)["']?(?:AI_API_KEY|SMTP_PASS|DB_PASS(?:WORD)?|API_SECRET|SECRET_KEY)["']?\s*(?:=>|=|:)\s*["']([^"'\r\n]{8,})["']''')
}
placeholder=re.compile(r'(?i)(replace|change_me|example|your[_ -]|placeholder|demo|dummy|<|\$|os\.getenv|env\()')
local_values=set()
for path in [ROOT/'ai_module/.env',ROOT/'web_pos/config/local.php']:
 if path.is_file():
  for m in re.finditer(r'''(?im)^\s*["']?(?:AI_API_KEY|DB_PASSWORD|DB_PASS|SMTP_PASS)["']?\s*(?:=>|=)\s*["']?([^"'\r\n,]+)''',path.read_text(encoding='utf-8',errors='ignore')):
   val=m.group(1).strip()
   if len(val)>=8 and not placeholder.search(val):local_values.add(val)
files=[]; findings=[]
for path in ROOT.rglob('*'):
 if not path.is_file():continue
 rel=path.relative_to(ROOT)
 if any(x in {'.git','.venv','__pycache__','uploads','docs'} for x in rel.parts):continue
 if path.name in {'.env','local.php'} or path.suffix not in {'.php','.py','.js','.css','.json','.yml','.yaml','.md','.bat','.sql','.example','.cjs'}:continue
 if path.suffix=='.sql' and (rel.parts[0]=='database' and path.name not in {'schema.sql','MIGRATION_RESERVATION_CANCEL_REQUESTS.sql'}):continue
 if path.name=='scan_secrets.py':continue
 files.append(path)
 for i,line in enumerate(path.read_text(encoding='utf-8',errors='ignore').splitlines(),1):
  for name,pat in patterns.items():
   for hit in pat.finditer(line):
    if name=='literal-secret' and placeholder.search(hit.group(1)):continue
    findings.append((str(rel),i,name))
  if any(v in line for v in local_values):findings.append((str(rel),i,'matches-local-secret'))
print('File scope:',len(files))
for f,i,kind in sorted(set(findings)):print(f'{f}:{i}: {kind}')
print('Findings:',len(set(findings)))
print('Scope excludes local configuration, uploads, private dumps, docs and Git history; this is not a full secret audit.')
sys.exit(bool(findings))
