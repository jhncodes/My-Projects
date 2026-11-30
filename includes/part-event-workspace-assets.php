<?php

declare(strict_types=1);
?>
<link rel="stylesheet" href="<?php
                                echo e(url('/assets/css/events.css?v=' . filemtime(PUBLIC_PATH . '/assets/css/events.css')));
                                ?>">
<script src="<?php
                echo e(url('/assets/js/events.js?v=' . filemtime(PUBLIC_PATH . '/assets/js/events.js')));
                ?>" defer></script>