<?php

declare (strict_types=1);
if ($complianceTab === 'classes') {
    ?><section class="card section-scroll-target" id="compliance-class-attendance" data-section-target>
                <h2>Class attendance summary</h2>
                <div class="table-wrap"><table><thead><tr><th>Course</th><th>Section</th><th>Status</th><th>Total</th></tr></thead><tbody><?php 
    if (!$attendanceSummary) {
        ?><tr><td colspan="4" class="empty-table-cell">No attendance records are available.</td></tr><?php 
    }
    ?>
                    <?php 
    foreach ($attendanceSummary as $row) {
        ?><tr><td><?php 
        echo e($row['course_code']);
        ?></td><td><?php 
        echo e($row['section_name']);
        ?></td><td><span class="badge badge-<?php 
        echo e(strtolower($row['status']));
        ?>"><?php 
        echo e($row['status']);
        ?></span></td><td><?php 
        echo e($row['total']);
        ?></td></tr><?php 
    }
    ?>
                </tbody></table></div>
            </section><?php 
}
?>

<?php 
if ($complianceTab === 'events') {
    ?><section class="card section section-scroll-target" id="compliance-event-attendance" data-section-target>
                <h2>Event attendance summary</h2>
                <div class="table-wrap"><table><thead><tr><th>Event</th><th>Date</th><th>Status</th><th>Total</th></tr></thead><tbody><?php 
    if (!$eventSummary) {
        ?><tr><td colspan="4" class="empty-table-cell">No attendance records are available.</td></tr><?php 
    }
    ?>
                    <?php 
    foreach ($eventSummary as $row) {
        ?><tr><td><?php 
        echo e($row['title']);
        ?></td><td><?php 
        echo e($row['event_date']);
        ?></td><td><span class="badge badge-<?php 
        echo e(strtolower($row['status']));
        ?>"><?php 
        echo e($row['status']);
        ?></span></td><td><?php 
        echo e($row['total']);
        ?></td></tr><?php 
    }
    ?>
                </tbody></table></div>
            </section><?php 
}
