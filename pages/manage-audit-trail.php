<?php declare(strict_types=1);
require_once __DIR__ . '/../classes/class.audit-labels.php';
$auditLabels = new AuditLabels();
$selectedView = in_array($viewInput['view'] ?? '', ['activity','scans','all'], true) ? $viewInput['view'] : 'activity';
?>
<div class="audit-workspace" data-audit-workspace data-timezone="<?=e($viewApp['timezone'])?>" data-endpoint="<?=e(url('/admin/audit-trail.php'))?>" data-entry="<?=e((int)($viewInput['entry']??0))?>">
<header class="page-header"><div><p class="eyebrow">Administration / Accountability</p><h1>Audit Trail</h1><p>Understand what happened, who was involved, and when.</p></div><button type="button" class="button button-secondary" data-audit-refresh>Refresh</button></header>
<?php if (!$auditReady): ?>
<div class="alert alert-warning">Audit tracking setup is pending. Existing history is preserved.</div>
<?php else: ?>
<div class="audit-overview" aria-label="Scan activity in the last 24 hours">
    <div><strong><?=e(number_format((int)($auditScanSummary['total']??0)))?></strong><span>Scans received <small>Last 24 hours</small></span></div>
    <div><strong><?=e(number_format((int)($auditScanSummary['recorded']??0)))?></strong><span>Attendance recorded <small>Class and event scans</small></span></div>
    <div><strong><?=e(number_format((int)($auditScanSummary['offline']??0)))?></strong><span>Offline scans synced <small>Confirmed by device</small></span></div>
    <div><strong><?=e(number_format((int)($auditScanSummary['review']??0)))?></strong><span>Scans needing review <small>Time or finalized class</small></span></div>
</div>
<form id="audit-filters" class="card audit-filters" method="get" action="<?=e(url('/admin/'))?>" data-audit-filters>
<input type="hidden" name="page" value="audit-trail"><input type="hidden" name="view" value="<?=e($selectedView)?>">
<div class="audit-primary-filters">
<label class="field audit-search"><span>Search history</span><input type="search" name="q" value="<?=e($viewInput['q']??'')?>" maxlength="100" placeholder="Name, student ID, class, or activity"></label>
<details class="audit-primary-options" open><summary>Dates and area</summary><div class="audit-primary-options-fields"><label class="field"><span>Area</span><select name="category" data-no-search><option value="">All areas</option><?php foreach(['attendance'=>'Attendance & cards','people'=>'People & access','academics'=>'Academics & rooms','events'=>'Events & recollections','communication'=>'Messages & SMS','system'=>'System'] as $value=>$label):?><option value="<?=e($value)?>" <?=($viewInput['category']??'')===$value?'selected':''?>><?=e($label)?></option><?php endforeach?></select></label>
<label class="field"><span>From</span><input type="date" name="from" value="<?=e($viewInput['from']??'')?>"></label>
<label class="field"><span>Through</span><input type="date" name="to" value="<?=e($viewInput['to']??'')?>"></label>
</div></details><button type="submit" class="button button-primary">Search</button>
</div>
<details class="audit-more-filters" <?=array_filter(array_intersect_key($viewInput,array_flip(['entity','actor','action','delivery','outcome','record','source','operation'])))?'open':''?>>
<summary>More filters <span class="muted">Person, scan outcome, delivery, and record details</span></summary>
<div class="audit-advanced-grid">
<label class="field"><span>Scan delivery</span><select name="delivery" data-no-search><?php foreach([''=>'All delivery types','offline_queue'=>'Offline queue','delayed'=>'Delayed upload','live'=>'Live scan','queue_unknown'=>'Queued / connection unknown','legacy'=>'Legacy / delivery unknown'] as $value=>$label):?><option value="<?=e($value)?>" <?=($viewInput['delivery']??'')===$value?'selected':''?>><?=e($label)?></option><?php endforeach?></select></label>
<label class="field"><span>Scan outcome</span><select name="outcome" data-no-search><?php foreach([''=>'All outcomes','recorded'=>'Recorded / captured','not_recorded'=>'Not recorded','needs_review'=>'Needs review'] as $value=>$label):?><option value="<?=e($value)?>" <?=($viewInput['outcome']??'')===$value?'selected':''?>><?=e($label)?></option><?php endforeach?></select></label>
<label class="field"><span>Performed by</span><select name="actor" data-no-search><option value="">Everyone</option><option value="system" <?=($viewInput['actor']??'')==='system'?'selected':''?>>System & scanners</option><?php foreach($auditActors as $actor):?><option value="<?=e($actor['id'])?>" <?=(string)($viewInput['actor']??'')===(string)$actor['id']?'selected':''?>><?=e($actor['name'])?></option><?php endforeach?></select></label>
<label class="field"><span>Record type</span><select name="entity" data-no-search><option value="">All record types</option><?php foreach($auditEntities as $entity):?><option value="<?=e($entity)?>" <?=($viewInput['entity']??'')===$entity?'selected':''?>><?=e($auditLabels->noun($entity))?></option><?php endforeach?></select></label>
<label class="field"><span>Action</span><select name="action" data-no-search><option value="">All actions</option><?php foreach($auditActions as $action):?><option value="<?=e($action)?>" <?=($viewInput['action']??'')===$action?'selected':''?>><?=e(['db_insert'=>'Record created','db_update'=>'Record updated','db_delete'=>'Record deleted'][$action]??$auditLabels->words($action))?></option><?php endforeach?></select></label>
<label class="field"><span>Change type</span><select name="operation" data-no-search><?php foreach([''=>'All changes','INSERT'=>'Created','UPDATE'=>'Updated','DELETE'=>'Deleted'] as $value=>$label):?><option value="<?=e($value)?>" <?=($viewInput['operation']??'')===$value?'selected':''?>><?=e($label)?></option><?php endforeach?></select></label>
<label class="field"><span>History source</span><select name="source" data-no-search><?php foreach([''=>'All sources','activity'=>'Application action','database'=>'Database change'] as $value=>$label):?><option value="<?=e($value)?>" <?=($viewInput['source']??'')===$value?'selected':''?>><?=e($label)?></option><?php endforeach?></select></label>
<label class="field"><span>Exact record ID</span><input name="record" maxlength="80" value="<?=e($viewInput['record']??'')?>" placeholder="For technical lookup"></label>
</div></details>
<div class="audit-filter-bottom"><a href="<?=e(url('/admin/?page=audit-trail'))?>" data-audit-clear>Reset filters</a><span>School time · <?=e($viewApp['timezone'])?></span></div>
<input type="hidden" name="sort" value="<?=e($viewInput['sort']??'time')?>"><input type="hidden" name="direction" value="<?=e($viewInput['direction']??'desc')?>">
</form>
<section class="card audit-history" aria-label="Audit history">
<div class="audit-history-toolbar">
<nav class="audit-view-tabs" aria-label="History view"><?php foreach(['activity'=>'Activity','scans'=>'Card scans','all'=>'All records'] as $value=>$label):?><button type="button" data-audit-view="<?=e($value)?>" aria-pressed="<?=$selectedView===$value?'true':'false'?>"><?=e($label)?></button><?php endforeach?></nav>
<div class="audit-density"><label for="audit-density">Row density</label><select id="audit-density" data-audit-density data-no-search><option value="comfortable">Comfortable</option><option value="compact">Compact</option></select></div>
</div>
<p class="audit-view-description" data-audit-view-description>Activity highlights useful changes. Background updates remain in All records.</p>
<div class="audit-feedback" data-audit-status role="status" aria-live="polite">Loading history…</div>
<div class="table-wrap" data-audit-results aria-busy="true"><table data-no-datatable><thead><tr>
<?php foreach(['time'=>'Logged at','action'=>'Activity','context'=>'Person / record','actor'=>'Performed by'] as $key=>$label):?><th scope="col"><?php if($key==='context'):?><?=e($label)?><?php else:?><button type="button" class="audit-sort" data-audit-sort="<?=e($key)?>"><?=e($label)?><span aria-hidden="true">↕</span></button><?php endif?></th><?php endforeach?><th scope="col">Outcome</th><th scope="col"><span class="sr-only">Details</span></th>
</tr></thead><tbody data-audit-rows><tr><td colspan="6" class="empty-table-cell">Loading history…</td></tr></tbody></table></div>
<footer class="audit-history-footer"><div><span data-audit-count></span><label>Rows <select name="limit" form="audit-filters" data-audit-page-size data-no-search><?php foreach([25,50,100] as $limit):?><option value="<?=$limit?>" <?=(int)($viewInput['limit']??25)===$limit?'selected':''?>><?=$limit?></option><?php endforeach?></select></label></div><nav aria-label="Audit history pages"><a class="button button-secondary" data-audit-previous hidden>Previous</a><a class="button button-secondary" data-audit-next hidden>Next</a></nav></footer>
</section>
<p class="audit-footnote">Offline queue means the device confirmed it was disconnected at capture. Older scans without that evidence stay labeled as unknown. Original scan times appear in scan details. Credentials and private messages remain hidden.</p>
<?php endif?>
</div>
<dialog class="app-dialog app-dialog-large audit-detail-dialog" data-modal data-audit-dialog aria-labelledby="audit-entry-title"><div class="app-dialog-shell">
<header class="app-dialog-header"><div><p class="eyebrow">Audit entry</p><h2 id="audit-entry-title">Activity details</h2><p class="muted" data-audit-detail-summary></p></div><button type="button" class="dialog-close" data-dialog-close aria-label="Close audit entry">×</button></header>
<div class="app-dialog-body" data-audit-detail-body></div><footer class="audit-detail-footer"><a class="button button-secondary" data-audit-permalink target="_blank" rel="noopener">Open entry</a><button type="button" class="button button-primary" data-dialog-close>Done</button></footer>
</div></dialog>
