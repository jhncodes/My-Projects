<?php

declare (strict_types=1);
if (!empty($viewedProfile) || isset($viewInput['user_id']) && (int) $viewInput['user_id'] > 0 || isset($viewInput['id']) && (int) $viewInput['id'] > 0) {
    require __DIR__ . '/member-directory-profile.php';
} else {
    ?>
<div class="section-navigation-page" data-section-navigation>
<header class="page-header"><div><p class="eyebrow">Account</p><h1>Profile</h1><p>Your identity, academic assignment, and RFID registration status.</p></div></header>
<div class="section-navigation-layout">
<?php 
    $sectionNavigationLabel = 'Profile page sections';
    $sectionNavigation = [['id' => 'portal-account-settings', 'label' => 'Account settings']];
    require __DIR__ . '/../includes/part-section-navigation.php';
    ?>
<div class="section-navigation-content"><section class="grid grid-2 section-scroll-target" id="portal-account-settings" data-section-target><article class="card"><h2>Profile details</h2><?php 
    if (!empty($user['profile_image_path'])) {
        ?><img class="profile-page-avatar" src="<?php 
        echo e(url($user['profile_image_path']));
        ?>" alt="<?php 
        echo e($user['first_name'] . ' ' . $user['last_name']);
        ?> profile picture"><?php 
    }
    ?><dl class="profile-list"><dt>Name</dt><dd><?php 
    echo e($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name']);
    ?></dd><dt>School ID</dt><dd><?php 
    echo e($user['school_id']);
    ?></dd><dt>Roles</dt><dd><?php 
    echo e($user['role_names_label'] ?? $user['role_name']);
    ?></dd><dt>Department</dt><dd><?php 
    echo e($user['department_name'] ?? '—');
    ?></dd><dt>Program</dt><dd><?php 
    echo e($user['program_name'] ?? '—');
    ?></dd><dt>Section</dt><dd><?php 
    echo e($user['section_name'] ?? '—');
    ?></dd><dt>RFID</dt><dd><?php 
    echo $rfid ? '<code>' . e($rfid['uid']) . '</code> · ' . e($rfid['status']) : 'Not registered';
    ?></dd></dl><form method="post" enctype="multipart/form-data" class="stack"><?php 
    echo $csrfField;
    ?><input type="hidden" name="action" value="update_profile"><label class="field"><span>Contact email</span><input type="email" name="email" value="<?php 
    echo e($user['email']);
    ?>" required></label><div class="field"><span>Profile visibility</span><label class="profile-visibility-toggle"><span><strong>Public profile</strong><small>Allow other students to open my profile. Teachers and other authorized campus roles retain access when this is off.</small></span><input type="hidden" name="profile_visibility" value="private"><input type="checkbox" name="profile_visibility" value="public" <?php 
    echo ($user['profile_visibility'] ?? 'public') === 'public' ? 'checked' : '';
    ?>><span class="profile-visibility-track" aria-hidden="true"></span></label><small class="field-help">Turning this off does not remove you from classes, attendance, grades, messaging, or other required campus functions.</small></div><?php 
    if (!display_has_role($viewAccess, 'Administrator')) {
        ?><label class="field"><span>New profile picture</span><input type="file" name="profile_image" accept="image/jpeg,image/png,image/webp"><small class="field-help">Optional JPG, PNG, or WebP image up to 2 MB.</small></label><?php 
    }
    ?><button class="button button-secondary">Update profile</button></form></article><article class="card"><h2>Change password</h2><form method="post" class="stack"><?php 
    echo $csrfField;
    ?><input type="hidden" name="action" value="change_password"><label class="field"><span>Current password</span><input type="password" name="current_password" required></label><label class="field"><span>New password</span><input type="password" name="new_password" minlength="8" required></label><label class="field"><span>Confirm new password</span><input type="password" name="confirm_password" minlength="8" required></label><button class="button button-primary">Change password</button></form></article></section></div>
</div></div>
<?php 
}
