<?php

declare(strict_types=1);

namespace Architex\Tests\Integration\Http;

use Architex\Http\AuthenticationKernelFactory;
use Architex\Http\Request;
use Architex\Platform\Authorization\ProjectAccessPolicy;
use Architex\Platform\Forms\FormException;
use Architex\Platform\Forms\FormService;
use Architex\Platform\Identity\Identifier;
use Architex\Platform\Identity\PasswordResetNotifier;
use Architex\Platform\Identity\RegistrationNotifier;
use Architex\Platform\Identity\SessionService;
use Architex\Tests\Support\MariaDbTestCase;

/**
 * ARC-2 / CORE-AUTH-02 done-when: unassigned or removed users in the same organisation are blocked from
 * the project, its files, records, forms and Wingman context; removal takes effect on the next request.
 */
final class ProjectAccessHttpTest extends MariaDbTestCase
{
    public function testOnlyAssignedPeopleReachAProjectAndRemovalIsImmediate(): void
    {
        $organisation = Identifier::generate();
        $this->pdo->prepare("INSERT INTO organisations(id,name,slug,status) VALUES(UNHEX(:id),'Access Org','access-org','active')")->execute(['id' => $organisation]);
        $owner = $this->member($organisation, 'access-owner', 'owner');
        $creator = $this->member($organisation, 'access-creator', 'member');
        $assigned = $this->member($organisation, 'access-assigned', 'member');
        $outsider = $this->member($organisation, 'access-outsider', 'member');
        $project = Identifier::generate();
        $this->pdo->prepare("INSERT INTO projects(id,organisation_id,project_code,project_name,client_name,municipality,property_reference,property_use,land_use_notes,lead_professional_role,created_by) VALUES(UNHEX(:id),UNHEX(:o),'ACCESS-1','Access Project','Client','Tshwane','Erf 1','Residential','','architect',UNHEX(:u))")->execute(['id' => $project, 'o' => $organisation, 'u' => $creator]);
        $teamRow = Identifier::generate();
        $this->pdo->prepare("INSERT INTO project_team_members(id,organisation_id,project_id,user_id,discipline,role_label,verification_grade,status,invited_by,accepted_at) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:p),UNHEX(:u),'structure','Structural engineer','manually_reviewed','active',UNHEX(:by),UTC_TIMESTAMP(6))")->execute(['id' => $teamRow, 'o' => $organisation, 'p' => $project, 'u' => $assigned, 'by' => $creator]);
        $file = Identifier::generate();
        $this->pdo->prepare("INSERT INTO stored_files(id,organisation_id,project_id,uploaded_by,original_name,storage_name,mime_type,byte_size,sha256) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:p),UNHEX(:u),'plan.pdf',:s,'application/pdf',4,:h)")->execute(['id' => $file, 'o' => $organisation, 'p' => $project, 'u' => $creator, 's' => str_repeat('b', 48), 'h' => hash('sha256', 'x')]);

        $policy = new ProjectAccessPolicy($this->pdo);
        foreach ([$owner, $creator, $assigned] as $user) self::assertTrue($policy->allows($organisation, $project, $user));
        self::assertFalse($policy->allows($organisation, $project, $outsider));
        self::assertSame([], $policy->accessibleProjectIds($organisation, $outsider));

        $notifier = new class implements RegistrationNotifier, PasswordResetNotifier { public function isAvailable(): bool { return false; } public function send(string $email, string $token, string $expiresAt): void {} };
        $kernel = (new AuthenticationKernelFactory($this->pdo, $notifier, $notifier))->create();
        $sessions = new SessionService($this->pdo);
        $headers = function (string $user) use ($sessions, $organisation): array { $session = $sessions->rotate($user); return ['Cookie' => 'architex_session=' . $session->token, 'X-CSRF-Token' => $session->csrfToken, 'X-Organisation-Id' => $organisation]; };
        $get = fn(string $user, string $path) => $kernel->handle(Request::json('GET', $path, $headers($user)));

        $routes = ['/api/v1/projects/' . $project, '/api/v1/projects/' . $project . '/document-readiness', '/api/v1/projects/' . $project . '/operating-snapshot'];
        foreach ($routes as $route) {
            self::assertSame(200, $get($assigned, $route)->status(), $route . ' assigned');
            self::assertSame(200, $get($owner, $route)->status(), $route . ' owner');
            self::assertSame(404, $get($outsider, $route)->status(), $route . ' outsider');
        }
        self::assertSame(404, $get($outsider, '/api/v1/files/' . $file)->status());
        // The team roster stays manager-only (owner/admin/creator), as before.
        self::assertSame(200, $get($creator, '/api/v1/projects/' . $project . '/team')->status());
        self::assertSame(404, $get($outsider, '/api/v1/projects/' . $project . '/team')->status());
        self::assertSame(404, $kernel->handle(Request::json('POST', '/api/v1/projects/' . $project . '/files', $headers($outsider)))->status());
        self::assertSame(403, $get($outsider, '/api/v1/wingman/bootstrap?route=projects&projectId=' . $project)->status());
        self::assertSame(200, $get($assigned, '/api/v1/wingman/bootstrap?route=projects&projectId=' . $project)->status());
        $listed = $get($outsider, '/api/v1/projects')->json()['data'];
        self::assertSame([], $listed);
        self::assertCount(1, $get($assigned, '/api/v1/projects')->json()['data']);

        $forms = new FormService($this->pdo);
        try {
            $forms->listDrafts($organisation, $outsider, $project);
            self::fail('An unassigned member must not list project forms.');
        } catch (FormException $exception) {
            self::assertSame('form_project_not_found', $exception->reason);
        }

        // Removal from the team takes effect on the very next request; nothing is cached.
        $this->pdo->prepare("UPDATE project_team_members SET status='removed' WHERE id=UNHEX(:id)")->execute(['id' => $teamRow]);
        self::assertFalse($policy->allows($organisation, $project, $assigned));
        foreach ($routes as $route) self::assertSame(404, $get($assigned, $route)->status(), $route . ' removed');
        self::assertSame(404, $get($assigned, '/api/v1/files/' . $file)->status());
        self::assertSame(403, $get($assigned, '/api/v1/wingman/bootstrap?route=projects&projectId=' . $project)->status());
        self::assertSame(200, $get($creator, '/api/v1/projects/' . $project)->status());
    }

    private function member(string $organisation, string $slug, string $role): string
    {
        $user = Identifier::generate();
        $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:email,'hash','active',UTC_TIMESTAMP(6))")->execute(['id' => $user, 'email' => $slug . '@example.test']);
        $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:u),:role,'active')")->execute(['id' => Identifier::generate(), 'o' => $organisation, 'u' => $user, 'role' => $role]);
        return $user;
    }
}
