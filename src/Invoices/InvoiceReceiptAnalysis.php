<?php
declare(strict_types=1);
require_once __DIR__.'/InvoiceReceiptPdf.php';
require_once __DIR__.'/InvoiceGemini.php';

/** Converts untrusted model suggestions and local fiscal QR into a complete, durable page manifest. */
final class InvoiceReceiptAnalysis
{
    public const VERSION=2;
    public function __construct(private readonly InvoiceReceiptPdf $pdf,private readonly InvoiceGemini $gemini) {}
    public function configured(): bool { return $this->gemini->configured(); }
    /** Source layout classification is independent from fiscal analysis and folder expectations. */
    public function classifySource(string $bytes): array
    { return $this->gemini->classify($this->pdf->firstPageBytes($bytes)); }
    /** Independent reading of the isolated receipt. Never use an unlabelled supplier NIF. */
    public static function printedBuyer(string $text,string $issuer): string
    {
        if (preg_match('/\b(?:consumidor\s+final|final\s+consumer|consumer\s+final)\b/iu',$text)) return '999999990';
        $label='(?:cliente|adquirente|comprador|customer|buyer)';
        $tax='(?:n\.?\h*i\.?\h*f\.?|n[º°.]?\h*contribuinte|contribuinte|vat)';
        $gap='[\h:.-]*(?:\R\h*)?';
        $pattern='/\b(?:'.$label.'\b(?:\h*:\h*[^\r\n\d]{1,90}\R\h*|'.$gap.')'.$tax.'|'.$tax.'\h+(?:(?:do|de)\h+)?'.$label.'|contribuinte)'.$gap.'(?:PT\h*)?(\d(?:[ .-]?\d){8})(?!\d)/iu';
        if (!preg_match_all($pattern,$text,$hits)) return '';
        $buyers=array_unique(array_map(static fn($v)=>preg_replace('/\D/','',$v),$hits[1]));
        return count($buyers)===1 && $buyers[0]!==$issuer ? $buyers[0] : '';
    }

    public static function requiresBuyerRead(array $d,string $nif): bool
    {
        return ($d['data_source']??'')==='gemini' && !empty($d['source_id'])
            && ($d['company_nif']??'')===$nif && $nif!==''
            && !self::hasBuyerRead($d);
    }
    private static function hasBuyerRead(array $d): bool
    {
        return ($d['data_source']??'')==='gemini' && !empty($d['sha256']) && ($d['buyer_read']['sha256']??null)===$d['sha256']
            && isset($d['buyer_read']['nif']);
    }
    public static function buyerValue(array $d): string
    {
        return self::hasBuyerRead($d)?$d['buyer_read']['nif']:(string)($d['company_nif']??'');
    }
    public static function buyerIssue(array $d,string $nif): string
    {
        $buyer=trim(self::buyerValue($d));
        if ($buyer==='999999990' || preg_match('/\A(?:consumidor final|final consumer|consumer final)\z/iu',$buyer)) return 'receipt_buyer_consumer';
        if ($buyer==='' || !preg_match('/\A\d{9}\z/',$buyer)) return 'receipt_buyer_missing';
        return $buyer===$nif?'':'receipt_company_changed';
    }
    public static function buyerAccepted(array $d,string $nif): bool
    {
        if ($nif==='' || !preg_match('/\A\d{9}\z/',$nif)) return false;
        if (self::buyerIssue($d,$nif)==='') return true;
        $c=$d['company_confirmation']??[];
        return ($c['nif']??'')===$nif && !empty($d['sha256']) && ($c['sha256']??'')===$d['sha256']
            && ($c['document_id']??'')===($d['id']??null) && ($c['extracted_nif']??null)===self::buyerValue($d)
            && ($c['actor']??0)>0 && !empty($c['at']);
    }
    public static function missingPages(array $d): bool
    {
        return (array_key_exists('complete',$d) && $d['complete']===false)
            || in_array('receipt_missing_pages',[$d['review_reason']??'',$d['error']??'',$d['repair_original_error']??''],true);
    }
    public const QR_BLOCKS=['receipt_grouping_required','receipt_qr_invalid','receipt_qr_conflict','receipt_qr_unreadable'];

    public static function needsQrReview(array $d): bool
    {
        return in_array($d['review_reason']??'',self::QR_BLOCKS,true);
    }

    public static function canRecheck(array $d): bool
    {
        return self::needsQrReview($d) && ($d['stage']??'')==='review'
            && ($d['format']??'')==='pdf' && count($d['pages']??[])===1
            && !empty($d['source_id']) && !empty($d['sha256']) && !empty($d['pending_parent'])
            && ($d['drive_parent']??null)===$d['pending_parent'] && empty($d['children'])
            && empty($d['grouping_pending']) && empty($d['archived_at'])
            && ($d['toconline_state']??'')==='pending';
    }

    /** Reuse the original completeness assessment and source coordinates. */
    public function recheckQr(string $bytes,array $d,string $nif): array
    {
        return self::recheckPage($this->pdf->inspect($bytes,'pdf'),$d,$nif);
    }

    public static function recheckPage(array $local,array $d,string $nif): array
    {
        $page=$local['pages'][0]??[];
        if (($local['count']??0)!==1 || count($d['pages']??[])!==1) {
            $reason='receipt_grouping_required';
        } elseif (empty($page['qr'])) {
            $reason='receipt_qr_unreadable';
        } else {
            $item=$d;
            $item['pages']=[1];
            if (!empty($page['continuation'])) $item['complete']=false;
            $evidence=$d['page_evidence']??[];
            foreach ($evidence as &$entry) $entry['source_page']=1;
            unset($entry);
            $result=self::validate(['groups'=>[$item],'page_evidence'=>$evidence],$local,$nif);
            $group=$result['groups'][0];
            unset($group['pages'],$group['page_evidence']);
            $reason=$group['review_reason'];
            if (!self::needsQrReview($group)) $d=array_replace($d,$group);
        }
        $d['error']=$d['review_reason']=$reason;
        $d['stage']=$reason===''?'ready':'review';
        return $d;
    }

    public static function discardable(array $d): bool
    {
        if (($d['stage']??'')!=='review' || empty($d['sha256']) || !empty($d['children']) || !empty($d['grouping_pending'])
            || self::needsQrReview($d)) return false;
        return ($d['format']??'')==='jpg' || (($d['format']??'')==='pdf'
            && (!empty($d['source_id']) || (!empty($d['pdf_pages_checked']) && ($d['page_count']??0)===1)));
    }
    /** All invalid mandatory fields, so the first review never hides a second missing input. */
    public static function reviewFields(array $d): array
    {
        $fields=[];
        if (!InvoiceReceipts::validDate((string)($d['issued_on']??''))) $fields['issued_on']='receipt_need_date';
        foreach (['issuer_name'=>160,'invoice_number'=>128] as $field=>$limit) {
            $value=trim((string)($d[$field]??''));
            if ($value==='' || mb_strlen($value)>$limit || preg_match('/[\x00-\x1f]/',$value)) $fields[$field]=$field==='issuer_name'?'receipt_need_company':'receipt_need_number';
        }
        if (!preg_match('/\A\d{9}\z/',(string)($d['issuer_nif']??''))) $fields['issuer_nif']='receipt_need_supplier_nif';
        return $fields;
    }
    public static function reviewIssues(array $d,string $nif): array
    {
        $issues=array_values(self::reviewFields($d));
        if (!self::buyerAccepted($d,$nif)) $issues[]=self::buyerIssue($d,$nif) ?: 'receipt_company_changed';
        if (self::missingPages($d)) $issues[]='receipt_missing_pages';
        if (!empty($d['grouping_pending'])) $issues[]='receipt_grouping_required';
        if (self::needsQrReview($d)) $issues[]=$d['review_reason'];
        if (isset($d['fiscal_status']) && $d['fiscal_status']!=='N') $issues[]='receipt_fiscal_review';
        $error=(string)($d['error']??'');
        if ($error!=='' && !in_array($error,['receipt_review_required','receipt_buyer_missing','receipt_buyer_consumer','receipt_company_changed'],true)) $issues[]=$error;
        return array_values(array_unique($issues ?: ['receipt_check_details']));
    }
    /** Re-evaluate independent blockers; buyer approval never approves document content. */
    public static function reviewReason(array $d,string $nif): string
    {
        if (!empty($d['grouping_pending'])) return 'receipt_grouping_required';
        if (self::needsQrReview($d)) return $d['review_reason'];
        if (!self::buyerAccepted($d,$nif)) return self::buyerIssue($d,$nif) ?: 'receipt_company_changed';
        if (self::missingPages($d)) return 'receipt_missing_pages';
        if (!InvoiceReceipts::validDate($d['issued_on']??'') || empty($d['invoice_number']) || empty($d['issuer_name'])
            || (isset($d['fiscal_status']) && $d['fiscal_status']!=='N')) return 'receipt_review_required';
        if (empty($d['reviewed_at']) && (!empty($d['uncertain'])
            || !preg_match('/\A\d{9}\z/',$d['issuer_nif']??'') || !preg_match('/\A\d{1,10}\.\d{2}\z/',$d['total']??''))) return 'receipt_review_required';
        return '';
    }
    public static function qr(string $raw): ?array
    {
        if (strlen($raw)>4096) return null;
        // Some receipt printers encode one CRLF after the final fiscal field.
        if (str_ends_with($raw,"\r\n")) $raw=substr($raw,0,-2);
        if (preg_match('/[\x00-\x1f]/',$raw)) return null;
        $f=[];
        foreach (explode('*',$raw) as $part) {
            if (!preg_match('/\A([A-Z][0-9]?):(.+)\z/u',$part,$m) || isset($f[$m[1]])) return null;
            $f[$m[1]]=$m[2];
        }
        if (!preg_match('/\A\d{9}\z/',$f['A']??'') || !preg_match('/\A\d{9}\z/',$f['B']??'')
            || !preg_match('/\A\d{8}\z/',$f['F']??'') || empty($f['G']) || strlen($f['G'])>128
            || !preg_match('/\A\d{1,10}\.\d{2}\z/',$f['O']??'') || empty($f['D']) || empty($f['E'])) return null;
        $date=substr($f['F'],0,4).'-'.substr($f['F'],4,2).'-'.substr($f['F'],6,2);
        if (!InvoiceReceipts::validDate($date)) return null;
        return ['issued_on'=>$date,'invoice_number'=>$f['G'],'issuer_nif'=>$f['A'],'company_nif'=>$f['B'],
            'total'=>$f['O'],'document_type'=>$f['D'],'fiscal_status'=>$f['E'],'atcud'=>$f['H']??'',
            'qr_fields'=>$f,'data_source'=>'qr'];
    }
    private static function identity(array $q): string
    { return implode('|',[$q['issuer_nif'],$q['invoice_number'],$q['issued_on'],$q['company_nif'],$q['total']]); }
    /** Only complete, unambiguous copies qualify; QR agreement alone does not prove completeness. */
    public static function duplicateKey(array $d): ?string
    {
        if (empty($d['complete']) || !empty($d['uncertain']) || !empty($d['review_reason']) || !empty($d['children'])
            || in_array($d['stage']??'',['superseded','discarding','discarded'],true)) return null;
        foreach (['issuer_nif','company_nif','invoice_number','issued_on','total'] as $k) if (empty($d[$k])) return null;
        if (!empty($d['qr_fields'])) { $q=$d['qr_fields'];ksort($q);return hash('sha256',json_encode($q,JSON_THROW_ON_ERROR)); }
        // Without a QR, only byte-identical complete scans are automatically consolidated.
        return !empty($d['sha256'])?hash('sha256',self::identity($d).'|'.$d['sha256']):null;
    }
    private static function clean(mixed $v,int $max=160): string
    { return is_string($v) && mb_strlen($v)<=$max && !preg_match('/[\x00-\x1f]/',$v)?trim($v):''; }
    public function analyse(string $bytes,string $format,string $nif,?array $manual=null): array
    {
        $local=$this->pdf->inspect($bytes,$format); $groups=[]; $seen=[]; $simple=true; $names=$this->gemini->suppliers();
        foreach ($local['pages'] as $p) {
            $q=count($p['qr'])===1?self::qr($p['qr'][0]):null;
            if ($q) $q['issuer_name']=$names[$q['issuer_nif']]??'';
            if (!$q || $q['issuer_name']==='' || !empty($p['structure_unknown']) || !empty($p['continuation']) || isset($seen[self::identity($q)])) { $simple=false; break; }
            $seen[self::identity($q)]=true;
            $groups[]=$q+['pages'=>[$p['number']],'complete'=>true,'uncertain'=>false,'reason'=>'none','duplicate_of'=>0];
        }
        if ($manual!==null) { $simple=true; $groups=array_map(static fn($pages)=>['pages'=>$pages,'complete'=>true,'uncertain'=>false],$manual); }
        $suggestion=$simple?['groups'=>$groups]:$this->gemini->analyse($bytes,$format,$local);
        $local['require_page_evidence']=!$simple;
        $manifest=self::validate($suggestion,$local,$nif);
        $this->gemini->suppliers($manifest['groups']);
        return $manifest;
    }
    public function extract(string $bytes,array $pages): array { return $this->pdf->extract($bytes,$pages); }
    public function assemble(array $parts,array $order=[]): array { return $this->pdf->assemble($parts,$order); }
    public static function validate(array $result,array $local,string $nif): array
    {
        $count=$local['count']??0; $input=$result['groups']??null;
        if (!is_int($count) || $count<1 || $count>50 || !is_array($input) || !array_is_list($input) || !$input || count($input)>$count) throw new RuntimeException('receipt_grouping_required');
        $evidence=[];
        foreach ($result['page_evidence']??[] as $p) {
            $n=$p['source_page']??0;
            if (!is_int($n) || $n<1 || $n>$count || isset($evidence[$n])
                || !is_int($p['printed_page']??null) || !is_int($p['total_pages']??null)
                || min($p['printed_page'],$p['total_pages'])<0 || max($p['printed_page'],$p['total_pages'])>1000) throw new RuntimeException('receipt_grouping_required');
            $evidence[$n]=$p;
        }
        if (!empty($local['require_page_evidence']) && count($evidence)!==$count) throw new RuntimeException('receipt_grouping_required');
        $used=[];$groups=[];
        foreach ($input as $i=>$item) {
            $pages=$item['pages']??null;
            if (!is_array($pages) || !array_is_list($pages) || !$pages) throw new RuntimeException('receipt_grouping_required');
            $identities=[]; $badQr=false; $previous=0;
            foreach ($pages as $n) {
                if (!is_int($n) || $n<1 || $n>$count || $n<=$previous || isset($used[$n])) throw new RuntimeException('receipt_grouping_required');
                $previous=$n; $used[$n]=true;
                foreach ($local['pages'][$n-1]['qr']??[] as $raw) {
                    $q=self::qr($raw); if (!$q) { $badQr=true; continue; } $identities[self::identity($q)]=$q;
                }
            }
            $g=['pages'=>$pages,'issuer_name'=>self::clean($item['issuer_name']??''),'issuer_nif'=>self::clean($item['issuer_nif']??''),
                'company_nif'=>self::clean($item['company_nif']??''),'invoice_number'=>self::clean($item['invoice_number']??'',128),
                'issued_on'=>self::clean($item['issued_on']??''),'total'=>self::clean($item['total']??''),'data_source'=>'gemini',
                'legibility'=>is_int($item['legibility']??null)?max(0,min(100,$item['legibility'])):0,
                'complete'=>($item['complete']??false)===true,'uncertain'=>($item['uncertain']??true)!==false,'review_reason'=>''];
            if (count($identities)===1) $g=array_merge($g,array_values($identities)[0]);
            if (count($identities)>1) $g['review_reason']='receipt_qr_conflict';
            elseif ($badQr) $g['review_reason']='receipt_qr_invalid';
            elseif (self::buyerIssue($g,$nif)!=='') $g['review_reason']=self::buyerIssue($g,$nif);
            elseif (!$g['complete']) $g['review_reason']='receipt_missing_pages';
            elseif ($g['uncertain'] || !InvoiceReceipts::validDate($g['issued_on']) || $g['invoice_number']==='' || $g['issuer_name']===''
                || !preg_match('/\A\d{9}\z/',$g['issuer_nif']) || !preg_match('/\A\d{1,10}\.\d{2}\z/',$g['total'])
                || (isset($g['fiscal_status']) && $g['fiscal_status']!=='N')) $g['review_reason']='receipt_review_required';
            $totals=[];$printed=[];$carry=false;
            foreach ($pages as $n) if (isset($evidence[$n])) {
                $p=$evidence[$n];if ($p['total_pages']>0) $totals[$p['total_pages']]=true;
                if ($p['printed_page']>0) $printed[]=$p['printed_page'];
                if (!empty($p['carry_forward']) && $n===end($pages)) $carry=true;
            }
            if ($totals) {
                $total=(int)array_key_first($totals);sort($printed);
                if (count($totals)!==1 || count($pages)!==$total || $printed!==range(1,$total)) { $g['complete']=false;if(!self::needsQrReview($g) && $g['review_reason']!=='receipt_company_changed')$g['review_reason']='receipt_missing_pages'; }
            } elseif ($carry || ($printed && max($printed)>count($pages))) { $g['complete']=false;if(!self::needsQrReview($g) && $g['review_reason']!=='receipt_company_changed')$g['review_reason']='receipt_missing_pages'; }
            $g['page_evidence']=array_values(array_intersect_key($evidence,array_flip($pages)));
            $g['review_reason']=self::reviewReason($g,$nif);
            $duplicate=$item['duplicate_of']??0;
            if (is_int($duplicate) && $duplicate>0 && $duplicate<=$i && self::identity($g)===self::identity($groups[$duplicate-1])) $g['duplicate_of']=$duplicate;
            $groups[]=$g;
        }
        if (count($used)!==$count) throw new RuntimeException('receipt_grouping_required');
        return ['version'=>self::VERSION,'page_count'=>$count,'groups'=>$groups];
    }
}
