<?php

declare (strict_types=1);
// Copy to settings.php for deployment. Never commit production credentials.
return ['app' => ['name' => 'CampusTrack', 'mode' => 'production', 'debug' => false, 'url' => 'http://127.0.0.1', 'timezone' => 'Asia/Taipei'], 'database' => ['host' => '127.0.0.1', 'port' => 3306, 'database' => 'rfid_attendance', 'username' => 'rfid_app', 'password' => '', 'charset' => 'utf8mb4'], 'services' => ['push_key_file' => dirname(__DIR__) . '/storage/private/web-push-vapid.json', 'push_allowed_hosts' => 'ntfy.sh', 'sms_credential_file' => dirname(__DIR__) . '/storage/private/philsms-default.json', 'sms_encryption_key' => '', 'sms_api_url' => 'https://dashboard.philsms.com/api/v3/', 'holiday_api_url' => 'https://philippineholidayapi.onrender.com', 'analytics_enabled' => true]];
