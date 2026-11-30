<?php

declare (strict_types=1);
$sectionNavigation = $sectionNavigation ?? [];
$sectionNavigationLabel = $sectionNavigationLabel ?? 'Page sections';
?>
<aside class="section-navigation-panel" aria-label="<?php 
echo e($sectionNavigationLabel);
?>">
    <p class="section-navigation-kicker">On this page</p>
    <nav class="section-navigation-links">
        <?php 
foreach ($sectionNavigation as $index => $item) {
    ?>
            <a class="section-navigation-link <?php 
    echo $index === 0 ? 'is-active' : '';
    ?>"
               href="#<?php 
    echo e($item['id']);
    ?>"
               <?php 
    echo $index === 0 ? 'aria-current="location"' : '';
    ?>><?php 
    echo e($item['label']);
    ?></a>
        <?php 
}
?>
    </nav>
</aside>






