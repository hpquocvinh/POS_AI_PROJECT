<?php
require __DIR__.'/../web_pos/app/Helpers/ReportExport.php';
// CLI fixture to open in Excel; no business database required.
ReportExport::send('Bao_Cao_Mau','Báo cáo dữ liệu mẫu',['Mã','Ký tự','Số lượng'],[['001','=2+2',123.5],['002','Tiếng Việt',0]],[2]);
