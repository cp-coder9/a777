<?php

declare(strict_types=1);

namespace Architex\Platform\Toolbox;

use DateTimeImmutable;

final readonly class StandaloneRecordToolService
{
    /** @return array<string,array{name:string,category:string,route:string,tags:list<string>,inputSchema:array<string,string>,outputSchema:array<string,string>}> */
    public function definitions(): array
    {
        $rows=[
            ['drawing_register','Drawing Register','document_control','drawing-register',['drawing','revision','register'],['registerTitle'=>'string','drawingNumbers'=>'lines','revision'=>'string','issueStatus'=>'string']],
            ['technical_brief','Technical Brief Editor','briefing','technical-brief',['brief','scope','deliverables'],['title'=>'string','scope'=>'text','assumptions'=>'lines','exclusions'=>'lines','deliverables'=>'lines']],
            ['doc_control_issue','Document Control Issue Sheet','document_control','document-issue',['document','transmittal','tracking'],['issueNumber'=>'string','recipients'=>'lines','documents'=>'lines','purpose'=>'text']],
            ['cpd_standalone','CPD Assessment','cpd','cpd-assessment',['cpd','credits','development'],['activityTitle'=>'string','provider'=>'string','completedOn'=>'date','hours'=>'positive_number','reflection'=>'text']],
            ['soft_cost_estimator','Soft Cost Estimator','fee_calculator','soft-cost-estimator',['cost','professional','municipal'],['constructionValue'=>'money','professionalPercent'=>'percentage','municipalCosts'=>'money','contingencyPercent'=>'percentage']],
            ['brief_wizard','Guided Brief Wizard','briefing','guided-brief',['brief','requirements','outcomes'],['briefTitle'=>'string','outcomes'=>'text','siteConstraints'=>'text','budget'=>'money','timeline'=>'text']],
            ['proposal_comparison','BEP Proposal Comparison','proposal','proposal-comparison',['proposal','comparison','selection'],['proposalAName'=>'string','proposalAFee'=>'money','proposalAScope'=>'text','proposalBName'=>'string','proposalBFee'=>'money','proposalBScope'=>'text']],
            ['progress_viewer','Progress Report Viewer','general','progress-report',['progress','report','status'],['projectReference'=>'string','reportDate'=>'date','progressPercent'=>'percentage','summary'=>'text']],
            ['payment_dashboard','Payment Status Dashboard','payment','payment-status',['payment','claim','tracking'],['reference'=>'string','amount'=>'money','paymentStatus'=>'string','dueDate'=>'date']],
            ['rfi_generator','RFI / Site Instruction Generator','site_management','rfi-generator',['rfi','instruction','query'],['reference'=>'string','subject'=>'string','discipline'=>'enum','question'=>'text','requiredBy'=>'date','details'=>'text']],
            ['workforce_timesheet','Workforce Timesheet / Payroll Export','workforce','workforce-timesheet',['timesheet','labour','payroll'],['employee'=>'string','periodStart'=>'date','periodEnd'=>'date','regularHours'=>'non_negative_number','overtimeHours'=>'non_negative_number','hourlyRate'=>'money']],
            ['plant_register','Plant & Equipment Register','plant_equipment','plant-register',['plant','equipment','asset'],['assetReference'=>'string','description'=>'string','hireRate'=>'money','serviceDue'=>'date','utilisationPercent'=>'percentage']],
            ['tender_bid_bench','Tender / Bid Workbench','tendering','tender-bid',['tender','bid','pricing'],['tenderReference'=>'string','client'=>'string','baseCost'=>'money','overheadPercent'=>'percentage','profitPercent'=>'percentage','qualifications'=>'lines']],
            ['snag_creator','Snag List Creator','site_management','snag-list',['snag','defect','inspection'],['reference'=>'string','location'=>'string','description'=>'text','priority'=>'enum','dueDate'=>'date','responsibleParty'=>'string']],
            ['material_procurement','Material Procurement / Order List','procurement','material-procurement',['material','procurement','order'],['listTitle'=>'string','items'=>'lines','budget'=>'money','requiredBy'=>'date']],
            ['payment_claim_builder','Payment Claim Builder','payment','payment-claim',['payment','claim','evidence'],['claimReference'=>'string','grossAmount'=>'money','previousCertified'=>'money','retentionPercent'=>'percentage','evidenceReferences'=>'lines']],
            ['shop_drawing_submission','Shop Drawing & Sample Submission','document_control','shop-drawing-submission',['shop-drawing','sample','submission'],['reference'=>'string','submissionType'=>'string','title'=>'string','documentReferences'=>'lines','submittedOn'=>'date']],
            ['package_scope_viewer','Package Scope Viewer','general','package-scope',['package','scope','deliverables'],['packageReference'=>'string','scope'=>'text','deliverables'=>'lines','paymentTerms'=>'text']],
            ['snag_evidence_upload','Snag / Closeout Evidence Upload','closeout','snag-evidence',['snag','closeout','evidence'],['snagReference'=>'string','evidenceReferences'=>'lines','completedOn'=>'date','completionStatement'=>'text']],
            ['rfi_response','RFI / Site Instruction Response','site_management','rfi-response',['rfi','response','instruction'],['rfiReference'=>'string','responseReference'=>'string','response'=>'text','respondedOn'=>'date']],
            ['catalogue_manager','Catalogue / Product Data Manager','supplier','catalogue-manager',['catalogue','product','supplier'],['productCode'=>'string','productName'=>'string','unitPrice'=>'money','leadTimeDays'=>'positive_number','availability'=>'string']],
            ['quote_response','Quote Response Form','supplier','quote-response',['quote','rfq','pricing'],['rfqReference'=>'string','quoteNumber'=>'string','quantity'=>'positive_number','unitRate'=>'money','validUntil'=>'date','qualifications'=>'lines']],
            ['delivery_note','Delivery Note Builder','supplier','delivery-note',['delivery','goods','pod'],['noteNumber'=>'string','poReference'=>'optional_string','recipient'=>'string','items'=>'lines','deliveredOn'=>'date']],
            ['warranty_upload','Warranty Certificate Uploader','closeout','warranty-certificate',['warranty','certificate','documentation'],['certificateReference'=>'string','product'=>'string','expiresOn'=>'date','evidenceReferences'=>'lines']],
            ['cad_upload_check','CAD / BIM File Upload + Drawing Checker','drawing','cad-bim-check',['cad','bim','drawing'],['fileReferences'=>'lines','discipline'=>'string','revision'=>'string','checkScope'=>'lines']],
            ['freelancer_timesheet','Timesheet / Claim Builder','freelancer','freelancer-timesheet',['timesheet','claim','hours'],['worker'=>'string','periodStart'=>'date','periodEnd'=>'date','hours'=>'non_negative_number','hourlyRate'=>'money','deliverableNotes'=>'text']],
            ['deliverable_submission','Deliverable Submission with Sign-off','freelancer','deliverable-submission',['deliverable','submission','signoff'],['reference'=>'string','title'=>'string','evidenceReferences'=>'lines','submittedOn'=>'date','supervisor'=>'string']],
            ['freelancer_resource_centre','Resource Centre / Checklists','resource_centre','resource-checklist',['resource','checklist','template'],['checklistTitle'=>'string','items'=>'lines','notes'=>'text']],
            ['admin_governance','Governance Console','admin_governance','governance-review',['admin','governance','oversight'],['reviewTitle'=>'string','scope'=>'text','findings'=>'lines','reviewedOn'=>'date']],
            ['audit_trail_viewer','Audit Trail Viewer','admin_governance','audit-review',['audit','history','compliance'],['dateFrom'=>'date','dateTo'=>'date','actionFilter'=>'optional_string','userReference'=>'optional_string','purpose'=>'text']],
            ['ai_review_queue','AI Review Queue','admin_governance','ai-review',['ai','review','governance'],['outputReference'=>'string','decision'=>'string','reviewNote'=>'text','reviewedOn'=>'date']],
            ['payment_rate_config','Payment Rate Configurator','admin_governance','payment-rate-config',['payment','rate','config'],['configName'=>'string','platformFeePercent'=>'percentage','escrowFeePercent'=>'percentage','effectiveDate'=>'date','reason'=>'text']],
            ['user_verification_console','User Verification Console','admin_governance','user-verification',['verification','identity','registration'],['userReference'=>'string','verificationType'=>'enum','verificationStatus'=>'enum','evidenceReferences'=>'lines','reviewedOn'=>'date']],
            ['fee_tariff_editor','Fee / Tariff Table Editor','admin_governance','fee-tariff-editor',['fee','tariff','editor'],['tariffName'=>'string','profession'=>'string','effectiveDate'=>'date','basePercent'=>'percentage','notes'=>'text']],
        ];
        $out=[];foreach($rows as[$id,$name,$category,$slug,$tags,$input])$out[$id]=['name'=>$name,'category'=>$category,'route'=>'/toolbox/standalone/'.$slug,'tags'=>$tags,'inputSchema'=>$input,'outputSchema'=>['title'=>'string','status'=>'string','recordChecksum'=>'sha256']];return$out;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function calculate(string $toolId,array $input): array
    {
        $definition=$this->definitions()[$toolId]??null;if($definition===null)throw new ToolException('unknown_tool');$normalized=[];foreach($definition['inputSchema']as$key=>$type)$normalized[$key]=$this->value($input[$key]??null,$type);
        $special=match($toolId){
            'soft_cost_estimator'=>$this->softCosts($normalized),
            'workforce_timesheet'=>$this->timesheet($normalized,true),
            'freelancer_timesheet'=>$this->timesheet($normalized,false),
            'tender_bid_bench'=>$this->tender($normalized),
            'payment_claim_builder'=>$this->claim($normalized),
            'quote_response'=>['subtotalCents'=>$this->cents($normalized['quantity']*$normalized['unitRate'])],
            'catalogue_manager'=>['unitPriceCents'=>$this->cents($normalized['unitPrice'])],
            'payment_rate_config'=>['platformFeeBasisPoints'=>(int)round($normalized['platformFeePercent']*100),'escrowFeeBasisPoints'=>(int)round($normalized['escrowFeePercent']*100)],
            'fee_tariff_editor'=>['baseRateBasisPoints'=>(int)round($normalized['basePercent']*100)],
            default=>[],
        };
        $title=$this->title($definition['name'],$normalized);$recordType=match($toolId){'rfi_generator'=>'rfi','rfi_response'=>'rfi_response','doc_control_issue'=>'document_issue','drawing_register'=>'drawing_register','technical_brief','brief_wizard'=>'brief','payment_claim_builder'=>'payment_claim',default=>$toolId};$canonical=json_encode(['toolId'=>$toolId,'input'=>$normalized],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $document=$this->document($toolId,$normalized);if($document!==null)$special['document']=$document;
        return['tool'=>$toolId,'recordType'=>$recordType,'title'=>$title,'reference'=>$this->reference($normalized),'status'=>'draft','input'=>$normalized]+$special+['recordChecksum'=>hash('sha256',$canonical),'humanEntered'=>true,'issueEligible'=>false,'advisoryOnly'=>true,'limitations'=>'Human-entered standalone record. Source facts, contractual effect, compliance, payment, approval and professional responsibility require authorised review.'];
    }

    /** @param array<string,mixed> $values @return array<string,int|float> */
    private function softCosts(array $values):array{$professional=$this->cents($values['constructionValue']*$values['professionalPercent']/100);$municipal=$this->cents($values['municipalCosts']);$base=$professional+$municipal;$contingency=(int)round($base*$values['contingencyPercent']/100);return['constructionValueCents'=>$this->cents($values['constructionValue']),'professionalFeesCents'=>$professional,'municipalCostsCents'=>$municipal,'contingencyCents'=>$contingency,'totalCents'=>$base+$contingency];}
    /** @param array<string,mixed> $values @return array<string,int|float> */
    private function timesheet(array $values,bool $overtime):array{$regular=$overtime?$values['regularHours']:$values['hours'];$extra=$overtime?$values['overtimeHours']:0;$rate=$values['hourlyRate'];return['regularAmountCents'=>$this->cents($regular*$rate),'overtimeAmountCents'=>$this->cents($extra*$rate*1.5),'overtimeMultiplier'=>1.5,'totalCents'=>$this->cents(($regular+$extra*1.5)*$rate)];}
    /** @param array<string,mixed> $values @return array<string,int> */
    private function tender(array $values):array{$base=$this->cents($values['baseCost']);$overhead=(int)round($base*$values['overheadPercent']/100);$profit=(int)round(($base+$overhead)*$values['profitPercent']/100);return['baseCostCents'=>$base,'overheadCents'=>$overhead,'profitCents'=>$profit,'totalCents'=>$base+$overhead+$profit];}
    /** @param array<string,mixed> $values @return array<string,int> */
    private function claim(array $values):array{$gross=$this->cents($values['grossAmount']);$previous=$this->cents($values['previousCertified']);if($previous>$gross)throw new ToolException('invalid_tool_input');$current=$gross-$previous;$retention=(int)round($current*$values['retentionPercent']/100);return['grossAmountCents'=>$gross,'previousCertifiedCents'=>$previous,'currentClaimCents'=>$current,'retentionCents'=>$retention,'netClaimCents'=>$current-$retention];}
    /** Splits a "col | col | col" line into exactly $n trimmed columns. @return list<string> */
    public static function columns(string $line,int $n):array{$c=array_map('trim',explode('|',$line));$c=array_slice(array_pad($c,$n,''),0,$n);if(count(explode('|',$line))>$n)$c[$n-1]=trim(implode(' | ',array_slice(array_map('trim',explode('|',$line)),$n-1)));return$c;}
    private function today():string{return(new DateTimeImmutable('now',new \DateTimeZone('Africa/Johannesburg')))->format('Y-m-d');}
    private function label(string $v):string{return ucfirst(str_replace('_',' ',$v));}
    /**
     * The tool's own output document: what the user reads, prints or sends. Built from the validated input only;
     * ModuleToolActions adds the module's live lists (register, snag list, CPD log) after the module write.
     * @param array<string,mixed> $n @return array<string,mixed>|null
     */
    private function document(string $toolId,array $n):?array
    {
        $today=$this->today();
        switch($toolId){
            case 'drawing_register':
                $rows=[];$i=0;foreach($n['drawingNumbers'] as $line){[$no,$t,$sc,$sz]=self::columns($line,4);$rows[]=[(string)++$i,$no,$t!==''?$t:'(untitled)',$sc!==''?$sc:'NTS',$sz!==''?$sz:'-',$n['revision'],$n['issueStatus']];}
                return['type'=>'drawing_register','title'=>'Drawing register: '.$n['registerTitle'],'headline'=>count($rows).' drawing'.(count($rows)===1?'':'s').' at revision '.$n['revision'].', '.$n['issueStatus'],'meta'=>[['Register',$n['registerTitle']],['Revision',$n['revision']],['Issue status',$n['issueStatus']],['Date',$today],['Drawings',(string)count($rows)]],'sections'=>[['heading'=>'Drawings','head'=>['No.','Drawing number','Title','Scale','Sheet','Rev','Status'],'rows'=>$rows]]];
            case 'technical_brief':
                $num=static function(array $l):array{$o=[];$i=0;foreach($l as $x)$o[]=[(string)++$i,$x];return$o;};
                return['type'=>'technical_brief','title'=>'Technical brief: '.$n['title'],'headline'=>count($n['deliverables']).' deliverables, '.count($n['assumptions']).' assumptions, '.count($n['exclusions']).' exclusions','meta'=>[['Brief',$n['title']],['Date',$today],['Status','Draft for client review']],'sections'=>[['heading'=>'1. Scope of work','text'=>$n['scope']],['heading'=>'2. Deliverables','head'=>['No.','Deliverable'],'rows'=>$num($n['deliverables'])],['heading'=>'3. Assumptions','head'=>['No.','Assumption'],'rows'=>$num($n['assumptions'])],['heading'=>'4. Exclusions','head'=>['No.','Not included'],'rows'=>$num($n['exclusions'])],['heading'=>'5. Sign-off','head'=>['Party','Name','Signature','Date'],'rows'=>[['Client','','',''],['Professional','','','']]]]];
            case 'doc_control_issue':
                $rec=[];foreach($n['recipients'] as $line){[$nm,$rl,$cp]=self::columns($line,3);$rec[]=[$nm,$rl!==''?$rl:'-',$cp!==''?$cp:'1 x PDF'];}
                $docs=[];$i=0;foreach($n['documents'] as $line){[$no,$t,$rv,$fm]=self::columns($line,4);$docs[]=[(string)++$i,$no,$t!==''?$t:'-',$rv!==''?$rv:'-',$fm!==''?$fm:'PDF'];}
                return['type'=>'doc_control_issue','title'=>'Document issue sheet / transmittal '.$n['issueNumber'],'headline'=>'Issue '.$n['issueNumber'].': '.count($docs).' document'.(count($docs)===1?'':'s').' to '.count($rec).' recipient'.(count($rec)===1?'':'s'),'meta'=>[['Issue number',$n['issueNumber']],['Date of issue',$today],['Purpose of issue',$n['purpose']],['Documents',(string)count($docs)],['Recipients',(string)count($rec)]],'sections'=>[['heading'=>'Documents issued','head'=>['No.','Document number','Title','Rev','Format'],'rows'=>$docs],['heading'=>'Distribution','head'=>['Recipient','Company / role','Copies / format'],'rows'=>$rec],['heading'=>'Acknowledgement of receipt','head'=>['Recipient','Signature','Date'],'rows'=>array_map(static fn($r)=>[$r[0],'',''],$rec)]]];
            case 'rfi_generator':
                $days=(int)(new DateTimeImmutable($today))->diff(new DateTimeImmutable($n['requiredBy']))->format('%r%a');
                return['type'=>'rfi','title'=>'Request for information '.$n['reference'],'headline'=>'RFI '.$n['reference'].': response required by '.$n['requiredBy'].' ('.($days>=0?$days.' day'.($days===1?'':'s').' from today':abs($days).' days overdue').')','meta'=>[['RFI number',$n['reference']],['Subject',$n['subject']],['Discipline',$this->label($n['discipline'])],['Date raised',$today],['Response required by',$n['requiredBy']],['Days to respond',(string)$days],['Status','Open, awaiting response']],'sections'=>[['heading'=>'Question','text'=>$n['question']],['heading'=>'Background and references','text'=>$n['details']],['heading'=>'Response','head'=>['Responded by','Date','Response / instruction'],'rows'=>[['','','']]]]];
            case 'rfi_response':
                return['type'=>'rfi_response','title'=>'RFI response '.$n['responseReference'],'headline'=>'Response '.$n['responseReference'].' to RFI '.$n['rfiReference'].', dated '.$n['respondedOn'],'meta'=>[['RFI number',$n['rfiReference']],['Response reference',$n['responseReference']],['Responded on',$n['respondedOn']],['Status','Answered']],'sections'=>[['heading'=>'Response / instruction','text'=>$n['response']],['heading'=>'Acceptance','head'=>['Received by','Signature','Date'],'rows'=>[['','','']]]]];
            case 'snag_creator':
                $days=(int)(new DateTimeImmutable($today))->diff(new DateTimeImmutable($n['dueDate']))->format('%r%a');
                return['type'=>'snag','title'=>'Snag '.$n['reference'],'headline'=>$this->label($n['priority']).' priority snag at '.$n['location'].', due '.$n['dueDate'].' ('.($days>=0?$days.' days':abs($days).' days overdue').')','meta'=>[['Snag reference',$n['reference']],['Location',$n['location']],['Priority',$this->label($n['priority'])],['Responsible party',$n['responsibleParty']],['Raised',$today],['Due',$n['dueDate']],['Status','Open']],'sections'=>[['heading'=>'Defect','text'=>$n['description']],['heading'=>'Close-out','head'=>['Rectified by','Date','Inspected by','Accepted'],'rows'=>[['','','','']]]]];
            case 'cpd_standalone':
                return['type'=>'cpd','title'=>'CPD record: '.$n['activityTitle'],'headline'=>$this->trim0($n['hours']).' hours logged for '.$n['activityTitle'],'meta'=>[['Activity',$n['activityTitle']],['Provider',$n['provider']],['Completed on',$n['completedOn']],['Hours',$this->trim0($n['hours'])],['Cycle year',substr($n['completedOn'],0,4)],['Evidence','Self-declared until a certificate is attached']],'sections'=>[['heading'=>'Reflection','text'=>$n['reflection']]]];
            case 'freelancer_resource_centre':
                $rows=[];$i=0;foreach($n['items'] as $line){[$it,$who,$note]=self::columns($line,3);$rows[]=[(string)++$i,$it,$who!==''?$who:'Freelancer',$note,'☐'];}
                return['type'=>'checklist','title'=>'Checklist: '.$n['checklistTitle'],'headline'=>count($rows).' checklist item'.(count($rows)===1?'':'s'),'meta'=>[['Checklist',$n['checklistTitle']],['Items',(string)count($rows)],['Issued',$today]],'sections'=>[['heading'=>'Checklist','head'=>['No.','Item','Who','Notes','Done'],'rows'=>$rows],['heading'=>'Notes','text'=>$n['notes']]]];
            default:
                return $this->workflowDocument($toolId,$n,$today);
        }
        return null;
    }
    private function rand(float|int $v):string{return 'R '.number_format((float)$v,2,'.',' ');}
    private function daysFrom(string $from,string $to):int{return(int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a');}
    private function dueText(int $days):string{return $days>0?$days.' day'.($days===1?'':'s').' from today':($days===0?'today':abs($days).' day'.($days===-1?'':'s').' ago');}
    /** @param list<string> $lines @return list<list<string>> */
    private function numbered(array $lines):array{$o=[];$i=0;foreach($lines as $x)$o[]=[(string)++$i,$x];return$o;}
    private function num(string $v):float{$v=str_replace([' ',','],['',''],$v);return is_numeric($v)?(float)$v:0.0;}
    /**
     * Output documents for the site, commercial, supplier, freelancer and admin tools, built from the validated input.
     * ModuleToolActions adds the project module's live data where the tool runs inside a project.
     * @param array<string,mixed> $n @return array<string,mixed>|null
     */
    private function workflowDocument(string $toolId,array $n,string $today):?array
    {
        $vat=0.15;
        switch($toolId){
            case 'brief_wizard':
                $out=preg_split('/\R/u',$n['outcomes'],-1,PREG_SPLIT_NO_EMPTY);$con=preg_split('/\R/u',$n['siteConstraints'],-1,PREG_SPLIT_NO_EMPTY);
                $tl=[];foreach(preg_split('/\R/u',$n['timeline'],-1,PREG_SPLIT_NO_EMPTY) as $line){[$m,$d]=self::columns($line,2);$tl[]=[$m,$d!==''?$d:'To be agreed'];}
                return['type'=>'client_brief','title'=>'Client brief: '.$n['briefTitle'],'headline'=>count($out).' outcomes, '.count($con).' site constraints, budget '.$this->rand($n['budget']).' excl. VAT','meta'=>[['Project',$n['briefTitle']],['Budget (excl. VAT)',$this->rand($n['budget'])],['VAT at 15 %',$this->rand($n['budget']*$vat)],['Budget (incl. VAT)',$this->rand($n['budget']*(1+$vat))],['Date',$today],['Status','Draft brief for the professional team']],
                    'sections'=>[['heading'=>'1. What the project must achieve','head'=>['No.','Outcome'],'rows'=>$this->numbered(array_map('trim',$out))],['heading'=>'2. Site constraints','head'=>['No.','Constraint'],'rows'=>$this->numbered(array_map('trim',$con))],['heading'=>'3. Programme','head'=>['Milestone','Target'],'rows'=>$tl],['heading'=>'4. Client sign-off','head'=>['Name','Signature','Date'],'rows'=>[['','','']]]]];
            case 'proposal_comparison':
                $a=$n['proposalAFee'];$b=$n['proposalBFee'];$sa=array_values(array_filter(array_map('trim',preg_split('/\R/u',$n['proposalAScope'])),'strlen'));$sb=array_values(array_filter(array_map('trim',preg_split('/\R/u',$n['proposalBScope'])),'strlen'));
                $la=array_map('mb_strtolower',$sa);$lb=array_map('mb_strtolower',$sb);$all=[];foreach(array_merge($sa,$sb) as $x)if(!in_array(mb_strtolower($x),array_map('mb_strtolower',$all),true))$all[]=$x;
                $rows=[];foreach($all as $x){$ia=in_array(mb_strtolower($x),$la,true);$ib=in_array(mb_strtolower($x),$lb,true);$rows[]=[$x,$ia?'Yes':'No',$ib?'Yes':'No'];}
                $only=fn(array $l,array $m)=>count(array_filter($l,fn($x)=>!in_array($x,$m,true)));
                $cheap=$a<$b?$n['proposalAName']:($b<$a?$n['proposalBName']:'Neither');$diff=abs($a-$b);$pct=max($a,$b)>0?$diff/max($a,$b)*100:0;
                return['type'=>'proposal_comparison','title'=>'Proposal comparison: '.$n['proposalAName'].' vs '.$n['proposalBName'],'headline'=>($cheap==='Neither'?'Both fees are equal':$cheap.' is '.$this->rand($diff).' cheaper ('.number_format($pct,1).' %)').'. Scope: '.count($sa).' items vs '.count($sb).' items',
                    'meta'=>[['Date',$today],['Items in both',(string)count(array_filter($rows,fn($r)=>$r[1]==='Yes'&&$r[2]==='Yes'))],['Only in '.$n['proposalAName'],(string)$only($la,$lb)],['Only in '.$n['proposalBName'],(string)$only($lb,$la)]],
                    'sections'=>[['heading'=>'Fees','head'=>['','',$n['proposalAName'],$n['proposalBName']],'rows'=>[['Fee (excl. VAT)','',$this->rand($a),$this->rand($b)],['VAT at 15 %','',$this->rand($a*$vat),$this->rand($b*$vat)],['Fee (incl. VAT)','',$this->rand($a*(1+$vat)),$this->rand($b*(1+$vat))],['Scope items','',(string)count($sa),(string)count($sb)],['Fee per scope item','',count($sa)?$this->rand($a/count($sa)):'-',count($sb)?$this->rand($b/count($sb)):'-']]],
                        ['heading'=>'Scope side by side','head'=>['Scope item',$n['proposalAName'],$n['proposalBName']],'rows'=>$rows],['heading'=>'Decision','head'=>['Selected proposal','Reason','Approved by','Date'],'rows'=>[['','','','']]]]];
            case 'progress_viewer':
                $p=$n['progressPercent'];$bar=str_repeat('█',(int)round($p/5)).str_repeat('░',20-(int)round($p/5));
                return['type'=>'progress_report','title'=>'Progress report: '.$n['projectReference'],'headline'=>number_format($p,1).' % complete as at '.$n['reportDate'],'meta'=>[['Project',$n['projectReference']],['Report date',$n['reportDate']],['Reported progress',number_format($p,1).' %  '.$bar],['Remaining',number_format(100-$p,1).' %']],'sections'=>[['heading'=>'Summary','text'=>$n['summary']]]];
            case 'payment_dashboard':
                $d=$this->daysFrom($today,$n['dueDate']);$paid=in_array(mb_strtolower($n['paymentStatus']),['paid','settled'],true);
                return['type'=>'payment_status','title'=>'Payment status: '.$n['reference'],'headline'=>$this->rand($n['amount']).' '.mb_strtolower($n['paymentStatus']).($paid?'':', due '.$n['dueDate'].' ('.($d<0?abs($d).' days overdue':$this->dueText($d)).')'),'meta'=>[['Claim / invoice',$n['reference']],['Amount (excl. VAT)',$this->rand($n['amount'])],['VAT at 15 %',$this->rand($n['amount']*$vat)],['Amount (incl. VAT)',$this->rand($n['amount']*(1+$vat))],['Status',$n['paymentStatus']],['Due date',$n['dueDate']],['Days',$paid?'Paid':($d<0?abs($d).' days overdue':$d.' days to go')]],'sections'=>[]];
            case 'workforce_timesheet':
                $days=$this->daysFrom($n['periodStart'],$n['periodEnd'])+1;$r=$n['hourlyRate'];
                return['type'=>'timesheet','title'=>'Timesheet and pay: '.$n['employee'],'headline'=>'Gross pay '.$this->rand(($n['regularHours']+$n['overtimeHours']*1.5)*$r).' for '.$this->trim0($n['regularHours']+$n['overtimeHours']).' hours','meta'=>[['Employee',$n['employee']],['Period',$n['periodStart'].' to '.$n['periodEnd'].' ('.$days.' days)'],['Hourly rate',$this->rand($r)]],
                    'sections'=>[['heading'=>'Pay calculation','head'=>['Item','Hours','Rate','Amount'],'rows'=>[['Normal time',$this->trim0($n['regularHours']),$this->rand($r),$this->rand($n['regularHours']*$r)],['Overtime at 1.5×',$this->trim0($n['overtimeHours']),$this->rand($r*1.5),$this->rand($n['overtimeHours']*$r*1.5)]],'foot'=>[['Gross pay',$this->trim0($n['regularHours']+$n['overtimeHours']),'',$this->rand(($n['regularHours']+$n['overtimeHours']*1.5)*$r)]]],['heading'=>'Payroll export line','head'=>['Employee','Period start','Period end','Normal hrs','OT hrs','Gross'],'rows'=>[[$n['employee'],$n['periodStart'],$n['periodEnd'],$this->trim0($n['regularHours']),$this->trim0($n['overtimeHours']),number_format(($n['regularHours']+$n['overtimeHours']*1.5)*$r,2,'.','')]]],['heading'=>'Approval','head'=>['Supervisor','Signature','Date'],'rows'=>[['','','']]]]];
            case 'plant_register':
                $d=$this->daysFrom($today,$n['serviceDue']);$st=$d<0?'SERVICE OVERDUE':($d<=14?'Service due soon':'In service');$u=$n['utilisationPercent'];
                return['type'=>'plant_card','title'=>'Plant record: '.$n['assetReference'].' '.$n['description'],'headline'=>$st.': service '.($d<0?abs($d).' days overdue':'due in '.$d.' days').'. Hire at '.number_format($u,0).' % use is '.$this->rand($n['hireRate']*22*$u/100).' a month',
                    'meta'=>[['Asset',$n['assetReference']],['Description',$n['description']],['Hire rate',$this->rand($n['hireRate']).' per day'],['Utilisation',number_format($u,1).' %'],['Service due',$n['serviceDue']],['Status',$st]],
                    'sections'=>[['heading'=>'Hire cost (22 working days a month)','head'=>['Basis','Days charged','Cost'],'rows'=>[['Full month',(string)22,$this->rand($n['hireRate']*22)],['At '.number_format($u,1).' % utilisation',number_format(22*$u/100,1),$this->rand($n['hireRate']*22*$u/100)],['Idle cost if on site full month',number_format(22*(100-$u)/100,1),$this->rand($n['hireRate']*22*(100-$u)/100)]]],['heading'=>'Pre-use inspection','head'=>['Date','Operator','Checked by','OK'],'rows'=>[['','','','☐']]]]];
            case 'tender_bid_bench':
                $base=$n['baseCost'];$oh=$base*$n['overheadPercent']/100;$pr=($base+$oh)*$n['profitPercent']/100;$t=$base+$oh+$pr;
                return['type'=>'tender_summary','title'=>'Tender summary '.$n['tenderReference'].' for '.$n['client'],'headline'=>'Tender sum '.$this->rand($t).' excl. VAT ('.$this->rand($t*(1+$vat)).' incl. VAT), markup '.number_format($base>0?($t/$base-1)*100:0,2).' % on cost',
                    'meta'=>[['Tender',$n['tenderReference']],['Client',$n['client']],['Date',$today]],
                    'sections'=>[['heading'=>'Price build-up','head'=>['Item','Basis','Amount'],'rows'=>[['Base cost','Estimated direct cost',$this->rand($base)],['Overheads',$this->trim0($n['overheadPercent']).' % of base cost',$this->rand($oh)],['Profit',$this->trim0($n['profitPercent']).' % of cost plus overheads',$this->rand($pr)],['Tender sum (excl. VAT)','',$this->rand($t)],['VAT','15 %',$this->rand($t*$vat)]],'foot'=>[['Tender sum (incl. VAT)','',$this->rand($t*(1+$vat))]]],['heading'=>'Qualifications','head'=>['No.','Qualification'],'rows'=>$this->numbered($n['qualifications'])]]];
            case 'material_procurement':
                $rows=[];$tot=0.0;$i=0;foreach($n['items'] as $line){[$it,$q,$un,$rt]=self::columns($line,4);$qq=$this->num($q);$rr=$this->num($rt);$amt=$qq*$rr;$tot+=$amt;$rows[]=[(string)++$i,$it,$q!==''?$this->trim0($qq):'-',$un,$rt!==''?$this->rand($rr):'-',$rt!==''?$this->rand($amt):'-'];}
                $d=$this->daysFrom($today,$n['requiredBy']);$bal=$n['budget']-$tot;
                return['type'=>'order_list','title'=>'Material order list: '.$n['listTitle'],'headline'=>count($rows).' items, '.$this->rand($tot).' excl. VAT. '.($bal>=0?$this->rand($bal).' under':$this->rand(-$bal).' OVER').' the '.$this->rand($n['budget']).' budget',
                    'meta'=>[['List',$n['listTitle']],['Required on site',$n['requiredBy'].' ('.$this->dueText($d).')'],['Budget (excl. VAT)',$this->rand($n['budget'])],['Order total (excl. VAT)',$this->rand($tot)],['VAT at 15 %',$this->rand($tot*$vat)],['Order total (incl. VAT)',$this->rand($tot*(1+$vat))],['Budget balance',$bal>=0?$this->rand($bal).' under budget':$this->rand(-$bal).' over budget']],
                    'sections'=>[['heading'=>'Items to order','head'=>['No.','Item','Qty','Unit','Rate','Amount'],'rows'=>$rows,'foot'=>[['','Total excl. VAT','','','',$this->rand($tot)]]],['heading'=>'Approval to order','head'=>['Requested by','Approved by','Date'],'rows'=>[['','','']]]]];
            case 'payment_claim_builder':
                $g=$n['grossAmount'];$pv=$n['previousCertified'];$cur=$g-$pv;$ret=$cur*$n['retentionPercent']/100;$net=$cur-$ret;
                return['type'=>'payment_claim','title'=>'Payment claim '.$n['claimReference'],'headline'=>'Amount due this claim '.$this->rand($net*(1+$vat)).' incl. VAT ('.$this->rand($net).' excl. VAT)',
                    'meta'=>[['Claim',$n['claimReference']],['Date',$today],['Retention',$this->trim0($n['retentionPercent']).' %']],
                    'sections'=>[['heading'=>'Valuation','head'=>['Item','Amount'],'rows'=>[['Gross value of work to date',$this->rand($g)],['Less previously certified',$this->rand($pv)],['Value this claim',$this->rand($cur)],['Less retention '.$this->trim0($n['retentionPercent']).' %',$this->rand($ret)],['Net this claim (excl. VAT)',$this->rand($net)],['VAT at 15 %',$this->rand($net*$vat)]],'foot'=>[['Amount due (incl. VAT)',$this->rand($net*(1+$vat))]]],['heading'=>'Supporting evidence','head'=>['No.','Evidence'],'rows'=>$this->numbered($n['evidenceReferences'])],['heading'=>'Certification','head'=>['Certified by','Amount certified','Signature','Date'],'rows'=>[['','','','']]]]];
            case 'shop_drawing_submission':
                $rows=[];$i=0;foreach($n['documentReferences'] as $line){[$no,$t,$rv]=self::columns($line,3);$rows[]=[(string)++$i,$no,$t!==''?$t:'-',$rv!==''?$rv:'-','',''];}
                $d=$this->daysFrom($n['submittedOn'],$today);
                return['type'=>'submittal','title'=>'Submittal '.$n['reference'].': '.$n['title'],'headline'=>$n['submissionType'].', '.count($rows).' document'.(count($rows)===1?'':'s').', submitted '.$n['submittedOn'].' ('.$d.' day'.($d===1?'':'s').' in review)',
                    'meta'=>[['Submittal',$n['reference']],['Type',$n['submissionType']],['Title',$n['title']],['Submitted on',$n['submittedOn']],['Days in review',(string)$d],['Status','Submitted for review']],
                    'sections'=>[['heading'=>'Documents and samples submitted','head'=>['No.','Reference','Title / description','Rev','Review code','Reviewer comment'],'rows'=>$rows],['heading'=>'Review codes','head'=>['Code','Meaning'],'rows'=>[['A','Approved, proceed'],['B','Approved with comments, proceed and resubmit'],['C','Rejected, revise and resubmit']]],['heading'=>'Reviewer','head'=>['Reviewed by','Overall code','Signature','Date'],'rows'=>[['','','','']]]]];
            case 'package_scope_viewer':
                return['type'=>'package_scope','title'=>'Package scope: '.$n['packageReference'],'headline'=>count($n['deliverables']).' deliverables in package '.$n['packageReference'],'meta'=>[['Package',$n['packageReference']],['Date',$today]],'sections'=>[['heading'=>'Scope of work','text'=>$n['scope']],['heading'=>'Deliverables','head'=>['No.','Deliverable','Done'],'rows'=>array_map(fn($r)=>[$r[0],$r[1],'☐'],$this->numbered($n['deliverables']))],['heading'=>'Payment terms','text'=>$n['paymentTerms']],['heading'=>'Acceptance','head'=>['Party','Name','Signature','Date'],'rows'=>[['Main contractor','','',''],['Subcontractor','','','']]]]];
            case 'snag_evidence_upload':
                $rows=[];$i=0;foreach($n['evidenceReferences'] as $line){[$f,$desc]=self::columns($line,2);$rows[]=[(string)++$i,$f,$desc!==''?$desc:'-'];}
                return['type'=>'snag_closeout','title'=>'Snag close-out: '.$n['snagReference'],'headline'=>'Snag '.$n['snagReference'].' rectified on '.$n['completedOn'].', '.count($rows).' evidence item'.(count($rows)===1?'':'s').', ready for re-inspection','meta'=>[['Snag',$n['snagReference']],['Completed on',$n['completedOn']],['Evidence items',(string)count($rows)],['Status','Ready for re-inspection']],'sections'=>[['heading'=>'Completion statement','text'=>$n['completionStatement']],['heading'=>'Evidence','head'=>['No.','Photo / file','Shows'],'rows'=>$rows],['heading'=>'Re-inspection','head'=>['Inspected by','Accepted / rejected','Signature','Date'],'rows'=>[['','','','']]]]];
            case 'catalogue_manager':
                $lt=$n['leadTimeDays'];$eta=(new DateTimeImmutable($today))->modify('+'.(int)ceil($lt).' days')->format('Y-m-d');
                return['type'=>'product_sheet','title'=>'Product data: '.$n['productCode'].' '.$n['productName'],'headline'=>$this->rand($n['unitPrice']).' excl. VAT ('.$this->rand($n['unitPrice']*(1+$vat)).' incl.), '.$n['availability'].', lead time '.$this->trim0($lt).' days','meta'=>[['Product code',$n['productCode']],['Product',$n['productName']],['Unit price (excl. VAT)',$this->rand($n['unitPrice'])],['VAT at 15 %',$this->rand($n['unitPrice']*$vat)],['Unit price (incl. VAT)',$this->rand($n['unitPrice']*(1+$vat))],['Availability',$n['availability']],['Lead time',$this->trim0($lt).' days ('.number_format($lt/7,1).' weeks)'],['Earliest delivery if ordered today',$eta]],
                    'sections'=>[['heading'=>'Price breaks (list price, no discount)','head'=>['Quantity','Excl. VAT','Incl. VAT'],'rows'=>array_map(fn($q)=>[(string)$q,$this->rand($n['unitPrice']*$q),$this->rand($n['unitPrice']*$q*(1+$vat))],[1,10,50,100])]]];
            case 'quote_response':
                $sub=$n['quantity']*$n['unitRate'];$d=$this->daysFrom($today,$n['validUntil']);
                return['type'=>'quotation','title'=>'Quotation '.$n['quoteNumber'].' for '.$n['rfqReference'],'headline'=>'Quote total '.$this->rand($sub*(1+$vat)).' incl. VAT, valid until '.$n['validUntil'].' ('.$this->dueText($d).')','meta'=>[['Quote number',$n['quoteNumber']],['In response to',$n['rfqReference']],['Date',$today],['Valid until',$n['validUntil']]],
                    'sections'=>[['heading'=>'Pricing','head'=>['Quantity','Unit rate','Amount'],'rows'=>[[$this->trim0($n['quantity']),$this->rand($n['unitRate']),$this->rand($sub)]],'foot'=>[['','Subtotal (excl. VAT)',$this->rand($sub)],['','VAT at 15 %',$this->rand($sub*$vat)],['','Total (incl. VAT)',$this->rand($sub*(1+$vat))]]],['heading'=>'Qualifications','head'=>['No.','Qualification'],'rows'=>$this->numbered($n['qualifications'])]]];
            case 'delivery_note':
                $rows=[];$short=0;$i=0;foreach($n['items'] as $line){[$it,$o,$dl,$un]=self::columns($line,4);$oo=$this->num($o);$dd=$dl!==''?$this->num($dl):$oo;$sh=max(0,$oo-$dd);if($sh>0)$short++;$rows[]=[(string)++$i,$it,$o!==''?$this->trim0($oo):'-',$this->trim0($dd),$un,$sh>0?'SHORT '.$this->trim0($sh):'Complete'];}
                return['type'=>'delivery_note','title'=>'Delivery note '.$n['noteNumber'],'headline'=>count($rows).' line'.(count($rows)===1?'':'s').' delivered to '.$n['recipient'].' on '.$n['deliveredOn'].($short?', '.$short.' short':', all complete'),'meta'=>[['Delivery note',$n['noteNumber']],['Order (PO)',$n['poReference']??'-'],['Delivered to',$n['recipient']],['Delivered on',$n['deliveredOn']],['Lines short',(string)$short]],
                    'sections'=>[['heading'=>'Goods delivered','head'=>['No.','Item','Ordered','Delivered','Unit','Status'],'rows'=>$rows],['heading'=>'Proof of delivery','head'=>['Received by (print)','Signature','Date and time','Condition'],'rows'=>[['','','','']]]]];
            case 'warranty_upload':
                $d=$this->daysFrom($today,$n['expiresOn']);$st=$d<0?'EXPIRED':($d<=90?'Expires within 90 days':'Valid');
                return['type'=>'warranty','title'=>'Warranty '.$n['certificateReference'].': '.$n['product'],'headline'=>$st.': '.($d<0?'expired '.abs($d).' days ago':number_format($d/365.25,1).' years ('.$d.' days) left, to '.$n['expiresOn']),'meta'=>[['Certificate',$n['certificateReference']],['Product / system',$n['product']],['Expires on',$n['expiresOn']],['Days left',(string)max(0,$d)],['Status',$st]],'sections'=>[['heading'=>'Documents on file','head'=>['No.','Document'],'rows'=>$this->numbered($n['evidenceReferences'])]]];
            case 'cad_upload_check':
                $ok=['dwg','dxf','ifc','rvt','pdf','nwd'];$rows=[];$bad=0;
                foreach($n['fileReferences'] as $line){[$no,$file]=self::columns($line,2);$file=$file!==''?$file:$no;$issues=[];$ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));
                    if(!in_array($ext,$ok,true))$issues[]='file type .'.($ext!==''?$ext:'none').' is not DWG/DXF/IFC/RVT/PDF/NWD';
                    if(stripos($file,(string)$n['revision'])===false)$issues[]='revision '.$n['revision'].' not in the file name';
                    if(stripos(str_replace(['_',' '],'-',$file),$no)===false)$issues[]='drawing number '.$no.' not in the file name';
                    if(preg_match('/\s/',$file))$issues[]='spaces in the file name';
                    if($issues)$bad++;$rows[]=[$no,$file,strtoupper($ext),$issues?implode('; ',$issues):'OK'];}
                return['type'=>'cad_check','title'=>'CAD / BIM file check: '.$n['discipline'].' rev '.$n['revision'],'headline'=>count($rows).' file'.(count($rows)===1?'':'s').' checked, '.($bad?$bad.' with problems':'all OK'),'meta'=>[['Discipline',$n['discipline']],['Expected revision',$n['revision']],['Files',(string)count($rows)],['Files with problems',(string)$bad],['Checked on',$today]],'sections'=>[['heading'=>'File checks','head'=>['Drawing','File','Type','Result'],'rows'=>$rows],['heading'=>'Also check before issue','head'=>['No.','Item','Checked'],'rows'=>array_map(fn($r)=>[$r[0],$r[1],'☐'],$this->numbered($n['checkScope']))]]];
            case 'freelancer_timesheet':
                $days=$this->daysFrom($n['periodStart'],$n['periodEnd'])+1;$amt=$n['hours']*$n['hourlyRate'];
                return['type'=>'freelancer_claim','title'=>'Timesheet claim: '.$n['worker'],'headline'=>$this->trim0($n['hours']).' hours at '.$this->rand($n['hourlyRate']).' = '.$this->rand($amt),'meta'=>[['Freelancer',$n['worker']],['Period',$n['periodStart'].' to '.$n['periodEnd'].' ('.$days.' days)'],['Hours',$this->trim0($n['hours'])],['Average per day',$this->trim0(round($n['hours']/max(1,$days),2))],['Rate',$this->rand($n['hourlyRate']).' per hour']],
                    'sections'=>[['heading'=>'Claim','head'=>['Item','Hours','Rate','Amount'],'rows'=>[['Professional time',$this->trim0($n['hours']),$this->rand($n['hourlyRate']),$this->rand($amt)]],'foot'=>[['Total claimed','','',$this->rand($amt)]]],['heading'=>'Work done','text'=>$n['deliverableNotes']],['heading'=>'Supervisor approval','head'=>['Approved by','Hours approved','Signature','Date'],'rows'=>[['','','','']]]]];
            case 'deliverable_submission':
                return['type'=>'deliverable','title'=>'Deliverable '.$n['reference'].': '.$n['title'],'headline'=>count($n['evidenceReferences']).' file'.(count($n['evidenceReferences'])===1?'':'s').' submitted on '.$n['submittedOn'].' for sign-off by '.$n['supervisor'],'meta'=>[['Reference',$n['reference']],['Deliverable',$n['title']],['Submitted on',$n['submittedOn']],['Sign-off by',$n['supervisor']],['Status','Awaiting sign-off']],'sections'=>[['heading'=>'Files submitted','head'=>['No.','File','SHA-256 (first 16)'],'rows'=>array_map(function($r){[$f,$h]=self::columns($r[1],2);if($h===''&&preg_match('/\A(.+?)\s+([a-f0-9]{64})\z/i',$r[1],$m)===1){$f=$m[1];$h=$m[2];}return[$r[0],$f,$h!==''?substr($h,0,16).'…':'Stored file'];},$this->numbered($n['evidenceReferences']))],['heading'=>'Sign-off','head'=>['Supervisor','Accepted / returned','Comments','Signature','Date'],'rows'=>[[$n['supervisor'],'','','','']]]]];
            case 'admin_governance':
                $rows=[];$by=[];$i=0;foreach($n['findings'] as $line){[$f,$sev,$own,$due]=self::columns($line,4);$sev=$sev!==''?ucfirst(strtolower($sev)):'Medium';$by[$sev]=($by[$sev]??0)+1;$rows[]=[(string)++$i,$f,$sev,$own!==''?$own:'-',$due!==''?$due:'-','Open'];}
                $order=['Critical','High','Medium','Low'];uksort($by,fn($a,$b)=>(array_search($a,$order,true)===false?9:array_search($a,$order,true))<=>(array_search($b,$order,true)===false?9:array_search($b,$order,true)));
                return['type'=>'governance_review','title'=>'Governance review: '.$n['reviewTitle'],'headline'=>count($rows).' finding'.(count($rows)===1?'':'s').': '.implode(', ',array_map(fn($k,$v)=>$v.' '.strtolower($k),array_keys($by),$by)),'meta'=>[['Review',$n['reviewTitle']],['Reviewed on',$n['reviewedOn']],['Findings',(string)count($rows)]],
                    'sections'=>[['heading'=>'Scope','text'=>$n['scope']],['heading'=>'Findings by severity','head'=>['Severity','Count'],'rows'=>array_map(fn($k,$v)=>[$k,(string)$v],array_keys($by),$by)],['heading'=>'Findings register','head'=>['No.','Finding','Severity','Owner','Due','Status'],'rows'=>$rows]]];
            case 'audit_trail_viewer':
                return['type'=>'audit_report','title'=>'Audit trail: '.$n['dateFrom'].' to '.$n['dateTo'],'headline'=>'Audit events from '.$n['dateFrom'].' to '.$n['dateTo'],'meta'=>[['From',$n['dateFrom']],['To',$n['dateTo']],['Action filter',$n['actionFilter']??'All actions'],['User filter',$n['userReference']??'All users'],['Purpose',$n['purpose']]],'sections'=>[]];
            case 'ai_review_queue':
                return['type'=>'ai_review','title'=>'AI output review: '.$n['outputReference'],'headline'=>'Decision: '.ucfirst(strtolower($n['decision'])).' on '.$n['reviewedOn'],'meta'=>[['Output',$n['outputReference']],['Decision',ucfirst(strtolower($n['decision']))],['Reviewed on',$n['reviewedOn']],['Sent outside the platform','No']],'sections'=>[['heading'=>'Reviewer note','text'=>$n['reviewNote']]]];
            case 'payment_rate_config':
                $pf=$n['platformFeePercent'];$ef=$n['escrowFeePercent'];
                return['type'=>'rate_card','title'=>'Payment rate card: '.$n['configName'],'headline'=>'Platform fee '.$this->trim0($pf).' % + escrow fee '.$this->trim0($ef).' % = '.$this->trim0($pf+$ef).' % from '.$n['effectiveDate'],'meta'=>[['Configuration',$n['configName']],['Effective from',$n['effectiveDate']],['Platform fee',$this->trim0($pf).' % ('.(int)round($pf*100).' basis points)'],['Escrow fee',$this->trim0($ef).' % ('.(int)round($ef*100).' basis points)']],
                    'sections'=>[['heading'=>'What a payment costs','head'=>['Payment','Platform fee','Escrow fee','Total fees','Payee receives'],'rows'=>array_map(fn($v)=>[$this->rand($v),$this->rand($v*$pf/100),$this->rand($v*$ef/100),$this->rand($v*($pf+$ef)/100),$this->rand($v*(1-($pf+$ef)/100))],[10000,100000,1000000])],['heading'=>'Reason for change','text'=>$n['reason']]]];
            case 'user_verification_console':
                return['type'=>'verification_decision','title'=>'Verification decision: '.$n['userReference'],'headline'=>$this->label($n['verificationType']).': '.$this->label($n['verificationStatus']),'meta'=>[['User / submission',$n['userReference']],['Check',$this->label($n['verificationType'])],['Decision',$this->label($n['verificationStatus'])],['Reviewed on',$n['reviewedOn']]],'sections'=>[['heading'=>'Evidence reviewed','head'=>['No.','Evidence'],'rows'=>$this->numbered($n['evidenceReferences'])]]];
            case 'fee_tariff_editor':
                $b=$n['basePercent'];
                return['type'=>'fee_tariff','title'=>'Fee tariff: '.$n['tariffName'],'headline'=>$n['profession'].' base fee '.$this->trim0($b).' % of construction value from '.$n['effectiveDate'],'meta'=>[['Tariff',$n['tariffName']],['Profession',$n['profession']],['Effective from',$n['effectiveDate']],['Base rate',$this->trim0($b).' % ('.(int)round($b*100).' basis points)']],
                    'sections'=>[['heading'=>'Fee at this rate','head'=>['Construction value','Fee (excl. VAT)','VAT at 15 %','Fee (incl. VAT)'],'rows'=>array_map(fn($v)=>[$this->rand($v),$this->rand($v*$b/100),$this->rand($v*$b/100*$vat),$this->rand($v*$b/100*(1+$vat))],[500000,1000000,5000000,10000000])],['heading'=>'Notes','text'=>$n['notes']]]];
        }
        return null;
    }
    private function trim0(float|int $v):string{return rtrim(rtrim(number_format((float)$v,2,'.',''),'0'),'.');}
    private function cents(float|int $value):int{$cents=(int)round($value*100);if($cents<0||$cents>9_000_000_000_000)throw new ToolException('invalid_tool_input');return$cents;}
    private function title(string $fallback,array $values):string{foreach(['title','registerTitle','briefTitle','activityTitle','reviewTitle','productName','checklistTitle','subject']as$key)if(is_string($values[$key]??null)&&$values[$key]!=='')return$values[$key];return$fallback;}
    private function reference(array $values):?string{foreach(['reference','issueNumber','projectReference','tenderReference','claimReference','packageReference','snagReference','rfiReference','rfqReference','quoteNumber','noteNumber','certificateReference','outputReference','userReference','tariffName','configName','productCode']as$key)if(is_string($values[$key]??null)&&$values[$key]!=='')return$values[$key];return null;}
    private function value(mixed$value,string$type):mixed
    {
        if($type==='optional_string'&&($value===null||$value===''))return null;
        if(in_array($type,['string','text','optional_string'],true)){if(!is_string($value)||trim($value)===''||mb_strlen(trim($value))>($type==='text'?5000:500))throw new ToolException('invalid_tool_input');return trim($value);}
        if($type==='enum'){if(!is_string($value)||preg_match('/^[a-z0-9_]{1,80}$/',$value)!==1)throw new ToolException('invalid_tool_input');return$value;} if($type==='date'){if(!is_string($value))throw new ToolException('invalid_tool_input');$date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);if(!$date instanceof DateTimeImmutable||$date->format('Y-m-d')!==$value)throw new ToolException('invalid_tool_input');return$value;}
        if($type==='lines'){if(is_string($value))$value=preg_split('/\R/u',$value,-1,PREG_SPLIT_NO_EMPTY);if(!is_array($value)||$value===[]||count($value)>200)throw new ToolException('invalid_tool_input');$out=[];foreach($value as$item){if(!is_string($item)||trim($item)===''||mb_strlen(trim($item))>1000)throw new ToolException('invalid_tool_input');$out[]=trim($item);}return$out;}
        if(in_array($type,['positive_number','non_negative_number','money','percentage'],true)){if(!is_int($value)&&!is_float($value)&&!(is_string($value)&&is_numeric($value)))throw new ToolException('invalid_tool_input');$number=round((float)$value,4);$minimum=$type==='positive_number'?0.0001:0;if(!is_finite($number)||$number<$minimum||$number>1_000_000_000||($type==='percentage'&&$number>100))throw new ToolException('invalid_tool_input');return$number;}
        throw new ToolException('invalid_tool_definition');
    }
}
