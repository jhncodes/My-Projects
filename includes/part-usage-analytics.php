<?php

declare (strict_types=1);
if (display_can($viewAccess, 'manage_reports') && display_preview_role($viewAccess) === null) {
    ?>
<details class="analytics-history" data-usage-report>
    <summary>Application usage and push delivery</summary>
    <p>Anonymous event totals for the last 30 days, stored by CampusTrack. These counts are not unique users. Push-service acceptance does not confirm that a person saw an alert.</p>
    <p role="status" data-usage-report-status>Open this section to load the summary.</p>
    <div class="table-scroll"><table><thead><tr><th>Platform</th><th>Event</th><th>Count</th></tr></thead><tbody data-usage-report-events></tbody></table></div>
    <p>Current notification queue totals across all dates:</p>
    <div class="table-scroll"><table><thead><tr><th>Channel</th><th>Status</th><th>Count</th></tr></thead><tbody data-usage-report-delivery></tbody></table></div>
</details>
<?php 
}
