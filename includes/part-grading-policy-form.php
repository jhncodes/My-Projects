<?php

declare (strict_types=1);
$gSettings = $viewGradingSettings;
?>
<form method="post" class="stack grading-policy-form" data-grading-policy-form data-no-ajax data-endpoint="<?php 
echo e(url('/grades.php'));
?>">
    <?php 
echo $csrfField;
?><input type="hidden" name="action" value="update_grading_settings">
    <p class="campus-policy-note">Applies to every class and role. Disabled periods are excluded from new grade calculations. Existing scores and finalized records are preserved.</p>
    <div class="grading-policy-grid">
        <?php 
foreach (['prelim' => ['Prelims', 'Early-period evaluation'], 'midterm' => ['Midterms', 'Mid-period evaluation'], 'final' => ['Endterms', 'End-of-period evaluation']] as $term => [$label, $description]) {
    $enabled = (bool) $gSettings['has_' . $term];
    ?>
        <fieldset class="grading-term-card <?php 
    echo $enabled ? 'is-enabled' : 'is-disabled';
    ?>" data-term-card="<?php 
    echo e($term);
    ?>">
            <legend class="sr-only"><?php 
    echo e($label);
    ?></legend>
            <div class="grading-term-heading"><strong><?php 
    echo e($label);
    ?></strong><label class="grading-term-switch"><input type="checkbox" role="switch" name="has_<?php 
    echo e($term);
    ?>" value="1" data-term-toggle="<?php 
    echo e($term);
    ?>" aria-label="Enable <?php 
    echo e($label);
    ?> university-wide" <?php 
    echo $enabled ? 'checked' : '';
    ?>><span aria-hidden="true"></span></label></div>
            <p class="muted"><?php 
    echo e($description);
    ?></p>
            <span class="grading-term-state" data-term-toggle-label="<?php 
    echo e($term);
    ?>"><?php 
    echo $enabled ? 'Enabled' : 'Disabled';
    ?></span>
            <label class="field"><span><?php 
    echo e($label);
    ?> weight (%)</span><input type="number" name="<?php 
    echo e($term);
    ?>_weight" data-term-weight="<?php 
    echo e($term);
    ?>" min="0.01" max="100" step="0.01" value="<?php 
    echo e($gSettings[$term . '_weight']);
    ?>" <?php 
    echo $enabled ? 'required' : 'disabled';
    ?>></label>
        </fieldset>
        <?php 
}
?>
    </div>
    <div class="grading-policy-formula"><span class="eyebrow">Overall grade calculation</span><strong data-grading-formula-preview></strong><span data-grading-weight-sum></span><span class="muted" data-grading-weight-status aria-live="polite"></span></div>
    <div class="grading-policy-footer"><label class="field"><span>Passing score (%)</span><input type="number" name="passing_grade" min="0" max="100" step="0.01" value="<?php 
echo e($gSettings['passing_grade']);
?>" required></label><button type="submit" class="button button-primary" data-save-grading-policy>Save grading rules</button></div>
    <p class="ajax-form-feedback" data-grading-policy-feedback aria-live="polite"></p>
</form>






