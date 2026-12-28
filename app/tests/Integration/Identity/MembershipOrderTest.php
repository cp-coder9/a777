<?php

declare(strict_types=1);

namespace Architex\Tests\Integration\Identity;

use Architex\Platform\Identity\Identifier;
use Architex\Platform\Organisation\MembershipRepository;
use Architex\Tests\Support\MariaDbTestCase;

/** Joining another organisation's project must never replace the user's own organisation as the default workspace. */
final class MembershipOrderTest extends MariaDbTestCase
{
    public function testOwnOrganisationStaysFirstEvenWhenProjectOrganisationSortsEarlier(): void
    {
        $user = $this->user('engineer@example.test');
        // The project organisation gets the lowest possible id, so the old ORDER BY organisation_id put it first.
        $project = '00000000000000000000000000000001';
        $own = 'ffffffffffffffffffffffffffffff01';
        $this->organisation($project, 'Architect Practice');
        $this->organisation($own, 'Engineer Own Practice');
        $this->membership($own, $user, 'owner', '2026-12-01 08:00:00');
        $this->membership($project, $user, 'member', '2026-12-02 08:00:00');
        $this->profile($own, $user, 'engineer');

        $memberships = (new MembershipRepository($this->pdo))->activeForUser($user);

        self::assertCount(2, $memberships);
        self::assertSame($own, $memberships[0]['organisationId']);
        self::assertSame('owner', $memberships[0]['role']);
        self::assertSame('engineer', $memberships[0]['profileRole'] ?? null);
        self::assertSame('Engineer Own Practice', $memberships[0]['organisationName'] ?? null);
        self::assertSame($project, $memberships[1]['organisationId']);
        self::assertSame('member', $memberships[1]['role']);
        self::assertSame('Architect Practice', $memberships[1]['organisationName'] ?? null);
    }

    public function testRegisteredProfileOrganisationBeatsProjectTeamWhenUserIsNotOwner(): void
    {
        $user = $this->user('member@example.test');
        $project = '00000000000000000000000000000002';
        $home = 'fffffffffffffffffffffffffffffe02';
        $this->organisation($project, 'Project Org');
        $this->organisation($home, 'Home Org');
        $this->membership($project, $user, 'member', '2026-11-01 08:00:00');
        $this->membership($home, $user, 'admin', '2026-12-01 08:00:00');
        $this->profile($home, $user, 'quantity_surveyor');

        $memberships = (new MembershipRepository($this->pdo))->activeForUser($user);

        self::assertSame($home, $memberships[0]['organisationId']);
        self::assertSame($project, $memberships[1]['organisationId']);
    }

    public function testProjectTeamsAreOrderedByWhenTheUserJoined(): void
    {
        $user = $this->user('multi@example.test');
        $own = 'ffffffffffffffffffffffffffffff03';
        $later = '00000000000000000000000000000003';
        $earlier = '7fffffffffffffffffffffffffffff03';
        $this->organisation($own, 'Own');
        $this->organisation($later, 'Later Project');
        $this->organisation($earlier, 'Earlier Project');
        $this->membership($own, $user, 'owner', '2026-10-01 08:00:00');
        $this->membership($later, $user, 'member', '2026-12-05 08:00:00');
        $this->membership($earlier, $user, 'member', '2026-12-01 08:00:00');

        $ids = array_column((new MembershipRepository($this->pdo))->activeForUser($user), 'organisationId');

        self::assertSame([$own, $earlier, $later], $ids);
    }

    private function user(string $email): string
    {
        $id = Identifier::generate();
        $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:email,'hash','active',UTC_TIMESTAMP(6))")->execute(['id' => $id, 'email' => $email]);
        return $id;
    }

    private function organisation(string $id, string $name): void
    {
        $this->pdo->prepare("INSERT INTO organisations(id,name,slug,status) VALUES(UNHEX(:id),:name,:slug,'active')")->execute(['id' => $id, 'name' => $name, 'slug' => 'o-' . substr($id, -8) . '-' . substr($id, 0, 4)]);
    }

    private function membership(string $organisation, string $user, string $role, string $createdAt): void
    {
        $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status,created_at) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:u),:r,'active',:c)")->execute(['id' => Identifier::generate(), 'o' => $organisation, 'u' => $user, 'r' => $role, 'c' => $createdAt]);
    }

    private function profile(string $organisation, string $user, string $roleKey): void
    {
        $this->pdo->prepare("INSERT INTO registration_profiles(id,user_id,organisation_id,full_name,role_key,profile) VALUES(UNHEX(:id),UNHEX(:u),UNHEX(:o),'Person',:r,'{}')")->execute(['id' => Identifier::generate(), 'u' => $user, 'o' => $organisation, 'r' => $roleKey]);
    }
}
