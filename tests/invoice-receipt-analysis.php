<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Invoices/InvoiceReceipts.php';
function qa(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
qa(class_exists('InvoiceReceiptAnalysis'),'receipt analysis must be wired into the queue');
$qr='A:123456789*B:500000000*C:PT*D:FT*E:N*F:20260408*G:FT TEST/1*H:TEST-1*I1:PT*I2:100.00*N:23.00*O:123.00*Q:abcd*R:1234';
$q=InvoiceReceiptAnalysis::qr($qr);
qa($q['issued_on']==='2026-04-08' && $q['issuer_nif']==='123456789' && $q['invoice_number']==='FT TEST/1','AT QR fiscal fields');
qa(InvoiceReceiptAnalysis::qr($qr."\r\n")===$q,'a final printer CRLF preserves the complete fiscal identity');
foreach ([$qr."\r\n\r\n",str_replace('FT TEST/1',"FT\r\nTEST/1",$qr),$qr."\0"] as $invalid) {
    qa(InvoiceReceiptAnalysis::qr($invalid)===null,'unexpected control bytes must remain invalid');
}
qa(InvoiceReceiptAnalysis::qr($qr.str_repeat('x',4096-strlen($qr))."\r\n")===null,'bound the original scanned QR');
qa(InvoiceReceiptAnalysis::qr(str_replace('20260408','20260231',$qr))===null,'invalid QR date cannot be trusted');
qa(InvoiceReceiptAnalysis::qr($qr.'*F:20260101')===null,'duplicate QR field is ambiguous');
$local=['count'=>3,'pages'=>[['number'=>1,'qr'=>[]],['number'=>2,'qr'=>[$qr]],['number'=>3,'qr'=>[$qr]]]];
$group=['pages'=>[1,2],'issuer_name'=>'Synthetic Supplier','issuer_nif'=>'999999999','company_nif'=>'500000000','invoice_number'=>'WRONG','issued_on'=>'2026-02-16','total'=>'999.00','complete'=>true,'uncertain'=>false,'reason'=>'none','duplicate_of'=>0];
$copy=$group;$copy['pages']=[3];$copy['duplicate_of']=1;
$single=['count'=>1,'pages'=>[['number'=>1,'qr'=>[$qr."\r\n"]]]];
$singleGroup=array_replace($group,['pages'=>[1]]);
$singleResult=InvoiceReceiptAnalysis::validate(['groups'=>[$singleGroup]],$single,'500000000')['groups'][0];
qa($singleResult['review_reason']==='' && $singleResult['qr_fields']===$q['qr_fields'],'a single complete receipt with a terminal CRLF follows normal QR validation');
$single['pages'][0]['qr']=[str_replace('B:500000000','B:999999990',$qr)."\r\n"];
qa(InvoiceReceiptAnalysis::validate(['groups'=>[$singleGroup]],$single,'500000000')['groups'][0]['review_reason']==='receipt_buyer_consumer','a printer terminator does not waive buyer review');
$r=InvoiceReceiptAnalysis::validate(['groups'=>[$group,$copy]],$local,'500000000');
qa(count($r['groups'])===2 && $r['groups'][0]['pages']===[1,2],'continuations kept together; duplicate copy separate');
qa($r['groups'][0]['issued_on']==='2026-04-08' && $r['groups'][0]['invoice_number']==='FT TEST/1' && $r['groups'][0]['total']==='123.00','readable QR always overrides printed/model fields');
foreach ([['groups'=>[$group]],['groups'=>[$group,$group]],['groups'=>[['pages'=>[0]]]]] as $bad) {
    try { InvoiceReceiptAnalysis::validate($bad,$local,'500000000');throw new LogicException('lost/overlapping page accepted'); } catch (RuntimeException $e) { qa($e->getMessage()==='receipt_grouping_required','safe manifest failure'); }
}
$bad=$local;$bad['pages'][0]['qr']=[str_replace('TEST/1','TEST/2',$qr)];
$r=InvoiceReceiptAnalysis::validate(['groups'=>[$group,$copy]],$bad,'500000000');
qa($r['groups'][0]['review_reason']==='receipt_qr_conflict','different QR identities cannot be merged by model');
$group['complete']=false;$r=InvoiceReceiptAnalysis::validate(['groups'=>[$group,$copy]],$local,'500000000');
qa($r['groups'][0]['review_reason']==='receipt_missing_pages','missing page never submitted');
$r=InvoiceReceiptAnalysis::validate(['groups'=>[$group,$copy]],$local,'599999999');qa($r['groups'][1]['review_reason']==='receipt_company_changed','QR recipient must match configured company');
$group['complete']=true;
$r=InvoiceReceiptAnalysis::validate(['page_evidence'=>[['source_page'=>3,'printed_page'=>2,'total_pages'=>2,'carry_forward'=>false]],'groups'=>[$group,$copy]],$local,'500000000');
qa($r['groups'][1]['review_reason']==='receipt_missing_pages','printed pagination overrides model assertion of completeness');
echo "Fiscal QR precedence and complete manifest safeguards passed\n";

$leaf=$singleGroup+['id'=>'leaf','source_id'=>'scan','format'=>'pdf','sha256'=>str_repeat('a',64),
    'stage'=>'review','pending_parent'=>'pending','drive_parent'=>'pending','toconline_state'=>'pending',
    'review_reason'=>'receipt_grouping_required','error'=>'receipt_grouping_required'];
$leaf['pages']=[6];
$leaf['page_count']=10;
$leaf['page_evidence']=[['source_page'=>6,'printed_page'=>0,'total_pages'=>0,'carry_forward'=>false]];
qa(InvoiceReceiptAnalysis::canRecheck($leaf),'Use child coordinates, not scan page count');
foreach ([['pages'=>[6,7]],['stage'=>'archived'],['toconline_state'=>'toc_accepted'],['source_id'=>''],['drive_parent'=>'changed']] as $change) {
    qa(!InvoiceReceiptAnalysis::canRecheck(array_replace($leaf,$change)),'Only preserved unsent single pages can be rechecked');
}
$single['pages'][0]['qr']=[$qr."\r\n"];
$fixed=InvoiceReceiptAnalysis::recheckPage($single,$leaf,'500000000');
qa($fixed['stage']==='ready' && $fixed['pages']===[6] && $fixed['page_evidence']===$leaf['page_evidence']
    && $fixed['qr_fields']===$q['qr_fields'] && !InvoiceReceiptAnalysis::canRecheck($fixed),'Recheck keeps scan position and fiscal identity');
qa(InvoiceReceiptAnalysis::recheckPage($single,$leaf,'599999999')['error']==='receipt_company_changed','Buyer check still applies');
$incomplete=$leaf;
$incomplete['page_evidence'][0]['total_pages']=2;
qa(InvoiceReceiptAnalysis::recheckPage($single,$incomplete,'500000000')['error']==='receipt_missing_pages','Keep printing evidence');
foreach (['receipt_qr_unreadable'=>[], 'receipt_qr_invalid'=>[$qr."\0"], 'receipt_qr_conflict'=>[$qr,str_replace('TEST/1','TEST/2',$qr)]] as $error=>$codes) {
    $single['pages'][0]['qr']=$codes;
    $blocked=InvoiceReceiptAnalysis::recheckPage($single,$leaf,'500000000');
    qa($blocked['stage']==='review' && $blocked['error']===$error && InvoiceReceiptAnalysis::needsQrReview($blocked),'Distinct QR error');
}
