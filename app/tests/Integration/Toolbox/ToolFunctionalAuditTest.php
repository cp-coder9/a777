<?php

declare(strict_types=1);

namespace Architex\Tests\Integration\Toolbox;

use Architex\Platform\Compliance\ComplianceCalculatorService;
use Architex\Platform\Compliance\ComplianceRuleRegistry;
use Architex\Platform\Fees\FeeCalculatorService;
use Architex\Platform\Identity\Identifier;
use Architex\Platform\SiteExecution\SiteExecutionService;
use Architex\Platform\Toolbox\ModuleToolActions;
use Architex\Platform\Toolbox\ProductionToolRegistry;
use Architex\Platform\Toolbox\StandaloneRecordToolService;
use Architex\Platform\Toolbox\ToolboxEngine;
use Architex\Platform\Trust\VerificationService;
use Architex\Tests\Support\MariaDbTestCase;

/** Functional audit 27 Dec 2026: tools work inside a project and outside one. */
final class ToolFunctionalAuditTest extends MariaDbTestCase
{
    private ToolboxEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $registry=(new ProductionToolRegistry(new FeeCalculatorService($this->pdo),new ComplianceCalculatorService(new ComplianceRuleRegistry($this->pdo)),standalone:new \Architex\Platform\Toolbox\StandaloneUtilityService(),records:new StandaloneRecordToolService(),moduleActions:new ModuleToolActions($this->pdo,new SiteExecutionService($this->pdo),new VerificationService($this->pdo))))->create();
        $this->engine=new ToolboxEngine($this->pdo,$registry);
    }

    public function testSiteDiaryWritesProjectDailyLogInsideProjectAndStaysStandaloneOutside(): void
    {
        [$o,$u,$p]=$this->tenant('fa-diary');
        $in=['date'=>'2026-12-26','location'=>'Block A','weather'=>'Clear','activities'=>['Set out','Excavate footings'],'labourCount'=>12,'plantCount'=>2,'deliveries'=>['Cement 40 bags'],'delays'=>[],'notes'=>'Supervisor reviewed.'];
        $out=$this->engine->run($o,$u,'owner','site_diary_entry',$in,['mode'=>'none'],false);
        self::assertSame('standalone_company_record',$out['output']['savedTo']);
        self::assertSame(0,(int)$this->pdo->query("SELECT COUNT(*) FROM site_daily_logs WHERE organisation_id=UNHEX('$o')")->fetchColumn());
        $run=$this->engine->run($o,$u,'owner','site_diary_entry',$in,['mode'=>'internal_project','projectId'=>$p],false);
        self::assertSame('project_daily_log',$run['output']['savedTo']);
        self::assertSame('site_execution.daily_log',$run['output']['moduleRecord']['module']);
        $id=$run['output']['moduleRecord']['id'];
        $row=$this->pdo->query("SELECT log_date,LOWER(HEX(project_id)) p FROM site_daily_logs WHERE id=UNHEX('$id')")->fetch();
        self::assertSame(['2026-12-26',$p],[(string)$row['log_date'],$row['p']]);
    }

    public function testProjectToolOutsideProjectIsDraftThenAssignWritesModule(): void
    {
        [$o,$u,$p]=$this->tenant('fa-snag');
        $in=['reference'=>'SN-FA1','location'=>'Unit 3 bathroom','description'=>'Cracked tile at shower','priority'=>'high','dueDate'=>'2027-01-20','responsibleParty'=>'Tiler'];
        $d=$this->engine->run($o,$u,'owner','snag_creator',$in,['mode'=>'none'],false);
        self::assertSame('unassigned_draft',$d['output']['savedTo']);
        self::assertSame(0,(int)$this->pdo->query("SELECT COUNT(*) FROM site_snags WHERE organisation_id=UNHEX('$o')")->fetchColumn());
        $a=$this->engine->assign($o,$u,$d['id'],['mode'=>'internal_project','projectId'=>$p]);
        self::assertSame('site_execution.snag',$a['output']['moduleRecord']['module']);
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM site_snags WHERE organisation_id=UNHEX('$o') AND project_id=UNHEX('$p')")->fetchColumn());
    }

    public function testProgressViewerOutsideProjectListsAllProjects(): void
    {
        [$o,$u,$p]=$this->tenant('fa-prog');
        $r=$this->engine->run($o,$u,'owner','progress_viewer',['projectReference'=>'NO-SUCH','reportDate'=>'2026-12-27','progressPercent'=>40,'summary'=>'Weekly'],['mode'=>'none'],false);
        self::assertSame('all_my_projects',$r['output']['moduleRecord']['data']['scope']);
        self::assertSame(1,$r['output']['moduleRecord']['data']['projectCount']);
        self::assertSame($p,$r['output']['moduleRecord']['data']['projects'][0]['projectId']);
        $one=$this->engine->run($o,$u,'owner','progress_viewer',['projectReference'=>'FAPROG','reportDate'=>'2026-12-27','progressPercent'=>40,'summary'=>'Weekly'],['mode'=>'none'],false);
        self::assertSame($p,$one['output']['foundInProject']);self::assertSame('projects.progress',$one['output']['moduleRecord']['module']);
    }

    public function testComplianceCalculatorUsesCompanyRuleWhenGivenAnotherCompanysRuleId(): void
    {
        [$o,$u]=$this->tenant('fa-rule');[$o2,$u2]=$this->tenant('fa-rule2');
        $foreign=(new ComplianceRuleRegistry($this->pdo))->ensureRefuseImplementationSeed($o2,$u2,'owner');
        $in=['ruleVersionId'=>$foreign['id']]+$this->refuseInput();
        $r=$this->engine->run($o,$u,'owner','refuse_area_calculator',$in,['mode'=>'none'],false);
        self::assertNotSame($foreign['id'],$r['output']['sourceVersion']['id']??$r['output']['ruleVersionId']??null);
        self::assertSame(1,(int)$this->pdo->query("SELECT COUNT(*) FROM compliance_rule_versions WHERE organisation_id=UNHEX('$o') AND rule_key='municipal_refuse'")->fetchColumn());
    }

    /** @return array<string,mixed> */
    private function refuseInput(): array
    {
        $k=json_decode((string)file_get_contents(__DIR__.'/fixtures/refuse_input.json'),true);
        unset($k['ruleVersionId']);return $k;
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
}
