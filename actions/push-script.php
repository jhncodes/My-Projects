<?php

declare (strict_types=1);
// Retired worker URL: replace existing registrations without loading any provider SDK.
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');
header('Service-Worker-Allowed: /');
readfile(dirname(__DIR__) . '/assets/js/push-worker.js');
