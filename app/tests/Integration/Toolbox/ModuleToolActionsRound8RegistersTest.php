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

/** Round 8: register tools write real module_records rows with permission checks, validation and audit. */
final class ModuleToolActionsRound8RegistersTest extends MariaDbTestCase
{
    private ToolboxEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $registry=(new ProductionToolRegistry(new FeeCalculatorService($this->pdo),records:new StandaloneRecordToolService(),moduleActions:new ModuleToolActions($this->pdo,new SiteExecutionService($this->pdo),new VerificationService($this->pdo))))->create();
        $this->engine=new ToolboxEngine($this->pdo,$registry);
    }

    private function rows(string $o,string $module): int
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM module_records WHERE organisation_id=UNHEX('$o') AND module_key='$module'")->fetchColumn();
    }
    private function audits(string $o,string $tool): int
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM audit_events WHERE organisation_id=UNHEX('$o') AND action='toolbox.module_action' AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.toolId'))='$tool'")->fetchColumn();
    }

    public function testSiteRegistersWriteProjectRecordsAndRejectDuplicates(): void
    {
        [$o,$u,$p]=$this->tenant('r8-site');$a=['mode'=>'internal_project','projectId'=>$p];
        $plant=['assetReference'=>'EXC-01','description'=>'20t excavator','hireRate'=>4500,'serviceDue'=>'2027-02-01','utilisationPercent'=>80];
        $r=$this->engine->run($o,$u,'owner','plant_register',$plant,$a,false);
        self::assertSame('registers.plant_register',$r['output']['moduleRecord']['module']);
        self::assertSame(1,$this->rows($o,'plant_register'));self::assertSame(1,$this->audits($o,'plant_register'));
        self::assertSame('360000',(string)$this->pdo->query("SELECT JSON_EXTRACT(payload,'$.dailyCostCents') FROM module_records WHERE module_key='plant_register' AND organisation_id=UNHEX('$o')")->fetchColumn());
        $this->assertReason('plant_asset_already_on_site',fn()=>$this->engine->run($o,$u,'owner','plant_register',$plant,$a,false));
        $d=$this->engine->run($o,$u,'owner','plant_register',$plant,['mode'=>'none'],false);self::assertSame('unassigned_draft',$d['output']['savedTo']);self::assertSame(1,$this->rows($o,'plant_register'));
        $v=$this->member($o,'r8-viewer','viewer');
        $this->assertReason('tool_write_forbidden',fn()=>$this->engine->run($o,$v,'viewer','plant_register',['assetReference'=>'EXC-02']+$plant,$a,false),true);
        [$o2]=$this->tenant('r8-other');
        $this->assertReason('project_not_found',fn()=>$this->engine->run($o2,$u,'owner','plant_register',['assetReference'=>'EXC-03']+$plant,$a,false),true);

        $ts=['employee'=>'Sipho Dlamini','periodStart'=>'2027-01-04','periodEnd'=>'2027-01-08','regularHours'=>40,'overtimeHours'=>4,'hourlyRate'=>100];
        $this->engine->run($o,$u,'owner','workforce_timesheet',$ts,$a,false);
        self::assertSame('460000',(string)$this->pdo->query("SELECT JSON_EXTRACT(payload,'$.grossCents') FROM module_records WHERE module_key='workforce_timesheets' AND organisation_id=UNHEX('$o')")->fetchColumn());
        $this->assertReason('timesheet_period_overlaps',fn()=>$this->engine->run($o,$u,'owner','workforce_timesheet',['periodStart'=>'2027-01-08','periodEnd'=>'2027-01-12']+$ts,$a,false));
        $this->assertReason('timesheet_period_invalid',fn()=>$this->engine->run($o,$u,'owner','workforce_timesheet',['periodStart'=>'2027-02-08','periodEnd'=>'2027-02-01']+$ts,$a,false));

        $bid=['tenderReference'=>'T-100','client'=>'City of Joburg','baseCost'=>1000000,'overheadPercent'=>10,'profitPercent'=>5,'qualifications'=>['Excludes rock excavation']];
        $this->engine->run($o,$u,'owner','tender_bid_bench',$bid,$a,false);
        self::assertSame('115500000',(string)$this->pdo->query("SELECT JSON_EXTRACT(payload,'$.bidCents') FROM module_records WHERE module_key='tender_bids' AND organisation_id=UNHEX('$o')")->fetchColumn());
        $this->assertReason('tender_bid_already_exists',fn()=>$this->engine->run($o,$u,'owner','tender_bid_bench',$bid,$a,false));

        $sc=$this->engine->run($o,$u,'owner','soft_cost_estimator',['constructionValue'=>1000000,'professionalPercent'=>10,'municipalCosts'=>50000,'contingencyPercent'=>5],$a,false);
        self::assertSame(15750000,$sc['output']['totalCents']);
        self::assertSame('15750000',(string)$this->pdo->query("SELECT JSON_EXTRACT(payload,'$.totalSoftCents') FROM module_records WHERE module_key='cost_estimates' AND organisation_id=UNHEX('$o')")->fetchColumn());

        $cmp=['proposalAName'=>'Studio A','proposalAFee'=>120000,'proposalAScope'=>'Stages 1-6','proposalBName'=>'Studio B','proposalBFee'=>95000,'proposalBScope'=>'Stages 1-4'];
        $this->engine->run($o,$u,'owner','proposal_comparison',$cmp,$a,false);
        self::assertSame('Studio B',(string)$this->pdo->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(payload,'$.lowerFee')) FROM module_records WHERE module_key='proposal_comparisons' AND organisation_id=UNHEX('$o')")->fetchColumn());
        $this->assertReason('proposal_names_must_differ',fn()=>$this->engine->run($o,$u,'owner','proposal_comparison',['proposalBName'=>'studio a']+$cmp,$a,false));
    }

    public function testCompanyRegistersEnforceRoles(): void
    {
        [$o,$u]=$this->tenant('r8-co');
        $this->engine->run($o,$u,'owner','cpd_standalone',['activityTitle'=>'SANS 10400 update','provider'=>'SAIA','completedOn'=>'2026-11-02','hours'=>3,'reflection'=>'Applied to fire egress checks.'],['mode'=>'none'],false);
        self::assertSame(1,$this->rows($o,'cpd_activity_log'));
        $this->assertReason('cpd_activity_already_logged',fn()=>$this->engine->run($o,$u,'owner','cpd_standalone',['activityTitle'=>'SANS 10400 update','provider'=>'SAIA','completedOn'=>'2026-11-02','hours'=>3,'reflection'=>'Again.'],['mode'=>'none'],false));
        $this->assertReason('cpd_date_in_future',fn()=>$this->engine->run($o,$u,'owner','cpd_standalone',['activityTitle'=>'Future','provider'=>'SAIA','completedOn'=>'2030-01-01','hours'=>3,'reflection'=>'x'],['mode'=>'none'],false));

        $this->engine->run($o,$u,'owner','freelancer_resource_centre',['checklistTitle'=>'Onboarding','items'=>['Sign NDA','Upload ECSA number'],'notes'=>'Read first.'],['mode'=>'none'],false);
        self::assertSame(1,$this->rows($o,'freelancer_resources'));

        $m=$this->member($o,'r8-member','member');
        $this->assertReason('governance_review_forbidden',fn()=>$this->engine->run($o,$m,'member','admin_governance',['reviewTitle'=>'Q1','scope'=>'Access','findings'=>['ok'],'reviewedOn'=>'2026-12-27'],['mode'=>'none'],false));
        $this->engine->run($o,$u,'owner','admin_governance',['reviewTitle'=>'Q1 review','scope'=>'Access and audit','findings'=>['Two owners','No stale invites'],'reviewedOn'=>'2026-12-27'],['mode'=>'none'],false);
        self::assertSame('2',(string)$this->pdo->query("SELECT JSON_EXTRACT(payload,'$.members') FROM module_records WHERE module_key='governance_reviews' AND organisation_id=UNHEX('$o')")->fetchColumn());

        $rate=['configName'=>'2027 rates','platformFeePercent'=>2.5,'escrowFeePercent'=>1,'effectiveDate'=>'2030-01-01','reason'=>'Annual rate review for 2027.'];
        $this->assertReason('payment_rate_forbidden',fn()=>$this->engine->run($o,$u,'owner','payment_rate_config',$rate,['mode'=>'none'],false));
        $this->grantPlatformRole($u,'platform_admin');
        $this->engine->run($o,$u,'owner','payment_rate_config',$rate,['mode'=>'none'],false);
        self::assertSame('proposed',(string)$this->pdo->query("SELECT status FROM module_records WHERE module_key='payment_rate_configs' AND organisation_id=UNHEX('$o')")->fetchColumn());
        $this->assertReason('payment_rate_effective_date_past',fn()=>$this->engine->run($o,$u,'owner','payment_rate_config',['effectiveDate'=>'2020-01-01']+$rate,['mode'=>'none'],false));
        $this->assertReason('invalid_tool_input',fn()=>$this->engine->run($o,$u,'owner','payment_rate_config',['platformFeePercent'=>50]+$rate,['mode'=>'none'],false),true);
        self::assertSame(1,$this->audits($o,'payment_rate_config'));
    }

    public function testMaterialListBecomesProcurementPackageAndScopeReadsIt(): void
    {
        [$o,$u,$p]=$this->tenant('r8-proc');$a=['mode'=>'internal_project','projectId'=>$p];
        $mat=['listTitle'=>'Roof sheeting and fixings','items'=>['IBR 0.53 sheeting 120 m2','Roof screws 2000'],'budget'=>85000,'requiredBy'=>'2030-02-01'];
        $this->assertReason('material_documents_required',fn()=>$this->engine->run($o,$u,'owner','material_procurement',$mat,$a,false));
        $docs=new \Architex\Platform\Documents\DocumentService($this->pdo);
        $this->engine->run($o,$u,'owner','technical_brief',['title'=>'Roof spec','scope'=>'Roof','assumptions'=>['IBR'],'exclusions'=>['None'],'deliverables'=>['Roof plan']],$a,false);
        $rev=$this->pdo->query("SELECT LOWER(HEX(current_revision_id)) FROM controlled_documents WHERE organisation_id=UNHEX('$o') LIMIT 1")->fetchColumn();
        $docs->submitForReview($o,$u,'owner',$rev,'Ready');$docs->approve($o,$u,'owner',$rev,true,'Checked');
        $r=$this->engine->run($o,$u,'owner','material_procurement',$mat,$a,false);
        $pid=$r['output']['moduleRecord']['id'];
        self::assertSame('procurement.package',$r['output']['moduleRecord']['module']);
        self::assertSame('rfq',$this->pdo->query("SELECT procurement_method FROM procurement_packages WHERE id=UNHEX('$pid')")->fetchColumn());
        $num=$this->pdo->query("SELECT package_number FROM procurement_packages WHERE id=UNHEX('$pid')")->fetchColumn();
        $this->assertReason('material_required_by_past',fn()=>$this->engine->run($o,$u,'owner','material_procurement',['requiredBy'=>'2020-01-01']+$mat,$a,false));
        $v=$this->engine->run($o,$u,'owner','package_scope_viewer',['packageReference'=>$num,'scope'=>'Roof','deliverables'=>'Sheets on site','paymentTerms'=>'30 days'],$a,false);
        self::assertStringContainsString('IBR 0.53',$v['output']['moduleRecord']['data']['scopeSummary']);
        $this->assertReason('procurement_package_not_found',fn()=>$this->engine->run($o,$u,'owner','package_scope_viewer',['packageReference'=>'NOPE-1','scope'=>'x','deliverables'=>'x','paymentTerms'=>'x'],$a,false));
        self::assertSame('1',(string)$this->pdo->query("SELECT COUNT(*) FROM audit_events WHERE organisation_id=UNHEX('$o') AND action='toolbox.module_read' AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.toolId'))='package_scope_viewer'")->fetchColumn());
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
