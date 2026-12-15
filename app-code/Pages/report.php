<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title><?=e($r['title'])?></title>
<style>
@page{margin:26pt 28pt 32pt}
body{font-family:"DejaVu Sans",sans-serif;font-size:9pt;color:#172b44}
h1{font-size:22pt;margin:3pt 0 8pt;letter-spacing:-.6pt}
h2{font-size:13pt;margin:15pt 0 6pt}
.institution{font-size:9pt;color:#245bd3;font-weight:bold}
.meta{font-size:8pt;color:#4c6075;line-height:1.6;border-bottom:1pt solid #7891b0;padding-bottom:8pt}
table{width:100%;border-collapse:collapse}
.metrics td{width:25%;padding:6pt 8pt;border:1pt solid white;background:#eff4f9;vertical-align:top}
.metrics b{display:block;font-size:12pt}.metrics span{font-size:8pt;color:#405572}
.data{font-size:7pt;table-layout:fixed}.data th{background:#183650;color:white;text-align:left;font-weight:bold}
.data td,.data th{padding:4pt 3pt;word-wrap:break-word}.data td{border-bottom:.5pt solid #d2dce6}
thead{display:table-header-group}tr{page-break-inside:avoid}.method{font-size:8pt;color:#506478}
</style></head><body>
<div class="institution"><?=e($r['institution'])?> &nbsp; / &nbsp; SeatSync</div>
<h1><?=e($r['title'])?></h1>
<div class="meta"><strong>Reporting period</strong> &nbsp;<?=e($r['from'].' to '.$r['to'])?> &nbsp;&nbsp; | &nbsp;&nbsp; <strong>Generated</strong> &nbsp;<?=e($r['generated'])?> &nbsp;&nbsp; | &nbsp;&nbsp; <strong>Prepared by</strong> &nbsp;<?=e($r['generator'])?></div>
<h2>Utilization summary</h2><table class="metrics"><tbody>
<?php foreach(array_chunk($r['summary'],4,true) as $line):?><tr>
<?php foreach($line as $label=>$value):?><td><b><?=e($value)?></b><span><?=e($label)?></span></td><?php endforeach;?>
<?php for($i=count($line);$i<4;$i++):?><td></td><?php endfor;?></tr><?php endforeach;?>
</tbody></table>
<h2>Recorded sessions</h2>
<p class="method">Includes sessions overlapping the reporting period. Physical presence requires librarian verification. Display timezone: <?=e(date_default_timezone_get())?>.</p>
<table class="data"><thead><tr><?php foreach($columns as $c):?><th><?=e($c)?></th><?php endforeach;?></tr></thead><tbody>
<?php if(!$r['details']):?><tr><td colspan="<?=count($columns)?>">No recorded sessions in this period.</td></tr><?php endif;?>
<?php foreach($r['details'] as $row):?><tr><?php foreach($row as $cell):?><td><?=e($cell)?></td><?php endforeach;?></tr><?php endforeach;?>
</tbody></table></body></html>
