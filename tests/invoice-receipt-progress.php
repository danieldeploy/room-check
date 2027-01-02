<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Invoices/InvoiceReceiptReport.php';
function pg(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
pg(method_exists(InvoiceReceiptReport::class,'progress'),'read-only processing status required');
$base=['requested'=>false,'documents'=>[]];
$d=['stage'=>'archived','toconline_state'=>'toc_submitted','archived_at'=>'now'];
$s=$base;$s['documents']=['a'=>$d];pg(InvoiceReceiptReport::progress($s)['state']==='receipt_finished_pending','submitted email is not completion');
$s['documents']['a']['toconline_state']='toc_accepted';pg(InvoiceReceiptReport::progress($s)['state']==='receipt_finished','confirmed workflow finalized');
$s['documents']['b']=['stage'=>'queued','toconline_state'=>'pending','next_attempt'=>time()+45];$p=InvoiceReceiptReport::progress($s);pg($p['state']==='receipt_retry_wait' && $p['next_at']>time(),'durable retry countdown');
$s['documents']['b']['next_attempt']=0;pg(InvoiceReceiptReport::progress($s)['state']==='receipt_processing','runnable work processing');
$s['documents']['b']['stage']='failed';pg(InvoiceReceiptReport::progress($s)['state']==='receipt_interrupted','exhausted retries not successful');
$s['documents']['b']['stage']='review';pg(InvoiceReceiptReport::progress($s)['state']==='receipt_finished_pending','manual review distinct from running');
$now=1800000000;
$s=['requested'=>false,'documents'=>['manual'=>['stage'=>'review','error'=>'receipt_missing_pages','toconline_state'=>'pending']]];
pg((InvoiceReceiptReport::progress($s,true,$now)['poll_at']??-1)===0,'manual-only state must stop status queries');
$s['documents']['active']=['stage'=>'queued','toconline_state'=>'pending'];
$p=InvoiceReceiptReport::progress($s,true,$now);pg($p['state']==='receipt_processing' && $p['poll_at']===$now+5,'mixed manual and active keeps five-second updates');
$s['documents']['active']['next_attempt']=$now+360;
$p=InvoiceReceiptReport::progress($s,true,$now);pg($p['poll_at']===$now+360 && !$p['settled'],'retry countdown does not poll every five seconds or emit a final summary');
$s['documents']['active']['retry_kind']='quota';$s['documents']['active']['next_attempt']=$now+86400;
$p=InvoiceReceiptReport::progress($s,true,$now);pg($p['poll_at']===$now+86400 && $p['settled'] && $p['state']==='receipt_quota_wait','daily quota pause can produce one summary');
$s['documents']['reply']=['stage'=>'archived','toconline_state'=>'toc_submitted','toc_next_check'=>$now+300,'toc_deadline'=>$now+1800];
$p=InvoiceReceiptReport::progress($s,true,$now);pg($p['poll_at']===$now+60 && !$p['settled'],'pending authenticated reply still has automatic work');
$p=InvoiceReceiptReport::progress(['documents'=>[$s['documents']['reply']]],true,$now+1800);
pg($p['poll_at']===0 && $p['settled'],'confirmation deadline never leaves an endless page timer');
$s=['requested'=>true,'discovery_retry'=>['next_attempt'=>$now+360],'documents'=>[]];
pg(InvoiceReceiptReport::progress($s,true,$now)['poll_at']===$now+360,'discovery retries share the countdown');
$r=InvoiceReceiptReport::summary(['source'=>['children'=>['a','b'],'stage'=>'split_completed'],'a'=>$d+['source_id'=>'source'],'b'=>['stage'=>'superseded','source_id'=>'source']]);pg($r['documents']===1,'superseded pages excluded from invoice totals');
echo "Receipt progress, real completion and retry countdown passed\n";

$now=time();$s=['requested'=>false,'documents'=>['reply'=>['process_id'=>'run','stage'=>'archived','toconline_state'=>'toc_submitted','toc_deadline'=>$now+1800]],'processes'=>['run'=>['requested_at'=>'2026-04-30T23:30:00Z','year'=>2026,'months'=>[2]]]];
pg(!InvoiceReceiptReport::canStart($s),'TOConline automatic confirmation wait blocks new intake');
pg(InvoiceReceiptReport::processState($s,'run')==='receipt_run_running','Provider wait is Running, not Pending');
pg(count(InvoiceReceiptReport::processesForPeriod($s,2026,5))===1 && !InvoiceReceiptReport::processesForPeriod($s,2026,2),'Run filter uses Lisbon start date, not invoice/source month');
$s['documents']['reply']['toc_deadline']=$now-1;
pg(InvoiceReceiptReport::canStart($s) && InvoiceReceiptReport::processState($s,'run')==='receipt_pending','Expired confirmation is manual pending and permits intake');
$s['documents']['reply']['toconline_state']='toc_accepted';
pg(InvoiceReceiptReport::processState($s,'run')==='receipt_finished','All confirmed means Completed');


$now=time();$inPreparation=['stage'=>'archived','toconline_state'=>'toc_review','delivery_reason'=>'toc_provider_preparing','toc_deadline'=>$now+300];
pg(InvoiceReceiptReport::progress(['documents'=>[$inPreparation]],true,$now)['state']==='receipt_toc_wait','An authenticated in-preparation result continues its original reply window');
pg(InvoiceReceiptReport::summary([$inPreparation])['errors']===[],'Normal provider preparation is not counted as an error');
$inPreparation['toc_deadline']=$now-1;
pg(InvoiceReceiptReport::progress(['documents'=>[$inPreparation]],true,$now)['state']==='receipt_finished_pending','Preparation deadline ends automatic work');
pg(InvoiceReceiptReport::summary([$inPreparation])['errors']===['toc_preparation_expired'],'Overdue preparation retains its actual reason');

$inPreparation['delivery_reason']='toc_provider_archived_preparing';
pg(InvoiceReceiptReport::summary([$inPreparation])['errors']===[] && !InvoiceReceiptReport::resolved($inPreparation),
    'An exact archived purchase stays visible without a false acceptance or an expiry error');
pg(InvoiceReceiptReport::canStart(['documents'=>[$inPreparation]],true),'Archived purchase does not block a new run');
