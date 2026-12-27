<?php

declare(strict_types=1);

namespace Architex\Platform\Toolbox;

use Architex\Platform\Audit\AuditService;
use Architex\Platform\Authorization\PermissionService;
use Architex\Platform\Authorization\PlatformRoleService;
use Architex\Platform\SiteExecution\SiteExecutionException;
use Architex\Platform\SiteExecution\SiteExecutionService;
use Architex\Platform\Trust\TrustException;
use Architex\Platform\Trust\VerificationService;
use Architex\Platform\Identity\Identifier;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Round 6: turns a standalone record tool into its real module action. The tool form stays the same; the run now
 * writes the record in the module that owns it (site RFIs, snags, verification reviews) or reads the module's own
 * data (audit trail). The module services keep their own permission checks, validation and audit entries; this class
 * adds the project-assignment rule, the toolbox audit link and the tool-specific lookups.
 */
final readonly class ModuleToolActions
{
    public const WIRED = ['catalogue_manager','quote_response','delivery_note','freelancer_timesheet','deliverable_submission','ai_review_queue','material_procurement','package_scope_viewer','plant_register','workforce_timesheet','tender_bid_bench','soft_cost_estimator','proposal_comparison','cpd_standalone','freelancer_resource_centre','admin_governance','payment_rate_config','rfi_generator','rfi_response','snag_creator','user_verification_console','audit_trail_viewer','payment_claim_builder','drawing_register','brief_wizard','technical_brief','warranty_upload','shop_drawing_submission','doc_control_issue','payment_dashboard','progress_viewer','cad_upload_check','snag_evidence_upload','fee_tariff_editor'];
    public const RFI_DISCIPLINES = ['architectural','structural','civil','electrical','mechanical','quantity_surveying'];
    public const SNAG_PRIORITIES = ['low','medium','high','critical'];
    public const VERIFICATION_KINDS = ['professional_registration','company_document','insurance_compliance','contractor_supplier_compliance'];
    public const VERIFICATION_DECISIONS = ['manually_reviewed','externally_verified','rejected'];

    public function __construct(private PDO $pdo,private SiteExecutionService $site,private VerificationService $verification){}

    public function handles(string $toolId): bool
    {
        return in_array($toolId,self::WIRED,true);
    }

    /**
     * @param array<string,mixed> $record output of StandaloneRecordToolService::calculate (validated input)
     * @param array<string,mixed> $context organisationId, userId, role, assignment
     * @return array<string,mixed>
     */
    public function perform(string $toolId,array $record,array $context): array
    {
        $out=$this->performModule($toolId,$record,$context);
        try{return $this->withLiveLists($toolId,$out,$context);}catch(\PDOException){return $out;}
    }

    /**
     * Adds the module's live list to the tool's output document: the project's drawing register, the project's
     * snag list (or the user's own unassigned snags), the user's CPD log with yearly totals, the company's checklists.
     * @param array<string,mixed> $out @param array<string,mixed> $context @return array<string,mixed>
     */
    private function withLiveLists(string $toolId,array $out,array $context): array
    {
        if(!is_array($out['document']??null))return $out;
        $o=(string)$context['organisationId'];$u=(string)$context['userId'];$a=$context['assignment']??[];$p=is_array($a)&&($a['mode']??'')==='internal_project'&&is_string($a['projectId']??null)&&$a['projectId']!==''?strtolower($a['projectId']):null;
        $q=function(string $sql,array $args):array{$s=$this->pdo->prepare($sql);$s->execute($args);return $s->fetchAll(PDO::FETCH_ASSOC);};
        $lbl=static fn(string $v):string=>ucfirst(str_replace('_',' ',$v));
        if($toolId==='drawing_register'&&$p!==null){
            $rows=$q("SELECT e.drawing_number,e.title,COALESCE(e.scale_label,'') scale_label,r.revision_code,e.status,e.issue_purpose FROM drawing_register_entries e JOIN document_revisions r ON r.id=e.revision_id WHERE e.organisation_id=UNHEX(:o) AND e.project_id=UNHEX(:p) AND e.status<>'superseded' ORDER BY e.drawing_number LIMIT 300",['o'=>$o,'p'=>$p]);
            $out['document']['sections'][]=['heading'=>'Project drawing register (current revisions, '.count($rows).' drawings)','head'=>['Drawing number','Title','Scale','Rev','Status','Issued for'],'rows'=>array_map(static fn($r)=>[(string)$r['drawing_number'],(string)(str_starts_with((string)$r['title'],(string)$r['drawing_number'].' ')?substr((string)$r['title'],strlen((string)$r['drawing_number'])+1):$r['title']),(string)$r['scale_label'],(string)$r['revision_code'],$lbl((string)$r['status']),$lbl((string)$r['issue_purpose'])],$rows)];
        }
        if($toolId==='snag_creator'){
            if($p!==null){$rows=$q("SELECT location_label,description,priority,responsible_party,DATE(due_at) due,status FROM site_snags WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) ORDER BY FIELD(status,'open','allocated','ready_for_reinspection','closed','rejected'),FIELD(priority,'critical','high','medium','low'),due_at LIMIT 300",['o'=>$o,'p'=>$p]);$heading='Project snag list';}
            else{$rows=array_map(static function($r){$i=json_decode((string)$r['i'],true)?:[];return['location_label'=>$i['location']??'','description'=>$i['description']??'','priority'=>$i['priority']??'','responsible_party'=>$i['responsibleParty']??'','due'=>$i['dueDate']??'','status'=>'unassigned draft'];},$q("SELECT input_payload i FROM tool_runs WHERE organisation_id=UNHEX(:o) AND user_id=UNHEX(:u) AND tool_id='snag_creator' AND status IN ('completed','issued') AND project_id IS NULL ORDER BY created_at DESC LIMIT 200",['o'=>$o,'u'=>$u]));$heading='Your snag list (not yet in a project)';
                $i=$out['input'];array_unshift($rows,['location_label'=>$i['location'],'description'=>$i['description'],'priority'=>$i['priority'],'responsible_party'=>$i['responsibleParty'],'due'=>$i['dueDate'],'status'=>'unassigned draft']);}
            $open=count(array_filter($rows,static fn($r)=>!in_array($r['status'],['closed','rejected'],true)));
            $n=0;$out['document']['sections'][]=['heading'=>$heading.': '.count($rows).' snags, '.$open.' open','head'=>['No.','Location','Defect','Priority','Responsible','Due','Status'],'rows'=>array_map(static function($r)use(&$n,$lbl){return[(string)++$n,(string)$r['location_label'],mb_substr((string)$r['description'],0,160),$lbl((string)$r['priority']),(string)$r['responsible_party'],(string)$r['due'],$lbl((string)$r['status'])];},$rows)];
        }
        if($toolId==='cpd_standalone'){
            $rows=$q("SELECT title,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.provider')) provider,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.completedOn')) d,CAST(JSON_EXTRACT(payload,'$.hours') AS DECIMAL(8,2)) h FROM module_records WHERE organisation_id=UNHEX(:o) AND created_by=UNHEX(:u) AND module_key='cpd_activity_log' ORDER BY d DESC LIMIT 500",['o'=>$o,'u'=>$u]);
            $years=[];foreach($rows as $r){$y=substr((string)$r['d'],0,4);$years[$y]=($years[$y]??0)+(float)$r['h'];}krsort($years);
            $fmt=static fn($v)=>rtrim(rtrim(number_format((float)$v,2,'.',''),'0'),'.');
            $total=array_sum($years);$yr=substr((string)$out['input']['completedOn'],0,4);
            $out['document']['headline']=$fmt($out['input']['hours']).' hours logged. '.$fmt($years[$yr]??0).' hours in '.$yr.', '.$fmt($total).' hours on record';
            $out['document']['sections'][]=['heading'=>'Hours per year','head'=>['Year','Activities','Hours'],'rows'=>array_map(static fn($y)=>[(string)$y,(string)count(array_filter($rows,static fn($r)=>substr((string)$r['d'],0,4)===(string)$y)),$fmt($years[$y])],array_keys($years)),'foot'=>[['Total',(string)count($rows),$fmt($total)]]];
            $out['document']['sections'][]=['heading'=>'Your CPD log','head'=>['Date','Activity','Provider','Hours'],'rows'=>array_map(static fn($r)=>[(string)$r['d'],(string)$r['title'],(string)$r['provider'],$fmt($r['h'])],$rows)];
        }
        if($toolId==='freelancer_resource_centre'){
            $rows=$q("SELECT title,JSON_LENGTH(JSON_EXTRACT(payload,'$.items')) n,DATE(created_at) d FROM module_records WHERE organisation_id=UNHEX(:o) AND module_key='freelancer_resources' ORDER BY created_at DESC LIMIT 100",['o'=>$o]);
            $out['document']['sections'][]=['heading'=>'Company resource centre ('.count($rows).' checklists)','head'=>['Checklist','Items','Added'],'rows'=>array_map(static fn($r)=>[(string)$r['title'],(string)$r['n'],(string)$r['d']],$rows)];
        }
        return $out;
    }

    /** @param array<string,mixed> $record @param array<string,mixed> $context @return array<string,mixed> */
    private function performModule(string $toolId,array $record,array $context): array
    {
        $organisationId=(string)($context['organisationId']??'');$userId=(string)($context['userId']??'');$role=(string)($context['role']??'');
        if($organisationId===''||$userId==='')throw new ToolException('tool_context_missing');
        $in=$record['input'];
        $a0=$context['assignment']??[];$inProject=is_array($a0)&&($a0['mode']??'')==='internal_project'&&is_string($a0['projectId']??null)&&$a0['projectId']!=='';
        if(!$inProject&&in_array($toolId,self::PROJECT_BOUND,true)){
            if(in_array($toolId,['payment_dashboard','package_scope_viewer','progress_viewer'],true))return $this->outsideProjectRead($toolId,$record,$context);
            return $this->unassignedDraft($toolId,$record);
        }
        try{
            $result=match($toolId){
                'rfi_generator'=>$this->createRfi($organisationId,$userId,$role,$this->projectId($context),$in),
                'rfi_response'=>$this->respondRfi($organisationId,$userId,$role,$this->projectId($context),$in),
                'snag_creator'=>$this->createSnag($organisationId,$userId,$role,$this->projectId($context),$in),
                'user_verification_console'=>$this->reviewVerification($organisationId,$userId,$in),
                'audit_trail_viewer'=>$this->readAudit($organisationId,$userId,$role,$in,$inProject?(string)$a0['projectId']:null),
                'payment_claim_builder'=>$this->submitClaim($organisationId,$userId,$role,$this->projectId($context),$in),
                'drawing_register'=>$this->registerDrawings($organisationId,$userId,$role,$this->projectId($context),$in),
                'brief_wizard'=>$this->guidedBrief($organisationId,$userId,$this->projectId($context),$in),
                'technical_brief'=>$this->controlledDocument($organisationId,$userId,$role,$this->projectId($context),'specification','general','for_review',(string)$in['title'],'T1',$this->technicalBriefNotes($in)),
                'warranty_upload'=>$this->controlledDocument($organisationId,$userId,$role,$this->projectId($context),'warranty','general','closeout',$in['certificateReference'].' '.$in['product'],'W1','Warranty certificate '.$in['certificateReference'].' for '.$in['product'].'. Expires on '.$in['expiresOn'].".\nEvidence:\n".implode("\n",$in['evidenceReferences'])),
                'shop_drawing_submission'=>$this->shopDrawing($organisationId,$userId,$role,$this->projectId($context),$in),
                'doc_control_issue'=>$this->issueTransmittal($organisationId,$userId,$role,$this->projectId($context),$in),
                'payment_dashboard'=>$this->paymentStatus($organisationId,$this->projectId($context),$in),
                'progress_viewer'=>$this->projectProgress($organisationId,$userId,$this->projectId($context),$in),
                'cad_upload_check'=>$this->checkCad($organisationId,$this->projectId($context),$in),
                'snag_evidence_upload'=>$this->snagEvidence($organisationId,$userId,$role,$this->projectId($context),$in),
                'fee_tariff_editor'=>$this->feeTariff($organisationId,$userId,$role,$in),
                'material_procurement'=>$this->materialPackage($organisationId,$userId,$role,$this->projectId($context),$in),
                'package_scope_viewer'=>$this->packageScope($organisationId,$userId,$this->projectId($context),$in),
                'plant_register'=>$this->plantItem($organisationId,$userId,$role,$this->projectId($context),$in),
                'workforce_timesheet'=>$this->workforceTimesheet($organisationId,$userId,$role,$this->projectId($context),$in),
                'tender_bid_bench'=>$this->tenderBid($organisationId,$userId,$role,$this->projectId($context),$in),
                'soft_cost_estimator'=>$this->softCost($organisationId,$userId,$role,$this->projectId($context),$in),
                'proposal_comparison'=>$this->compareProposals($organisationId,$userId,$role,$this->projectId($context),$in),
                'cpd_standalone'=>$this->cpdActivity($organisationId,$userId,$role,$context,$in),
                'freelancer_resource_centre'=>$this->freelancerChecklist($organisationId,$userId,$role,$in),
                'admin_governance'=>$this->governanceReview($organisationId,$userId,$role,$in,$inProject?(string)$a0['projectId']:null),
                'payment_rate_config'=>$this->paymentRate($organisationId,$userId,$in),
                'catalogue_manager'=>$this->catalogueRevision($organisationId,$userId,$role,$this->projectId($context),$in),
                'quote_response'=>$this->supplierQuote($organisationId,$userId,$role,$this->projectId($context),$in),
                'delivery_note'=>$this->deliveryNote($organisationId,$userId,$role,$this->projectId($context),$in),
                'freelancer_timesheet'=>$this->freelancerTimesheet($organisationId,$userId,$role,$in,$inProject?strtolower((string)$a0['projectId']):null),
                'deliverable_submission'=>$this->freelancerDeliverable($organisationId,$userId,$role,$in,$inProject?strtolower((string)$a0['projectId']):null),
                'ai_review_queue'=>$this->aiReview($userId,$in),
                default=>throw new ToolException('unknown_tool'),
            };
        }catch(ToolException $e){throw $e;}
        catch(\PDOException $e){if((string)$e->getCode()==='23000'&&str_contains($e->getMessage(),'Duplicate'))throw new ToolException('tool_record_duplicate');throw $e;}
        catch(SiteExecutionException $e){throw new ToolException($e->getMessage());}
        catch(TrustException $e){throw new ToolException($e->getMessage());}
        catch(\Architex\Platform\SupplierProcurement\SupplierProcurementException|\Architex\Platform\Freelancer\JobTicketMarketplaceException|\Architex\Platform\Agent\AgentOrchestrationException|\Architex\Platform\Procurement\ProcurementException|\Architex\Platform\ModuleRecords\ModuleRecordException|\Architex\Platform\Fees\FeeException|\Architex\Platform\Finance\CommercialControlException|\Architex\Platform\Documents\DocumentException|\Architex\Platform\Brief\BriefException $e){throw new ToolException($e->getMessage());}
        [$module,$recordId,$status,$data]=$result;
        if($recordId!==null)(new AuditService($this->pdo))->append($organisationId,$userId,'toolbox.module_action','tool_module_record',$recordId,['toolId'=>$toolId,'module'=>$module,'status'=>$status]);
        else{$a=$context['assignment']??[];$subject=is_array($a)&&is_string($a['projectId']??null)&&$a['projectId']!==''?strtolower($a['projectId']):$organisationId;(new AuditService($this->pdo))->append($organisationId,$userId,'toolbox.module_read','tool_module_read',$subject,['toolId'=>$toolId,'module'=>$module,'status'=>$status]);}
        if($toolId==='quote_response'&&is_array($data)&&is_string($data['rfqId']??null)){$masked='RFQ '.substr($data['rfqId'],0,8);$record['reference']=$masked;if(is_array($record['input']??null))$record['input']['rfqReference']=$masked;unset($record['recordChecksum']);$record['recordChecksum']=hash('sha256',json_encode(['toolId'=>$toolId,'input'=>$record['input']],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));}
        $record['status']=$status;$record['advisoryOnly']=false;
        $record['moduleRecord']=['module'=>$module,'id'=>$recordId,'status'=>$status,'data'=>$data];
        $record['limitations']='This run wrote to (or read from) the '.$module.' module. The module record is the source of truth; this tool run is the audit link to it.';
        return $this->liveDocument($toolId,$record,$module,$recordId,$status,is_array($data)?$data:[]);
    }

    /**
     * Site diary inside a project: write the entry as the project's daily log (one per date) so it shows
     * in Site execution. Outside a project the entry stays a standalone diary record in the user's company.
     * @param array<string,mixed> $out @param array<string,mixed> $context @return array<string,mixed>
     */
    public function siteDiaryToProject(array $out,array $context): array
    {
        $a=$context['assignment']??[];
        if(!is_array($a)||($a['mode']??'')!=='internal_project'||!is_string($a['projectId']??null)||$a['projectId']===''){$out['moduleRecord']=null;$out['savedTo']='standalone_company_record';return $out;}
        $o=(string)($context['organisationId']??'');$u=(string)($context['userId']??'');$role=(string)($context['role']??'');$p=strtolower($a['projectId']);
        $this->assertWrite($role);
        $weather=trim((string)$out['weather']);$location=trim((string)$out['location']);
        $acts=array_map(static fn($x)=>'Activity: '.$x,(array)$out['activities']);
        $notes=$out['notes']!==null&&trim((string)$out['notes'])!==''?[(string)$out['notes']]:[];
        try{
            $log=$this->site->createDailyLog($o,$u,$role,$p,['logDate'=>$out['date'],'weather'=>mb_substr(($location!==''?$location.': ':'').($weather!==''?$weather:'Not recorded'),0,1000),'labour'=>['Workforce on site'=>(int)$out['labourCount']],'plant'=>(int)$out['plantCount']>0?[(int)$out['plantCount'].' plant items on site']:[],'deliveries'=>array_values((array)$out['deliveries']),'visitors'=>[],'delays'=>array_values((array)$out['delays']),'safetyNotes'=>array_values(array_merge($acts,$notes)),'humanConfirmed'=>true]);
        }catch(SiteExecutionException $e){throw new ToolException($e->getMessage());}
        $out['title']='Site diary entry '.$out['date'];$out['advisoryOnly']=false;$out['savedTo']='project_daily_log';
        $out['moduleRecord']=['module'=>'site_execution.daily_log','id'=>(string)($log['id']??''),'status'=>(string)($log['status']??'submitted'),'data'=>['logDate'=>$out['date'],'projectId'=>$p]];
        $out['limitations']='Written to the project daily log in Site execution. Weather, attendance, plant and delays are as entered and not independently verified.';
        return $out;
    }

    private const PROJECT_BOUND=['rfi_generator','rfi_response','snag_creator','payment_claim_builder','drawing_register','brief_wizard','technical_brief','warranty_upload','shop_drawing_submission','doc_control_issue','payment_dashboard','progress_viewer','cad_upload_check','snag_evidence_upload','material_procurement','package_scope_viewer','plant_register','workforce_timesheet','tender_bid_bench','soft_cost_estimator','proposal_comparison','catalogue_manager','quote_response','delivery_note'];

    /**
     * Outside a project a project tool keeps its checked record in the user's own company as an unassigned draft.
     * Assigning the run to a project later writes it into that project's module (ToolboxEngine::assign).
     * @param array<string,mixed> $record @return array<string,mixed>
     */
    private function unassignedDraft(string $toolId,array $record): array
    {
        $record['status']='unassigned_draft';$record['advisoryOnly']=false;$record['savedTo']='unassigned_draft';
        $record['moduleRecord']=null;
        $record['nextStep']='Assign this run to a project to write it into that project\'s module.';
        $record['limitations']='Saved in your company as an unassigned draft. It is not in any project module until you assign it to a project.';
        return $record;
    }

    /** Readers outside a project: find the claim or package in the user's projects, or list progress across them. @param array<string,mixed> $record @param array<string,mixed> $context @return array<string,mixed> */
    private function outsideProjectRead(string $toolId,array $record,array $context): array
    {
        $o=(string)$context['organisationId'];$u=(string)$context['userId'];$role=(string)($context['role']??'');$in=$record['input'];
        $access=new \Architex\Platform\Authorization\ProjectAccessService($this->pdo);
        $allowed=$access->hasOrganisationWideAccess($role)?null:$access->accessibleProjectIds($o,$u);
        $ok=fn(string $p)=>$allowed===null||in_array($p,$allowed,true);
        $project=null;
        if($toolId==='payment_dashboard'){$q=$this->pdo->prepare('SELECT LOWER(HEX(b.project_id)) FROM commercial_payment_claims c JOIN commercial_baselines b ON b.id=c.baseline_id WHERE c.organisation_id=UNHEX(:o) AND LOWER(c.claim_number)=LOWER(:n)');$q->execute(['o'=>$o,'n'=>trim((string)$in['reference'])]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $p)if($ok((string)$p)){$project=(string)$p;break;}if($project===null)return $this->ownTracking($toolId,$record,$o,$allowed);}
        if($toolId==='package_scope_viewer'){$q=$this->pdo->prepare('SELECT LOWER(HEX(project_id)) FROM procurement_packages WHERE organisation_id=UNHEX(:o) AND package_number=:n');$q->execute(['o'=>$o,'n'=>trim((string)$in['packageReference'])]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $p)if($ok((string)$p)){$project=(string)$p;break;}if($project===null)return $this->ownTracking($toolId,$record,$o,$allowed);}
        if($toolId==='progress_viewer'&&trim((string)($in['projectReference']??''))!==''){$q=$this->pdo->prepare('SELECT LOWER(HEX(id)) FROM projects WHERE organisation_id=UNHEX(:o) AND (LOWER(project_code)=LOWER(:n) OR LOWER(project_name)=LOWER(:m))');$q->execute(['o'=>$o,'n'=>trim((string)$in['projectReference']),'m'=>trim((string)$in['projectReference'])]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $p)if($ok((string)$p)){$project=(string)$p;break;}}
        if($project!==null){$context['assignment']=['mode'=>'internal_project','projectId'=>$project];$out=$this->perform($toolId,$record,$context);$out['foundInProject']=$project;return $out;}
        $q=$this->pdo->prepare('SELECT LOWER(HEX(id)) FROM projects WHERE organisation_id=UNHEX(:o) ORDER BY created_at DESC LIMIT 50');$q->execute(['o'=>$o]);$rows=[];
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $p){if(!$ok((string)$p))continue;[, , ,$d]=$this->projectProgress($o,$u,(string)$p,$in);$d['projectId']=(string)$p;$rows[]=$d;}
        $record['status']='read';$record['advisoryOnly']=false;
        $record['moduleRecord']=['module'=>'projects.progress','id'=>null,'status'=>'read','data'=>['scope'=>'all_my_projects','projects'=>$rows,'projectCount'=>count($rows)]];
        $record['limitations']='Progress across the projects you can see in this company. Counts come from each project\'s modules; the reported percentage is as entered.';
        return $this->liveDocument($toolId,$record,'projects.progress',null,'read',$record['moduleRecord']['data']);
    }


    /**
     * Adds what the project module holds (or now holds) to the tool's output document, so the sheet shows live data, not only the entered figures.
     * @param array<string,mixed> $record @param array<string,mixed> $data @return array<string,mixed>
     */
    private function liveDocument(string $toolId,array $record,string $module,?string $recordId,string $status,array $data): array
    {
        if(!is_array($record['document']??null))return $record;$d=$record['document'];$r=fn($c)=>'R '.number_format(((int)$c)/100,2,'.',' ');$h=fn($k)=>ucfirst(str_replace('_',' ',(string)$k));
        if($toolId==='quote_response'&&is_string($data['rfqId']??null)){$ref='RFQ '.substr($data['rfqId'],0,8);foreach(($d['meta']??[])as$i=>$m)if(($m[0]??'')==='In response to')$d['meta'][$i][1]=$ref;$d['title']=preg_replace('~ for \S+\z~',' for '.$ref,(string)($d['title']??''));}
        $d['meta'][]=['Saved in',$h(str_replace('.',' / ',$module)).($recordId!==null?' (record '.substr($recordId,0,8).')':'').', status '.$h($status)];
        switch($toolId){
            case 'payment_dashboard':
                $c=$data['claim']??[];
                $d['sections'][]=['heading'=>'Claim on the project','head'=>['Claim','Status','Claimed to date','Certificate','Milestone','Milestone due','Submitted'],'rows'=>[[(string)($c['claimNumber']??''),$h($c['status']??''),$r($c['claimedToDateCents']??0),$h($c['certificateStatus']??'none yet'),(string)($c['milestone']??'-'),(string)($c['dueDate']??'-'),(string)($c['submittedAt']??'-')]]];
                $d['sections'][]=['heading'=>'Check against your figure','head'=>['Your amount','Project claimed to date','Matches'],'rows'=>[[$r($data['expectedCents']??0),$r($c['claimedToDateCents']??0),!empty($data['amountMatches'])?'Yes':'No, check the claim']]];
                $d['sections'][]=['heading'=>'All payment claims on this project ('.(int)($data['claimsOnProject']??0).')','head'=>['Claim','Status','Claimed to date','Certificate','Submitted'],'rows'=>array_map(fn($x)=>[(string)$x['claimNumber'],$h($x['status']),$r($x['claimedToDateCents']??0),$h($x['certificateStatus']??'none yet'),(string)($x['submittedAt']??'-')],(array)($data['claims']??[]))];
                break;
            case 'package_scope_viewer':
                array_unshift($d['sections'],['heading'=>'Package on the project','head'=>['Package','Title','Status','Method','Estimated value','Closes'],'rows'=>[[(string)($data['packageNumber']??''),(string)($data['title']??''),$h($data['status']??''),$h($data['procurementMethod']??''),isset($data['estimatedValueZar'])?'R '.number_format((float)$data['estimatedValueZar'],2,'.',' '):'-',(string)($data['deadlineAt']??'-')]]],['heading'=>'Scope on the package record','text'=>(string)($data['scopeSummary']??'')]);
                if(($data['requiredReturnables']??[])!==[])$d['sections'][]=['heading'=>'Returnables the package asks for','head'=>['No.','Returnable'],'rows'=>array_map(fn($x,$i)=>[(string)($i+1),is_string($x)?$x:json_encode($x)],array_values((array)$data['requiredReturnables']),array_keys(array_values((array)$data['requiredReturnables'])))];
                break;
            case 'progress_viewer':
                if(isset($data['projects'])){$d['sections'][]=['heading'=>'Your projects ('.(int)$data['projectCount'].')','head'=>['Project','Phase','Open RFIs','Open snags','Documents','Payment claims'],'rows'=>array_map(fn($x)=>[(string)$x['project'],$h($x['phase']),(string)$x['openRfis'],(string)$x['openSnags'],(string)$x['documents'],(string)$x['paymentClaims']],(array)$data['projects'])];break;}
                $d['sections'][]=['heading'=>'Live project status','head'=>['Project','Phase','Open RFIs','Open snags','Documents','Payment claims'],'rows'=>[[(string)($data['project']??''),$h($data['phase']??''),(string)($data['openRfis']??0),(string)($data['openSnags']??0),(string)($data['documents']??0),(string)($data['paymentClaims']??0)]]];
                break;
            case 'cad_upload_check':
                $d['sections'][]=['heading'=>'Against the project drawing register ('.(int)($data['found']??0).' of '.(int)($data['checked']??0).' found)','head'=>['Drawing','Register status','Register revision','Project file','Register check'],'rows'=>array_map(fn($x)=>[(string)$x['reference'],is_array($x['register'])?$h($x['register']['status']):'Not in register',is_array($x['register'])?(string)$x['register']['revision_code']:'-',is_array($x['file'])?(string)$x['file']['original_name']:'-',$x['issues']===[]?'OK':implode('; ',$x['issues'])],(array)($data['results']??[]))];
                break;
            case 'admin_governance':
                $pl=is_array($data['payload']??null)?$data['payload']:$data;
                $rows=isset($pl['teamMembersOnProject'])?[['Your people on this project team',(string)$pl['teamMembersOnProject']],['Your audit events on this project (30 days)',(string)$pl['auditEvents30d']],['Pending AI approval gates (your company)',(string)$pl['openAiGates']],['Unverified professional records (your company)',(string)$pl['pendingVerifications']]]:[['Company members',(string)($pl['members']??0)],['Audit events (30 days)',(string)($pl['auditEvents30d']??0)],['Pending AI approval gates',(string)($pl['openAiGates']??0)],['Unverified professional records',(string)($pl['pendingVerifications']??0)]];
                array_splice($d['sections'],1,0,[['heading'=>'Live counts at the time of review','head'=>['Measure','Count'],'rows'=>$rows]]);
                break;
            case 'audit_trail_viewer':
                $d['meta'][]=['Scope',($data['scope']??'')==='own_people_on_project'?'Your own company\'s people on this project':(($data['projectId']??null)!==null?'Everyone on this project':'Whole company log')];
                $ev=(array)($data['events']??[]);$by=[];foreach($ev as $x)$by[(string)$x['action']]=($by[(string)$x['action']]??0)+1;arsort($by);
                $d['headline']=(int)($data['matched']??0).' audit events from '.$record['input']['dateFrom'].' to '.$record['input']['dateTo'].((int)($data['matched']??0)>count($ev)?', newest '.count($ev).' shown':'');
                $d['sections'][]=['heading'=>'Events by action','head'=>['Action','Count'],'rows'=>array_map(fn($k,$v)=>[$k,(string)$v],array_keys(array_slice($by,0,15,true)),array_slice($by,0,15,true))];
                $d['sections'][]=['heading'=>'Events (newest first, up to 40)','head'=>['When','Action','By','Subject'],'rows'=>array_map(fn($x)=>[(string)$x['created_at'],(string)$x['action'],(string)($x['actor_email']??'system'),$h($x['subject_type'])],array_slice($ev,0,40))];
                break;
        }
        $record['document']=$d;return $record;
    }

    /**
     * Outside a project, a claim or package that is not on any project you can see stays your own tracking record,
     * and the sheet lists the claims or packages that are on your projects.
     * @param array<string,mixed> $record @param list<string>|null $allowed @return array<string,mixed>
     */
    private function ownTracking(string $toolId,array $record,string $o,?array $allowed): array
    {
        if($toolId==='payment_dashboard'){$q=$this->pdo->prepare("SELECT LOWER(HEX(b.project_id)) projectId,p.project_name project,c.claim_number claimNumber,c.status,cr.claimed_to_date_cents cents FROM commercial_payment_claims c JOIN commercial_baselines b ON b.id=c.baseline_id JOIN projects p ON p.id=b.project_id LEFT JOIN commercial_payment_claim_revisions cr ON cr.id=c.current_revision_id WHERE c.organisation_id=UNHEX(:o) ORDER BY c.submitted_at DESC LIMIT 100");}
        else{$q=$this->pdo->prepare("SELECT LOWER(HEX(k.project_id)) projectId,p.project_name project,k.package_number packageNumber,k.title,k.status FROM procurement_packages k JOIN projects p ON p.id=k.project_id WHERE k.organisation_id=UNHEX(:o) ORDER BY k.created_at DESC LIMIT 100");}
        $q->execute(['o'=>$o]);$rows=array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),fn($x)=>$allowed===null||in_array((string)$x['projectId'],$allowed,true)));
        $record['status']='unassigned_draft';$record['advisoryOnly']=false;$record['savedTo']='unassigned_draft';$record['moduleRecord']=null;
        if(is_array($record['document']??null)){$d=$record['document'];$d['meta'][]=['On your projects','Not found: kept as your own tracking record'];
            $d['sections'][]=$toolId==='payment_dashboard'
                ?['heading'=>'Payment claims on your projects ('.count($rows).')','head'=>['Project','Claim','Status','Claimed to date'],'rows'=>array_map(fn($x)=>[(string)$x['project'],(string)$x['claimNumber'],ucfirst(str_replace('_',' ',(string)$x['status'])),'R '.number_format(((int)$x['cents'])/100,2,'.',' ')],$rows)]
                :['heading'=>'Packages on your projects ('.count($rows).')','head'=>['Project','Package','Title','Status'],'rows'=>array_map(fn($x)=>[(string)$x['project'],(string)$x['packageNumber'],(string)$x['title'],ucfirst(str_replace('_',' ',(string)$x['status']))],$rows)];
            $record['document']=$d;}
        $record['limitations']='Not found on any project you can see, so this is your own tracking record from the figures you entered.';
        return $record;
    }
    /** @param array<string,mixed> $context */
    private function projectId(array $context): string
    {
        $a=$context['assignment']??[];
        if(!is_array($a)||($a['mode']??'')!=='internal_project'||!is_string($a['projectId']??null)||$a['projectId']==='')throw new ToolException('tool_project_assignment_required');
        return strtolower($a['projectId']);
    }

    private function endOfDay(string $date): string
    {
        return (new DateTimeImmutable($date.' 17:00:00',new DateTimeZone('Africa/Johannesburg')))->format(DATE_ATOM);
    }

    private function choice(mixed $value,array $allowed): string
    {
        if(!is_string($value)||!in_array($value,$allowed,true))throw new ToolException('invalid_tool_input');
        return $value;
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function createRfi(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $question=$in['question'].(trim((string)($in['details']??''))!==''?"\n\nDetails: ".$in['details']:'');
        $subject=trim($in['reference'].' '.$in['subject']);
        $d=$this->pdo->prepare("SELECT COUNT(*) FROM site_rfis WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND (subject=:ref OR subject LIKE :prefix)");$d->execute(['o'=>$o,'p'=>$projectId,'ref'=>trim((string)$in['reference']),'prefix'=>addcslashes(trim((string)$in['reference']),'%_\\').' %']);if((int)$d->fetchColumn()>0)throw new ToolException('rfi_reference_exists');
        $rfi=$this->site->createRfi($o,$u,$role,$projectId,['subject'=>mb_substr($subject,0,220),'question'=>$question,'discipline'=>$this->choice($in['discipline']??null,self::RFI_DISCIPLINES),'dueAt'=>$this->endOfDay($in['requiredBy']),'humanConfirmed'=>true,'linkedDocumentIds'=>[]]);
        return['site_execution.rfi',(string)($rfi['id']??''),(string)($rfi['status']??'open'),$rfi];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function respondRfi(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $ref=trim((string)$in['rfiReference']);
        if(preg_match('/^[0-9a-f]{32}$/i',$ref)===1){$s=$this->pdo->prepare("SELECT LOWER(HEX(id)) FROM site_rfis WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND id=UNHEX(:id) AND status IN ('open','overdue')");$s->execute(['o'=>$o,'p'=>$projectId,'id'=>$ref]);}
        else{$s=$this->pdo->prepare("SELECT LOWER(HEX(id)) FROM site_rfis WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND status IN ('open','overdue') AND (subject=:ref OR subject LIKE :prefix) ORDER BY created_at DESC LIMIT 2");$s->execute(['o'=>$o,'p'=>$projectId,'ref'=>$ref,'prefix'=>addcslashes($ref,'%_\\').' %']);}
        $ids=$s->fetchAll(PDO::FETCH_COLUMN);
        if(count($ids)===0)throw new ToolException('rfi_not_found_or_closed');if(count($ids)>1)throw new ToolException('rfi_reference_ambiguous');
        $answer=$in['response']."\n\nResponse reference: ".$in['responseReference'].' ('.$in['respondedOn'].')';
        $result=$this->site->respondRfi($o,$u,$role,(string)$ids[0],['answer'=>$answer,'requiresInstruction'=>false,'humanConfirmed'=>true]);
        return['site_execution.rfi_response',(string)$ids[0],'responded',$result];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function createSnag(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $d=$this->pdo->prepare("SELECT COUNT(*) FROM site_snags WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND description LIKE :pre");$d->execute(['o'=>$o,'p'=>$projectId,'pre'=>addcslashes(trim((string)$in['reference']),'%_\\').': %']);if((int)$d->fetchColumn()>0)throw new ToolException('site_snag_reference_exists');
        $snag=$this->site->createSnag($o,$u,$role,$projectId,['location'=>$in['location'],'description'=>$in['reference'].': '.$in['description'],'priority'=>$this->choice($in['priority']??null,self::SNAG_PRIORITIES),'responsibleParty'=>$in['responsibleParty'],'dueAt'=>$this->endOfDay($in['dueDate']),'evidenceIds'=>[],'blocksPayment'=>false,'humanConfirmed'=>true]);
        return['site_execution.snag',(string)($snag['id']??''),(string)($snag['status']??'open'),$snag];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function reviewVerification(string $o,string $u,array $in): array
    {
        $kind=$this->choice($in['verificationType']??null,self::VERIFICATION_KINDS);$decision=$this->choice($in['verificationStatus']??null,self::VERIFICATION_DECISIONS);
        $ref=trim((string)$in['userReference']);
        $sql="SELECT LOWER(HEX(v.id)) FROM verification_records v JOIN users x ON x.id=v.user_id WHERE v.kind=:kind AND v.grade IN ('self_declared','document_uploaded') AND ".(preg_match('/^[0-9a-f]{32}$/i',$ref)===1?'v.id=UNHEX(:ref)':'LOWER(x.email)=LOWER(:ref)').' ORDER BY v.created_at DESC LIMIT 1';
        $s=$this->pdo->prepare($sql);$s->execute(['kind'=>$kind,'ref'=>$ref]);$id=$s->fetchColumn();
        if(!is_string($id))throw new ToolException('verification_pending_record_not_found');
        $evidence=implode("\n",$in['evidenceReferences']);
        $review=$this->verification->review($o,$u,$id,['decision'=>$decision,'note'=>'Reviewed on '.$in['reviewedOn'].". Evidence:\n".$evidence,'provider'=>$decision==='externally_verified'?'Registration body lookup':null,'providerReference'=>$decision==='externally_verified'?mb_substr($in['evidenceReferences'][0],0,180):null]);
        return['trust.verification_review',$id,$decision,$review];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    /**
     * The admin of the company whose log it is (or a platform admin) reads the whole log. Inside a project hosted by another company,
     * the owner or admin of the user's own company reads only what their own company's people did on that project.
     * @return array{string,?string} [scope, own company id when scoped to own people]
     */
    private function adminScope(string $o,string $u,string $role,?string $projectId,string $forbidden): array
    {
        if((new PermissionService())->allows($role,'members.manage')||(new PlatformRoleService($this->pdo))->isPlatformAdmin($u))return['company',null];
        if($projectId!==null){$q=$this->pdo->prepare("SELECT LOWER(HEX(organisation_id)) FROM organisation_memberships WHERE user_id=UNHEX(:u) AND status='active' AND role IN ('owner','admin') AND organisation_id<>UNHEX(:o) ORDER BY created_at LIMIT 1");$q->execute(['u'=>$u,'o'=>$o]);$home=$q->fetchColumn();if(is_string($home)&&$home!=='')return['own_people_on_project',$home];}
        throw new ToolException($forbidden);
    }
    private function readAudit(string $o,string $u,string $role,array $in,?string $projectId=null): array
    {
        [$scope,$home]=$this->adminScope($o,$u,$role,$projectId,'audit_trail_forbidden');
        if($in['dateTo']<$in['dateFrom'])throw new ToolException('invalid_tool_input');
        $sql='SELECT LOWER(HEX(e.id)) id,e.action,e.subject_type,LOWER(HEX(e.subject_id)) subject_id,LOWER(HEX(e.actor_user_id)) actor_id,x.email actor_email,e.metadata,e.created_at FROM audit_events e LEFT JOIN users x ON x.id=e.actor_user_id WHERE e.organisation_id=UNHEX(:o) AND e.created_at>=:f AND e.created_at<DATE_ADD(:t,INTERVAL 1 DAY)';
        $p=['o'=>$o,'f'=>$in['dateFrom'],'t'=>$in['dateTo']];
        if($projectId!==null){$sql.=" AND (JSON_UNQUOTE(JSON_EXTRACT(e.metadata,'$.projectId'))=:pj OR JSON_UNQUOTE(JSON_EXTRACT(e.metadata,'$.assignment.projectId'))=:pj2 OR e.subject_id=UNHEX(:pj3))";$p['pj']=$projectId;$p['pj2']=$projectId;$p['pj3']=$projectId;}
        if($home!==null){$sql.=" AND e.actor_user_id IN (SELECT user_id FROM organisation_memberships WHERE organisation_id=UNHEX(:home) AND status='active')";$p['home']=$home;}
        if(($in['actionFilter']??null)!==null){$sql.=' AND e.action LIKE :a';$p['a']=addcslashes((string)$in['actionFilter'],'%_\\').'%';}
        if(($in['userReference']??null)!==null){$sql.=' AND LOWER(x.email)=LOWER(:e)';$p['e']=$in['userReference'];}
        $count=$this->pdo->prepare('SELECT COUNT(*) FROM ('.$sql.') c');$count->execute($p);$total=(int)$count->fetchColumn();
        $s=$this->pdo->prepare($sql.' ORDER BY e.created_at DESC LIMIT 200');$s->execute($p);
        $events=[];foreach($s->fetchAll(PDO::FETCH_ASSOC)as$r){$r['metadata']=json_decode((string)$r['metadata'],true);$events[]=$r;}
        $viewId=Identifier::generate();
        (new AuditService($this->pdo))->append($o,$u,'audit.trail_viewed','audit_query',$viewId,['dateFrom'=>$in['dateFrom'],'dateTo'=>$in['dateTo'],'actionFilter'=>$in['actionFilter']??null,'userReference'=>$in['userReference']??null,'purpose'=>$in['purpose'],'matched'=>$total,'projectId'=>$projectId,'scope'=>$scope]);
        return['audit.trail',null,'read',['matched'=>$total,'shown'=>count($events),'events'=>$events,'scope'=>$scope,'projectId'=>$projectId]];
    }

    /* ---------- Round 7: documents, commercial and brief modules ---------- */

    public const DOCUMENT_PURPOSE_WORDS = ['construction'=>'for_construction','tender'=>'for_tender','municipal'=>'for_municipal_submission','council'=>'for_municipal_submission','information'=>'for_information','as built'=>'as_built','as_built'=>'as_built','closeout'=>'closeout','review'=>'for_review','comment'=>'for_review','approval'=>'for_review','preliminary'=>'for_review'];

    private function cents(mixed $money): int
    {
        if(!is_int($money)&&!is_float($money)&&!(is_string($money)&&is_numeric($money)))throw new ToolException('invalid_tool_input');
        return (int)round(((float)$money)*100);
    }

    private function purpose(string $words): string
    {
        $w=strtolower(trim(str_replace(['-','_'],' ',$words)));
        foreach(self::DOCUMENT_PURPOSE_WORDS as $k=>$v)if(str_contains($w,str_replace('_',' ',$k)))return $v;
        throw new ToolException('document_issue_purpose_unrecognised');
    }

    /** @param list<string> $lines @return list<string> */
    private function evidenceRefs(array $lines): array
    {
        $out=[];foreach($lines as $l){$l=trim((string)$l);if($l==='')continue;$out[]=preg_match('/\A[a-z][a-z0-9_-]*:[^\s]+\z/i',$l)===1?$l:'ref:'.mb_substr(preg_replace('/\s+/','-',$l)??'',0,480);}
        if($out===[])throw new ToolException('commercial_claim_evidence_required');
        return $out;
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function submitClaim(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $gross=$this->cents($in['grossAmount']);$previous=$this->cents($in['previousCertified']);$retention=(float)$in['retentionPercent'];
        if($gross<1)throw new ToolException('commercial_claim_amount_invalid');if($previous>$gross)throw new ToolException('commercial_claim_below_previous_certified');if($retention<0||$retention>20)throw new ToolException('commercial_claim_retention_invalid');
        $s=$this->pdo->prepare("SELECT LOWER(HEX(id)) FROM commercial_baselines WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND status='active' ORDER BY created_at DESC LIMIT 1");$s->execute(['o'=>$o,'p'=>$projectId]);$baselineId=$s->fetchColumn();
        if(!is_string($baselineId))throw new ToolException('commercial_baseline_required_for_claim');
        $m=$this->pdo->prepare('SELECT LOWER(HEX(m.id)) FROM commercial_payment_milestones m JOIN commercial_payment_schedules ps ON ps.id=m.schedule_id LEFT JOIN commercial_payment_claims c ON c.milestone_id=m.id AND c.status<>\'withdrawn\' WHERE ps.baseline_id=UNHEX(:b) AND m.organisation_id=UNHEX(:o) ORDER BY (c.id IS NULL) DESC, m.sequence_number ASC LIMIT 1');$m->execute(['b'=>$baselineId,'o'=>$o]);$milestoneId=$m->fetchColumn();
        if(!is_string($milestoneId))throw new ToolException('commercial_claim_milestone_required');
        $thisClaim=$gross-$previous;$retained=(int)round($thisClaim*$retention/100);
        $reason=sprintf('Claim %s: gross to date R%s, previously certified R%s, this claim R%s, retention %s%% (R%s), net due R%s.',$in['claimReference'],number_format($gross/100,2,'.',' '),number_format($previous/100,2,'.',' '),number_format($thisClaim/100,2,'.',' '),rtrim(rtrim(number_format($retention,2,'.',''),'0'),'.'),number_format($retained/100,2,'.',' '),number_format(($thisClaim-$retained)/100,2,'.',' '));
        $claim=(new \Architex\Platform\Finance\CommercialControlService($this->pdo))->submitClaim($o,$u,$role,$baselineId,['claimNumber'=>mb_substr((string)$in['claimReference'],0,80),'claimedToDateCents'=>$gross,'milestoneId'=>$milestoneId,'evidenceReferences'=>$this->evidenceRefs($in['evidenceReferences']),'disputed'=>false,'reason'=>$reason,'humanConfirmed'=>true]);
        $id=(string)($claim['id']??$claim['claimId']??'');
        return['finance.payment_claim',$id!==''?$id:null,(string)($claim['status']??'submitted'),$claim+['netDueCents'=>$thisClaim-$retained,'retentionCents'=>$retained]];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function registerDrawings(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $purpose=$this->purpose((string)$in['issueStatus']);$docs=new \Architex\Platform\Documents\DocumentService($this->pdo);$created=[];
        $meta=[];foreach($in['drawingNumbers'] as $line){[$no,$t,$sc]=StandaloneRecordToolService::columns((string)$line,3);if($no!==''&&!isset($meta[$no]))$meta[$no]=[$t,$sc];}
        $numbers=array_keys($meta);$numbers=array_map('strval',$numbers);
        if($numbers===[]||count($numbers)>50)throw new ToolException('invalid_tool_input');
        $ph=implode(',',array_fill(0,count($numbers),'?'));$dup=$this->pdo->prepare("SELECT drawing_number FROM drawing_register_entries WHERE organisation_id=UNHEX(?) AND project_id=UNHEX(?) AND status<>'superseded' AND drawing_number IN ($ph) LIMIT 1");$dup->execute(array_merge([$o,$projectId],$numbers));if($dup->fetchColumn()!==false)throw new ToolException('drawing_number_already_registered');
        foreach($numbers as $n){$d=$docs->create($o,$u,$role,['projectId'=>$projectId,'title'=>mb_substr($meta[$n][0]!==''?$n.' '.$meta[$n][0]:$in['registerTitle'].' '.$n,0,220),'documentType'=>'drawing','discipline'=>'architectural','issuePurpose'=>$purpose,'revisionCode'=>mb_substr((string)$in['revision'],0,40),'notes'=>'Registered from the Drawing Register tool.','drawing'=>['drawingNumber'=>$n,'sheetType'=>'general','scale'=>$meta[$n][1]!==''?mb_substr($meta[$n][1],0,40):null]]);$created[]=['drawingNumber'=>$n,'documentId'=>$d['documentId'],'revisionId'=>$d['id'],'revisionCode'=>$d['revisionCode'],'status'=>$d['status']];}
        return['documents.drawing_register',(string)($created[0]['documentId']??''),'registered',['drawings'=>$created,'issuePurpose'=>$purpose]];
    }

    /** @param array<string,mixed> $in */
    private function technicalBriefNotes(array $in): string
    {
        $l=fn(array $x)=>implode("\n",array_map(fn($v)=>'- '.$v,$x));
        return "Scope:\n".$in['scope']."\n\nAssumptions:\n".$l($in['assumptions'])."\n\nExclusions:\n".$l($in['exclusions'])."\n\nDeliverables:\n".$l($in['deliverables']);
    }

    /** @return array{string,?string,string,array<string,mixed>} */
    private function controlledDocument(string $o,string $u,string $role,string $projectId,string $type,string $discipline,string $purpose,string $title,string $rev,string $notes): array
    {
        $d=(new \Architex\Platform\Documents\DocumentService($this->pdo))->create($o,$u,$role,['projectId'=>$projectId,'title'=>mb_substr(trim($title),0,220),'documentType'=>$type,'discipline'=>$discipline,'issuePurpose'=>$purpose,'revisionCode'=>$rev,'notes'=>mb_substr($notes,0,12000)]);
        return['documents.'.$type,(string)$d['documentId'],(string)$d['status'],$d];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function shopDrawing(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $type=strtolower(trim((string)$in['submissionType']));$kind=str_contains($type,'sample')?'Sample':(str_contains($type,'shop')||str_contains($type,'drawing')?'Shop drawing':null);
        if($kind===null)throw new ToolException('shop_drawing_submission_type_invalid');
        [$m,$id,$status,$d]=$this->controlledDocument($o,$u,$role,$projectId,'submission_pack','general','for_review',$in['reference'].' '.$kind.': '.$in['title'],'S1',$kind.' submission '.$in['reference'].' submitted on '.$in['submittedOn'].".\nDocuments:\n".implode("\n",$in['documentReferences']));
        $revisionId=(string)$d['id'];
        $r=(new \Architex\Platform\Documents\DocumentService($this->pdo))->submitForReview($o,$u,$role,$revisionId,$kind.' submission '.$in['reference'].' for review');
        return['documents.submission_pack',$id,(string)($r['status']??'in_review'),['document'=>$d,'review'=>$r]];
    }

    private function currentRevision(string $o,string $documentId): string
    {
        $s=$this->pdo->prepare('SELECT LOWER(HEX(current_revision_id)) FROM controlled_documents WHERE id=UNHEX(:d) AND organisation_id=UNHEX(:o)');$s->execute(['d'=>$documentId,'o'=>$o]);$r=$s->fetchColumn();
        if(!is_string($r)||$r==='')throw new ToolException('document_revision_not_found');return $r;
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function issueTransmittal(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $revisionIds=[];$missing=[];
        foreach($in['documents'] as $ref){$ref=StandaloneRecordToolService::columns((string)$ref,1)[0];$ref=trim(explode('|',(string)$ref)[0]);if($ref==='')continue;
            $s=$this->pdo->prepare("SELECT LOWER(HEX(r.id)) FROM controlled_documents d JOIN document_revisions r ON r.id=d.current_revision_id LEFT JOIN drawing_register_entries e ON e.revision_id=r.id WHERE d.organisation_id=UNHEX(:o) AND d.project_id=UNHEX(:p) AND r.status IN ('approved','issued') AND (d.title=:t OR e.drawing_number=:t2) ORDER BY r.created_at DESC LIMIT 1");$s->execute(['o'=>$o,'p'=>$projectId,'t'=>$ref,'t2'=>$ref]);$id=$s->fetchColumn();
            if(is_string($id))$revisionIds[]=$id;else $missing[]=$ref;}
        if($missing!==[])throw new ToolException('transmittal_document_not_approved: '.implode(', ',array_slice($missing,0,5)));
        $roles=[];foreach($in['recipients'] as $r){$rc=StandaloneRecordToolService::columns((string)$r,3);$r=str_contains((string)$r,'|')?$rc[1]:$rc[0];$r=strtolower(preg_replace('/[^a-z0-9]+/i','_',trim((string)$r))??'');$r=trim($r,'_');if($r!==''&&preg_match('/\A[a-z][a-z0-9_]{1,59}\z/',$r)===1)$roles[]=$r;}
        $svc=new \Architex\Platform\Documents\DocumentTransmittalService($this->pdo);$t=$svc->create($o,$u,$role,['projectId'=>$projectId,'code'=>mb_substr((string)$in['issueNumber'],0,60),'title'=>mb_substr('Issue sheet '.$in['issueNumber'],0,220),'purpose'=>$this->purpose((string)$in['purpose']),'recipientRoles'=>array_values(array_unique($roles)),'revisionIds'=>array_values(array_unique($revisionIds)),'notes'=>(string)$in['purpose']]);
        $t=$svc->issue($o,$u,$role,(string)$t['id'],true,mb_substr('Issued from the Doc Control Issue tool: '.$in['purpose'],0,500));
        return['documents.transmittal',(string)$t['id'],(string)$t['status'],$t];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function guidedBrief(string $o,string $u,string $projectId,array $in): array
    {
        $svc=new \Architex\Platform\Brief\GuidedBriefService($this->pdo);
        $b=$svc->create($o,$u,mb_substr(trim((string)$in['briefTitle']),0,180));
        $goal=trim($in['outcomes']."\n\nSite constraints: ".$in['siteConstraints']."\n\nTimeline: ".$in['timeline']."\n\nBudget: R".number_format($this->cents($in['budget'])/100,2,'.',' '));
        $saved=$svc->save($o,$u,(string)$b['id'],(int)$b['version'],['goal'=>mb_substr($goal,0,4000),'budgetBand'=>$this->cents($in['budget'])>0?'defined':'unknown','currentStep'=>2]);
        $this->pdo->prepare('UPDATE guided_briefs SET project_id=UNHEX(:p) WHERE id=UNHEX(:id) AND organisation_id=UNHEX(:o) AND project_id IS NULL')->execute(['p'=>$projectId,'id'=>$b['id'],'o'=>$o]);
        return['brief.guided_brief',(string)$b['id'],(string)($saved['status']??'draft'),$saved];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function paymentStatus(string $o,string $projectId,array $in): array
    {
        $s=$this->pdo->prepare("SELECT LOWER(HEX(c.id)) id,c.claim_number claimNumber,c.status,cr.claimed_to_date_cents claimedToDateCents,c.submitted_at submittedAt,m.label milestone,m.due_date dueDate,(SELECT pc.status FROM commercial_payment_certificates pc WHERE pc.claim_id=c.id ORDER BY pc.created_at DESC LIMIT 1) certificateStatus FROM commercial_payment_claims c JOIN commercial_baselines b ON b.id=c.baseline_id LEFT JOIN commercial_payment_claim_revisions cr ON cr.id=c.current_revision_id LEFT JOIN commercial_payment_milestones m ON m.id=c.milestone_id WHERE c.organisation_id=UNHEX(:o) AND b.project_id=UNHEX(:p) ORDER BY c.submitted_at DESC LIMIT 100");$s->execute(['o'=>$o,'p'=>$projectId]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        $ref=strtolower(trim((string)$in['reference']));$match=null;foreach($rows as $r)if(strtolower((string)$r['claimNumber'])===$ref){$match=$r;break;}
        if($match===null)throw new ToolException('payment_claim_not_found');
        $expected=$this->cents($in['amount']);$actual=(int)$match['claimedToDateCents'];
        return['finance.payment_status',null,'read',['claim'=>$match,'amountMatches'=>$expected===$actual,'expectedCents'=>$expected,'claimsOnProject'=>count($rows),'claims'=>$rows]];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function projectProgress(string $o,string $u,string $projectId,array $in): array
    {
        $c=fn(string $sql)=>(function()use($sql,$o,$projectId){$s=$this->pdo->prepare($sql);$s->execute(['o'=>$o,'p'=>$projectId]);return (int)$s->fetchColumn();})();
        $p=$this->pdo->prepare('SELECT * FROM projects WHERE id=UNHEX(:p) AND organisation_id=UNHEX(:o)');$p->execute(['o'=>$o,'p'=>$projectId]);$project=$p->fetch(PDO::FETCH_ASSOC);if(!is_array($project))throw new ToolException('project_not_found');
        $data=['project'=>(string)$project['project_name'],'projectCode'=>(string)$project['project_code'],'phase'=>(string)$project['current_phase'],
            'openRfis'=>$c("SELECT COUNT(*) FROM site_rfis WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND status IN ('open','overdue')"),
            'openSnags'=>$c("SELECT COUNT(*) FROM site_snags WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND status NOT IN ('closed','verified_closed')"),
            'documents'=>$c('SELECT COUNT(*) FROM controlled_documents WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p)'),
            'paymentClaims'=>$c('SELECT COUNT(*) FROM commercial_payment_claims c JOIN commercial_baselines b ON b.id=c.baseline_id WHERE c.organisation_id=UNHEX(:o) AND b.project_id=UNHEX(:p)'),
            'reportedProgressPercent'=>(float)$in['progressPercent'],'reportDate'=>$in['reportDate'],'summary'=>$in['summary']];
        (new AuditService($this->pdo))->append($o,$u,'project.progress_viewed','project',$projectId,['reportDate'=>$in['reportDate'],'reportedProgressPercent'=>(float)$in['progressPercent']]);
        return['projects.progress',null,'read',$data];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function checkCad(string $o,string $projectId,array $in): array
    {
        $rows=[];$found=0;
        foreach($in['fileReferences'] as $line){[$ref,$fileName]=StandaloneRecordToolService::columns((string)$line,2);if($ref==='')continue;$fileName=$fileName!==''?$fileName:$ref;
            $s=$this->pdo->prepare('SELECT e.drawing_number,e.status,e.discipline,r.revision_code,r.status revision_status FROM drawing_register_entries e JOIN document_revisions r ON r.id=e.revision_id WHERE e.organisation_id=UNHEX(:o) AND e.project_id=UNHEX(:p) AND e.drawing_number=:n ORDER BY e.created_at DESC LIMIT 1');$s->execute(['o'=>$o,'p'=>$projectId,'n'=>$ref]);$e=$s->fetch(PDO::FETCH_ASSOC);
            $f=$this->pdo->prepare("SELECT original_name,byte_size,sha256 FROM stored_files WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND status='active' AND original_name=:n LIMIT 1");$f->execute(['o'=>$o,'p'=>$projectId,'n'=>$fileName]);$file=$f->fetch(PDO::FETCH_ASSOC);
            $issues=[];if(!is_array($e)&&!is_array($file))$issues[]='not in the drawing register or project files';
            if(is_array($e)&&strcasecmp((string)$e['revision_code'],(string)$in['revision'])!==0)$issues[]='register revision is '.$e['revision_code'].', not '.$in['revision'];
            if(is_array($e))$found++;elseif(is_array($file))$found++;
            $rows[]=['reference'=>$ref,'register'=>is_array($e)?$e:null,'file'=>is_array($file)?$file:null,'issues'=>$issues];}
        if($rows===[])throw new ToolException('invalid_tool_input');
        $problems=count(array_filter($rows,fn($r)=>$r['issues']!==[]));
        return['documents.cad_check',null,$problems===0?'all_found':'issues_found',['checked'=>count($rows),'found'=>$found,'withIssues'=>$problems,'results'=>$rows,'scope'=>$in['checkScope']]];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function snagEvidence(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $ref=trim((string)$in['snagReference']);if($ref==='')throw new ToolException('invalid_tool_input');
        $s=$this->pdo->prepare("SELECT LOWER(HEX(id)) id,status FROM site_snags WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND (description LIKE :pre OR location_label=:loc) ORDER BY created_at DESC LIMIT 2");
        $s->execute(['o'=>$o,'p'=>$projectId,'pre'=>addcslashes($ref,'%_\\').': %','loc'=>$ref]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if($rows===[])throw new ToolException('site_snag_not_found');if(count($rows)>1)throw new ToolException('site_snag_reference_ambiguous');
        if($rows[0]['status']!=='allocated')throw new ToolException('site_snag_not_allocated');
        $lines=array_values(array_filter(array_map('trim',$in['evidenceReferences']),fn($x)=>$x!==''));if($lines===[]||count($lines)>20)throw new ToolException('site_snag_evidence_invalid');
        $ids=[];foreach($lines as $l){$e=$this->site->captureEvidence($o,$u,$role,$projectId,['evidenceType'=>'photo','title'=>mb_substr($l,0,220),'capturedAt'=>$in['completedOn'].'T12:00:00Z','popiaClassification'=>'project_team','humanConfirmed'=>true]);$ids[]=(string)$e['id'];}
        $r=$this->site->markSnagReady($o,$u,$role,$rows[0]['id'],['evidenceIds'=>$ids,'humanConfirmed'=>true,'reason'=>mb_substr((string)$in['completionStatement'],0,1000)]);
        return['site.snag',$rows[0]['id'],(string)($r['status']??'ready_for_reinspection'),['snag'=>$r,'evidenceIds'=>$ids]];
    }

    /** @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>} */
    private function feeTariff(string $o,string $u,string $role,array $in): array
    {
        $profession=strtolower(trim(preg_replace('/[^a-z]+/i','_',(string)$in['profession'])??'','_'));
        $alias=['qs'=>'quantity_surveyor','cpm'=>'construction_project_manager','project_manager'=>'construction_project_manager','planner'=>'town_planner'];$profession=$alias[$profession]??$profession;
        $pct=(float)$in['basePercent'];if($pct<=0||$pct>30)throw new ToolException('fee_tariff_percent_invalid');
        $src=(new \Architex\Platform\Fees\FeeCalculatorService($this->pdo))->createSource($o,$u,$role,['profession'=>$profession,'body'=>'Architex platform tariff','title'=>mb_substr(trim((string)$in['tariffName']),0,255),'effectiveDate'=>$in['effectiveDate'],'sourceUrl'=>null,'metadata'=>['basePercent'=>$pct,'notes'=>mb_substr((string)$in['notes'],0,2000),'enteredVia'=>'fee_tariff_editor']]);
        $n=$this->pdo->prepare('SELECT COUNT(*) FROM fee_calculator_definitions WHERE organisation_id=UNHEX(:o) AND profession=:p');$n->execute(['o'=>$o,'p'=>$profession]);$version='1.'.(int)$n->fetchColumn().'.0';
        $def=(new \Architex\Platform\Fees\FeeCalculatorService($this->pdo))->createDefinition($o,$u,$role,['profession'=>$profession,'name'=>mb_substr(trim((string)$in['tariffName']),0,180),'version'=>$version,'formulaType'=>'percentage_of_cost','sourceVersionId'=>(string)$src['id'],'configuration'=>['percentage'=>round($pct/100,6),'vatRate'=>0.15,'complexities'=>['normal'=>1],'categories'=>['standard'=>1],'stages'=>[['id'=>'all','name'=>'All selected professional services','weight'=>1]]]]);
        $src['definitionId']=$def['id']??null;$src['definitionStatus']=$def['status']??'draft';
        return['fees.source_version',(string)($src['id']??''),(string)($src['status']??'unverified'),$src];
    }

    /** Round 8 registers. @param array<string,mixed> $payload @return array{0:string,1:string,2:string,3:array<string,mixed>} */
    private function register(string $o,string $u,?string $projectId,string $module,string $title,?string $reference,string $detail,array $payload,?string $dueOn=null): array
    {
        $input=\Architex\Platform\ModuleRecords\ModuleRecordInput::fromArray(['moduleKey'=>$module,'projectId'=>$projectId,'title'=>mb_substr(trim($title),0,220),'reference'=>$reference===null?null:mb_substr(trim($reference),0,120),'detail'=>mb_substr($detail,0,4000),'payload'=>$payload,'dueOn'=>$dueOn]);
        $r=(new \Architex\Platform\ModuleRecords\ModuleRecordService($this->pdo))->create($o,$u,$input);
        return['registers.'.$module,strtolower((string)$r['id']),(string)$r['status'],$r];
    }
    private function assertWrite(string $role): void
    {
        if(!(new PermissionService())->allows($role,'projects.write'))throw new ToolException('tool_write_forbidden');
    }
    private function pct(mixed $v,float $max): float
    {
        if(!is_numeric($v))throw new ToolException('invalid_tool_input');$f=(float)$v;if($f<0||$f>$max)throw new ToolException('invalid_tool_input');return round($f,4);
    }
    private function openRegisterDuplicate(string $o,?string $projectId,string $module,string $reference,array $closed): bool
    {
        $sql='SELECT 1 FROM module_records WHERE organisation_id=UNHEX(:o) AND module_key=:m AND reference=:r'.($projectId!==null?' AND project_id=UNHEX(:p)':'').($closed!==[]?" AND status NOT IN ('".implode("','",$closed)."')":'').' LIMIT 1';
        $q=$this->pdo->prepare($sql);$args=['o'=>$o,'m'=>$module,'r'=>$reference];if($projectId!==null)$args['p']=$projectId;$q->execute($args);return $q->fetchColumn()!==false;
    }
    private function plantItem(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $this->assertWrite($role);$ref=trim((string)$in['assetReference']);
        if($this->openRegisterDuplicate($o,$projectId,'plant_register',$ref,['off_hired']))throw new ToolException('plant_asset_already_on_site');
        $rate=$this->cents($in['hireRate']);$util=$this->pct($in['utilisationPercent'],100);
        return $this->register($o,$u,$projectId,'plant_register',$ref.' '.$in['description'],$ref,'Plant on site: '.$in['description'].'. Service due '.$in['serviceDue'].'.',['assetReference'=>$ref,'description'=>(string)$in['description'],'hireRateCents'=>$rate,'serviceDue'=>(string)$in['serviceDue'],'utilisationPercent'=>$util,'dailyCostCents'=>(int)round($rate*$util/100)],(string)$in['serviceDue']);
    }
    private function workforceTimesheet(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $this->assertWrite($role);
        if($in['periodEnd']<$in['periodStart'])throw new ToolException('timesheet_period_invalid');
        $reg=(float)$in['regularHours'];$ot=(float)$in['overtimeHours'];if($reg+$ot<=0||$reg+$ot>400)throw new ToolException('timesheet_hours_invalid');
        $emp=trim((string)$in['employee']);
        $q=$this->pdo->prepare("SELECT 1 FROM module_records WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND module_key='workforce_timesheets' AND status<>'rejected' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.employee'))=:e AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.periodStart'))<=:pe AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.periodEnd'))>=:ps LIMIT 1");
        $q->execute(['o'=>$o,'p'=>$projectId,'e'=>$emp,'ps'=>$in['periodStart'],'pe'=>$in['periodEnd']]);if($q->fetchColumn()!==false)throw new ToolException('timesheet_period_overlaps');
        $rate=$this->cents($in['hourlyRate']);$gross=(int)round($rate*$reg+$rate*1.5*$ot);
        $ref='TS-'.preg_replace('/[^A-Za-z0-9]+/','',mb_substr($emp,0,20)).'-'.str_replace('-','',(string)$in['periodStart']);
        return $this->register($o,$u,$projectId,'workforce_timesheets','Timesheet '.$emp.' '.$in['periodStart'].' to '.$in['periodEnd'],$ref,$emp.': '.$reg.' regular and '.$ot.' overtime hours (overtime at 1.5x). Gross R '.number_format($gross/100,2,'.','').'.',['employee'=>$emp,'periodStart'=>(string)$in['periodStart'],'periodEnd'=>(string)$in['periodEnd'],'regularHours'=>$reg,'overtimeHours'=>$ot,'hourlyRateCents'=>$rate,'grossCents'=>$gross]);
    }
    private function tenderBid(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $this->assertWrite($role);$ref=trim((string)$in['tenderReference']);
        if($this->openRegisterDuplicate($o,$projectId,'tender_bids',$ref,['withdrawn']))throw new ToolException('tender_bid_already_exists');
        $base=$this->cents($in['baseCost']);$oh=$this->pct($in['overheadPercent'],100);$pr=$this->pct($in['profitPercent'],100);
        if($base<=0)throw new ToolException('invalid_tool_input');
        $bid=(int)round($base*(1+$oh/100)*(1+$pr/100));
        $q=$this->pdo->prepare('SELECT LOWER(HEX(id)) FROM procurement_packages WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND package_number=:n LIMIT 1');$q->execute(['o'=>$o,'p'=>$projectId,'n'=>$ref]);$pkg=$q->fetchColumn();
        return $this->register($o,$u,$projectId,'tender_bids','Bid '.$ref.' for '.$in['client'],$ref,'Base R '.number_format($base/100,2,'.','').' + '.$oh.'% overhead + '.$pr.'% profit = R '.number_format($bid/100,2,'.','').'.'.($pkg?' Linked to procurement package '.$ref.'.':''),['tenderReference'=>$ref,'client'=>(string)$in['client'],'baseCostCents'=>$base,'overheadPercent'=>$oh,'profitPercent'=>$pr,'bidCents'=>$bid,'qualifications'=>array_values(array_slice((array)$in['qualifications'],0,50)),'packageId'=>is_string($pkg)?$pkg:'']);
    }
    private function softCost(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $this->assertWrite($role);
        $cv=$this->cents($in['constructionValue']);if($cv<=0)throw new ToolException('invalid_tool_input');
        $pp=$this->pct($in['professionalPercent'],50);$cp=$this->pct($in['contingencyPercent'],50);$mun=$this->cents($in['municipalCosts']);
        $prof=(int)round($cv*$pp/100);$cont=(int)round(($prof+$mun)*$cp/100);$total=$prof+$mun+$cont;
        return $this->register($o,$u,$projectId,'cost_estimates','Soft cost estimate R '.number_format($total/100,2,'.',''),null,'Professional fees R '.number_format($prof/100,2,'.','').', municipal R '.number_format($mun/100,2,'.','').', contingency R '.number_format($cont/100,2,'.','').' (contingency on professional fees + municipal costs, matching the tool result).',['constructionValueCents'=>$cv,'professionalPercent'=>$pp,'professionalCents'=>$prof,'municipalCents'=>$mun,'contingencyPercent'=>$cp,'contingencyCents'=>$cont,'totalSoftCents'=>$total]);
    }
    private function compareProposals(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $this->assertWrite($role);
        $a=$this->cents($in['proposalAFee']);$b=$this->cents($in['proposalBFee']);if($a<=0||$b<=0)throw new ToolException('invalid_tool_input');
        $na=trim((string)$in['proposalAName']);$nb=trim((string)$in['proposalBName']);if(mb_strtolower($na)===mb_strtolower($nb))throw new ToolException('proposal_names_must_differ');
        $lower=$a<=$b?$na:$nb;$diff=abs($a-$b);
        return $this->register($o,$u,$projectId,'proposal_comparisons','Compare '.$na.' vs '.$nb,null,$na.' R '.number_format($a/100,2,'.','').' vs '.$nb.' R '.number_format($b/100,2,'.','').'. '.$lower.' is lower by R '.number_format($diff/100,2,'.','').'. Fee alone is not the decision: compare scope.',['proposalAName'=>$na,'proposalAFeeCents'=>$a,'proposalAScope'=>mb_substr((string)$in['proposalAScope'],0,2000),'proposalBName'=>$nb,'proposalBFeeCents'=>$b,'proposalBScope'=>mb_substr((string)$in['proposalBScope'],0,2000),'differenceCents'=>$diff,'lowerFee'=>$lower]);
    }
    private function cpdActivity(string $o,string $u,string $role,array $context,array $in): array
    {
        if(!(new PermissionService())->allows($role,'tools.use'))throw new ToolException('tool_write_forbidden');
        $h=(float)$in['hours'];if($h<=0||$h>100)throw new ToolException('cpd_hours_invalid');
        if($in['completedOn']>(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d'))throw new ToolException('cpd_date_in_future');
        $q=$this->pdo->prepare("SELECT 1 FROM module_records WHERE organisation_id=UNHEX(:o) AND created_by=UNHEX(:u) AND module_key='cpd_activity_log' AND title=:t AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.completedOn'))=:d LIMIT 1");$q->execute(['o'=>$o,'u'=>$u,'t'=>mb_substr(trim((string)$in['activityTitle']),0,220),'d'=>$in['completedOn']]);if($q->fetchColumn()!==false)throw new ToolException('cpd_activity_already_logged');
        return $this->register($o,$u,null,'cpd_activity_log',(string)$in['activityTitle'],null,$in['provider'].', '.$h.' hours on '.$in['completedOn'].'. Self-declared until a certificate is attached.',['provider'=>(string)$in['provider'],'completedOn'=>(string)$in['completedOn'],'hours'=>$h,'reflection'=>mb_substr((string)$in['reflection'],0,2000),'professionalRole'=>(string)($context['professionalRole']??''),'cycleYear'=>(int)substr((string)$in['completedOn'],0,4)]);
    }
    private function freelancerChecklist(string $o,string $u,string $role,array $in): array
    {
        if(!(new PermissionService())->allows($role,'tools.use'))throw new ToolException('tool_write_forbidden');
        $items=array_values(array_filter(array_map('trim',(array)$in['items']),static fn($x)=>$x!==''));if($items===[]||count($items)>50)throw new ToolException('invalid_tool_input');
        return $this->register($o,$u,null,'freelancer_resources',(string)$in['checklistTitle'],null,count($items).' checklist items for freelancers in this company.',['items'=>$items,'notes'=>mb_substr((string)$in['notes'],0,2000)]);
    }
    private function governanceReview(string $o,string $u,string $role,array $in,?string $projectId=null): array
    {
        [$scope,$home]=$this->adminScope($o,$u,$role,$projectId,'governance_review_forbidden');
        if($home!==null)return $this->projectGovernance($o,$home,$u,$projectId,$in);
        $one=function(string $sql,array $a){$q=$this->pdo->prepare($sql);$q->execute($a);return (int)$q->fetchColumn();};
        $members=$one('SELECT COUNT(*) FROM organisation_memberships WHERE organisation_id=UNHEX(:o)',['o'=>$o]);
        $audit=$one('SELECT COUNT(*) FROM audit_events WHERE organisation_id=UNHEX(:o) AND created_at>=UTC_TIMESTAMP()-INTERVAL 30 DAY',['o'=>$o]);
        $gates=$one("SELECT COUNT(*) FROM agent_approval_gates WHERE organisation_id=UNHEX(:o) AND status='pending'",['o'=>$o]);
        $ver=$one("SELECT COUNT(*) FROM verification_records v JOIN organisation_memberships m ON m.user_id=v.user_id AND m.organisation_id=UNHEX(:o) WHERE v.grade IN ('self_declared','document_uploaded')",['o'=>$o]);
        $findings=array_values(array_filter(array_map('trim',(array)$in['findings']),static fn($x)=>$x!==''));
        return $this->register($o,$u,null,'governance_reviews',(string)$in['reviewTitle'],null,"Scope: ".$in['scope']."\nMembers {$members}, audit events (30 days) {$audit}, pending AI gates {$gates}, unverified professional records {$ver}.\nFindings:\n- ".implode("\n- ",$findings),['scope'=>mb_substr((string)$in['scope'],0,2000),'findings'=>$findings,'reviewedOn'=>(string)$in['reviewedOn'],'pendingVerifications'=>$ver,'openAiGates'=>$gates,'auditEvents30d'=>$audit,'members'=>$members]);
    }

    /**
     * A firm admin's governance review of their own company's part in a project another company hosts. Saved in the admin's own company,
     * with live counts for that project: their people on the team, their audit events on it, and the project's open items.
     * @param array<string,mixed> $in @return array{string,?string,string,array<string,mixed>}
     */
    private function projectGovernance(string $host,string $home,string $u,string $projectId,array $in): array
    {
        $one=function(string $sql,array $a){$q=$this->pdo->prepare($sql);$q->execute($a);return (int)$q->fetchColumn();};
        $mine='SELECT user_id FROM organisation_memberships WHERE organisation_id=UNHEX(:h) AND status=\'active\'';
        $team=$one("SELECT COUNT(*) FROM project_team_members WHERE project_id=UNHEX(:p) AND status='active' AND user_id IN ($mine)",['p'=>$projectId,'h'=>$home]);
        $audit=$one("SELECT COUNT(*) FROM audit_events WHERE organisation_id=UNHEX(:o) AND created_at>=UTC_TIMESTAMP()-INTERVAL 30 DAY AND (JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.projectId'))=:p OR JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.assignment.projectId'))=:p2) AND actor_user_id IN ($mine)",['o'=>$host,'p'=>$projectId,'p2'=>$projectId,'h'=>$home]);
        $gates=$one("SELECT COUNT(*) FROM agent_approval_gates WHERE organisation_id=UNHEX(:o) AND status='pending'",['o'=>$home]);
        $ver=$one("SELECT COUNT(*) FROM verification_records v JOIN organisation_memberships m ON m.user_id=v.user_id AND m.organisation_id=UNHEX(:h) WHERE v.grade IN ('self_declared','document_uploaded')",['h'=>$home]);
        $findings=array_values(array_filter(array_map('trim',(array)$in['findings']),static fn($x)=>$x!==''));
        return $this->register($home,$u,null,'governance_reviews',(string)$in['reviewTitle'],null,"Scope: ".$in['scope']."\nProject ".$projectId.": our people on the team {$team}, our audit events on it (30 days) {$audit}, pending AI gates {$gates}, unverified professional records {$ver}.\nFindings:\n- ".implode("\n- ",$findings),['scope'=>mb_substr((string)$in['scope'],0,2000),'findings'=>$findings,'reviewedOn'=>(string)$in['reviewedOn'],'projectId'=>$projectId,'teamMembersOnProject'=>$team,'pendingVerifications'=>$ver,'openAiGates'=>$gates,'auditEvents30d'=>$audit,'members'=>$team]);
    }
    private function paymentRate(string $o,string $u,array $in): array
    {
        if(!(new PlatformRoleService($this->pdo))->isPlatformAdmin($u))throw new ToolException('payment_rate_forbidden');
        $pf=$this->pct($in['platformFeePercent'],20);$ef=$this->pct($in['escrowFeePercent'],10);
        if($in['effectiveDate']<(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d'))throw new ToolException('payment_rate_effective_date_past');
        if(mb_strlen(trim((string)$in['reason']))<10)throw new ToolException('invalid_tool_input');
        return $this->register($o,$u,null,'payment_rate_configs',(string)$in['configName'],null,'Proposed platform fee '.$pf.'% and escrow fee '.$ef.'% from '.$in['effectiveDate'].'. Needs a second platform admin to approve. Reason: '.$in['reason'],['platformFeePercent'=>$pf,'escrowFeePercent'=>$ef,'effectiveDate'=>(string)$in['effectiveDate'],'reason'=>mb_substr((string)$in['reason'],0,2000)],(string)$in['effectiveDate']);
    }

    /** Material list becomes a real draft RFQ procurement package on the project. */
    private function materialPackage(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $this->assertWrite($role);
        $items=array_values(array_filter(array_map('trim',(array)$in['items']),static fn($x)=>$x!==''));if($items===[]||count($items)>200)throw new ToolException('invalid_tool_input');
        $budget=$this->cents($in['budget']);if($budget<=0)throw new ToolException('invalid_tool_input');
        $today=(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d');if((string)$in['requiredBy']<=$today)throw new ToolException('material_required_by_past');
        $q=$this->pdo->prepare("SELECT LOWER(HEX(r.id)) FROM controlled_documents d JOIN document_revisions r ON r.id=d.current_revision_id WHERE d.organisation_id=UNHEX(:o) AND d.project_id=UNHEX(:p) AND r.status='approved' ORDER BY r.created_at DESC LIMIT 10");$q->execute(['o'=>$o,'p'=>$projectId]);$docs=$q->fetchAll(PDO::FETCH_COLUMN);
        if($docs===[])throw new ToolException('material_documents_required');
        $pr=$this->pdo->prepare('SELECT municipality,project_name FROM projects WHERE id=UNHEX(:p) AND organisation_id=UNHEX(:o)');$pr->execute(['p'=>$projectId,'o'=>$o]);$proj=$pr->fetch(PDO::FETCH_ASSOC);if(!is_array($proj))throw new ToolException('project_not_found');
        $number='MAT-'.(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')))->format('ymd-His').'-'.strtoupper(bin2hex(random_bytes(2)));
        $pkg=(new \Architex\Platform\Procurement\ProcurementService($this->pdo,new \Architex\Platform\Procurement\ProcurementScopeClassifier()))->createPackage($o,$u,$role,$projectId,['packageNumber'=>$number,'title'=>mb_substr(trim((string)$in['listTitle']),0,220),'procurementType'=>'supplier','procurementNeed'=>mb_substr(trim((string)$in['listTitle']),0,500),'procurementMethod'=>'rfq','methodReason'=>'Material list raised from the toolbox; suppliers quote per line.','scopeSummary'=>"Materials:\n- ".implode("\n- ",$items),'estimatedValueZar'=>round($budget/100,2),'complexity'=>'low','urgency'=>'normal','province'=>'Gauteng','location'=>mb_substr((string)($proj['municipality']?:$proj['project_name']),0,220),'requiredTrades'=>[],'requiredSpecialists'=>[],'requiredReturnables'=>['Priced quotation per line','Delivery lead time'],'evaluationCriteria'=>['price'=>60,'lead_time'=>25,'returnables'=>15],'documentRevisionIds'=>$docs,'municipalReadinessScore'=>0,'deadlineAt'=>$in['requiredBy'].'T17:00:00+02:00']);
        return['procurement.package',(string)$pkg['id'],(string)$pkg['status'],['packageNumber'=>$pkg['packageNumber'],'title'=>$pkg['title'],'lines'=>count($items),'estimatedValueZar'=>$pkg['estimatedValueZar'],'deadlineAt'=>$pkg['deadlineAt'],'documents'=>count($docs)]];
    }
    /** Reads the real procurement package scope by its number. */
    private function packageScope(string $o,string $u,string $projectId,array $in): array
    {
        $q=$this->pdo->prepare('SELECT LOWER(HEX(id)) FROM procurement_packages WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND package_number=:n LIMIT 1');$q->execute(['o'=>$o,'p'=>$projectId,'n'=>trim((string)$in['packageReference'])]);$id=$q->fetchColumn();
        if(!is_string($id))throw new ToolException('procurement_package_not_found');
        $pkg=(new \Architex\Platform\Procurement\ProcurementService($this->pdo,new \Architex\Platform\Procurement\ProcurementScopeClassifier()))->getPackage($o,$u,$id);
        if(($pkg['projectId']??'')!==$projectId)throw new ToolException('procurement_package_not_found');
        return['procurement.package_scope',null,'read',['packageId'=>$id,'packageNumber'=>$pkg['packageNumber'],'title'=>$pkg['title'],'status'=>$pkg['status'],'scopeSummary'=>$pkg['scopeSummary'],'procurementMethod'=>$pkg['procurementMethod'],'estimatedValueZar'=>$pkg['estimatedValueZar'],'requiredReturnables'=>$pkg['requiredReturnables'],'evaluationCriteria'=>$pkg['evaluationCriteria'],'deadlineAt'=>$pkg['deadlineAt'],'yourNotes'=>['scope'=>mb_substr((string)$in['scope'],0,1000),'deliverables'=>mb_substr((string)$in['deliverables'],0,1000),'paymentTerms'=>mb_substr((string)$in['paymentTerms'],0,500)]]];
    }
    private function supplierService(): \Architex\Platform\SupplierProcurement\SupplierProcurementService
    {
        return new \Architex\Platform\SupplierProcurement\SupplierProcurementService($this->pdo,new \Architex\Platform\SupplierProcurement\SupplierCatalogueNormaliser());
    }

    private function userEmail(string $u): string
    {
        $s=$this->pdo->prepare('SELECT LOWER(email) FROM users WHERE id=UNHEX(:u)');$s->execute(['u'=>$u]);$e=$s->fetchColumn();if(!is_string($e)||$e==='')throw new ToolException('tool_context_missing');return $e;
    }

    /** The supplier profile on the open project that names this user as its contact. */
    private function ownSupplierProfile(string $o,string $u,string $projectId): array
    {
        $s=$this->pdo->prepare("SELECT LOWER(HEX(id)) id,name,capability_level FROM supplier_profiles WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND LOWER(contact_email)=:e ORDER BY created_at DESC LIMIT 1");$s->execute(['o'=>$o,'p'=>$projectId,'e'=>$this->userEmail($u)]);$r=$s->fetch(PDO::FETCH_ASSOC);
        if(!is_array($r))throw new ToolException('supplier_profile_not_found');return $r;
    }

    private function catalogueRevision(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $this->assertWrite($role);$supplier=$this->ownSupplierProfile($o,$u,$projectId);
        $price=$this->cents($in['unitPrice']);if($price<=0)throw new ToolException('invalid_tool_input');
        $lead=$in['leadTimeDays'];if(!is_numeric($lead)||(float)$lead!=floor((float)$lead)||(int)$lead<0||(int)$lead>365)throw new ToolException('invalid_tool_input');
        $availability=trim((string)$in['availability']);if(preg_match('/\A(\d+(?:\.\d+)?)\s*(.*)\z/u',$availability,$m)!==1)throw new ToolException('catalogue_availability_invalid');
        $unit=strtolower(trim($m[2]))!==''?strtolower(trim(preg_replace('/\s+(in stock|available|on hand)\z/i','',trim($m[2])))):'each';if($unit===''||mb_strlen($unit)>20)$unit='each';
        $code=strtoupper(trim((string)$in['productCode']));if(preg_match('/\A[A-Z0-9][A-Z0-9._\/-]{1,59}\z/',$code)!==1)throw new ToolException('catalogue_product_code_invalid');
        $name=trim((string)$in['productName']);
        $rev=$this->supplierService()->importCatalogue($o,$u,$role,$supplier['id'],['sourceKind'=>'manual','idempotencyKey'=>'tool-catalogue-'.bin2hex(random_bytes(8)),'items'=>[['sku'=>$code,'name'=>$name,'category'=>'general','unit'=>$unit,'priceZar'=>$price/100,'stockQuantity'=>(float)$m[1],'leadTimeDays'=>(int)$lead]]]);
        return ['supplier.catalogue',(string)$rev['id'],'issued',['supplier'=>(string)$supplier['name'],'revision'=>(int)$rev['revision'],'sku'=>$code,'productName'=>$name,'unitPriceZar'=>number_format($price/100,2,'.',''),'stock'=>(float)$m[1],'unit'=>$unit,'leadTimeDays'=>(int)$lead,'itemCount'=>(int)$rev['itemCount']]];
    }

    private function supplierQuote(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $this->assertWrite($role);$supplier=$this->ownSupplierProfile($o,$u,$projectId);
        $token=trim((string)$in['rfqReference']);if(preg_match('~[?&#/=]([A-Za-z0-9_-]{43})\z~',$token,$m)===1)$token=$m[1];
        if(preg_match('/\A[A-Za-z0-9_-]{43}\z/',$token)!==1)throw new ToolException('quote_rfq_reference_invalid');
        $r=$this->pdo->prepare("SELECT LOWER(HEX(id)) id,LOWER(HEX(package_id)) package_id,LOWER(HEX(supplier_id)) supplier_id FROM supplier_rfqs WHERE token_hash=:h AND organisation_id=UNHEX(:o) AND project_id=UNHEX(:p)");$r->execute(['h'=>hash('sha256',$token),'o'=>$o,'p'=>$projectId]);$rfq=$r->fetch(PDO::FETCH_ASSOC);
        if(!is_array($rfq)||$rfq['supplier_id']!==$supplier['id'])throw new ToolException('supplier_rfq_not_found');
        $l=$this->pdo->prepare("SELECT LOWER(HEX(id)) FROM supplier_integration_package_lines WHERE package_id=UNHEX(:k) AND organisation_id=UNHEX(:o)");$l->execute(['k'=>$rfq['package_id'],'o'=>$o]);$lines=$l->fetchAll(PDO::FETCH_COLUMN);
        if(count($lines)!==1)throw new ToolException('quote_multi_line_rfq');
        $qty=(float)$in['quantity'];$rate=$this->cents($in['unitRate']);if($qty<=0||$rate<=0)throw new ToolException('invalid_tool_input');
        $today=(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d');if((string)$in['validUntil']<$today)throw new ToolException('quote_valid_until_past');
        $quals=array_values(array_filter(array_map('trim',(array)$in['qualifications']),static fn($x)=>$x!==''));
        $q=$this->supplierService()->submitQuote($token,['quoteReference'=>trim((string)$in['quoteNumber']),'validUntil'=>(string)$in['validUntil'],'qualifications'=>$quals,'lines'=>[['packageLineId'=>$lines[0],'quantity'=>$qty,'unitPriceZar'=>$rate/100,'stockQuantity'=>0,'leadTimeDays'=>0]]]);
        return ['supplier.quote',(string)$q['id'],'submitted',['quoteNumber'=>trim((string)$in['quoteNumber']),'rfqId'=>$rfq['id'],'revision'=>(int)($q['revision']??1),'totalZar'=>number_format(((int)($q['totalCents']??round($qty*$rate)))/100,2,'.',''),'validUntil'=>(string)$in['validUntil']]];
    }

    private function deliveryNote(string $o,string $u,string $role,string $projectId,array $in): array
    {
        $this->assertWrite($role);
        $po=trim((string)($in['poReference']??''));if($po==='')throw new ToolException('delivery_po_required');
        $s=$this->pdo->prepare("SELECT LOWER(HEX(id)) id,status FROM supplier_purchase_orders WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND order_number=:n");$s->execute(['o'=>$o,'p'=>$projectId,'n'=>$po]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!is_array($row))throw new ToolException('delivery_po_not_found');
        $items=array_values(array_filter(array_map('trim',(array)$in['items']),static fn($x)=>$x!==''));if($items===[])throw new ToolException('invalid_tool_input');
        $today=(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d');if((string)$in['deliveredOn']>$today)throw new ToolException('delivery_date_future');
        $d=$this->supplierService()->recordDelivery($o,$u,$role,$row['id'],['status'=>'delivered_to_site','deliveryReference'=>trim((string)$in['noteNumber']),'idempotencyKey'=>'tool-delivery-'.hash('sha256',$row['id'].'|'.trim((string)$in['noteNumber']))]);
        $sum=$this->pdo->prepare('SELECT status FROM supplier_purchase_orders WHERE id=UNHEX(:id)');$sum->execute(['id'=>$row['id']]);
        return ['supplier.delivery',(string)$d['id'],(string)$d['status'],['deliveryReference'=>(string)$d['deliveryReference'],'purchaseOrder'=>$po,'purchaseOrderStatus'=>(string)$sum->fetchColumn(),'recipient'=>trim((string)$in['recipient']),'deliveredOn'=>(string)$in['deliveredOn'],'items'=>implode('; ',$items)]];
    }

    private function freelancerService(): \Architex\Platform\Freelancer\JobTicketMarketplaceService
    {
        return new \Architex\Platform\Freelancer\JobTicketMarketplaceService($this->pdo,new \Architex\Platform\Freelancer\JobTicketMarketplacePolicy());
    }

    /**
     * The active engagement where this user is the engaged freelancer. Inside a project it must be the
     * engagement the supervising professional linked to that project; outside a project it is the user's
     * one active engagement (any project link).
     * @return array{id:string,org:string,project:?string,porg:string,prole:string}
     */
    private function ownEngagement(string $o,string $u,?string $projectId=null): array
    {
        $sql="SELECT LOWER(HEX(e.id)) id,LOWER(HEX(e.organisation_id)) org,LOWER(HEX(e.project_id)) project,LOWER(HEX(p.organisation_id)) porg FROM freelancer_engagements e JOIN freelancer_profiles p ON p.id=e.freelancer_profile_id WHERE p.user_id=UNHEX(:u) AND e.status='active' AND (p.organisation_id=UNHEX(:o) OR e.organisation_id=UNHEX(:o2))";
        $args=['o'=>$o,'o2'=>$o,'u'=>$u];
        // Inside a project the freelancer works in the project's organisation, which is usually neither the
        // freelancer's own firm nor the supervisor's. The engagement link to this project, the user being the
        // engaged freelancer, and the engine's project-team check are what scope it, not the organisation.
        if($projectId!==null){$sql=str_replace(' AND (p.organisation_id=UNHEX(:o) OR e.organisation_id=UNHEX(:o2))','',$sql).' AND e.project_id=UNHEX(:p)';$args=['u'=>$u,'p'=>$projectId];}
        $s=$this->pdo->prepare($sql.' ORDER BY e.created_at DESC LIMIT 2');$s->execute($args);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if($rows===[])throw new ToolException($projectId!==null?'freelancer_engagement_not_linked_to_project':'freelancer_engagement_not_found');if(count($rows)>1)throw new ToolException('freelancer_engagement_ambiguous');
        $r=$rows[0];$r['project']=($r['project']??'')!==''?(string)$r['project']:null;
        // The marketplace service acts in the freelancer's own firm, so it needs their role there, not their project role.
        $m=$this->pdo->prepare("SELECT role FROM organisation_memberships WHERE organisation_id=UNHEX(:o) AND user_id=UNHEX(:u) AND status='active' LIMIT 1");$m->execute(['o'=>$r['porg'],'u'=>$u]);$r['prole']=(string)($m->fetchColumn()?:'');
        return $r;
    }

    private function freelancerTimesheet(string $o,string $u,string $role,array $in,?string $projectId=null): array
    {
        $this->assertWrite($role);$e=$this->ownEngagement($o,$u,$projectId);
        $start=new DateTimeImmutable((string)$in['periodStart']);$end=new DateTimeImmutable((string)$in['periodEnd']);$days=(int)$start->diff($end)->format('%r%a')+1;
        if($days<1||$days>7)throw new ToolException('freelancer_timesheet_period_invalid');
        $today=(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d');if($end->format('Y-m-d')>$today)throw new ToolException('freelancer_timesheet_period_future');
        $hours=(float)$in['hours'];$rate=$this->cents($in['hourlyRate']);if($hours<=0||$hours>$days*24||$rate<=0)throw new ToolException('invalid_tool_input');
        $notes=trim((string)$in['deliverableNotes']);if(mb_strlen($notes)<5)throw new ToolException('invalid_tool_input');
        $per=round($hours/$days,2);$entries=[];$left=$hours;for($i=0;$i<$days;$i++){$h=$i===$days-1?round($left,2):$per;$left-=$h;if($h>0)$entries[]=['workDate'=>$start->modify("+$i day")->format('Y-m-d'),'hours'=>$h,'description'=>mb_substr($notes,0,1000)];}
        $t=$this->freelancerService()->submitTimesheet($e['porg'],$u,$e['prole']?:$role,$e['id'],['weekEnding'=>$end->format('Y-m-d'),'entries'=>$entries,'milestones'=>[],'notes'=>trim((string)$in['worker']).': '.$notes.' Rate R '.number_format($rate/100,2,'.','').'/h.']);
        return ['freelancer.timesheet',(string)$t['id'],(string)($t['status']??'submitted'),['engagementId'=>$e['id'],'projectId'=>$e['project'],'weekEnding'=>$end->format('Y-m-d'),'totalHours'=>round($hours,2),'hourlyRateZar'=>number_format($rate/100,2,'.',''),'valueZar'=>number_format(round($hours*$rate)/100,2,'.','')]];
    }

    private function freelancerDeliverable(string $o,string $u,string $role,array $in,?string $projectId=null): array
    {
        $this->assertWrite($role);$e=$this->ownEngagement($o,$u,$projectId);
        $files=[];foreach((array)$in['evidenceReferences'] as $line){$line=trim((string)$line);if($line==='')continue;
            if(preg_match('/\A(.+?)\s*(?:\|\s*)?(?:sha256:)?([a-f0-9]{64})\z/i',$line,$m)===1){$files[]=['storedFileId'=>null,'name'=>trim($m[1]," \t|"),'sha256'=>strtolower($m[2])];continue;}
            if(preg_match('/\A[a-f0-9]{32}\z/i',$line)===1){$s=$this->pdo->prepare("SELECT LOWER(HEX(id)) id,original_name,sha256 FROM stored_files WHERE id=UNHEX(:id) AND organisation_id=UNHEX(:o) AND deleted_at IS NULL");$s->execute(['id'=>strtolower($line),'o'=>$o]);$f=$s->fetch(PDO::FETCH_ASSOC);if(is_array($f)&&preg_match('/\A[a-f0-9]{64}\z/',(string)$f['sha256'])===1){$files[]=['storedFileId'=>$f['id'],'name'=>(string)$f['original_name'],'sha256'=>(string)$f['sha256']];continue;}}
            throw new ToolException('deliverable_evidence_invalid');}
        if($files===[])throw new ToolException('deliverable_evidence_invalid');
        $today=(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d');if((string)$in['submittedOn']>$today)throw new ToolException('deliverable_date_future');
        $title=trim((string)$in['reference']).' '.trim((string)$in['title']);
        $d=$this->freelancerService()->submitDeliverable($e['porg'],$u,$e['prole']?:$role,$e['id'],['name'=>mb_substr($title,0,220),'description'=>'Deliverable '.trim((string)$in['reference']).' submitted on '.$in['submittedOn'].' for sign-off by '.trim((string)$in['supervisor']).'.','files'=>$files,'submissionNote'=>'Submitted for supervisor sign-off ('.trim((string)$in['supervisor']).').']);
        $id=(string)($d['id']??$d['deliverable']['id']??'');
        return ['freelancer.deliverable',$id,(string)($d['status']??$d['deliverable']['status']??'submitted'),['engagementId'=>$e['id'],'projectId'=>$e['project'],'reference'=>trim((string)$in['reference']),'title'=>trim((string)$in['title']),'files'=>count($files),'supervisor'=>trim((string)$in['supervisor'])]];
    }

    private function aiReview(string $u,array $in): array
    {
        $map=['approve'=>'approved','approved'=>'approved','reject'=>'rejected','rejected'=>'rejected'];$decision=$map[strtolower(trim((string)$in['decision']))]??null;if($decision===null)throw new ToolException('ai_review_decision_invalid');
        $today=(new DateTimeImmutable('now',new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d');if((string)$in['reviewedOn']>$today)throw new ToolException('ai_review_date_future');
        $note=trim((string)$in['reviewNote']);if(mb_strlen($note)<10)throw new ToolException('ai_review_note_required');
        $r=(new \Architex\Platform\Agent\AgentOrchestrationService($this->pdo))->decideApprovalAsPlatformReviewer($u,trim((string)$in['outputReference']),['decision'=>$decision,'reason'=>$note,'humanConfirmed'=>true]);
        return ['agent.approval_gate',(string)$r['gate']['id'],(string)$r['gate']['status'],['messageDraftId'=>(string)$r['messageDraft']['id'],'messageDraftStatus'=>(string)$r['messageDraft']['status'],'externalDispatchPerformed'=>false]];
    }

}
