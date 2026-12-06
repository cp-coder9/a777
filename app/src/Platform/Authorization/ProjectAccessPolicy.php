<?php
declare(strict_types=1);

namespace Architex\Platform\Authorization;

use PDO;

/**
 * ARC-2 / CORE-AUTH-02. One rule for who may reach a project, used by every project route.
 *
 * Organisation membership alone is not enough. An active member of the project's organisation may
 * reach the project when they are:
 *  - an organisation owner or admin (they govern the tenant's projects), or
 *  - the project's creator, or
 *  - on the project team with status 'active'.
 *
 * Nothing is cached: removing someone from the team (status 'removed') or deactivating their
 * membership takes effect on their very next request. Write permissions are still checked
 * separately by PermissionMiddleware / the services; this policy only decides project reach.
 */
final readonly class ProjectAccessPolicy
{
    public function __construct(private PDO $pdo) {}

    public function allows(string $organisationId, string $projectId, string $userId): bool
    {
        if (!self::isId($organisationId) || !self::isId($projectId) || !self::isId($userId)) {
            return false;
        }
        $statement = $this->pdo->prepare("SELECT 1 FROM projects p JOIN organisation_memberships m ON m.organisation_id=p.organisation_id AND m.user_id=UNHEX(:member_user) AND m.status='active' WHERE p.id=UNHEX(:project) AND p.organisation_id=UNHEX(:organisation) AND (m.role IN ('owner','admin') OR p.created_by=UNHEX(:creator_user) OR EXISTS (SELECT 1 FROM project_team_members t WHERE t.project_id=p.id AND t.organisation_id=p.organisation_id AND t.user_id=UNHEX(:team_user) AND t.status='active')) LIMIT 1");
        $statement->execute([
            'member_user' => strtolower($userId),
            'creator_user' => strtolower($userId),
            'team_user' => strtolower($userId),
            'project' => strtolower($projectId),
            'organisation' => strtolower($organisationId),
        ]);
        return $statement->fetchColumn() !== false;
    }

    /** @return list<string> lower-case hex ids of the organisation's projects this user may reach */
    public function accessibleProjectIds(string $organisationId, string $userId): array
    {
        if (!self::isId($organisationId) || !self::isId($userId)) {
            return [];
        }
        $statement = $this->pdo->prepare("SELECT LOWER(HEX(p.id)) FROM projects p JOIN organisation_memberships m ON m.organisation_id=p.organisation_id AND m.user_id=UNHEX(:member_user) AND m.status='active' WHERE p.organisation_id=UNHEX(:organisation) AND (m.role IN ('owner','admin') OR p.created_by=UNHEX(:creator_user) OR EXISTS (SELECT 1 FROM project_team_members t WHERE t.project_id=p.id AND t.organisation_id=p.organisation_id AND t.user_id=UNHEX(:team_user) AND t.status='active'))");
        $statement->execute(['member_user' => strtolower($userId), 'creator_user' => strtolower($userId), 'team_user' => strtolower($userId), 'organisation' => strtolower($organisationId)]);
        return array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    private static function isId(string $value): bool
    {
        return preg_match('/\A[a-f0-9]{32}\z/i', $value) === 1;
    }
}
