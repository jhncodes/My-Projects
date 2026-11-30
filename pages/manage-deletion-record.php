<?php

declare (strict_types=1);
?>
<section class="page-header">
    <div>
        <p class="eyebrow">Deletion dependency</p>
        <h1><?php 
echo e($record['title'] ?? 'Linked record unavailable');
?></h1>
        <p><?php 
echo e($record['subtitle'] ?? 'This linked record cannot be opened.');
?></p>
    </div>
    <button type="button" class="button button-secondary" onclick="window.close()">Close tab</button>
</section>

<?php 
if (isset($error)) {
    ?>
    <div class="alert alert-danger" role="alert"><?php 
    echo e($error);
    ?></div>
<?php 
} else {
    ?>
    <section class="card stack deletion-record-view">
        <div>
            <p class="eyebrow">Why this is listed</p>
            <p><?php 
    echo e($record['explanation']);
    ?></p>
        </div>
        <dl class="deletion-record-details">
            <?php 
    foreach ($record['details'] as $label => $value) {
        ?>
                <div>
                    <dt><?php 
        echo e((string) $label);
        ?></dt>
                    <dd><?php 
        echo $value === null || $value === '' ? '—' : nl2br(e((string) $value));
        ?></dd>
                </div>
            <?php 
    }
    ?>
        </dl>
    </section>
<?php 
}
