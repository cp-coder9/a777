<?php
declare(strict_types=1);
namespace Architex\Platform\Inbox;

use PDO;
use PDOException;

/**
 * Decides which Action Centre items a signed-in user sees, by their role on the item's project.
 *
 * Rules, in order:
 *  1. An item assigned to a user is shown to that user only.
 *  2. An unassigned project item is shown to the project roles its event is for (an RFI to the discipline it
 *     asks, a snag to the site team, a transmittal to its recipient role), to the lead professional where the
 *     lead has to act, and to organisation owners/admins only for organisation-level items.
 *  3. When the viewer's project role cannot be resolved, the earlier membership rule stands (nothing is hidden).
 * Labels never grant permissions; this only narrows what a member already could read.
 */
final class ActionCentreAudience
{
    private const LEAD = '@lead';
    private const ORG_ADMIN = '@org_admin';
    private const DESIGN = ['architect', 'bep', 'engineer', self::LEAD];
    private const SITE = ['contractor', 'site_manager', 'cpm', self::LEAD];
    /** Snags are allocated and closed out by the site team; the lead comes back in at reinspection. */
    private const SNAG = ['contractor', 'site_manager', 'cpm'];
    private const ALIASES = [
        'main_contractor' => 'contractor', 'structural_engineer' => 'engineer', 'civil_engineer' => 'engineer',
        'electrical_engineer' => 'engineer', 'mechanical_engineer' => 'engineer', 'lead_professional' => self::LEAD,
        'owner' => self::ORG_ADMIN, 'admin' => self::ORG_ADMIN,
    ];
    private const RFI_DISCIPLINE = [
        'architectural' => ['architect', 'bep'], 'structural' => ['engineer'], 'civil' => ['engineer'],
        'electrical' => ['engineer', 'energy_professional'], 'mechanical' => ['engineer', 'energy_professional'],
        'quantity_surveying' => ['quantity_surveyor'],
    ];

    /** @var array<string,?array{role:?string,lead:bool}> */ private array $viewers = [];
    /** @var array<string,?string> */ private array $rfiDisciplines = [];
    /** @var array<string,?string> */ private array $snagParties = [];

    public function __construct(private PDO $pdo) {}

    /**
     * @param array<string,mixed> $row inbox_items row: assigned_user_id/assignedUserId (hex or null), assigned_role, event_type, project_id, payload
     */
    public function canSeeInboxRow(array $row, string $organisationId, string $userId, string $organisationRole): bool
    {
        $assignedUser = $this->hex($row['assignedUserId'] ?? $row['assigned_user_hex'] ?? null);
        if ($assignedUser !== null) return $assignedUser === strtolower($userId);
        $projectId = $this->hex($row['projectId'] ?? $row['project_hex'] ?? null);
        $assignedRole = is_string($row['assigned_role'] ?? null) && $row['assigned_role'] !== '' ? strtolower((string)$row['assigned_role']) : null;
        if ($projectId === null) return $assignedRole === null || $assignedRole === strtolower($organisationRole);
        $viewer = $this->viewer($organisationId, $userId, $projectId);
        if ($viewer === null || $viewer['role'] === null) return true;
        $payload = is_array($row['payload'] ?? null) ? $row['payload'] : (is_string($row['payload'] ?? null) ? (json_decode((string)$row['payload'], true) ?: []) : []);
        $audience = $this->inboxAudience((string)($row['event_type'] ?? $row['eventType'] ?? ''), $assignedRole, $payload, $organisationId);
        if ($audience === null) return true;
        if (isset($audience['user'])) return $audience['user'] === strtolower($userId);
        return $this->matches($audience['roles'], $viewer, $organisationRole);
    }

    /** @param array<string,mixed> $record project_records row with sourceModule, recordType and optional createdBy */
    public function canSeeRecord(array $record, string $organisationId, string $userId, string $organisationRole, string $projectId): bool
    {
        if ($this->hex($record['createdBy'] ?? null) === strtolower($userId)) return true;
        $viewer = $this->viewer($organisationId, $userId, $projectId);
        if ($viewer === null || $viewer['role'] === null) return true;
        return $this->matches(self::recordRoles((string)($record['sourceModule'] ?? ''), (string)($record['recordType'] ?? '')), $viewer, $organisationRole);
    }

    /** Missing passport records are the lead professional's and the organisation owner's to provide. */
    public function canSeeMissingRecords(string $organisationId, string $userId, string $organisationRole, string $projectId): bool
    {
        $viewer = $this->viewer($organisationId, $userId, $projectId);
        if ($viewer === null || $viewer['role'] === null) return true;
        return $this->matches([self::LEAD, self::ORG_ADMIN], $viewer, $organisationRole);
    }

    /** @return list<string> */
    public static function recordRoles(string $module, string $type): array
    {
        $module = strtolower($module); $type = strtolower($type);
        return match (true) {
            str_contains($type, 'snag_reinspection') => [self::LEAD, 'cpm', 'site_manager'],
            str_contains($type, 'snag') => [...self::SNAG, 'subcontractor'],
            $type === 'rfi' || str_contains($type, 'rfi_') => self::DESIGN,
            str_contains($module, 'site') => [...self::SITE, 'subcontractor', 'health_safety'],
            str_contains($module, 'supplier') || str_contains($module, 'procurement') => ['supplier', 'contractor', 'quantity_surveyor', self::ORG_ADMIN],
            str_contains($module, 'finance') || str_contains($module, 'payment') || str_contains($module, 'commercial') => ['quantity_surveyor', 'client', 'developer', 'contractor', self::LEAD],
            str_contains($module, 'appointment') => [self::LEAD, 'client', 'developer'],
            str_contains($module, 'municipal') || str_contains($module, 'planning') => ['town_planner', self::LEAD],
            str_contains($module, 'document') || str_contains($module, 'drawing') => self::DESIGN,
            str_contains($module, 'agent') || str_contains($module, 'practice') => [self::LEAD, self::ORG_ADMIN],
            default => [self::LEAD, self::ORG_ADMIN],
        };
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{roles:list<string>}|array{user:string}|null null keeps the earlier rule (unknown event)
     */
    private function inboxAudience(string $event, ?string $assignedRole, array $payload, string $organisationId): ?array
    {
        $event = strtolower($event);
        if ($event === 'practice.task_assigned') {
            $user = $this->hex($payload['assignedUserId'] ?? null);
            return $user !== null ? ['user' => $user] : ['roles' => [self::LEAD, self::ORG_ADMIN]];
        }
        if (str_starts_with($event, 'agent.')) return ['roles' => [self::ORG_ADMIN, self::LEAD]];
        if ($event === 'site_execution.rfi_response_required') {
            $discipline = $this->rfiDiscipline($organisationId, $this->hex($payload['rfiId'] ?? null));
            return ['roles' => $discipline !== null && isset(self::RFI_DISCIPLINE[$discipline]) ? [...self::RFI_DISCIPLINE[$discipline], self::LEAD] : self::DESIGN];
        }
        if ($event === 'site_execution.snag_allocation_required') {
            $party = strtolower((string)$this->snagParty($organisationId, $this->hex($payload['sourceId'] ?? $payload['snagId'] ?? null)));
            return ['roles' => str_contains($party, 'subcontractor') ? [...self::SNAG, 'subcontractor'] : self::SNAG];
        }
        if ($event === 'site_execution.snag_reinspection_required') return ['roles' => [self::LEAD, 'cpm', 'site_manager']];
        if ($event === 'document_transmittal_issued' && $assignedRole !== null) {
            return ['roles' => match ($assignedRole) {
                'municipality' => ['town_planner', self::LEAD], 'client' => ['client', 'developer'],
                default => [self::ALIASES[$assignedRole] ?? $assignedRole],
            }];
        }
        if ($event === 'document_review_required') return ['roles' => [$assignedRole !== null ? (self::ALIASES[$assignedRole] ?? $assignedRole) : 'architect', self::LEAD]];
        if ($assignedRole !== null && $assignedRole !== 'member' && $assignedRole !== 'viewer') return ['roles' => [self::ALIASES[$assignedRole] ?? $assignedRole]];
        return match (true) {
            str_starts_with($event, 'site_execution.') => ['roles' => [...self::SITE, 'subcontractor', 'health_safety']],
            str_starts_with($event, 'supplier_procurement.') => ['roles' => ['supplier', 'contractor', 'quantity_surveyor']],
            str_starts_with($event, 'finance_') => ['roles' => ['quantity_surveyor', 'client', 'developer', 'contractor', self::LEAD]],
            default => null,
        };
    }

    /** @param list<string> $roles @param array{role:?string,lead:bool} $viewer */
    private function matches(array $roles, array $viewer, string $organisationRole): bool
    {
        $role = (string)$viewer['role'];
        foreach ($roles as $allowed) {
            if ($allowed === self::LEAD && $viewer['lead']) return true;
            if ($allowed === self::ORG_ADMIN && in_array(strtolower($organisationRole), ['owner', 'admin'], true)) return true;
            if ($allowed === $role) return true;
        }
        return false;
    }

    /** @return ?array{role:?string,lead:bool} */
    private function viewer(string $organisationId, string $userId, string $projectId): ?array
    {
        $key = strtolower($organisationId . ':' . $userId . ':' . $projectId);
        if (array_key_exists($key, $this->viewers)) return $this->viewers[$key];
        try {
            $s = $this->pdo->prepare("SELECT (SELECT t.discipline FROM project_team_members t WHERE t.organisation_id=p.organisation_id AND t.project_id=p.id AND t.user_id=UNHEX(:team_user) AND t.status='active' ORDER BY t.accepted_at DESC LIMIT 1) discipline, CASE WHEN p.created_by=UNHEX(:creator) THEN 1 ELSE 0 END creator, p.lead_professional_role lead_role FROM projects p WHERE p.organisation_id=UNHEX(:o) AND p.id=UNHEX(:p)");
            $s->execute(['team_user' => $userId, 'creator' => $userId, 'o' => $organisationId, 'p' => $projectId]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            return $this->viewers[$key] = null;
        }
        if (!is_array($row)) return $this->viewers[$key] = null;
        $creator = (int)$row['creator'] === 1; $leadRole = is_string($row['lead_role']) && $row['lead_role'] !== '' ? strtolower($row['lead_role']) : null;
        $discipline = is_string($row['discipline']) && $row['discipline'] !== '' ? strtolower($row['discipline']) : null;
        $role = $discipline ?? ($creator ? ($leadRole ?? 'architect') : null);
        if ($role !== null) $role = self::ALIASES[$role] ?? $role;
        return $this->viewers[$key] = ['role' => $role, 'lead' => $creator || ($role !== null && $role === $leadRole)];
    }

    private function rfiDiscipline(string $organisationId, ?string $rfiId): ?string
    {
        if ($rfiId === null) return null;
        if (array_key_exists($rfiId, $this->rfiDisciplines)) return $this->rfiDisciplines[$rfiId];
        try {
            $s = $this->pdo->prepare('SELECT discipline FROM site_rfis WHERE organisation_id=UNHEX(:o) AND id=UNHEX(:id)');
            $s->execute(['o' => $organisationId, 'id' => $rfiId]); $v = $s->fetchColumn();
        } catch (PDOException) { $v = null; }
        return $this->rfiDisciplines[$rfiId] = is_string($v) && $v !== '' ? strtolower($v) : null;
    }

    private function snagParty(string $organisationId, ?string $snagId): ?string
    {
        if ($snagId === null) return null;
        if (array_key_exists($snagId, $this->snagParties)) return $this->snagParties[$snagId];
        try {
            $s = $this->pdo->prepare('SELECT responsible_party FROM site_snags WHERE organisation_id=UNHEX(:o) AND id=UNHEX(:id)');
            $s->execute(['o' => $organisationId, 'id' => $snagId]); $v = $s->fetchColumn();
        } catch (PDOException) { $v = null; }
        return $this->snagParties[$snagId] = is_string($v) ? $v : null;
    }

    private function hex(mixed $v): ?string
    {
        return is_string($v) && preg_match('/\A[a-f0-9]{32}\z/i', $v) === 1 ? strtolower($v) : null;
    }
}
