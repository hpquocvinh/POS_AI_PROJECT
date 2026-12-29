<?php
// Sao chép file này thành local.php và tự điền thông tin trên máy triển khai.
// Không commit hoặc gửi local.php vì file có thể chứa mật khẩu thật.
return [
    'APP_ENV' => 'local',
    'DB_HOST' => 'localhost',
    'DB_USER' => 'root',
    'DB_PASS' => '',
    'DB_NAME' => 'pos_ai_db',
    'BASE_URL' => 'http://localhost/POS_AI_PROJECT/web_pos/public',
    'SMTP_USER' => '',
    'SMTP_PASS' => '',
    'SMTP_FROM_NAME' => 'SMART F&B COFFEE & TEA',
    'AI_API_URL' => 'http://127.0.0.1:8000',
    'AI_API_KEY' => 'REPLACE_WITH_A_RANDOM_SECRET',
    // Đặt mật khẩu ca thật trong local.php (không commit file local.php).
    'SHIFT_PASSWORDS' => [
        'morning' => 'CHANGE_ME_MORNING',
        'afternoon' => 'CHANGE_ME_AFTERNOON',
        'night' => 'CHANGE_ME_NIGHT',
    ],
];
