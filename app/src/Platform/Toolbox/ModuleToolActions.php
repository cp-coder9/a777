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
    public const WIRED = ['rfi_generator','rfi_response','snag_creator','user_verification_console','audit_trail_viewer','payment_claim_builder','drawing_register','brief_wizard','technical_brief','warranty_upload','shop_drawing_submission','doc_control_issue','payment_dashboard','progress_viewer','cad_upload_check','snag_evidence_upload','fee_tariff_editor'];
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
        $organisationId=(string)($context['organisationId']??'');$userId=(string)($context['userId']??'');$role=(string)($context['role']??'');
        if($organisationId===''||$userId==='')throw new ToolException('tool_context_missing');
        $in=$record['input'];
        try{
            $result=match($toolId){
                'rfi_generator'=>$this->createRfi($organisationId,$userId,$role,$this->projectId($context),$in),
                'rfi_response'=>$this->respondRfi($organisationId,$userId,$role,$this->projectId($context),$in),
                'snag_creator'=>$this->createSnag($organisationId,$userId,$role,$this->projectId($context),$in),
                'user_verification_console'=>$this->reviewVerification($organisationId,$userId,$in),
                'audit_trail_viewer'=>$this->readAudit($organisationId,$userId,$role,$in),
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
                default=>throw new ToolException('unknown_tool'),
            };
        }catch(ToolException $e){throw $e;}
        catch(SiteExecutionException $e){throw new ToolException($e->getMessage());}
        catch(TrustException $e){throw new ToolException($e->getMessage());}
        catch(\Architex\Platform\Fees\FeeException|\Architex\Platform\Finance\CommercialControlException|\Architex\Platform\Documents\DocumentException|\Architex\Platform\Brief\BriefException $e){throw new ToolException($e->getMessage());}
        [$module,$recordId,$status,$data]=$result;
        if($recordId!==null)(new AuditService($this->pdo))->append($organisationId,$userId,'toolbox.module_action','tool_module_record',$recordId,['toolId'=>$toolId,'module'=>$module,'status'=>$status]);
        else{$a=$context['assignment']??[];$subject=is_array($a)&&is_string($a['projectId']??null)&&$a['projectId']!==''?strtolower($a['projectId']):$organisationId;(new AuditService($this->pdo))->append($organisationId,$userId,'toolbox.module_read','tool_module_read',$subject,['toolId'=>$toolId,'module'=>$module,'status'=>$status]);}
        $record['status']=$status;$record['advisoryOnly']=false;
        $record['moduleRecord']=['module'=>$module,'id'=>$recordId,'status'=>$status,'data'=>$data];
        $record['limitations']='This run wrote to (or read from) the '.$module.' module. The module record is the source of truth; this tool run is the audit link to it.';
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
    private function readAudit(string $o,string $u,string $role,array $in): array
    {
        if(!(new PermissionService())->allows($role,'members.manage')&&!(new PlatformRoleService($this->pdo))->isPlatformAdmin($u))throw new ToolException('audit_trail_forbidden');
        if($in['dateTo']<$in['dateFrom'])throw new ToolException('invalid_tool_input');
        $sql='SELECT LOWER(HEX(e.id)) id,e.action,e.subject_type,LOWER(HEX(e.subject_id)) subject_id,LOWER(HEX(e.actor_user_id)) actor_id,x.email actor_email,e.metadata,e.created_at FROM audit_events e LEFT JOIN users x ON x.id=e.actor_user_id WHERE e.organisation_id=UNHEX(:o) AND e.created_at>=:f AND e.created_at<DATE_ADD(:t,INTERVAL 1 DAY)';
        $p=['o'=>$o,'f'=>$in['dateFrom'],'t'=>$in['dateTo']];
        if(($in['actionFilter']??null)!==null){$sql.=' AND e.action LIKE :a';$p['a']=addcslashes((string)$in['actionFilter'],'%_\\').'%';}
        if(($in['userReference']??null)!==null){$sql.=' AND LOWER(x.email)=LOWER(:e)';$p['e']=$in['userReference'];}
        $count=$this->pdo->prepare('SELECT COUNT(*) FROM ('.$sql.') c');$count->execute($p);$total=(int)$count->fetchColumn();
        $s=$this->pdo->prepare($sql.' ORDER BY e.created_at DESC LIMIT 200');$s->execute($p);
        $events=[];foreach($s->fetchAll(PDO::FETCH_ASSOC)as$r){$r['metadata']=json_decode((string)$r['metadata'],true);$events[]=$r;}
        $viewId=Identifier::generate();
        (new AuditService($this->pdo))->append($o,$u,'audit.trail_viewed','audit_query',$viewId,['dateFrom'=>$in['dateFrom'],'dateTo'=>$in['dateTo'],'actionFilter'=>$in['actionFilter']??null,'userReference'=>$in['userReference']??null,'purpose'=>$in['purpose'],'matched'=>$total]);
        return['audit.trail',null,'read',['matched'=>$total,'shown'=>count($events),'events'=>$events]];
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
        $numbers=array_values(array_unique(array_filter(array_map('trim',$in['drawingNumbers']),fn($x)=>$x!=='')));
        if($numbers===[]||count($numbers)>50)throw new ToolException('invalid_tool_input');
        $ph=implode(',',array_fill(0,count($numbers),'?'));$dup=$this->pdo->prepare("SELECT drawing_number FROM drawing_register_entries WHERE organisation_id=UNHEX(?) AND project_id=UNHEX(?) AND status<>'superseded' AND drawing_number IN ($ph) LIMIT 1");$dup->execute(array_merge([$o,$projectId],$numbers));if($dup->fetchColumn()!==false)throw new ToolException('drawing_number_already_registered');
        foreach($numbers as $n){$d=$docs->create($o,$u,$role,['projectId'=>$projectId,'title'=>mb_substr($in['registerTitle'].' '.$n,0,220),'documentType'=>'drawing','discipline'=>'architectural','issuePurpose'=>$purpose,'revisionCode'=>mb_substr((string)$in['revision'],0,40),'notes'=>'Registered from the Drawing Register tool.','drawing'=>['drawingNumber'=>$n,'sheetType'=>'general','scale'=>null]]);$created[]=['drawingNumber'=>$n,'documentId'=>$d['documentId'],'revisionId'=>$d['id'],'revisionCode'=>$d['revisionCode'],'status'=>$d['status']];}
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
        foreach($in['documents'] as $ref){$ref=trim((string)$ref);if($ref==='')continue;
            $s=$this->pdo->prepare("SELECT LOWER(HEX(r.id)) FROM controlled_documents d JOIN document_revisions r ON r.id=d.current_revision_id LEFT JOIN drawing_register_entries e ON e.revision_id=r.id WHERE d.organisation_id=UNHEX(:o) AND d.project_id=UNHEX(:p) AND r.status IN ('approved','issued') AND (d.title=:t OR e.drawing_number=:t2) ORDER BY r.created_at DESC LIMIT 1");$s->execute(['o'=>$o,'p'=>$projectId,'t'=>$ref,'t2'=>$ref]);$id=$s->fetchColumn();
            if(is_string($id))$revisionIds[]=$id;else $missing[]=$ref;}
        if($missing!==[])throw new ToolException('transmittal_document_not_approved: '.implode(', ',array_slice($missing,0,5)));
        $roles=[];foreach($in['recipients'] as $r){$r=strtolower(preg_replace('/[^a-z0-9]+/i','_',trim((string)$r))??'');$r=trim($r,'_');if($r!==''&&preg_match('/\A[a-z][a-z0-9_]{1,59}\z/',$r)===1)$roles[]=$r;}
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
        foreach($in['fileReferences'] as $ref){$ref=trim((string)$ref);if($ref==='')continue;
            $s=$this->pdo->prepare('SELECT e.drawing_number,e.status,e.discipline,r.revision_code,r.status revision_status FROM drawing_register_entries e JOIN document_revisions r ON r.id=e.revision_id WHERE e.organisation_id=UNHEX(:o) AND e.project_id=UNHEX(:p) AND e.drawing_number=:n ORDER BY e.created_at DESC LIMIT 1');$s->execute(['o'=>$o,'p'=>$projectId,'n'=>$ref]);$e=$s->fetch(PDO::FETCH_ASSOC);
            $f=$this->pdo->prepare("SELECT original_name,byte_size,sha256 FROM stored_files WHERE organisation_id=UNHEX(:o) AND project_id=UNHEX(:p) AND status='active' AND original_name=:n LIMIT 1");$f->execute(['o'=>$o,'p'=>$projectId,'n'=>$ref]);$file=$f->fetch(PDO::FETCH_ASSOC);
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
}
