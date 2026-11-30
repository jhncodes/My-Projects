<?php

declare (strict_types=1);
?>
<div class="auth-card">
    <div class="auth-brand">
        <img class="auth-brand-icon auth-brand-icon-light" src="<?php 
echo e(url('/assets/branding/marks/png/campustrack-icon-light.png'));
?>" alt="">
        <img class="auth-brand-icon auth-brand-icon-dark" src="<?php 
echo e(url('/assets/branding/marks/png/campustrack-icon-dark.png'));
?>" alt="">
        <div>
            <p class="eyebrow">Campus portal</p>
            <h1>CampusTrack</h1>
        </div>
    </div>

    <div class="auth-copy">
        <h2>Welcome back</h2>
        <p>Sign in with your school ID or institutional email.</p>
    </div>

    <?php 
if ($error) {
    ?>
        <div class="alert alert-danger" role="alert"><?php 
    echo e($error);
    ?></div>
    <?php 
}
?>

    <form method="post" class="stack-lg">
        <?php 
echo $csrfField;
?>
        <label class="field">
            <span>School ID or email</span>
            <input type="text" name="identifier" value="<?php 
echo e($identifier);
?>" autocomplete="username" required autofocus>
        </label>
        <label class="field">
            <span>Password</span>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button class="button button-primary button-block" type="submit">Sign in</button>
    </form>

    <?php 
if ($viewApp['mode'] !== 'production') {
    ?>
        <div class="demo-note">
            <strong>Demo administrator</strong>
            <span>ADMIN-001 / Password123!</span>
        </div>
    <?php 
}
?>
</div>






