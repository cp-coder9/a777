<?php
declare(strict_types=1);
namespace Architex\Tests\Unit\Inbox;

use Architex\Platform\Inbox\ActionCentreAudience;
use Architex\Platform\Inbox\InboxService;
use PDO;
use PHPUnit\Framework\TestCase;

/** The Action Centre shows each project role its own items, not the whole organisation's queue. */
final class ActionCentreAudienceTest extends TestCase
{
    private PDO $pdo;
    private const ORG = 1, PROJECT = 2;
    /** user number => [organisation role, project discipline or null for the project creator] */
    private const USERS = [3 => ['owner', null], 4 => ['member', 'supplier'], 5 => ['member', 'quantity_surveyor'], 6 => ['member', 'contractor'],
        7 => ['member', 'engineer'], 8 => ['member', 'client'], 9 => ['member', 'town_planner'], 10 => ['member', 'site_manager'], 11 => ['member', 'subcontractor']];

    private function id(int $n): string { return str_pad(dechex($n), 32, '0', STR_PAD_LEFT); }

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (['UNHEX', 'HEX'] as $f) $this->pdo->sqliteCreateFunction($f, static fn($x) => $x);
        $this->pdo->sqliteCreateFunction('DATE_FORMAT', static fn($x, $f) => $x);
        $this->pdo->exec("CREATE TABLE organisation_memberships(organisation_id TEXT,user_id TEXT,role TEXT,status TEXT);
            CREATE TABLE projects(id TEXT,organisation_id TEXT,created_by TEXT,lead_professional_role TEXT);
            CREATE TABLE project_team_members(id TEXT,project_id TEXT,organisation_id TEXT,user_id TEXT,discipline TEXT,status TEXT,accepted_at TEXT);
            CREATE TABLE site_rfis(id TEXT,organisation_id TEXT,discipline TEXT);
            CREATE TABLE site_snags(id TEXT,organisation_id TEXT,responsible_party TEXT);
            CREATE TABLE inbox_items(id TEXT,organisation_id TEXT,project_id TEXT,assigned_user_id TEXT,assigned_role TEXT,event_type TEXT,title TEXT,detail TEXT,priority TEXT,status TEXT,payload TEXT,created_at TEXT);");
        $o = $this->id(self::ORG); $p = $this->id(self::PROJECT);
        $this->pdo->exec("INSERT INTO projects VALUES('$p','$o','{$this->id(3)}','architect')");
        foreach (self::USERS as $n => [$role, $discipline]) {
            $this->pdo->exec("INSERT INTO organisation_memberships VALUES('$o','{$this->id($n)}','$role','active')");
            if ($discipline !== null) $this->pdo->exec("INSERT INTO project_team_members VALUES('t$n','$p','$o','{$this->id($n)}','$discipline','active','2026-12-01')");
        }
        $this->pdo->exec("INSERT INTO site_rfis VALUES('{$this->id(50)}','$o','structural'); INSERT INTO site_snags VALUES('{$this->id(51)}','$o','Tiling subcontractor')");
        $items = [
            [100, null, 'member', 'site_execution.rfi_response_required', ['rfiId' => $this->id(50)]],
            [101, null, 'member', 'site_execution.snag_allocation_required', ['sourceId' => $this->id(51)]],
            [102, 5, 'member', 'finance_claim_review_required', []],
            [103, 4, 'member', 'supplier_procurement.supplier_rfq_issued', []],
            [104, null, 'owner', 'agent.approval_required', []],
            [105, null, 'municipality', 'document_transmittal_issued', []],
            [106, null, 'client', 'document_transmittal_issued', []],
            [107, null, 'member', 'practice.task_assigned', ['assignedUserId' => $this->id(3)]],
            [108, null, 'member', 'site_execution.snag_reinspection_required', []],
        ];
        foreach ($items as [$n, $user, $role, $type, $payload]) {
            $this->pdo->prepare("INSERT INTO inbox_items VALUES(?,?,?,?,?,?,?,'d','high','open',?,'2026-12-28')")
                ->execute([$this->id($n), $o, $p, $user === null ? null : $this->id($user), $role, $type, "item$n", json_encode($payload)]);
        }
    }

    /** @return list<string> */
    private function seen(int $user): array
    {
        $titles = array_column((new InboxService($this->pdo))->list($this->id(self::ORG), $this->id($user), self::USERS[$user][0]), 'title');
        sort($titles); return $titles;
    }

    public function testEachRoleSeesOnlyItsOwnItems(): void
    {
        // The organisation-wide SQL rule still applies first: an owner only gets unassigned rows labelled for owners.
        self::assertSame(['item104'], $this->seen(3), 'owner via the inbox list');
        self::assertSame(['item103'], $this->seen(4), 'supplier sees only its own RFQ');
        self::assertSame(['item102'], $this->seen(5), 'QS sees only its claim review');
        self::assertSame(['item101'], $this->seen(6), 'contractor sees the snag to allocate');
        self::assertSame(['item100'], $this->seen(7), 'engineer sees the structural RFI');
        self::assertSame([], $this->seen(8), 'client: none of these items are for the client');
        self::assertSame([], $this->seen(9), 'town planner: none of these items are for the planner');
        self::assertSame(['item101', 'item108'], $this->seen(10), 'site manager sees snags and reinspection');
        self::assertSame(['item101'], $this->seen(11), 'subcontractor sees the subcontractor snag');
    }

    public function testLeadProfessionalSeesTheProjectItemsTheLeadActsOn(): void
    {
        $a = new ActionCentreAudience($this->pdo); $o = $this->id(self::ORG); $p = $this->id(self::PROJECT); $lead = $this->id(3);
        $row = fn(string $type, array $payload = [], string $role = 'member') => ['assigned_role' => $role, 'event_type' => $type, 'projectId' => $p, 'payload' => $payload];
        self::assertTrue($a->canSeeInboxRow($row('site_execution.rfi_response_required', ['rfiId' => $this->id(50)]), $o, $lead, 'owner'));
        self::assertTrue($a->canSeeInboxRow($row('site_execution.snag_reinspection_required'), $o, $lead, 'owner'));
        self::assertFalse($a->canSeeInboxRow($row('site_execution.snag_allocation_required', ['sourceId' => $this->id(51)]), $o, $lead, 'owner'), 'snag allocation is the site team\'s');
        self::assertTrue($a->canSeeInboxRow($row('practice.task_assigned', ['assignedUserId' => $lead]), $o, $lead, 'owner'));
        self::assertFalse($a->canSeeInboxRow($row('supplier_procurement.supplier_rfq_issued'), $o, $lead, 'owner'), 'RFQ is the supplier side');
        self::assertFalse($a->canSeeInboxRow($row('document_transmittal_issued', [], 'client'), $o, $lead, 'owner'));
        self::assertFalse($a->canSeeInboxRow($row('practice.task_assigned', ['assignedUserId' => $lead]), $o, $this->id(4), 'member'), 'task for someone else');
        self::assertTrue($a->canSeeInboxRow($row('document_transmittal_issued', [], 'client'), $o, $this->id(8), 'member'), 'client transmittal reaches the client');
        self::assertTrue($a->canSeeInboxRow($row('document_transmittal_issued', [], 'municipality'), $o, $this->id(9), 'member'), 'municipal transmittal reaches the planner');
        self::assertFalse($a->canSeeInboxRow($row('document_transmittal_issued', [], 'municipality'), $o, $this->id(8), 'member'));
    }

    public function testAssignedItemsNeverReachOtherUsersWithTheSameOrganisationRole(): void
    {
        $a = new ActionCentreAudience($this->pdo);
        $row = ['assignedUserId' => $this->id(5), 'assigned_role' => 'member', 'event_type' => 'finance_claim_review_required', 'projectId' => $this->id(self::PROJECT), 'payload' => []];
        self::assertTrue($a->canSeeInboxRow($row, $this->id(self::ORG), $this->id(5), 'member'));
        self::assertFalse($a->canSeeInboxRow($row, $this->id(self::ORG), $this->id(4), 'member'));
        self::assertFalse($a->canSeeInboxRow($row, $this->id(self::ORG), $this->id(3), 'owner'));
    }

    public function testPendingRecordsAndMissingRecordsFollowTheProjectRole(): void
    {
        $a = new ActionCentreAudience($this->pdo); $o = $this->id(self::ORG); $p = $this->id(self::PROJECT);
        $snag = ['sourceModule' => 'site_execution_field_control', 'recordType' => 'snag_item'];
        self::assertTrue($a->canSeeRecord($snag, $o, $this->id(6), 'member', $p));
        self::assertFalse($a->canSeeRecord($snag, $o, $this->id(4), 'member', $p));
        self::assertTrue($a->canSeeRecord($snag + ['createdBy' => $this->id(4)], $o, $this->id(4), 'member', $p), 'creator keeps its own record');
        self::assertTrue($a->canSeeRecord(['sourceModule' => 'supplier_procurement', 'recordType' => 'supplier_matching'], $o, $this->id(4), 'member', $p));
        self::assertTrue($a->canSeeMissingRecords($o, $this->id(3), 'owner', $p));
        self::assertFalse($a->canSeeMissingRecords($o, $this->id(4), 'member', $p));
    }

    public function testUnresolvedRoleKeepsTheEarlierRule(): void
    {
        $a = new ActionCentreAudience($this->pdo);
        $row = ['assigned_role' => 'member', 'event_type' => 'site_execution.rfi_response_required', 'projectId' => $this->id(99), 'payload' => []];
        self::assertTrue($a->canSeeInboxRow($row, $this->id(self::ORG), $this->id(4), 'member'));
    }
}
