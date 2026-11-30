<?php

declare (strict_types=1);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Access denied · <?php 
echo e($viewApp['name'] ?? 'CampusTrack');
?></title>
    <link rel="icon" href="<?php 
echo e(url('/assets/branding/favicons/favicon.ico'));
?>" sizes="any">
    <link rel="stylesheet" href="<?php 
echo e(url('/assets/css/app.css'));
?>">
</head>
<body class="auth-shell">
    <main class="auth-wrap">
        <div class="auth-card">
            <p class="eyebrow">403</p>
            <h1>Access denied</h1>
            <p>You do not have permission to open this page.</p>
            <a class="button button-primary" href="<?php 
echo e(url('/'));
?>">Return to dashboard</a>
        </div>
    </main>
</body>
</html>






