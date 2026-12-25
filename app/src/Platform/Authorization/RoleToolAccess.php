<?php

declare(strict_types=1);

namespace Architex\Platform\Authorization;

use Architex\Platform\Identity\AuthenticatedIdentity;
use PDO;

/**
 * Resolves the caller's saved profile in the active organisation and applies
 * RoleToolMatrix. A membership without a saved profile (accounts created before
 * profiles existed) keeps the membership-only behaviour, except platform tools,
 * which always need an active platform_admin grant.
 */
final class RoleToolAccess
{
    /** @var array<string,bool> */
    private array $platformAdmin = [];

    public function __construct(private readonly ?PDO $pdo) {}

    public function profileRole(AuthenticatedIdentity $identity, string $organisationId): ?string
    {
        foreach ($identity->memberships as $membership) {
            if (strcasecmp((string) ($membership['organisationId'] ?? ''), $organisationId) === 0) {
                $role = $membership['profileRole'] ?? null;
                return RoleToolMatrix::known($role) ? $role : null;
            }
        }
        return null;
    }

    public function isPlatformAdmin(string $userId): bool
    {
        if ($this->pdo === null) return false;
        return $this->platformAdmin[$userId] ??= (new PlatformRoleService($this->pdo))->isPlatformAdmin($userId);
    }

    public function allowsTool(AuthenticatedIdentity $identity, string $organisationId, string $toolId): bool
    {
        $platform = $this->isPlatformAdmin($identity->userId);
        if (in_array($toolId, RoleToolMatrix::PLATFORM_TOOLS, true) && !$platform) return false;
        $profile = $this->profileRole($identity, $organisationId);
        if ($profile === null) return true;
        return in_array($toolId, RoleToolMatrix::toolbox($profile, $platform), true);
    }

    public function toolIdForRun(string $organisationId,string $runId): ?string
    {
        if ($this->pdo === null) return null;
        $st = $this->pdo->prepare('SELECT tool_id FROM tool_runs WHERE id=UNHEX(:id) AND organisation_id=UNHEX(:org) LIMIT 1');
        $st->execute(['id'=>$runId,'org'=>$organisationId]);
        $v = $st->fetchColumn();
        return is_string($v) ? $v : null;
    }

    /** @return list<string>|null null when no profile narrows workspace access */
    public function workspaces(AuthenticatedIdentity $identity, string $organisationId): ?array
    {
        $profile = $this->profileRole($identity, $organisationId);
        $platform = $this->isPlatformAdmin($identity->userId);
        return $profile === null ? null : RoleToolMatrix::workspaces($profile, $platform);
    }
}
