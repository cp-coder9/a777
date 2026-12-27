<?php

declare(strict_types=1);

namespace Architex\Tests\Integration\Toolbox;

use Architex\Platform\Fees\FeeCalculatorService;
use Architex\Platform\Identity\Identifier;
use Architex\Platform\SiteExecution\SiteExecutionService;
use Architex\Platform\Toolbox\ModuleToolActions;
use Architex\Platform\Toolbox\ProductionToolRegistry;
use Architex\Platform\Toolbox\StandaloneRecordToolService;
use Architex\Platform\Toolbox\ToolException;
use Architex\Platform\Toolbox\ToolboxEngine;
use Architex\Platform\Trust\VerificationService;
use Architex\Tests\Support\MariaDbTestCase;

/** Round 6: wired record tools write to (or read from) their real modules. */
final class ModuleToolActionsTest extends MariaDbTestCase
{
    private ToolboxEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $registry=(new ProductionToolRegistry(new FeeCalculatorService($this->pdo),records:new StandaloneRecordToolService(),moduleActions:new ModuleToolActions($this->pdo,new SiteExecutionService($this->pdo),new VerificationService($this->pdo))))->create();
        $this->engine=new ToolboxEngine($this->pdo,$registry);
    }

    public function testRfiGeneratorAndResponseWriteRealSiteRfiRecords(): void
    {
        [$o,$u,$p]=$this->tenant('wire-rfi');$assign=['mode'=>'internal_project','projectId'=>$p];
        $run=$this->engine->run($o,$u,'owner','rfi_generator',['reference'=>'RFI-W1','subject'=>'Parapet flashing','discipline'=>'architectural','question'=>'Confirm flashing height.','requiredBy'=>'2027-01-15','details'=>'Drawing A-301 rev C.'],$assign,false);
        self::assertSame('site_execution.rfi',$run['output']['moduleRecord']['module']);self::assertSame('open',$run['output']['status']);self::assertFalse($run['output']['advisoryOnly']);
        $rfiId=$run['output']['moduleRecord']['id'];
        $row=$this->pdo->query("SELECT subject,discipline,status FROM site_rfis WHERE id=UNHEX('$rfiId')")->fetch();
        self::assertSame(['RFI-W1 Parapet flashing','architectural','open'],[$row['subject'],$row['discipline'],$row['status']]);
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM audit_events WHERE action='site_execution.rfi_created' AND subject_id=UNHEX('$rfiId')")->fetchColumn());
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM audit_events WHERE action='toolbox.module_action' AND subject_id=UNHEX('$rfiId')")->fetchColumn());

        $resp=$this->engine->run($o,$u,'owner','rfi_response',['rfiReference'=>'RFI-W1','responseReference'=>'RSP-1','response'=>'Flashing at 150 mm above finished roof.','respondedOn'=>'2027-01-10'],$assign,false);
        self::assertSame('responded',$resp['output']['status']);
        self::assertSame('responded',$this->pdo->query("SELECT status FROM site_rfis WHERE id=UNHEX('$rfiId')")->fetchColumn());
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM site_rfi_responses WHERE rfi_id=UNHEX('$rfiId')")->fetchColumn());

        $this->assertReason('rfi_not_found_or_closed',fn()=>$this->engine->run($o,$u,'owner','rfi_response',['rfiReference'=>'RFI-W1','responseReference'=>'RSP-2','response'=>'Again.','respondedOn'=>'2027-01-11'],$assign,false));
        $before=(int)$this->pdo->query("SELECT COUNT(*) FROM site_rfis WHERE organisation_id=UNHEX('$o')")->fetchColumn();
        $draft=$this->engine->run($o,$u,'owner','rfi_generator',['reference'=>'RFI-W2','subject'=>'No project','discipline'=>'civil','question'=>'Q','requiredBy'=>'2027-01-15','details'=>'D'],['mode'=>'none'],false);
        self::assertSame('unassigned_draft',$draft['output']['savedTo']);self::assertNull($draft['output']['moduleRecord']);
        self::assertSame($before,(int)$this->pdo->query("SELECT COUNT(*) FROM site_rfis WHERE organisation_id=UNHEX('$o')")->fetchColumn());
        $assigned=$this->engine->assign($o,$u,$draft['id'],$assign);
        self::assertSame('site_execution.rfi',$assigned['output']['moduleRecord']['module']);
        self::assertSame($before+1,(int)$this->pdo->query("SELECT COUNT(*) FROM site_rfis WHERE organisation_id=UNHEX('$o')")->fetchColumn());
        $this->assertReason('invalid_tool_input',fn()=>$this->engine->run($o,$u,'owner','rfi_generator',['reference'=>'RFI-W3','subject'=>'Bad discipline','discipline'=>'plumbing','question'=>'Q','requiredBy'=>'2027-01-15','details'=>'D'],$assign,false));
        [$o2,$u2,$p2]=$this->tenant('wire-rfi-other');
        $this->assertReason('tool_assignment_project_not_found',fn()=>$this->engine->run($o,$u,'owner','rfi_generator',['reference'=>'RFI-W4','subject'=>'Other tenant project','discipline'=>'civil','question'=>'Q','requiredBy'=>'2027-01-15','details'=>'D'],['mode'=>'internal_project','projectId'=>$p2],false),true);
    }

    public function testSnagCreatorWritesRealSnag(): void
    {
        [$o,$u,$p]=$this->tenant('wire-snag');
        $run=$this->engine->run($o,$u,'owner','snag_creator',['reference'=>'SN-1','location'=>'Unit 4 bathroom','description'=>'Cracked tile at shower step.','priority'=>'high','dueDate'=>'2027-01-20','responsibleParty'=>'Tiling subcontractor'],['mode'=>'internal_project','projectId'=>$p],false);
        $id=$run['output']['moduleRecord']['id'];
        $row=$this->pdo->query("SELECT location_label,priority,status,responsible_party FROM site_snags WHERE id=UNHEX('$id')")->fetch();
        self::assertSame(['Unit 4 bathroom','high','open','Tiling subcontractor'],[$row['location_label'],$row['priority'],$row['status'],$row['responsible_party']]);
    }

    public function testAuditTrailViewerReadsRealAuditLogAndIsAdminOnly(): void
    {
        [$o,$u,$p]=$this->tenant('wire-audit');
        $this->engine->run($o,$u,'owner','snag_creator',['reference'=>'SN-A','location'=>'Lobby','description'=>'Scuffed wall.','priority'=>'low','dueDate'=>'2027-01-20','responsibleParty'=>'Painter'],['mode'=>'internal_project','projectId'=>$p],false);
        $today=gmdate('Y-m-d');
        $run=$this->engine->run($o,$u,'owner','audit_trail_viewer',['dateFrom'=>$today,'dateTo'=>$today,'actionFilter'=>'site_execution.','userReference'=>null,'purpose'=>'Monthly review'],['mode'=>'none'],false);
        $data=$run['output']['moduleRecord']['data'];
        self::assertGreaterThanOrEqual(1,$data['matched']);foreach($data['events']as$e)self::assertStringStartsWith('site_execution.',$e['action']);
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM audit_events WHERE action='audit.trail_viewed' AND organisation_id=UNHEX('$o')")->fetchColumn());
        $member=$this->member($o,'wire-audit-member','member');
        $this->assertReason('audit_trail_forbidden',fn()=>$this->engine->run($o,$member,'member','audit_trail_viewer',['dateFrom'=>$today,'dateTo'=>$today,'actionFilter'=>null,'userReference'=>null,'purpose'=>'x'],['mode'=>'none'],false));
        $this->assertReason('invalid_tool_input',fn()=>$this->engine->run($o,$u,'owner','audit_trail_viewer',['dateFrom'=>'2027-02-01','dateTo'=>'2027-01-01','actionFilter'=>null,'userReference'=>null,'purpose'=>'x'],['mode'=>'none'],false));
    }

    public function testUserVerificationConsoleReviewsRealVerificationRecord(): void
    {
        [$o,$owner,$p]=$this->tenant('wire-verify-subject');
        [$vo,$verifier]=$this->tenant('wire-verify-reviewer');
        $fileId=Identifier::generate();
        $this->pdo->prepare("INSERT INTO stored_files(id,organisation_id,project_id,uploaded_by,original_name,storage_name,mime_type,byte_size,sha256) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:p),UNHEX(:u),'reg.pdf',:s,'application/pdf',4,:h)")->execute(['id'=>$fileId,'o'=>$o,'p'=>$p,'u'=>$owner,'s'=>str_repeat('b',48),'h'=>hash('sha256','x')]);
        $service=new VerificationService($this->pdo);
        $record=$service->submit($o,$owner,['kind'=>'professional_registration','registrationBody'=>'SACAP','registrationNumber'=>'PR-9','grade'=>'document_uploaded','evidenceFileId'=>$fileId,'consentGiven'=>true,'purpose'=>'Directory verification','retentionUntil'=>'2031-01-01','expiresOn'=>'2030-12-31']);
        $input=['userReference'=>'wire-verify-subject@example.test','verificationType'=>'professional_registration','verificationStatus'=>'manually_reviewed','evidenceReferences'=>['SACAP register checked: PR-9 active'],'reviewedOn'=>'2027-01-05'];
        $this->assertReason('trust_verifier_required',fn()=>$this->engine->run($vo,$verifier,'owner','user_verification_console',$input,['mode'=>'none'],false),true);
        $this->grantPlatformRole($verifier,'trust_verifier');
        $run=$this->engine->run($vo,$verifier,'owner','user_verification_console',$input,['mode'=>'none'],false);
        self::assertSame('manually_reviewed',$run['output']['status']);
        $id=$run['output']['moduleRecord']['id'];self::assertSame(strtolower((string)$record['id']),$id);
        self::assertSame('manually_reviewed',$this->pdo->query("SELECT grade FROM verification_records WHERE id=UNHEX('$id')")->fetchColumn());
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM verification_reviews WHERE verification_id=UNHEX('$id')")->fetchColumn());
        $this->assertReason('verification_pending_record_not_found',fn()=>$this->engine->run($vo,$verifier,'owner','user_verification_console',$input,['mode'=>'none'],false));
    }

    private function assertReason(string $reason,callable $call,bool $prefixOnly=false): void
    {
        try{$call();self::fail('Expected '.$reason);}catch(\Throwable $e){$got=property_exists($e,'reason')?$e->reason:$e->getMessage();if($prefixOnly)self::assertNotSame('',$got,$reason);else self::assertSame($reason,$got);}
    }

    /** @return array{string,string,string} */
    private function tenant(string $prefix): array
    {
        $o=Identifier::generate();$u=Identifier::generate();$p=Identifier::generate();
        $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:email,'hash','active',UTC_TIMESTAMP(6))")->execute(['id'=>$u,'email'=>$prefix.'@example.test']);
        $this->pdo->prepare("INSERT INTO organisations(id,name,slug,status) VALUES(UNHEX(:id),:name,:slug,'active')")->execute(['id'=>$o,'name'=>$prefix,'slug'=>$prefix.'-'.substr($o,0,8)]);
        $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:u),'owner','active')")->execute(['id'=>Identifier::generate(),'o'=>$o,'u'=>$u]);
        $this->pdo->prepare("INSERT INTO projects(id,organisation_id,project_code,project_name,client_name,municipality,property_reference,property_use,land_use_notes,lead_professional_role,current_phase,created_by) VALUES(UNHEX(:p),UNHEX(:o),:code,:name,'Client','Johannesburg','Erf 1','Residential','','architect','construction_execution',UNHEX(:u))")->execute(['p'=>$p,'o'=>$o,'u'=>$u,'code'=>strtoupper(substr(str_replace('-','',$prefix),0,8)),'name'=>$prefix.' Project']);
        return[$o,$u,$p];
    }

    private function member(string $o,string $slug,string $role): string
    {
        $u=Identifier::generate();
        $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:email,'hash','active',UTC_TIMESTAMP(6))")->execute(['id'=>$u,'email'=>$slug.'@example.test']);
        $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:u),:r,'active')")->execute(['id'=>Identifier::generate(),'o'=>$o,'u'=>$u,'r'=>$role]);
        return $u;
    }
}
