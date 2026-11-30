<?php

declare (strict_types=1);
?>
<div class="card"><h1>Event unavailable</h1><p>This event may have been removed or is outside your permitted event audience.</p><a class="button button-secondary" href="<?php 
echo e(url(display_uses_admin_area($viewAccess) ? '/admin/?page=events' : '/index/?page=events'));
?>">Back to events</a></div>






