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
    public const WIRED = ['rfi_generator','rfi_response','snag_creator','user_verification_console','audit_trail_viewer'];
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
                default=>throw new ToolException('unknown_tool'),
            };
        }catch(SiteExecutionException $e){throw new ToolException($e->getMessage());}
        catch(TrustException $e){throw new ToolException($e->getMessage());}
        [$module,$recordId,$status,$data]=$result;
        if($recordId!==null)(new AuditService($this->pdo))->append($organisationId,$userId,'toolbox.module_action','tool_module_record',$recordId,['toolId'=>$toolId,'module'=>$module,'status'=>$status]);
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
}
