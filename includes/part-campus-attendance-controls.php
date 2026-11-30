<?php

declare(strict_types=1);
$campusPolicyFields = [
    ['name' => 'early_check_in_minutes', 'label' => 'Early check-in', 'min' => 0, 'max' => 60, 'default' => 10, 'unit' => 'minute', 'help' => 'Minutes before class starts. Scanning opens once the previous class is finalized.'],
    ['name' => 'grace_period_minutes', 'label' => 'Present grace period', 'min' => 0, 'max' => 120, 'default' => 15, 'unit' => 'minute', 'help' => 'Minutes after class starts during which a scan is marked Present.'],
    ['name' => 'absent_after_minutes', 'label' => 'Mark absent at', 'min' => 1, 'max' => 240, 'default' => 30, 'unit' => 'minute', 'help' => 'Minutes after class starts when a scan is marked Absent. Earlier scans after the grace period are Late.'],
    ['name' => 'tardies_per_absence', 'label' => 'Tardies per absence', 'min' => 1, 'max' => 20, 'default' => 2, 'unit' => 'tardy', 'help' => 'Late marks converted into one absence equivalent.'],
];
?>
<div class="attendance-policy-controls campus-policy-dropdowns">
    <?php foreach ($campusPolicyFields as $campusPolicyField) {
        $campusPolicySelected = (int) ($settings[$campusPolicyField['name']] ?? $campusPolicyField['default']);
        ?>
        <label class="policy-range-field policy-select-field">
            <span><strong><?php echo e($campusPolicyField['label']); ?></strong></span>
            <select name="<?php echo e($campusPolicyField['name']); ?>" aria-label="<?php echo e($campusPolicyField['label']); ?>" data-policy-select data-no-search data-policy-min="<?php echo e($campusPolicyField['min']); ?>" data-policy-max="<?php echo e($campusPolicyField['max']); ?>" required>
                <?php for ($campusPolicyValue = $campusPolicyField['min']; $campusPolicyValue <= $campusPolicyField['max']; $campusPolicyValue++) {
                    $campusPolicyUnit = $campusPolicyField['unit'] === 'tardy' ? ($campusPolicyValue === 1 ? 'tardy' : 'tardies') : ($campusPolicyValue === 1 ? 'minute' : 'minutes');
                    ?>
                    <option value="<?php echo e($campusPolicyValue); ?>" <?php echo $campusPolicyValue === $campusPolicySelected ? 'selected' : ''; ?>><?php echo e($campusPolicyValue . ' ' . $campusPolicyUnit); ?></option>
                <?php } ?>
            </select>
            <small><?php echo e($campusPolicyField['help']); ?></small>
        </label>
    <?php } ?>
</div>
<?php unset($campusPolicyFields, $campusPolicyField, $campusPolicySelected, $campusPolicyValue, $campusPolicyUnit); ?>
