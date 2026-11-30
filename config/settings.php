<?php
declare(strict_types=1);
return array (
  'app' => 
  array (
    'name' => 'CampusTrack',
    'mode' => 'production',
    'debug' => false,
    'url' => 'https://jsmkj.space',
    'timezone' => 'Asia/Taipei',
  ),
  'database' => 
  array (
    'host' => 'localhost',
    'port' => 3306,
    'database' => 'u847001018_rfid_db',
    'username' => 'u847001018_rfid_user',
    'password' => 'Rf!d_Pass123',
    'charset' => 'utf8mb4',
  ),
  'services' => 
  array (
    'push_key_file' => '/home/u847001018/domains/jsmkj.space/public_html/storage/private/web-push-vapid.json',
    'push_allowed_hosts' => 'ntfy.sh',
    'sms_credential_file' => '/home/u847001018/domains/jsmkj.space/public_html/storage/private/philsms-default.json',
    'sms_encryption_key' => 'vqbvFs6Z090/jbEevybReWOvgWTfnPlzBUpKK+IICt0=',
    'sms_api_url' => 'https://dashboard.philsms.com/api/v3/',
    'holiday_api_url' => 'https://philippineholidayapi.onrender.com',
    'analytics_enabled' => true,
  ),
);
