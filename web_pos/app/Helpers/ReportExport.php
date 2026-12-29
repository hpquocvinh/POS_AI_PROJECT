<?php
/** Lightweight OOXML report writer: explicit strings avoid formula injection and preserve leading zeros. */
final class ReportExport {
    private static function esc($v): string {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',(string)$v)??'', ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE,'UTF-8');
    }
    private static function column(int $i): string {
        $s=''; for ($i++;$i>0;$i=intdiv($i-1,26)) $s=chr(65+($i-1)%26).$s; return $s;
    }
    private static function zip(array $files): string {
        $body=''; $central=''; $offset=0;
        foreach ($files as $name=>$data) {
            $crc=crc32($data); $size=strlen($data); $n=strlen($name);
            $record=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,33,$crc,$size,$size,$n,0).$name.$data;
            $central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,33,$crc,$size,$size,$n,0,0,0,0,0,$offset).$name;
            $body.=$record; $offset+=strlen($record);
        }
        return $body.$central.pack('VvvvvVVv',0x06054b50,0,0,count($files),count($files),strlen($central),strlen($body),0);
    }
    public static function send(string $name,string $title,array $heads,array $rows,array $numberCols=[],bool $print=false): void {
        $name.= '_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));
        if ($print) {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="vi"><meta charset="utf-8"><title>'.self::esc($name).'</title><style>@page{size:A4 landscape;margin:10mm}body{font:11px/1.4 Arial,sans-serif;color:#172033;margin:20px}h1{font-size:22px;color:#312e81}table{width:100%;border-collapse:collapse}th,td{padding:5px;border:1px solid #d5dce7;overflow-wrap:anywhere}th{background:#eef2ff;print-color-adjust:exact}tr{break-inside:avoid}thead{display:table-header-group}button{padding:9px 16px;background:#4f46e5;color:white;border:0;border-radius:7px}@media print{button{display:none}body{margin:0}}</style><button onclick="window.print()">In / Lưu PDF</button><h1>'.self::esc($title).'</h1><p>SMART F&B POS · '.date('d/m/Y H:i:s').' · '.count($rows).' dòng</p><table><thead><tr>';
            foreach ($heads as $h) echo '<th>'.self::esc($h).'</th>'; echo '</tr></thead><tbody>';
            foreach ($rows as $r) { echo '<tr>';foreach($r as $v) echo '<td>'.self::esc($v).'</td>';echo '</tr>'; }
            echo '</tbody></table></html>'; exit;
        }
        $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $x='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $files=[
            '[Content_Types].xml'=>$x.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
            '_rels/.rels'=>$x.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml'=>$x.'<workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheets><sheet name="Bao cao" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels'=>$x.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml'=>$x.'<styleSheet xmlns="'.$ns.'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF4F46E5"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFill="1"><alignment wrapText="1" vertical="center"/></xf><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>'
        ];
        $widths=[]; foreach($heads as $i=>$h) $widths[$i]=max(16,min(44,strlen($h)+2));
        foreach(array_slice($rows,0,300) as $row) foreach($row as $i=>$v) $widths[$i]=max($widths[$i],min(44,strlen((string)$v)+2));
        $cols=''; foreach($widths as $i=>$w) $cols.='<col min="'.($i+1).'" max="'.($i+1).'" width="'.$w.'" customWidth="1"/>';
        $data=''; foreach(array_merge([[$title],['Ngày xuất: '.date('d/m/Y H:i:s').' | '.count($rows).' dòng'],$heads],$rows) as $r=>$row) {
            $ri=$r+1; $lines=1;
            foreach($row as $i=>$v) $lines=max($lines,(int)ceil(strlen((string)$v)/max(1,$widths[$i]??44)));
            $data.='<row r="'.$ri.'" ht="'.($r<3?30:min(120,max(21,16*$lines+5))).'" customHeight="1">';
            foreach($row as $i=>$v) {
                $ref=self::column($i).$ri;
                if($r>=3&&in_array($i,$numberCols,true)&&is_numeric($v)&&is_finite((float)$v)) $data.='<c r="'.$ref.'" s="2"><v>'.(float)$v.'</v></c>';
                else $data.='<c r="'.$ref.'" s="'.($r===2?1:0).'" t="inlineStr"><is><t xml:space="preserve">'.self::esc($v).'</t></is></c>';
            } $data.='</row>';
        }
        $last=self::column(count($heads)-1);
        $files['xl/worksheets/sheet1.xml']=$x.'<worksheet xmlns="'.$ns.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="3" topLeftCell="A4" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>'.$cols.'</cols><sheetData>'.$data.'</sheetData><autoFilter ref="A3:'.$last.(count($rows)+3).'"/><mergeCells count="2"><mergeCell ref="A1:'.$last.'1"/><mergeCell ref="A2:'.$last.'2"/></mergeCells></worksheet>';
        $bin=self::zip($files); header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$name.'.xlsx"');header('Content-Length: '.strlen($bin));echo $bin;exit;
    }
}
