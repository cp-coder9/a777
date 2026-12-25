<?php
declare(strict_types=1);

namespace Architex\Platform\Authorization;

final class PermissionService
{
    /** @var array<string,list<string>> */
    // verification.review stays a tenant governance permission for firm-level reviews (compliance sources, refuse,
    // job tickets...). Professional registration verification (ARC-3) no longer relies on it: VerificationService
    // requires the platform trust_verifier role.
    private const ROLE_PERMISSIONS = [
        'owner' => ['organisation.manage','members.manage','projects.read','projects.write','tools.use','verification.review'],
        'admin' => ['members.manage','projects.read','projects.write','tools.use','verification.review'],
        'member' => ['projects.read','projects.write','tools.use'],
        'viewer' => ['projects.read'],
    ];

    /** @return list<string> */
    public function permissionsFor(string $role): array
    {
        return self::ROLE_PERMISSIONS[$role] ?? [];
    }

    public function allows(string $role, string $permission): bool
    {
        return in_array($permission, self::ROLE_PERMISSIONS[$role] ?? [], true);
    }
}
