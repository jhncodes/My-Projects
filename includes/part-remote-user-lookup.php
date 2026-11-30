<?php

declare (strict_types=1);
$lookupName = $lookupName ?? 'user_id';
$lookupLabel = $lookupLabel ?? 'Student';
$lookupPlaceholder = $lookupPlaceholder ?? 'Type a school ID or name';
$lookupContext = $lookupContext ?? 'users';
$lookupParentName = $lookupParentName ?? '';
$lookupSectionName = $lookupSectionName ?? '';
$lookupRequired = $lookupRequired ?? true;
$initialId = isset($lookupInitialId) ? (int) $lookupInitialId : (int) ($viewInput['recipient_id'] ?? $viewInput['recipient_user_id'] ?? $viewInput['user_id'] ?? 0);
$initialLabel = $lookupInitialText ?? $lookupInitialLabels[$initialId] ?? '';
?>
<div class="remote-user-lookup"
     data-remote-user-lookup
     data-endpoint="<?php 
echo e(url('/lookups/users.php'));
?>"
     data-context="<?php 
echo e($lookupContext);
?>"
     data-parent-name="<?php 
echo e($lookupParentName);
?>"
     data-section-name="<?php 
echo e($lookupSectionName);
?>"
     data-optional="<?php 
echo $lookupRequired ? '0' : '1';
?>">
    <label class="field">
        <span><?php 
echo e($lookupLabel);
?></span>
        <span class="lookup-input-shell">
            <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5"/><path d="m13 13 4 4"/></svg>
            <input type="search" data-remote-user-input placeholder="<?php 
echo e($lookupPlaceholder);
?>" value="<?php 
echo e($initialLabel);
?>" autocomplete="off" <?php 
echo $lookupRequired ? 'required' : '';
?>>
        </span>
    </label>
    <input type="hidden" name="<?php 
echo e($lookupName);
?>" data-remote-user-id value="<?php 
echo $initialId > 0 ? e((string) $initialId) : '';
?>">
    <div class="remote-user-results" data-remote-user-results hidden></div>
    <div class="remote-user-footer" data-remote-user-footer hidden>
        <button type="button" class="button button-small button-secondary" data-lookup-page="previous">Previous</button>
        <span class="muted" data-lookup-page-info></span>
        <button type="button" class="button button-small button-secondary" data-lookup-page="next">Next</button>
    </div>
    <p class="field-help" data-remote-user-status aria-live="polite">Type at least 2 characters to search. Results load 20 at a time.</p>
</div>






