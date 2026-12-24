<?php
declare(strict_types=1);

namespace Architex\Platform\Authorization;

use PDO;
use PDOException;

/**
 * Platform-level authority (ARC-1). Tenant roles never imply any of these.
 */
final class PlatformRoleService
{
    public const ROLES = ['platform_admin','trust_verifier','cpd_reviewer','accreditation_partner'];

    /** @var array<string,list<string>> */
    private array $cache = [];

    public function __construct(private readonly PDO $pdo) {}

    /** @return list<string> */
    public function rolesFor(string $userId): array
    {
        $userId = strtolower($userId);
        if (preg_match('/\A[a-f0-9]{32}\z/', $userId) !== 1) return [];
        if (!array_key_exists($userId, $this->cache)) {
            try {
                $statement = $this->pdo->prepare('SELECT role FROM platform_roles WHERE user_id=UNHEX(:u) AND revoked_at IS NULL ORDER BY role');
                $statement->execute(['u' => $userId]);
                $this->cache[$userId] = array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
            } catch (PDOException) {
                // Table missing (migration 0071 not applied): nobody holds platform authority. Fail closed.
                $this->cache[$userId] = [];
            }
        }
        return $this->cache[$userId];
    }

    public function has(string $userId, string $role): bool
    {
        return in_array($role, $this->rolesFor($userId), true);
    }

    public function isPlatformAdmin(string $userId): bool
    {
        return $this->has($userId, 'platform_admin');
    }
}
