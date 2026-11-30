<?php

declare (strict_types=1);
if (!display_can_manage_sms_settings($viewAccess)) {
    return;
}
?>
<section id="settings-sms" class="card sms-settings section-scroll-target" data-section-target data-sms-settings data-endpoint="<?php 
echo e(url('/api/attendance-sms.php'));
?>">
    <div class="section-heading"><div><p class="eyebrow">Attendance communication</p><h2>SMS settings</h2><p class="muted">Configure PhilSMS and the messages available to authorized roles.</p></div><span class="status-label" data-sms-config-state>Loading…</span></div>
    <form data-sms-settings-form data-no-page-loader>
        <?php 
echo $csrfField;
?>
        <div class="form-grid">
            <label class="field"><span>PhilSMS API token</span><input type="password" name="api_token" autocomplete="new-password" maxlength="1000" placeholder="Enter a token or leave blank to keep it"><small class="field-help">The saved token is encrypted and never displayed.</small></label>
            <label class="field"><span>Sender ID</span><input name="sender_id" value="PhilSMS" readonly aria-describedby="sms-sender-help"><small id="sms-sender-help" class="field-help">Fixed to PhilSMS, the sender authorized for this account.</small></label>
            <label class="field"><span>Absence equivalent threshold</span><input type="number" name="absence_threshold" min="1" max="100" value="4" required><small class="field-help">Includes converted tardiness across lecture and lab.</small></label>
            <div class="field"><span>Sending</span><label class="event-setting-row"><input type="checkbox" name="enabled" value="1">Enable reviewed SMS sending</label></div>
        </div>
        <div class="sms-template-grid">
            <?php 
foreach (['threshold_template' => 'Attendance threshold message', 'dropped_template' => 'Dropped subject message'] as $field => $title) {
    ?>
                <div class="field sms-template-editor" data-sms-template-editor data-sms-footer="<?php 
    echo e($smsFooter);
    ?>">
                    <label for="sms-<?php 
    echo e($field);
    ?>"><?php 
    echo e($title);
    ?></label>
                    <p id="sms-<?php 
    echo e($field);
    ?>-help" class="field-help">Click or drag a detail into your message. Details stay together as chips and fill in automatically for each student.</p>
                    <div class="sms-detail-chips" role="group" aria-label="Insert details into <?php 
    echo e(strtolower($title));
    ?>">
                        <?php 
    foreach ($smsTemplateDetails as $key => $label) {
        ?>
                            <?php 
        if ($field === 'dropped_template' && $key === 'attendance_context') {
            continue;
        }
        ?>
                            <button type="button" class="sms-detail-chip" draggable="true" data-sms-detail="<?php 
        echo e($key);
        ?>" aria-controls="sms-<?php 
        echo e($field);
        ?>" aria-label="Insert <?php 
        echo e($label);
        ?>"><?php 
        echo e($label);
        ?></button>
                        <?php 
    }
    ?>
                    </div>
                    <textarea id="sms-<?php 
    echo e($field);
    ?>" name="<?php 
    echo e($field);
    ?>" rows="6" maxlength="1500" required aria-describedby="sms-<?php 
    echo e($field);
    ?>-help sms-<?php 
    echo e($field);
    ?>-feedback"></textarea>
                    <p id="sms-<?php 
    echo e($field);
    ?>-feedback" class="field-help sms-detail-feedback" data-sms-detail-feedback role="status" aria-live="polite"></p>
                    <details class="sms-template-example">
                        <summary>Example preview</summary>
                        <p class="field-help">Sample details only. Review the actual recipients and message before sending.</p>
                        <p class="sms-message-preview" data-sms-template-preview></p>
                    </details>
                </div>
            <?php 
}
?>
        </div>
        <div class="sms-settings-actions"><button type="submit" class="button button-primary">Save SMS settings</button><button type="button" class="button button-secondary" data-sms-test>Test saved connection & balance</button><span data-sms-balance></span></div>
        <p class="field-help" data-sms-settings-status role="status"></p>
        <div class="sms-test-panel" data-sms-test-panel>
            <div class="section-heading"><div><h3>Send a test message</h3><p class="muted">Verify delivery to an administrator's phone. This does not enable routine attendance notices.</p></div></div>
            <div class="sms-test-fields">
                <label class="field"><span>Test recipient</span><div class="phone-input"><img src="<?php 
echo e(url('/assets/images/flag-ph.svg'));
?>" width="24" height="16" alt="Philippines"><span>+63</span><input type="tel" name="test_phone_number" inputmode="tel" autocomplete="tel-national" maxlength="30" placeholder="956 847 3907" aria-describedby="sms-test-phone-help" data-sms-test-phone></div><small id="sms-test-phone-help" class="field-help">Paste a local or +63 Philippine mobile number.</small></label>
                <label class="field"><span>Test message</span><textarea name="test_message" rows="4" maxlength="1500" aria-describedby="sms-test-message-help"></textarea><small id="sms-test-message-help" class="field-help">Keep the automated-message footer. Save settings to remember your test recipient and message.</small></label>
            </div>
            <div class="sms-settings-actions"><span class="field-help" data-sms-test-hint></span><button type="button" class="button button-primary" data-sms-test-review disabled>Review test message</button></div>
            <p class="field-help" data-sms-test-status role="status" aria-live="polite"></p>
            <details class="sms-test-history"><summary>Recent test messages</summary><div data-sms-test-history></div></details>
        </div>
    </form>
    <dialog class="sms-test-dialog" data-sms-test-dialog aria-labelledby="sms-test-dialog-title">
        <div class="sms-test-dialog-heading"><h3 id="sms-test-dialog-title">Review test message</h3><button type="button" class="button button-ghost" data-sms-test-close aria-label="Close test message review">Close</button></div>
        <div data-sms-test-preview></div>
        <p class="field-help" data-sms-test-dialog-status role="status" aria-live="polite"></p>
        <div class="sms-review-actions"><button type="button" class="button button-secondary" data-sms-test-close>Cancel</button><button type="button" class="button button-primary" data-sms-test-confirm disabled>Send test message</button></div>
    </dialog>
</section>






