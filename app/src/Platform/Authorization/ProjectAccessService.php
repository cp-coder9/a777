<?php
declare(strict_types=1);

namespace Architex\Platform\Authorization;

use PDO;

/**
 * ARC-2 / CORE-AUTH-02: project-level access inside a tenant.
 *
 * Organisation owners and admins see every project in their organisation.
 * Members and viewers only see a project when they created it or hold an ACTIVE row in
 * project_team_members (invite then accept). Removing the team member removes access on the
 * very next request, because nothing is cached across requests.
 */
final class ProjectAccessService
{
    public const ORG_WIDE_ROLES = ['owner','admin'];

    /** @var list<string>|null */
    private ?array $projectScopedTables = null;

    public function __construct(private readonly PDO $pdo) {}

    public function hasOrganisationWideAccess(string $organisationRole): bool
    {
        return in_array($organisationRole, self::ORG_WIDE_ROLES, true);
    }

    public function canAccess(string $organisationId, string $userId, string $organisationRole, string $projectId): bool
    {
        if ($this->hasOrganisationWideAccess($organisationRole)) return true;
        $statement = $this->pdo->prepare("SELECT 1 FROM projects p WHERE p.id=UNHEX(:p) AND p.organisation_id=UNHEX(:o) AND (p.created_by=UNHEX(:u1) OR EXISTS (SELECT 1 FROM project_team_members t WHERE t.project_id=p.id AND t.organisation_id=p.organisation_id AND t.user_id=UNHEX(:u2) AND t.status='active')) LIMIT 1");
        $statement->execute(['p' => strtolower($projectId), 'o' => strtolower($organisationId), 'u1' => strtolower($userId), 'u2' => strtolower($userId)]);
        return $statement->fetchColumn() !== false;
    }

    /** @return list<string> lower-case hex ids of every project in the organisation this user may see */
    /** True when the membership in this organisation came from accepting a project team invitation. */
    public function isProjectTeamGuest(string $organisationId, string $userId): bool
    {
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM audit_events a JOIN organisation_memberships m ON m.organisation_id=a.organisation_id AND m.user_id=a.subject_id AND m.role='member' AND m.status='active' WHERE a.organisation_id=UNHEX(:o) AND a.subject_id=UNHEX(:u) AND a.action='organisation_membership.project_team_granted'");
        $st->execute(['o' => $organisationId, 'u' => $userId]);
        return (int) $st->fetchColumn() > 0;
    }

    public function accessibleProjectIds(string $organisationId, string $userId): array
    {
        $statement = $this->pdo->prepare('SELECT LOWER(HEX(p.id)) FROM projects p WHERE p.organisation_id=UNHEX(:o) AND ' . self::visibilityClause('p'));
        $statement->execute(['o' => strtolower($organisationId), 'pa_u1' => strtolower($userId), 'pa_u2' => strtolower($userId)]);
        return array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** SQL fragment restricting an aliased projects table to projects this user may see. Bind :pa_u1 and :pa_u2. */
    public static function visibilityClause(string $alias = 'p'): string
    {
        return "({$alias}.created_by=UNHEX(:pa_u1) OR EXISTS (SELECT 1 FROM project_team_members pa_t WHERE pa_t.project_id={$alias}.id AND pa_t.organisation_id={$alias}.organisation_id AND pa_t.user_id=UNHEX(:pa_u2) AND pa_t.status='active'))";
    }

    /**
     * Finds the project a child resource belongs to (a document, package, run, meeting ...),
     * by looking the id up in every table that carries both organisation_id and project_id.
     * Ids are random 128-bit values, so a hit is unambiguous. Returns null when the id is not a
     * project-scoped resource in this organisation.
     */
    public function projectOfResource(string $organisationId, string $resourceId): ?string
    {
        $tables = $this->projectScopedTables();
        if ($tables === []) return null;
        $parts = [];
        foreach ($tables as $index => $table) {
            $parts[] = 'SELECT LOWER(HEX(project_id)) project_id FROM `' . $table . '` WHERE id=UNHEX(:r' . $index . ') AND organisation_id=UNHEX(:o' . $index . ')';
        }
        $params = [];
        foreach ($tables as $index => $_) { $params['r' . $index] = strtolower($resourceId); $params['o' . $index] = strtolower($organisationId); }
        $statement = $this->pdo->prepare(implode(' UNION ALL ', $parts) . ' LIMIT 1');
        $statement->execute($params);
        $found = $statement->fetchColumn();
        return is_string($found) && $found !== '' ? $found : null;
    }

    /** @return list<string> */
    private function projectScopedTables(): array
    {
        if ($this->projectScopedTables !== null) return $this->projectScopedTables;
        $statement = $this->pdo->query("SELECT c.TABLE_NAME FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME AND t.TABLE_TYPE='BASE TABLE' WHERE c.TABLE_SCHEMA=DATABASE() AND c.COLUMN_NAME IN ('id','organisation_id','project_id') GROUP BY c.TABLE_NAME HAVING COUNT(DISTINCT c.COLUMN_NAME)=3 AND SUM(c.COLUMN_NAME='id' AND c.COLUMN_TYPE='binary(16)')=1 AND SUM(c.COLUMN_NAME='project_id' AND c.COLUMN_TYPE='binary(16)')=1 ORDER BY c.TABLE_NAME");
        $tables = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $name) {
            if (is_string($name) && preg_match('/\A[a-z0-9_]+\z/', $name) === 1) $tables[] = $name;
        }
        return $this->projectScopedTables = $tables;
    }
}
