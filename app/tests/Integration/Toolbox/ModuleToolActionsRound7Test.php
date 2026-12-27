<?php

declare(strict_types=1);

namespace Architex\Tests\Integration\Toolbox;

use Architex\Platform\Fees\FeeCalculatorService;
use Architex\Platform\Identity\Identifier;
use Architex\Platform\SiteExecution\SiteExecutionService;
use Architex\Platform\Toolbox\ModuleToolActions;
use Architex\Platform\Toolbox\ProductionToolRegistry;
use Architex\Platform\Toolbox\StandaloneRecordToolService;
use Architex\Platform\Toolbox\ToolboxEngine;
use Architex\Platform\Trust\VerificationService;
use Architex\Tests\Support\MariaDbTestCase;

/** Round 7: document, commercial, brief and progress tools write to (or read from) their real modules. */
final class ModuleToolActionsRound7Test extends MariaDbTestCase
{
    private ToolboxEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $registry=(new ProductionToolRegistry(new FeeCalculatorService($this->pdo),records:new StandaloneRecordToolService(),moduleActions:new ModuleToolActions($this->pdo,new SiteExecutionService($this->pdo),new VerificationService($this->pdo))))->create();
        $this->engine=new ToolboxEngine($this->pdo,$registry);
    }

    public function testDrawingRegisterCreatesControlledDrawingsAndCadCheckReadsThem(): void
    {
        [$o,$u,$p]=$this->tenant('w7-drawings');$a=['mode'=>'internal_project','projectId'=>$p];
        $run=$this->engine->run($o,$u,'owner','drawing_register',['registerTitle'=>'Ground floor set','drawingNumbers'=>['A-101','A-102'],'revision'=>'C','issueStatus'=>'Issued for construction'],$a,false);
        self::assertSame('documents.drawing_register',$run['output']['moduleRecord']['module']);self::assertFalse($run['output']['advisoryOnly']);
        self::assertSame(2,(int)$this->pdo->query("SELECT COUNT(*) FROM drawing_register_entries WHERE project_id=UNHEX('$p') AND drawing_number IN ('A-101','A-102') AND issue_purpose='for_construction'")->fetchColumn());
        $this->assertReason('drawing_number_already_registered',fn()=>$this->engine->run($o,$u,'owner','drawing_register',['registerTitle'=>'Dup','drawingNumbers'=>['A-102','A-103'],'revision'=>'D','issueStatus'=>'Issued for construction'],$a,false));
        self::assertSame(2,(int)$this->pdo->query("SELECT COUNT(*) FROM controlled_documents WHERE project_id=UNHEX('$p') AND document_type='drawing'")->fetchColumn());
        $id=$run['output']['moduleRecord']['id'];
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM audit_events WHERE action='toolbox.module_action' AND subject_id=UNHEX('$id')")->fetchColumn());
        $this->assertReason('document_issue_purpose_unrecognised',fn()=>$this->engine->run($o,$u,'owner','drawing_register',['registerTitle'=>'Bad','drawingNumbers'=>['A-201'],'revision'=>'A','issueStatus'=>'whatever'],$a,false));
        $viewer=$this->member($o,'w7-drawings-viewer','viewer');
        $this->assertReason('viewer',fn()=>$this->engine->run($o,$viewer,'viewer','drawing_register',['registerTitle'=>'Viewer','drawingNumbers'=>['A-301'],'revision'=>'A','issueStatus'=>'for review'],$a,false),true);

        $check=$this->engine->run($o,$u,'owner','cad_upload_check',['fileReferences'=>['A-101','A-999'],'discipline'=>'architectural','revision'=>'C','checkScope'=>['Register match']],$a,false);
        $d=$check['output']['moduleRecord']['data'];
        self::assertSame(['checked'=>2,'found'=>1,'withIssues'=>1],['checked'=>$d['checked'],'found'=>$d['found'],'withIssues'=>$d['withIssues']]);
        self::assertSame('issues_found',$check['output']['status']);
        $rev=$this->engine->run($o,$u,'owner','cad_upload_check',['fileReferences'=>['A-102'],'discipline'=>'architectural','revision'=>'D','checkScope'=>['Revision']],$a,false);
        self::assertStringContainsString('register revision is C',$rev['output']['moduleRecord']['data']['results'][0]['issues'][0]);
    }

    public function testDocumentToolsCreateRealControlledDocuments(): void
    {
        [$o,$u,$p]=$this->tenant('w7-docs');$a=['mode'=>'internal_project','projectId'=>$p];
        $t=$this->engine->run($o,$u,'owner','technical_brief',['title'=>'Structural brief','scope'=>'Two storey house','assumptions'=>['Raft foundation'],'exclusions'=>['Pool'],'deliverables'=>['GA drawings']],$a,false);
        $tid=$t['output']['moduleRecord']['id'];
        self::assertSame('specification',$this->pdo->query("SELECT document_type FROM controlled_documents WHERE id=UNHEX('$tid')")->fetchColumn());
        $w=$this->engine->run($o,$u,'owner','warranty_upload',['certificateReference'=>'WAR-1','product'=>'Roof membrane','expiresOn'=>'2037-01-01','evidenceReferences'=>['Supplier cert 22']],$a,false);
        $wid=$w['output']['moduleRecord']['id'];
        self::assertSame('warranty',$this->pdo->query("SELECT document_type FROM controlled_documents WHERE id=UNHEX('$wid')")->fetchColumn());
        $s=$this->engine->run($o,$u,'owner','shop_drawing_submission',['reference'=>'SD-1','submissionType'=>'Shop drawing','title'=>'Steel stair','documentReferences'=>['SD-1 sheet 1'],'submittedOn'=>'2027-01-05'],$a,false);
        $sid=$s['output']['moduleRecord']['id'];
        self::assertSame('submission_pack',$this->pdo->query("SELECT document_type FROM controlled_documents WHERE id=UNHEX('$sid')")->fetchColumn());
        self::assertNotSame('draft',$this->pdo->query("SELECT r.status FROM controlled_documents d JOIN document_revisions r ON r.id=d.current_revision_id WHERE d.id=UNHEX('$sid')")->fetchColumn());
        $this->assertReason('shop_drawing_submission_type_invalid',fn()=>$this->engine->run($o,$u,'owner','shop_drawing_submission',['reference'=>'SD-2','submissionType'=>'Invoice','title'=>'x','documentReferences'=>['x'],'submittedOn'=>'2027-01-05'],$a,false));
        $this->assertReason('transmittal_document_not_approved',fn()=>$this->engine->run($o,$u,'owner','doc_control_issue',['issueNumber'=>'IS-1','recipients'=>['contractor'],'documents'=>['Structural brief'],'purpose'=>'For construction'],$a,false),true);
        $docs=new \Architex\Platform\Documents\DocumentService($this->pdo);$rev=$this->pdo->query("SELECT LOWER(HEX(current_revision_id)) FROM controlled_documents WHERE id=UNHEX('$tid')")->fetchColumn();
        $docs->submitForReview($o,$u,'owner',$rev,'Ready');$docs->approve($o,$u,'owner',$rev,true,'Checked');
        $issue=$this->engine->run($o,$u,'owner','doc_control_issue',['issueNumber'=>'IS-2','recipients'=>['Contractor','Quantity surveyor'],'documents'=>['Structural brief'],'purpose'=>'For review and comment'],$a,false);
        $xid=$issue['output']['moduleRecord']['id'];
        $this->assertReason('transmittal_revision_purpose_mismatch',fn()=>$this->engine->run($o,$u,'owner','doc_control_issue',['issueNumber'=>'IS-3','recipients'=>['Contractor'],'documents'=>['Structural brief'],'purpose'=>'For construction'],$a,false));
        self::assertSame('issued',$this->pdo->query("SELECT status FROM document_transmittals WHERE id=UNHEX('$xid')")->fetchColumn());
    }

    public function testBriefWizardWritesGuidedBrief(): void
    {
        [$o,$u,$p]=$this->tenant('w7-brief');
        $run=$this->engine->run($o,$u,'owner','brief_wizard',['briefTitle'=>'Family home','outcomes'=>'Four bedroom home','siteConstraints'=>'Sloping site','budget'=>3500000,'timeline'=>'Start mid 2027'],['mode'=>'internal_project','projectId'=>$p],false);
        $id=$run['output']['moduleRecord']['id'];
        $row=$this->pdo->query("SELECT title,status,LOWER(HEX(project_id)) p,answers FROM guided_briefs WHERE id=UNHEX('$id')")->fetch();
        self::assertSame(['Family home','draft',$p],[$row['title'],$row['status'],$row['p']]);
        $answers=json_decode($row['answers'],true);self::assertSame('defined',$answers['budgetBand']);self::assertStringContainsString('Sloping site',$answers['goal']);
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM audit_events WHERE action='guided_brief.created' AND subject_id=UNHEX('$id')")->fetchColumn());
        $d=$this->engine->run($o,$u,'owner','brief_wizard',['briefTitle'=>'No project','outcomes'=>'x','siteConstraints'=>'x','budget'=>1,'timeline'=>'x'],['mode'=>'none'],false);self::assertSame('unassigned_draft',$d['output']['savedTo']);self::assertNull($d['output']['moduleRecord']);
    }

    public function testPaymentToolsRejectWithoutRealCommercialRecords(): void
    {
        [$o,$u,$p]=$this->tenant('w7-pay');$a=['mode'=>'internal_project','projectId'=>$p];
        $claim=['claimReference'=>'PC-9','grossAmount'=>100000,'previousCertified'=>20000,'retentionPercent'=>5,'evidenceReferences'=>['Site photos week 2']];
        $this->assertReason('commercial_baseline_required_for_claim',fn()=>$this->engine->run($o,$u,'owner','payment_claim_builder',$claim,$a,false));
        $this->assertReason('invalid_tool_input',fn()=>$this->engine->run($o,$u,'owner','payment_claim_builder',['previousCertified'=>200000]+$claim,$a,false));
        $this->assertReason('commercial_claim_retention_invalid',fn()=>$this->engine->run($o,$u,'owner','payment_claim_builder',['retentionPercent'=>25]+$claim,$a,false));
        $this->assertReason('payment_claim_not_found',fn()=>$this->engine->run($o,$u,'owner','payment_dashboard',['reference'=>'PC-9','amount'=>100000,'paymentStatus'=>'submitted','dueDate'=>'2027-02-01'],$a,false));
    }

    public function testProgressViewerReadsProjectRecords(): void
    {
        [$o,$u,$p]=$this->tenant('w7-progress');$a=['mode'=>'internal_project','projectId'=>$p];
        $this->engine->run($o,$u,'owner','snag_creator',['reference'=>'SN-P','location'=>'Lobby','description'=>'Scuff','priority'=>'low','dueDate'=>'2027-01-20','responsibleParty'=>'Painter'],$a,false);
        $run=$this->engine->run($o,$u,'owner','progress_viewer',['projectReference'=>'W7','reportDate'=>'2027-01-05','progressPercent'=>40,'summary'=>'Slab done'],$a,false);
        $d=$run['output']['moduleRecord']['data'];
        self::assertSame(1,$d['openSnags']);self::assertSame('construction_execution',$d['phase']);
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM audit_events WHERE action='project.progress_viewed' AND subject_id=UNHEX('$p')")->fetchColumn());
    }

    public function testSnagEvidenceMarksAllocatedSnagReadyAndFeeTariffCreatesSource(): void
    {
        [$o,$u,$p]=$this->tenant('w7-snag');$a=['mode'=>'internal_project','projectId'=>$p];
        $run=$this->engine->run($o,$u,'owner','snag_creator',['reference'=>'SN-E','location'=>'Stair 2','description'=>'Loose rail','priority'=>'high','dueDate'=>'2027-01-20','responsibleParty'=>'Steel contractor'],$a,false);
        $sid=$run['output']['moduleRecord']['id'];$ev=['snagReference'=>'SN-E','evidenceReferences'=>['Photo of fixed rail'],'completedOn'=>'2027-01-10','completionStatement'=>'Rail refixed']; 
        $this->assertReason('site_snag_not_allocated',fn()=>$this->engine->run($o,$u,'owner','snag_evidence_upload',$ev,$a,false));
        (new SiteExecutionService($this->pdo))->allocateSnag($o,$u,'owner',$sid,['responsibleParty'=>'Steel contractor','dueAt'=>'2027-01-20T17:00:00Z','humanConfirmed'=>true]);
        $done=$this->engine->run($o,$u,'owner','snag_evidence_upload',$ev,$a,false);
        self::assertSame('ready_for_reinspection',$this->pdo->query("SELECT status FROM site_snags WHERE id=UNHEX('$sid')")->fetchColumn());
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM site_field_evidence WHERE project_id=UNHEX('$p')")->fetchColumn());
        $this->assertReason('site_snag_not_found',fn()=>$this->engine->run($o,$u,'owner','snag_evidence_upload',['snagReference'=>'NOPE']+$ev,$a,false));

        $t=$this->engine->run($o,$u,'owner','fee_tariff_editor',['tariffName'=>'Architect tariff 2027','profession'=>'Architect','effectiveDate'=>'2027-01-01','basePercent'=>8.5,'notes'=>'Test'],['mode'=>'none'],false);
        $fid=$t['output']['moduleRecord']['id'];
        self::assertSame('architect',$this->pdo->query("SELECT profession FROM fee_source_versions WHERE id=UNHEX('$fid')")->fetchColumn());
        self::assertSame('draft',$this->pdo->query("SELECT status FROM fee_calculator_definitions WHERE source_version_id=UNHEX('$fid')")->fetchColumn());
        $t2=$this->engine->run($o,$u,'owner','fee_tariff_editor',['tariffName'=>'Architect tariff 2027 rev','profession'=>'Architect','effectiveDate'=>'2027-02-01','basePercent'=>9,'notes'=>'Second version'],['mode'=>'none'],false);
        self::assertSame('2',(string)$this->pdo->query("SELECT COUNT(*) FROM fee_calculator_definitions WHERE profession='architect' AND organisation_id=UNHEX('$o')")->fetchColumn());
        $this->assertReason('invalid_fee_profession',fn()=>$this->engine->run($o,$u,'owner','fee_tariff_editor',['tariffName'=>'Bad','profession'=>'Plumber','effectiveDate'=>'2027-01-01','basePercent'=>5,'notes'=>'Bad profession check'],['mode'=>'none'],false));
        $m=$this->member($o,'w7-fee-member','member');
        $this->assertReason('fee_admin_required',fn()=>$this->engine->run($o,$m,'member','fee_tariff_editor',['tariffName'=>'Member','profession'=>'architect','effectiveDate'=>'2027-01-01','basePercent'=>5,'notes'=>'Member check'],['mode'=>'none'],false),true);
    }

    private function assertReason(string $reason,callable $call,bool $prefixOnly=false): void
    {
        try{$call();self::fail('Expected '.$reason);}catch(\PHPUnit\Framework\AssertionFailedError $e){throw $e;}catch(\Throwable $e){$got=property_exists($e,'reason')?(string)$e->reason:$e->getMessage();if($prefixOnly)self::assertNotSame('',$got,$reason.' got '.$got);else self::assertSame($reason,$got);}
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
