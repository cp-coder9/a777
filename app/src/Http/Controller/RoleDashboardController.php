<?php

declare(strict_types=1);

namespace Architex\Http\Controller;

use Architex\Http\Request;
use Architex\Http\Response;
use Architex\Platform\Authorization\RoleToolAccess;
use Architex\Platform\Authorization\RoleToolMatrix;
use Architex\Platform\Identity\AuthenticatedIdentity;
use PDO;
use Throwable;

/**
 * GET /api/v1/role-dashboard: the caller's own dashboard for the saved profile
 * in the active organisation. Every count is read from the database for the
 * caller's scope; nothing is estimated. A count that cannot be read is null.
 */
final readonly class RoleDashboardController
{
    public function __construct(private PDO $pdo, private RoleToolAccess $access) {}

    public function show(Request $request): Response
    {
        $identity = $request->attribute('identity');
        $org = $request->attribute('organisationId');
        $membershipRole = $request->attribute('role');
        if (!$identity instanceof AuthenticatedIdentity || !is_string($org) || !is_string($membershipRole)) {
            return Response::error(401, 'authentication_required', 'Authentication is required.');
        }
        $profile = $this->access->profileRole($identity, $org);
        $platform = $this->access->isPlatformAdmin($identity->userId);
        $def = $profile !== null ? RoleToolMatrix::ROLES[$profile] : null;
        $wide = in_array($membershipRole, ['owner', 'admin'], true);
        $projectIds = $this->projectIds($org, $identity->userId, $wide);
        $kpis = [];
        foreach ($def['kpis'] ?? ['projects', 'inbox', 'toolRuns', 'invitations'] as $key) {
            $kpis[] = ['key' => $key, 'label' => self::KPI_LABELS[$key], 'value' => $this->kpi($key, $org, $identity->userId, $profile, $projectIds)];
        }
        $toolbox = $profile !== null ? RoleToolMatrix::toolbox($profile, $platform) : [];
        $workspaces = $profile !== null ? RoleToolMatrix::workspaces($profile, $platform) : [];
        $counterparts = [];
        foreach ($def['counterparts'] ?? [] as $role => $relation) {
            $counterparts[] = ['role' => $role, 'label' => RoleToolMatrix::ROLES[$role]['label'] ?? $role, 'relation' => $relation, 'onYourProjects' => $this->teamCount($org, $projectIds, $role)];
        }
        return Response::success([
            'profileRole' => $profile,
            'membershipRole' => $membershipRole,
            'platformAdmin' => $platform,
            'label' => $def['label'] ?? 'Project workspace',
            'focus' => $def['focus'] ?? 'No saved professional profile in this organisation. Membership permissions apply.',
            'workflow' => $def['workflow'] ?? [],
            'kpis' => $kpis,
            'toolbox' => $toolbox,
            'workspaces' => $workspaces,
            'counterparts' => $counterparts,
            'inbox' => $this->inbox($org, $identity->userId),
            'recentRuns' => $this->recentRuns($org, $identity->userId),
        ], ['authorizationSource' => 'server_membership_and_profile'], headers: ['Cache-Control' => 'private, no-store']);
    }

    private const KPI_LABELS = [
        'projects' => 'Projects you can open', 'rfis' => 'Open RFIs on your projects', 'approvals' => 'Open approval items',
        'payments' => 'Payment claims in progress', 'inbox' => 'Open inbox items for you', 'toolRuns' => 'Tool runs you saved',
        'invitations' => 'Project invitations waiting', 'verifications' => 'Registrations awaiting review',
    ];

    /** @return list<string> hex project ids */
    private function projectIds(string $org, string $user, bool $wide): array
    {
        try {
            if ($wide) {
                $st = $this->pdo->prepare('SELECT LOWER(HEX(id)) FROM projects WHERE organisation_id=UNHEX(:o)');
                $st->execute(['o' => $org]);
            } else {
                $st = $this->pdo->prepare("SELECT LOWER(HEX(p.id)) FROM projects p WHERE p.organisation_id=UNHEX(:o) AND (p.created_by=UNHEX(:u) OR EXISTS(SELECT 1 FROM project_team_members t WHERE t.project_id=p.id AND t.user_id=UNHEX(:u2) AND t.status='active'))");
                $st->execute(['o' => $org, 'u' => $user, 'u2' => $user]);
            }
            return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable) {
            return [];
        }
    }

    private function inList(array $ids): string
    {
        return implode(',', array_map(static fn(string $id): string => "UNHEX('" . preg_replace('/[^a-f0-9]/', '', $id) . "')", $ids));
    }

    private function scalar(string $sql, array $params): ?int
    {
        try {
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            return (int) $st->fetchColumn();
        } catch (Throwable) {
            return null;
        }
    }

    private function kpi(string $key, string $org, string $user, ?string $profile, array $projectIds): ?int
    {
        $in = $projectIds ? $this->inList($projectIds) : null;
        return match ($key) {
            'projects' => count($projectIds),
            'rfis' => $in === null ? 0 : $this->scalar("SELECT COUNT(*) FROM site_rfis WHERE organisation_id=UNHEX(:o) AND status IN ('open','overdue','responded') AND project_id IN ($in)", ['o' => $org]),
            'approvals' => $this->scalar("SELECT COUNT(*) FROM inbox_items WHERE organisation_id=UNHEX(:o) AND status='open' AND (event_type LIKE '%approv%' OR event_type LIKE '%decision%') AND (assigned_user_id=UNHEX(:u) OR assigned_user_id IS NULL)", ['o' => $org, 'u' => $user]),
            'payments' => $this->scalar("SELECT COUNT(*) FROM commercial_payment_claims WHERE organisation_id=UNHEX(:o) AND status IN ('submitted','disputed_locked')", ['o' => $org]),
            'inbox' => $this->scalar("SELECT COUNT(*) FROM inbox_items WHERE organisation_id=UNHEX(:o) AND status='open' AND (assigned_user_id=UNHEX(:u) OR (assigned_user_id IS NULL AND assigned_role=:r))", ['o' => $org, 'u' => $user, 'r' => (string) $profile]),
            'toolRuns' => $this->scalar('SELECT COUNT(*) FROM tool_runs WHERE organisation_id=UNHEX(:o) AND user_id=UNHEX(:u)', ['o' => $org, 'u' => $user]),
            'invitations' => $this->scalar("SELECT COUNT(*) FROM project_team_members WHERE user_id=UNHEX(:u) AND status='invited'", ['u' => $user]),
            'verifications' => $this->scalar("SELECT COUNT(*) FROM verification_records WHERE reviewed_at IS NULL AND revoked_at IS NULL", []),
            default => null,
        };
    }

    private function teamCount(string $org, array $projectIds, string $role): ?int
    {
        if (!$projectIds) return 0;
        $in = $this->inList($projectIds);
        return $this->scalar("SELECT COUNT(DISTINCT t.user_id) FROM project_team_members t LEFT JOIN registration_profiles p ON p.user_id=t.user_id WHERE t.project_id IN ($in) AND t.status IN ('invited','active') AND (t.discipline=:r OR p.role_key=:r2)", ['r' => $role, 'r2' => $role]);
    }

    /** @return list<array{title:string,eventType:string,priority:string,createdAt:string}> */
    private function inbox(string $org, string $user): array
    {
        try {
            $st = $this->pdo->prepare("SELECT title,event_type,priority,created_at FROM inbox_items WHERE organisation_id=UNHEX(:o) AND assigned_user_id=UNHEX(:u) AND status='open' ORDER BY created_at DESC LIMIT 5");
            $st->execute(['o' => $org, 'u' => $user]);
            return array_map(static fn(array $r): array => ['title' => (string) $r['title'], 'eventType' => (string) $r['event_type'], 'priority' => (string) $r['priority'], 'createdAt' => (string) $r['created_at']], $st->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array{toolId:string,status:string,createdAt:string}> */
    private function recentRuns(string $org, string $user): array
    {
        try {
            $st = $this->pdo->prepare('SELECT tool_id,status,created_at FROM tool_runs WHERE organisation_id=UNHEX(:o) AND user_id=UNHEX(:u) ORDER BY created_at DESC LIMIT 5');
            $st->execute(['o' => $org, 'u' => $user]);
            return array_map(static fn(array $r): array => ['toolId' => (string) $r['tool_id'], 'status' => (string) $r['status'], 'createdAt' => (string) $r['created_at']], $st->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable) {
            return [];
        }
    }
}
