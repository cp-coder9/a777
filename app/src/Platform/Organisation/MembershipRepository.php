<?php
declare(strict_types=1);

namespace Architex\Platform\Organisation;

use Architex\Platform\Identity\Identifier;
use PDO;

final readonly class MembershipRepository
{
    public function __construct(private PDO $pdo) {}

    public function addPendingOwner(string $organisationId, string $userId): string
    {
        $id = Identifier::generate();
        $statement = $this->pdo->prepare("INSERT INTO organisation_memberships (id,organisation_id,user_id,role,status) VALUES (UNHEX(:id),UNHEX(:organisation_id),UNHEX(:user_id),'owner','pending')");
        $statement->execute(['id' => $id, 'organisation_id' => $organisationId, 'user_id' => $userId]);
        return $id;
    }

    /**
     * The user's own organisation (the one they own, else the one they registered a profile in) comes first, then
     * project-team organisations in the order they joined, so joining someone else's project never replaces the
     * user's own workspace as the default.
     * @return list<array{organisationId:string,role:string,profileRole?:string,organisationName?:string}>
     */
    public function activeForUser(string $userId): array
    {
        $statement = $this->pdo->prepare("SELECT HEX(m.organisation_id) organisation_id,m.role,p.role_key,o.name organisation_name FROM organisation_memberships m JOIN organisations o ON o.id=m.organisation_id LEFT JOIN registration_profiles p ON p.organisation_id=m.organisation_id AND p.user_id=m.user_id WHERE m.user_id=UNHEX(:user_id) AND m.status='active' ORDER BY (m.role='owner') DESC,(p.role_key IS NOT NULL) DESC,m.created_at ASC,m.organisation_id");
        $statement->execute(['user_id' => $userId]);
        $memberships = [];
        foreach ($statement as $row) {
            $membership = ['organisationId' => strtolower((string) $row['organisation_id']), 'role' => (string) $row['role']];
            if (is_string($row['role_key']) && $row['role_key'] !== '') {
                $membership['profileRole'] = $row['role_key'];
            }
            if (is_string($row['organisation_name']) && $row['organisation_name'] !== '') {
                $membership['organisationName'] = $row['organisation_name'];
            }
            $memberships[] = $membership;
        }
        return $memberships;
    }
}
