"""Báo cáo độ phủ dòng theo ngôn ngữ; không thay giá trị thiếu bằng 0."""
import json, pathlib, xml.etree.ElementTree as ET, sys
root=pathlib.Path(__file__).resolve().parents[2]; out=root/'coverage-results'; out.mkdir(exist_ok=True)
def py():
    x=ET.parse(out/'python.xml').getroot()
    return int(x.attrib['lines-covered']),int(x.attrib['lines-valid'])
def php():
    x=ET.parse(out/'php.xml').getroot().find('project/metrics')
    return int(x.attrib['coveredstatements']),int(x.attrib['statements'])
def js():
    x=json.loads((out/'js/coverage-summary.json').read_text())['total']['lines']
    return x['covered'],x['total']
results={}; missing=False
for lang,fn in [('PHP',php),('JavaScript',js),('Python',py)]:
    try:
        c,n=fn()
        assert 0<=c<=n and n>0
        results[lang]={'covered':c,'total':n,'percent':round(100*c/n,2)}
    except Exception as exc:
        results[lang]={'covered':None,'total':None,'percent':None,'error':str(exc)};missing=True
if not missing:
    c=sum(v['covered'] for v in results.values());n=sum(v['total'] for v in results.values())
    results['Toàn dự án']={'covered':c,'total':n,'percent':round(100*c/n,2)}
else: results['Toàn dự án']={'covered':None,'total':None,'percent':None}
(out/'summary.json').write_text(json.dumps(results,ensure_ascii=False,indent=2),encoding='utf-8')
lines=['# Độ phủ mã nguồn dự án','','| Ngôn ngữ | Đã phủ | Tổng | Tỷ lệ |','|---|---:|---:|---:|']
for k,v in results.items():
    lines.append(f"| {k} | {v['covered'] if v['covered'] is not None else 'Chưa đo'} | {v['total'] if v['total'] is not None else 'Chưa đo'} | {str(v['percent'])+'%' if v['percent'] is not None else 'Chưa đo'} |")
lines += ['','Phạm vi: PHP app, config/config.php, public/index.php và bootstrap_admin; JavaScript public/js; Python ai_module/app. Bao gồm tệp chưa được thực thi. Không đo CSS, SQL, ảnh, thư viện ngoài, mã kiểm thử hay cấu hình bí mật. Các bộ đếm dòng/câu lệnh của ba công cụ được cộng theo trọng số số dòng/câu lệnh, không lấy trung bình phần trăm. Kết quả đo không đồng nghĩa toàn bộ nghiệp vụ được kiểm thử.']
(out/'summary.md').write_text('\n'.join(lines)+'\n',encoding='utf-8'); print('\n'.join(lines))
sys.exit(int(missing))
