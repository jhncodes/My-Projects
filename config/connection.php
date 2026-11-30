<?php

declare (strict_types=1);
return (require __DIR__ . (is_file(__DIR__ . '/settings.php') ? '/settings.php' : '/settings.example.php'))['database'];
