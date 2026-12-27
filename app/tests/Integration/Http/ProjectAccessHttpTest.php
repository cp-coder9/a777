<?php

declare(strict_types=1);

namespace Architex\Tests\Integration\Http;

use Architex\Http\AuthenticationKernelFactory;
use Architex\Http\Request;
use Architex\Platform\Identity\Identifier;
use Architex\Platform\Identity\PasswordResetNotifier;
use Architex\Platform\Identity\RegistrationNotifier;
use Architex\Platform\Identity\SessionService;
use Architex\Tests\Support\MariaDbTestCase;

/**
 * Module 1 acceptance: ARC-1 (platform roles), ARC-2 (project access), ARC-3 (independent verification),
 * driven end to end through the real HTTP kernel.
 */
final class ProjectAccessHttpTest extends MariaDbTestCase
{
    private const PROJECT = ['clientName'=>'Synthetic client','municipality'=>'Test municipality','propertyReference'=>'Synthetic erf','propertyUse'=>'Residential','landUseNotes'=>'Synthetic only','leadProfessionalRole'=>'architect'];

    public function testProjectsArePrivateToTheirTeamAndPlatformAuthorityIsSeparateFromTenantRoles(): void
    {
        $notifier = new class implements RegistrationNotifier, PasswordResetNotifier { public function isAvailable(): bool { return false; } public function send(string $email, string $token, string $expiresAt): void {} };
        $kernel = (new AuthenticationKernelFactory($this->pdo, $notifier, $notifier))->create();
        $sessions = new SessionService($this->pdo);

        $org = $this->organisation('Access firm');
        $users = []; $h = [];
        foreach (['owner','admin','memberA','memberB','viewer'] as $who) {
            $role = match ($who) { 'memberA','memberB' => 'member', default => $who };
            $users[$who] = $this->user($org, $who.'-'.substr($org, 0, 6).'@example.test', $role);
            $s = $sessions->rotate($users[$who]);
            $h[$who] = ['Cookie'=>'architex_session='.$s->token,'X-Organisation-Id'=>$org,'X-CSRF-Token'=>$s->csrfToken];
        }
        $verifierOrg = $this->organisation('Independent verifier');
        $verifier = $this->user($verifierOrg, 'verifier-'.substr($verifierOrg, 0, 6).'@example.test', 'member');
        $vs = $sessions->rotate($verifier);
        $hv = ['Cookie'=>'architex_session='.$vs->token,'X-Organisation-Id'=>$verifierOrg,'X-CSRF-Token'=>$vs->csrfToken];

        // ARC-1: tenant owner has no platform authority.
        $session = $kernel->handle(Request::json('GET', '/api/v1/session', $h['owner']));
        self::assertSame(200, $session->status(), $session->body());
        self::assertSame([], $session->json()['data']['platformRoles']);
        self::assertContains('members.manage', $session->json()['data']['memberships'][0]['permissions']);
        $h['owner']['X-CSRF-Token'] = $session->json()['data']['csrfToken'];
        $this->grantPlatformRole($verifier, 'trust_verifier');
        $verifierSession = $kernel->handle(Request::json('GET', '/api/v1/session', $hv));
        self::assertSame(['trust_verifier'], $verifierSession->json()['data']['platformRoles']);
        $hv['X-CSRF-Token'] = $verifierSession->json()['data']['csrfToken'];

        $p1 = $this->createProject($kernel, $h['owner'], 'ACC-1');
        $p2 = $this->createProject($kernel, $h['memberA'], 'ACC-2');

        // Owner and admin see every project; the creator sees their own; others see none.
        self::assertEqualsCanonicalizing([$p1, $p2], $this->listed($kernel, $h['owner']));
        self::assertEqualsCanonicalizing([$p1, $p2], $this->listed($kernel, $h['admin']));
        self::assertSame([$p2], $this->listed($kernel, $h['memberA']));
        self::assertSame([], $this->listed($kernel, $h['memberB']));
        self::assertSame([], $this->listed($kernel, $h['viewer']));

        // Every way into P1 is closed for member B: path, child workspace, query, JSON body.
        foreach ([
            Request::json('GET', '/api/v1/projects/'.$p1, $h['memberB']),
            Request::json('GET', '/api/v1/projects/'.$p1.'/site-execution-workspace', $h['memberB']),
            Request::json('GET', '/api/v1/documents?projectId='.$p1, $h['memberB']),
            Request::json('GET', '/api/v1/meetings?projectId='.$p1, $h['memberB']),
            $this->post('/api/v1/meetings', $h['memberB'], $this->meeting($p1, 'Not on team')),
        ] as $request) {
            $response = $kernel->handle($request);
            self::assertSame(404, $response->status(), $request->method().' '.$request->path().' '.$response->body());
            self::assertSame('project_not_found', $response->json()['error']['code']);
        }

        // A child record id (meeting) of P1 is closed too, and org-wide lists drop P1 items.
        $meeting = $kernel->handle($this->post('/api/v1/meetings', $h['owner'], $this->meeting($p1, 'Owner meeting')));
        self::assertSame(201, $meeting->status(), $meeting->body());
        $meetingId = $meeting->json()['data']['id'];
        self::assertSame(404, $kernel->handle(Request::json('GET', '/api/v1/meetings/'.$meetingId, $h['memberB']))->status());
        self::assertSame(200, $kernel->handle(Request::json('GET', '/api/v1/meetings/'.$meetingId, $h['admin']))->status());
        self::assertContains($meetingId, array_column($kernel->handle(Request::json('GET', '/api/v1/meetings', $h['owner']))->json()['data'], 'id'));
        $orgWide = $kernel->handle(Request::json('GET', '/api/v1/meetings', $h['memberB']));
        self::assertSame(200, $orgWide->status(), $orgWide->body());
        self::assertNotContains($meetingId, array_column($orgWide->json()['data'], 'id'));

        // ARC-3: member B becomes a verified professional only through an independent verifier.
        $submitted = $kernel->handle($this->post('/api/v1/verifications', $h['memberB'], ['kind'=>'professional_registration','grade'=>'self_declared','registrationBody'=>'SACAP','registrationNumber'=>'SYNTHETIC-ACC-1','purpose'=>'Synthetic access test','consentGiven'=>true,'retentionUntil'=>'2099-01-01']));
        self::assertSame(201, $submitted->status(), $submitted->body());
        $verificationId = $submitted->json()['data']['id'];
        $review = ['decision'=>'manually_reviewed','note'=>'Synthetic register lookup.','humanConfirmed'=>true];
        self::assertSame(403, $kernel->handle($this->post('/api/v1/verifications/'.$verificationId.'/review', $h['owner'], $review))->status());
        self::assertSame(403, $kernel->handle($this->post('/api/v1/verifications/'.$verificationId.'/review', $h['admin'], $review))->status());
        // A tenant owner without the platform trust_verifier role is refused the queue with 403, never a 500.
        $ownerQueue = $kernel->handle(Request::json('GET', '/api/v1/verification-review-queue', $h['owner']));
        self::assertSame(403, $ownerQueue->status(), $ownerQueue->body());
        self::assertSame('review_permission_denied', $ownerQueue->json()['error']['code']);
        $reviewed = $kernel->handle($this->post('/api/v1/verifications/'.$verificationId.'/review', $hv, $review));
        self::assertSame(200, $reviewed->status(), $reviewed->body());

        // Invite, accept: B now sees P1. Remove: B loses it on the very next request.
        $invite = $kernel->handle($this->post('/api/v1/projects/'.$p1.'/team', $h['owner'], ['candidateId'=>$users['memberB'],'discipline'=>'architect','roleLabel'=>'Project architect']));
        self::assertSame(201, $invite->status(), $invite->body());
        $teamMemberId = $invite->json()['data']['id'];
        self::assertSame(404, $kernel->handle(Request::json('GET', '/api/v1/projects/'.$p1, $h['memberB']))->status(), 'An invitation alone grants nothing.');
        $accepted = $kernel->handle($this->post('/api/v1/team-invitations/'.$teamMemberId.'/accept', $h['memberB'], []));
        self::assertSame(200, $accepted->status(), $accepted->body());
        self::assertSame(200, $kernel->handle(Request::json('GET', '/api/v1/projects/'.$p1, $h['memberB']))->status());
        self::assertSame([$p1], $this->listed($kernel, $h['memberB']));
        self::assertContains($meetingId, array_column($kernel->handle(Request::json('GET', '/api/v1/meetings', $h['memberB']))->json()['data'], 'id'));

        $removed = $kernel->handle(Request::json('DELETE', '/api/v1/projects/'.$p1.'/team/'.$teamMemberId, $h['owner'] + ['Content-Type'=>'application/json'], json_encode(['reason'=>'Synthetic removal'], JSON_THROW_ON_ERROR)));
        self::assertSame(200, $removed->status(), $removed->body());
        self::assertSame(404, $kernel->handle(Request::json('GET', '/api/v1/projects/'.$p1, $h['memberB']))->status());
        self::assertSame([], $this->listed($kernel, $h['memberB']));

        // Another organisation never sees either project.
        self::assertSame(404, $kernel->handle(Request::json('GET', '/api/v1/projects/'.$p1, $hv))->status());
    }

    private function organisation(string $name): string
    {
        $id = Identifier::generate();
        $this->pdo->prepare("INSERT INTO organisations(id,name,slug,status) VALUES(UNHEX(:id),:n,:s,'active')")->execute(['id'=>$id,'n'=>$name,'s'=>'acc-'.substr($id, 0, 10)]);
        return $id;
    }

    private function user(string $org, string $email, string $role): string
    {
        $id = Identifier::generate();
        $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:e,'test-fixture-not-a-login','active',UTC_TIMESTAMP(6))")->execute(['id'=>$id,'e'=>$email]);
        $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:u),:r,'active')")->execute(['id'=>Identifier::generate(),'o'=>$org,'u'=>$id,'r'=>$role]);
        return $id;
    }

    /** @param array<string,string> $headers */
    private function createProject(\Architex\Http\Kernel $kernel, array $headers, string $code): string
    {
        $response = $kernel->handle($this->post('/api/v1/projects', $headers, self::PROJECT + ['projectCode'=>$code,'projectName'=>'Synthetic '.$code]));
        self::assertSame(201, $response->status(), $response->body());
        return strtolower($response->json()['data']['projectId']);
    }

    /** @param array<string,string> $headers @return list<string> */
    private function listed(\Architex\Http\Kernel $kernel, array $headers): array
    {
        $response = $kernel->handle(Request::json('GET', '/api/v1/projects', $headers));
        self::assertSame(200, $response->status(), $response->body());
        return array_values(array_map('strtolower', array_column($response->json()['data'], 'id')));
    }

    /** @return array<string,mixed> */
    private function meeting(string $projectId, string $title): array
    {
        return ['projectId'=>$projectId,'title'=>$title,'meetingType'=>'design_coordination','phase'=>'appointment','startsAt'=>'2030-08-28 09:00:00','durationMinutes'=>45,'agenda'=>[['title'=>'Review','owner'=>'Chair','minutes'=>45]],'attendees'=>[['identity'=>'chair@example.test','role'=>'chair']],'policy'=>['recordingRequested'=>false,'transcriptionRequested'=>false,'consentRequired'=>true,'retentionDays'=>90,'confidentiality'=>'project_confidential']];
    }

    /** @param array<string,string> $headers @param array<string,mixed> $body */
    private function post(string $path, array $headers, array $body): Request
    {
        return Request::json('POST', $path, $headers + ['Content-Type'=>'application/json'], json_encode($body === [] ? (object)[] : $body, JSON_THROW_ON_ERROR));
    }
}
