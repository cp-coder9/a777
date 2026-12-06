<?php
declare(strict_types=1);

namespace Architex\Platform\Authorization;

use Architex\Platform\Identity\Identifier;
use PDO;

/**
 * ARC-1 / CORE-AUTH-01. Platform-level authority, kept apart from tenant roles.
 *
 * A tenant owner or admin governs their own organisation only. Platform governance and CPD
 * accreditation come from explicit, revocable grants in platform_authority_grants. The first
 * governor is bootstrapped out of band (tools/grant-platform-authority.php); after that only a
 * platform governor can grant or revoke authority. No tenant-facing route can create a grant.
 */
final readonly class PlatformAuthority
{
    public const BODIES = ['SACAP','ECSA','SACQSP','SACPCMP','SACPLAN','SACLAP','SAGC','SACPVP'];

    public function __construct(private PDO $pdo) {}

    public function isPlatformGovernor(string $userId): bool
    {
        $statement = $this->pdo->prepare("SELECT 1 FROM platform_authority_grants WHERE user_id=UNHEX(:u) AND authority='platform_governor' AND revoked_at IS NULL LIMIT 1");
        $statement->execute(['u' => $userId]);
        return $statement->fetchColumn() !== false;
    }

    /** A governor, or an accreditor whose grant covers this professional body and organisation. */
    public function canAccredit(string $userId, string $professionalBody, string $organisationId): bool
    {
        if ($this->isPlatformGovernor($userId)) {
            return true;
        }
        $statement = $this->pdo->prepare("SELECT 1 FROM platform_authority_grants WHERE user_id=UNHEX(:u) AND authority='cpd_accreditor' AND revoked_at IS NULL AND professional_body=:body AND (organisation_id IS NULL OR organisation_id=UNHEX(:o)) LIMIT 1");
        $statement->execute(['u' => $userId, 'body' => $professionalBody, 'o' => $organisationId]);
        return $statement->fetchColumn() !== false;
    }

    /** Whether the user can accredit anything in this organisation (used to show capabilities, not to authorise). */
    public function hasAnyAccreditationScope(string $userId, string $organisationId): bool
    {
        if ($this->isPlatformGovernor($userId)) {
            return true;
        }
        $statement = $this->pdo->prepare("SELECT 1 FROM platform_authority_grants WHERE user_id=UNHEX(:u) AND authority='cpd_accreditor' AND revoked_at IS NULL AND (organisation_id IS NULL OR organisation_id=UNHEX(:o)) LIMIT 1");
        $statement->execute(['u' => $userId, 'o' => $organisationId]);
        return $statement->fetchColumn() !== false;
    }

    /** @return list<string> professional bodies this user may accredit for the organisation */
    public function accreditationBodies(string $userId, string $organisationId): array
    {
        if ($this->isPlatformGovernor($userId)) {
            return self::BODIES;
        }
        $statement = $this->pdo->prepare("SELECT DISTINCT professional_body FROM platform_authority_grants WHERE user_id=UNHEX(:u) AND authority='cpd_accreditor' AND revoked_at IS NULL AND (organisation_id IS NULL OR organisation_id=UNHEX(:o)) ORDER BY professional_body");
        $statement->execute(['u' => $userId, 'o' => $organisationId]);
        return array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** ARC-3: a platform-assigned trust verifier for this organisation (or any organisation when unscoped). */
    public function canVerifyExternally(string $userId, string $organisationId): bool
    {
        $statement = $this->pdo->prepare("SELECT 1 FROM platform_authority_grants WHERE user_id=UNHEX(:u) AND authority='trust_verifier' AND revoked_at IS NULL AND (organisation_id IS NULL OR organisation_id=UNHEX(:o)) LIMIT 1");
        $statement->execute(['u' => $userId, 'o' => $organisationId]);
        return $statement->fetchColumn() !== false;
    }

    /** Only a platform governor may grant. Returns the grant id. */
    public function grant(string $actorUserId, string $targetUserId, string $authority, ?string $professionalBody, ?string $organisationId, string $reason): string
    {
        if (!$this->isPlatformGovernor($actorUserId)) {
            throw new PlatformAuthorityException('platform_authority_grant_forbidden');
        }
        return $this->insertGrant($actorUserId, $targetUserId, $authority, $professionalBody, $organisationId, $reason);
    }

    /**
     * Out-of-band bootstrap for operators with database access (CLI only). Not reachable over HTTP.
     * Refuses once any active governor exists, so it cannot be used to add governors later.
     */
    public function bootstrapFirstGovernor(string $targetUserId, string $reason): string
    {
        $existing = $this->pdo->query("SELECT 1 FROM platform_authority_grants WHERE authority='platform_governor' AND revoked_at IS NULL LIMIT 1")->fetchColumn();
        if ($existing !== false) {
            throw new PlatformAuthorityException('platform_governor_already_exists');
        }
        return $this->insertGrant(null, $targetUserId, 'platform_governor', null, null, $reason);
    }

    public function revoke(string $actorUserId, string $grantId, string $reason): void
    {
        if (!$this->isPlatformGovernor($actorUserId)) {
            throw new PlatformAuthorityException('platform_authority_revoke_forbidden');
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 2000) {
            throw new PlatformAuthorityException('platform_authority_reason_required');
        }
        $statement = $this->pdo->prepare('UPDATE platform_authority_grants SET revoked_at=UTC_TIMESTAMP(6),revoked_by=UNHEX(:actor),revoke_reason=:reason WHERE id=UNHEX(:id) AND revoked_at IS NULL');
        $statement->execute(['actor' => $actorUserId, 'reason' => $reason, 'id' => strtolower($grantId)]);
        if ($statement->rowCount() !== 1) {
            throw new PlatformAuthorityException('platform_authority_grant_not_found');
        }
    }

    private function insertGrant(?string $actorUserId, string $targetUserId, string $authority, ?string $professionalBody, ?string $organisationId, string $reason): string
    {
        if (!in_array($authority, ['platform_governor','cpd_accreditor','trust_verifier'], true)) {
            throw new PlatformAuthorityException('platform_authority_invalid');
        }
        if ($authority === 'cpd_accreditor' && !in_array($professionalBody, self::BODIES, true)) {
            // An accreditation partner is always scoped to a professional body.
            throw new PlatformAuthorityException('platform_authority_scope_required');
        }
        if ($authority === 'trust_verifier' && $professionalBody !== null) {
            throw new PlatformAuthorityException('platform_authority_scope_invalid');
        }
        if ($authority === 'platform_governor' && ($professionalBody !== null || $organisationId !== null)) {
            throw new PlatformAuthorityException('platform_authority_scope_invalid');
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 2000) {
            throw new PlatformAuthorityException('platform_authority_reason_required');
        }
        $id = Identifier::generate();
        $this->pdo->prepare('INSERT INTO platform_authority_grants(id,user_id,authority,professional_body,organisation_id,reason,granted_by) VALUES(UNHEX(:id),UNHEX(:u),:authority,:body,UNHEX(:o),:reason,UNHEX(:actor))')
            ->execute(['id' => $id, 'u' => $targetUserId, 'authority' => $authority, 'body' => $professionalBody, 'o' => $organisationId, 'reason' => $reason, 'actor' => $actorUserId]);
        return $id;
    }
}
