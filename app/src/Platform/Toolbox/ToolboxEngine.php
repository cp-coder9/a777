<?php

declare(strict_types=1);

namespace Architex\Platform\Toolbox;

use Architex\Platform\Audit\AuditService;
use Architex\Platform\Identity\Identifier;
use Architex\Platform\Inbox\InboxService;
use Architex\Platform\Project\ProjectContext;
use Architex\Platform\Project\ProjectPhase;
use Architex\Platform\Records\ProjectRecordService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final readonly class ToolboxEngine
{
    public function __construct(private PDO $pdo,private ToolDefinitionRegistry $registry){}

    /** @param array<string,mixed> $input @param array<string,mixed> $assignment @return array<string,mixed> */
    public function run(string $organisationId,string $userId,string $role,string $toolId,array $input,array $assignment,bool $issueImmediately,?string $issueReason=null,?string $supersedesRunId=null):array
    {
        $this->assertMember($organisationId,$userId);$definition=$this->registry->required($toolId);
        if(!in_array($role,$definition->roles,true))throw new ToolException('tool_role_denied');
        $assignment=$this->assignment($organisationId,$assignment);
        if($issueImmediately&&$definition->requiresProfessionalConfirmation&&trim((string)$issueReason)==='')throw new ToolException('professional_confirmation_required');
        $id=Identifier::generate();$createdAt=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
        try{$output=($definition->execute)($input,['organisationId'=>$organisationId,'userId'=>$userId,'role'=>$role,'assignment'=>$assignment]);if(!is_array($output))throw new ToolException('invalid_tool_output');if($issueImmediately&&array_key_exists('issueEligible',$output)&&$output['issueEligible']!==true)throw new ToolException('tool_output_not_issue_eligible');if($issueImmediately){$authority=$this->assertProfessionalConfirmation($organisationId,$userId,$input,$output);if($authority!==null)$output['professionalAuthority']=$authority;}}
        catch(Throwable $exception){$this->storeFailure($id,$organisationId,$userId,$role,$definition,$assignment,$this->redactSecrets($definition->id,$input,null),$exception);throw $exception;}
        $input=$this->redactSecrets($definition->id,$input,$output);
        $status=$issueImmediately?'issued':'completed';$issuedAt=$issueImmediately?$createdAt:null;
        $snapshot=$issueImmediately?['organisationId'=>$organisationId,'userId'=>$userId,'toolId'=>$definition->id,'toolVersion'=>$definition->version,'role'=>$role,'assignment'=>$assignment,'input'=>$input,'output'=>$output,'issuedAt'=>$issuedAt,'reason'=>trim((string)$issueReason)]:null;
        $snapshotJson=$snapshot===null?null:$this->json($snapshot);$hash=$snapshotJson===null?null:hash('sha256',$snapshotJson);
        $this->pdo->beginTransaction();
        try{
            $this->pdo->prepare('INSERT INTO tool_runs(id,organisation_id,user_id,tool_id,tool_version,executed_role,assignment_mode,project_id,project_name,external_reference,assignment_notes,status,input_payload,output_payload,snapshot_payload,audit_hash,audit_reason,issued_at,supersedes_run_id) VALUES(UNHEX(:id),UNHEX(:organisation_id),UNHEX(:user_id),:tool_id,:tool_version,:role,:assignment_mode,UNHEX(:project_id),:project_name,:external_reference,:notes,:status,:input,:output,:snapshot,:hash,:reason,:issued_at,UNHEX(:supersedes))')->execute(['id'=>$id,'organisation_id'=>$organisationId,'user_id'=>$userId,'tool_id'=>$definition->id,'tool_version'=>$definition->version,'role'=>$role,'assignment_mode'=>$assignment['mode'],'project_id'=>$assignment['projectId']??null,'project_name'=>$assignment['projectName']??null,'external_reference'=>$assignment['externalReference']??null,'notes'=>$assignment['notes']??null,'status'=>$status,'input'=>$this->json($input),'output'=>$this->json($output),'snapshot'=>$snapshotJson,'hash'=>$hash,'reason'=>$issueReason,'issued_at'=>$issuedAt===null?null:str_replace(['T','Z'],[' ',''],$issuedAt),'supersedes'=>$supersedesRunId]);
            $run=['id'=>$id,'toolId'=>$definition->id,'toolName'=>$definition->name,'toolVersion'=>$definition->version,'role'=>$role,'assignment'=>$assignment,'status'=>$status,'input'=>$input,'output'=>$output,'auditHash'=>$hash,'auditReason'=>$issueReason,'createdAt'=>$createdAt,'issuedAt'=>$issuedAt,'supersedesRunId'=>$supersedesRunId];
            $this->storeExports($organisationId,$run);
            (new AuditService($this->pdo))->append($organisationId,$userId,'tool_run.'.$status,'tool_run',$id,['toolId'=>$definition->id,'toolVersion'=>$definition->version,'assignment'=>$assignment,'auditHash'=>$hash,'advisoryOnly'=>(bool)($output['advisoryOnly']??false)]);
            if($issueImmediately&&($assignment['mode']??'')==='internal_project'&&in_array('ProjectRecord',$definition->downstreamWriteBack,true)){
                (new ProjectRecordService($this->pdo))->issue(new ProjectContext($organisationId,$userId,$assignment['projectId'],$role),ProjectPhase::Onboarding,'toolbox','tool_run',$definition->name.' issued result','issued',['toolRunId'=>$id,'toolId'=>$definition->id,'toolVersion'=>$definition->version,'auditHash'=>$hash,'output'=>$output],['required'=>true,'approvedBy'=>$userId]);
            }
            if($issueImmediately&&($assignment['mode']??'')==='internal_project'&&in_array('Inbox',$definition->downstreamWriteBack,true)&&is_array($output['actionCards']??null)){
                $inbox=new InboxService($this->pdo);$context=new ProjectContext($organisationId,$userId,$assignment['projectId'],$role);$priority=($output['verdict']??null)==='fail'?'high':'medium';
                foreach(array_slice($output['actionCards'],0,50)as$index=>$action)if(is_string($action)&&trim($action)!=='')$inbox->create($context,'compliance_action','Compliance action '.($index+1),trim($action),$priority,['toolRunId'=>$id,'toolId'=>$definition->id,'sourceRuleVersionId'=>$output['sourceRuleVersionId']??null,'verdict'=>$output['verdict']??null]);
            }
            $this->pdo->commit();return$run;
        }catch(Throwable $exception){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $exception;}
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $assignment @return array<string,mixed> */
    public function revise(string $organisationId,string $userId,string $role,string $issuedRunId,array $input,array $assignment,string $reason):array
    {
        $existing=$this->get($organisationId,$userId,$issuedRunId);if($existing['status']!=='issued')throw new ToolException('run_not_revisable');
        $revision=$this->run($organisationId,$userId,$role,$existing['toolId'],$input,$assignment,true,$reason,$issuedRunId);
        $updated=$this->pdo->prepare("UPDATE tool_runs SET status='superseded' WHERE id=UNHEX(:id) AND organisation_id=UNHEX(:organisation_id) AND user_id=UNHEX(:user_id) AND status='issued'");$updated->execute(['id'=>$issuedRunId,'organisation_id'=>$organisationId,'user_id'=>$userId]);if($updated->rowCount()!==1)throw new ToolException('run_not_revisable');
        (new AuditService($this->pdo))->append($organisationId,$userId,'tool_run.superseded','tool_run',$issuedRunId,['supersededBy'=>$revision['id']]);return$revision;
    }

    /** @return array<string,mixed> */
    public function get(string $organisationId,string $userId,string $runId):array
    {
        $statement=$this->pdo->prepare('SELECT LOWER(HEX(id)) id,tool_id,tool_version,executed_role,assignment_mode,LOWER(HEX(project_id)) project_id,project_name,external_reference,assignment_notes,status,input_payload,output_payload,audit_hash,audit_reason,DATE_FORMAT(created_at,\'%Y-%m-%dT%H:%i:%s.%fZ\') created_at,DATE_FORMAT(issued_at,\'%Y-%m-%dT%H:%i:%s.%fZ\') issued_at,LOWER(HEX(supersedes_run_id)) supersedes_run_id FROM tool_runs WHERE id=UNHEX(:id) AND organisation_id=UNHEX(:organisation_id) AND user_id=UNHEX(:user_id)');$statement->execute(['id'=>$runId,'organisation_id'=>$organisationId,'user_id'=>$userId]);$row=$statement->fetch();if(!is_array($row))throw new ToolException('tool_run_not_found');return$this->map($row);
    }

    /** @return list<array<string,mixed>> */
    public function history(string $organisationId,string $userId,int $limit=20):array
    {
        $limit=max(1,min(100,$limit));$statement=$this->pdo->prepare("SELECT LOWER(HEX(id)) id,tool_id,tool_version,executed_role,assignment_mode,LOWER(HEX(project_id)) project_id,project_name,external_reference,assignment_notes,status,input_payload,output_payload,audit_hash,audit_reason,DATE_FORMAT(created_at,'%Y-%m-%dT%H:%i:%s.%fZ') created_at,DATE_FORMAT(issued_at,'%Y-%m-%dT%H:%i:%s.%fZ') issued_at,LOWER(HEX(supersedes_run_id)) supersedes_run_id FROM tool_runs WHERE organisation_id=UNHEX(:organisation_id) AND user_id=UNHEX(:user_id) ORDER BY created_at DESC,id DESC LIMIT {$limit}");$statement->execute(['organisation_id'=>$organisationId,'user_id'=>$userId]);$runs=[];foreach($statement as $row)$runs[]=$this->map($row);return$runs;
    }

    public function runCount(string $organisationId,string $userId,string $toolId):int{$statement=$this->pdo->prepare('SELECT COUNT(*) FROM tool_runs WHERE organisation_id=UNHEX(:organisation_id) AND user_id=UNHEX(:user_id) AND tool_id=:tool_id');$statement->execute(['organisation_id'=>$organisationId,'user_id'=>$userId,'tool_id'=>$toolId]);return(int)$statement->fetchColumn();}

    /** @param array<string,mixed> $assignment @return array<string,mixed> */
    public function assign(string$organisationId,string$userId,string$runId,array$assignment):array
    {
        $run=$this->get($organisationId,$userId,$runId);if($run['status']!=='completed')throw new ToolException('tool_run_immutable');$assignment=$this->assignment($organisationId,$assignment);
        if(($run['output']['savedTo']??null)==='unassigned_draft'&&$assignment['mode']==='internal_project'){$definition=$this->registry->required($run['toolId']);$output=($definition->execute)($run['input'],['organisationId'=>$organisationId,'userId'=>$userId,'role'=>(string)$run['role'],'assignment'=>$assignment]);if(!is_array($output))throw new ToolException('invalid_tool_output');$this->pdo->prepare('UPDATE tool_runs SET output_payload=:output WHERE id=UNHEX(:id) AND organisation_id=UNHEX(:organisation_id) AND user_id=UNHEX(:user_id) AND status=\'completed\'')->execute(['output'=>$this->json($output),'id'=>$runId,'organisation_id'=>$organisationId,'user_id'=>$userId]);}
        $this->pdo->beginTransaction();
        try{
            $updated=$this->pdo->prepare('UPDATE tool_runs SET assignment_mode=:mode,project_id=UNHEX(:project_id),project_name=:project_name,external_reference=:external_reference,assignment_notes=:notes WHERE id=UNHEX(:id) AND organisation_id=UNHEX(:organisation_id) AND user_id=UNHEX(:user_id) AND status=\'completed\'');$updated->execute(['mode'=>$assignment['mode'],'project_id'=>$assignment['projectId']??null,'project_name'=>$assignment['projectName']??null,'external_reference'=>$assignment['externalReference']??null,'notes'=>$assignment['notes']??null,'id'=>$runId,'organisation_id'=>$organisationId,'user_id'=>$userId]);if($updated->rowCount()!==1)throw new ToolException('tool_run_immutable');
            $assigned=$this->get($organisationId,$userId,$runId);$assigned['toolName']=$this->registry->required($assigned['toolId'])->name;
            $this->pdo->prepare('DELETE FROM tool_run_exports WHERE organisation_id=UNHEX(:organisation_id) AND run_id=UNHEX(:run_id)')->execute(['organisation_id'=>$organisationId,'run_id'=>$runId]);$this->storeExports($organisationId,$assigned);
            (new AuditService($this->pdo))->append($organisationId,$userId,'tool_run.assignment_changed','tool_run',$runId,['from'=>$run['assignment'],'to'=>$assignment]);$this->pdo->commit();return$assigned;
        }catch(Throwable$exception){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$exception;}
    }

    /** @return list<array<string,mixed>> */
    public function exports(string $organisationId,string $userId,string $runId):array
    {
        $this->get($organisationId,$userId,$runId);$statement=$this->pdo->prepare('SELECT LOWER(HEX(e.id)) id,e.format,e.filename,e.mime_type,e.sha256,e.created_at FROM tool_run_exports e WHERE e.organisation_id=UNHEX(:organisation_id) AND e.run_id=UNHEX(:run_id) ORDER BY FIELD(e.format,\'json\',\'csv\',\'html\',\'pdf\')');$statement->execute(['organisation_id'=>$organisationId,'run_id'=>$runId]);return$statement->fetchAll();
    }

    /** @return array{filename:string,mimeType:string,byteSize:int,sha256:string,content:string} */
    public function export(string $organisationId,string $userId,string $exportId):array{$statement=$this->pdo->prepare('SELECT e.filename,e.mime_type,e.content,e.sha256 FROM tool_run_exports e JOIN tool_runs r ON r.id=e.run_id AND r.organisation_id=e.organisation_id AND r.user_id=UNHEX(:user_id) WHERE e.id=UNHEX(:id) AND e.organisation_id=UNHEX(:organisation_id)');$statement->execute(['user_id'=>$userId,'id'=>$exportId,'organisation_id'=>$organisationId]);$row=$statement->fetch();if(!is_array($row))throw new ToolException('tool_export_not_found');$content=(string)$row['content'];if(!hash_equals((string)$row['sha256'],hash('sha256',$content)))throw new ToolException('tool_export_integrity_failed');return['filename'=>(string)$row['filename'],'mimeType'=>(string)$row['mime_type'],'byteSize'=>strlen($content),'sha256'=>(string)$row['sha256'],'content'=>$content];}

    /** @param array<string,mixed> $assignment @return array<string,mixed> */
    private function assignment(string $organisationId,array $assignment):array
    {
        $mode=$assignment['mode']??null;if(!in_array($mode,['none','internal_project','external_reference'],true))throw new ToolException('invalid_tool_assignment');
        if($mode==='none')return['mode'=>'none'];
        if($mode==='internal_project'){$projectId=$assignment['projectId']??null;if(!is_string($projectId)||preg_match('/\A[a-f0-9]{32}\z/i',$projectId)!==1)throw new ToolException('invalid_tool_assignment');$statement=$this->pdo->prepare('SELECT project_name FROM projects WHERE id=UNHEX(:id) AND organisation_id=UNHEX(:organisation_id)');$statement->execute(['id'=>$projectId,'organisation_id'=>$organisationId]);$name=$statement->fetchColumn();if(!is_string($name))throw new ToolException('project_not_found');return['mode'=>$mode,'projectId'=>strtolower($projectId),'projectName'=>$name,'notes'=>$this->optional($assignment['notes']??null,1000)];}
        $name=$this->optional($assignment['projectName']??null,180);$reference=$this->optional($assignment['externalReference']??null,180);if($name===null&&$reference===null)throw new ToolException('invalid_tool_assignment');return['mode'=>$mode,'projectName'=>$name,'externalReference'=>$reference,'notes'=>$this->optional($assignment['notes']??null,1000)];
    }

    /** @param array<string,mixed> $run */
    private function storeExports(string $organisationId,array $run):void
    {
        $json=json_encode($run,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);$rows=[['json','application/json',$json],['csv','text/csv',$this->csv($run)],['html','text/html',$this->html($run)]];
        if($run['toolId']==='boq_takeoff')$rows[]=['pdf','application/pdf',BoqPdf::render($run)];
        $statement=$this->pdo->prepare('INSERT INTO tool_run_exports(id,organisation_id,run_id,format,filename,mime_type,content,sha256) VALUES(UNHEX(:id),UNHEX(:organisation_id),UNHEX(:run_id),:format,:filename,:mime,:content,:sha256)');foreach($rows as[$format,$mime,$content])$statement->execute(['id'=>Identifier::generate(),'organisation_id'=>$organisationId,'run_id'=>$run['id'],'format'=>$format,'filename'=>$run['toolId'].'-'.$run['id'].'.'.$format,'mime'=>$mime,'content'=>$content,'sha256'=>hash('sha256',$content)]);
    }

    /** @param array<string,mixed> $run */
    private function csv(array $run):string{$rows=[['field','value'],['runId',$run['id']],['toolId',$run['toolId']],['toolVersion',$run['toolVersion']],['userRole',$run['role']],['status',$run['status']],['createdAt',$run['createdAt']],['input',$this->json($run['input'])],['output',$this->json($run['output'])],['auditHash',(string)($run['auditHash']??'')]];return implode("\n",array_map(static fn(array $row):string=>implode(',',array_map(static fn(string $cell):string=>'"'.str_replace('"','""',$cell).'"',$row)),$rows));}
    /** @param array<string,mixed> $run */
    private function html(array $run):string{$title=htmlspecialchars($run['toolName'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$body=htmlspecialchars(json_encode(['assignment'=>$run['assignment'],'input'=>$run['input'],'output'=>$run['output']],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');return'<!doctype html><html><head><meta charset="utf-8"><title>'.$title.'</title><style>body{font-family:Arial,sans-serif;margin:32px;color:#102033}.card{border:1px solid #ccd8d6;border-radius:12px;padding:16px;margin:12px 0}pre{white-space:pre-wrap;background:#f5faf9;padding:12px}</style></head><body><h1>'.$title.'</h1><div class="card"><b>Run:</b> '.htmlspecialchars($run['id']).'<br><b>Version:</b> '.htmlspecialchars($run['toolVersion']).'<br><b>User role:</b> '.htmlspecialchars($run['role']).'<br><b>Timestamp:</b> '.htmlspecialchars($run['createdAt']).'<br><b>Status:</b> '.htmlspecialchars($run['status']).'<br><b>SHA-256 snapshot:</b> '.htmlspecialchars((string)($run['auditHash']??'not issued')).'</div><div class="card"><pre>'.$body.'</pre></div></body></html>';}

    /** @return array<string,mixed> */
    private function map(array $row):array{return['id'=>$row['id'],'toolId'=>$row['tool_id'],'toolVersion'=>$row['tool_version'],'role'=>$row['executed_role'],'assignment'=>array_filter(['mode'=>$row['assignment_mode'],'projectId'=>$row['project_id'],'projectName'=>$row['project_name'],'externalReference'=>$row['external_reference'],'notes'=>$row['assignment_notes']],static fn(mixed $value):bool=>$value!==null),'status'=>$row['status'],'input'=>json_decode($row['input_payload'],true,32,JSON_THROW_ON_ERROR),'output'=>is_string($row['output_payload'])?json_decode($row['output_payload'],true,32,JSON_THROW_ON_ERROR):null,'auditHash'=>$row['audit_hash'],'auditReason'=>$row['audit_reason'],'createdAt'=>$row['created_at'],'issuedAt'=>$row['issued_at'],'supersedesRunId'=>$row['supersedes_run_id']];}
    private function assertMember(string $organisationId,string $userId):void{$statement=$this->pdo->prepare("SELECT COUNT(*) FROM organisation_memberships WHERE organisation_id=UNHEX(:organisation_id) AND user_id=UNHEX(:user_id) AND status='active'");$statement->execute(['organisation_id'=>$organisationId,'user_id'=>$userId]);if((int)$statement->fetchColumn()!==1)throw new ToolException('membership_not_found');}
    /** @param array<string,mixed> $input @param array<string,mixed> $output @return array<string,mixed>|null */
    private function assertProfessionalConfirmation(string$organisationId,string$userId,array $input,array $output):?array
    {
        $requiredRole=$output['professionalRoleRequired']??null;if(!is_string($requiredRole)||trim($requiredRole)==='')return null;
        $confirmation=$input['professionalConfirmation']??null;if(!is_array($confirmation)||($confirmation['confirmed']??false)!==true)throw new ToolException('professional_confirmation_required');
        $role=$confirmation['role']??null;if(!is_string($role)||!hash_equals($requiredRole,trim($role)))throw new ToolException('professional_role_mismatch');
        $statement=$confirmation['responsibilityStatement']??null;if(!is_string($statement)||trim($statement)===''||mb_strlen(trim($statement))>1000)throw new ToolException('professional_confirmation_required');
        [$professions,$kinds]=match($requiredRole){
            'structural_engineer'=>[['structural_engineer','engineer'],['professional_registration']],
            'civil_engineer'=>[['civil_engineer','engineer'],['professional_registration']],
            'electrical_engineer'=>[['electrical_engineer','engineer'],['professional_registration']],
            'quantity_surveyor'=>[['quantity_surveyor'],['professional_registration']],
            'quantity_surveyor_or_responsible_contractor'=>[['quantity_surveyor','responsible_contractor','contractor'],['professional_registration','contractor_supplier_compliance']],
            'responsible_contractor'=>[['responsible_contractor','contractor'],['contractor_supplier_compliance']],
            'architect'=>[['architect'],['professional_registration']],
            'architect_or_civil_engineer'=>[['architect','civil_engineer','engineer'],['professional_registration']],
            default=>throw new ToolException('professional_authority_not_verified'),
        };
        $profile=$this->pdo->prepare('SELECT profession FROM professional_profiles WHERE organisation_id=UNHEX(:organisation_id) AND user_id=UNHEX(:user_id)');$profile->execute(['organisation_id'=>$organisationId,'user_id'=>$userId]);$profession=$profile->fetchColumn();$normalised=is_string($profession)?trim((string)preg_replace('/[^a-z0-9]+/','_',strtolower($profession)),'_'):'';if(!in_array($normalised,$professions,true))throw new ToolException('professional_authority_not_verified');
        $kindPlaceholders=implode(',',array_fill(0,count($kinds),'?'));$authority=$this->pdo->prepare("SELECT LOWER(HEX(id)) id,kind,grade,registration_body,registration_number,DATE_FORMAT(reviewed_at,'%Y-%m-%dT%H:%i:%s.%fZ') reviewed_at FROM verification_records WHERE organisation_id=UNHEX(?) AND user_id=UNHEX(?) AND kind IN ({$kindPlaceholders}) AND grade IN ('manually_reviewed','externally_verified') AND reviewed_by IS NOT NULL AND reviewed_by<>user_id AND (expires_on IS NULL OR expires_on>=UTC_DATE()) ORDER BY FIELD(grade,'externally_verified','manually_reviewed'),reviewed_at DESC,id DESC LIMIT 1");$authority->execute([$organisationId,$userId,...$kinds]);$record=$authority->fetch();if(!is_array($record))throw new ToolException('professional_authority_not_verified');
        return['verificationId'=>$record['id'],'grade'=>$record['grade'],'kind'=>$record['kind'],'profileProfession'=>$normalised,'registrationBody'=>$record['registration_body'],'registrationNumber'=>$record['registration_number'],'reviewedAt'=>$record['reviewed_at']];
    }
    /** @param array<string,mixed> $assignment @param array<string,mixed> $input */
    private function storeFailure(string $id,string $organisationId,string $userId,string $role,ToolDefinition $definition,array $assignment,array $input,Throwable $exception):void{$this->pdo->prepare('INSERT INTO tool_runs(id,organisation_id,user_id,tool_id,tool_version,executed_role,assignment_mode,project_id,project_name,external_reference,assignment_notes,status,input_payload,error_code) VALUES(UNHEX(:id),UNHEX(:organisation_id),UNHEX(:user_id),:tool_id,:version,:role,:mode,UNHEX(:project_id),:project_name,:external_reference,:notes,\'failed\',:input,:error)')->execute(['id'=>$id,'organisation_id'=>$organisationId,'user_id'=>$userId,'tool_id'=>$definition->id,'version'=>$definition->version,'role'=>$role,'mode'=>$assignment['mode'],'project_id'=>$assignment['projectId']??null,'project_name'=>$assignment['projectName']??null,'external_reference'=>$assignment['externalReference']??null,'notes'=>$assignment['notes']??null,'input'=>$this->json($input),'error'=>$exception instanceof ToolException?$exception->reason:'tool_execution_failed']);}
    /** @param array<string,mixed> $value */
    /** A supplier RFQ link token is a bearer secret: never keep it in a stored run. @param array<string,mixed> $input @param array<string,mixed>|null $output @return array<string,mixed> */
    private function redactSecrets(string $toolId,array $input,?array $output):array{if($toolId!=='quote_response'||!is_string($input['rfqReference']??null))return $input;$ref=is_string($output['reference']??null)&&str_starts_with($output['reference'],'RFQ ')?$output['reference']:null;$raw=trim($input['rfqReference']);if($ref!==null)$input['rfqReference']=$ref;elseif(preg_match('~[A-Za-z0-9_-]{43}~',$raw)===1)$input['rfqReference']='RFQ link (redacted)';return $input;}

    private function json(array $value):string{return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);}
    private function optional(mixed $value,int $max):?string{if($value===null||$value==='')return null;if(!is_string($value))throw new ToolException('invalid_tool_assignment');$value=trim($value);if($value===''||mb_strlen($value)>$max)throw new ToolException('invalid_tool_assignment');return$value;}
}
