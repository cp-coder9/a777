<?php

declare(strict_types=1);

namespace Architex\Tests\Integration\Http;

use Architex\Http\AuthenticationKernelFactory;
use Architex\Http\Request;
use Architex\Platform\Authorization\RoleToolMatrix;
use Architex\Platform\Identity\Identifier;
use Architex\Platform\Identity\PasswordResetNotifier;
use Architex\Platform\Identity\RegistrationNotifier;
use Architex\Platform\Identity\SessionService;
use Architex\Tests\Support\MariaDbTestCase;

final class RoleToolAccessHttpTest extends MariaDbTestCase
{
    public function testSavedProfileNarrowsToolboxWorkspacesAndDashboard(): void
    {
        $notifier = new class implements RegistrationNotifier, PasswordResetNotifier { public function isAvailable(): bool { return false; } public function send(string $email, string $token, string $expiresAt): void {} };
        $kernel = (new AuthenticationKernelFactory($this->pdo, $notifier, $notifier))->create();
        [$orgSupplier, $supplier] = $this->seedOwner('role-supplier', 'supplier');
        [$orgEngineer, $engineer] = $this->seedOwner('role-engineer', 'engineer');
        $sessions = new SessionService($this->pdo);
        $s = $sessions->rotate($supplier);
        $e = $sessions->rotate($engineer);
        $sh = ['Cookie' => 'architex_session=' . $s->token, 'X-Organisation-Id' => $orgSupplier, 'X-CSRF-Token' => $s->csrfToken];
        $eh = ['Cookie' => 'architex_session=' . $e->token, 'X-Organisation-Id' => $orgEngineer, 'X-CSRF-Token' => $e->csrfToken];

        $supplierTools = array_column($kernel->handle(Request::json('GET', '/api/v1/toolbox/definitions', $sh))->json()['data'], 'id');
        sort($supplierTools);
        $expected = RoleToolMatrix::toolbox('supplier', false);
        sort($expected);
        self::assertSame($expected, $supplierTools);
        self::assertNotContains('beam_quick_check', $supplierTools);
        self::assertContains('beam_quick_check', array_column($kernel->handle(Request::json('GET', '/api/v1/toolbox/definitions', $eh))->json()['data'], 'id'));

        $denied = $kernel->handle(Request::json('POST', '/api/v1/toolbox/runs', $sh + ['Content-Type' => 'application/json'], json_encode(['toolId' => 'beam_quick_check', 'input' => new \stdClass(), 'assignment' => ['mode' => 'standalone']], JSON_THROW_ON_ERROR)));
        self::assertSame(403, $denied->status());
        self::assertSame('tool_not_assigned_to_role', $denied->json()['error']['code']);

        $platform = $kernel->handle(Request::json('POST', '/api/v1/toolbox/runs', $eh + ['Content-Type' => 'application/json'], json_encode(['toolId' => 'user_verification_console', 'input' => new \stdClass(), 'assignment' => ['mode' => 'standalone']], JSON_THROW_ON_ERROR)));
        self::assertSame(403, $platform->status());

        $workspaces = array_column($kernel->handle(Request::json('GET', '/api/v1/tools', $sh))->json()['data'], null, 'id');
        self::assertTrue($workspaces['supplier_catalog']['access']['read']);
        self::assertFalse($workspaces['engineering_calc']['access']['read']);

        $dash = $kernel->handle(Request::json('GET', '/api/v1/role-dashboard', $sh));
        self::assertSame(200, $dash->status(), $dash->body());
        $d = $dash->json()['data'];
        self::assertSame('supplier', $d['profileRole']);
        self::assertSame('Supplier', $d['label']);
        self::assertSame(RoleToolMatrix::toolbox('supplier', false), $d['toolbox']);
        self::assertSame(['projects', 'payments', 'inbox', 'toolRuns'], array_column($d['kpis'], 'key'));
        self::assertNotEmpty($d['counterparts']);
        $engineerDash = $kernel->handle(Request::json('GET', '/api/v1/role-dashboard', $eh))->json()['data'];
        self::assertNotSame($d['toolbox'], $engineerDash['toolbox']);
    }

    public function testAdministratorProfilesCannotBeChosenAtSignUp(): void
    {
        $notifier = new class implements RegistrationNotifier, PasswordResetNotifier { public function isAvailable(): bool { return false; } public function send(string $email, string $token, string $expiresAt): void {} };
        $kernel = (new AuthenticationKernelFactory($this->pdo, $notifier, $notifier))->create();
        $body = ['email' => 'pa-signup@example.test', 'password' => 'Correct-Horse-Battery-9', 'organisationName' => 'PA signup', 'fullName' => 'Pa Signup', 'roleKey' => 'platform_admin', 'acceptTerms' => true, 'acceptPrivacy' => true, 'popiaConsent' => true];
        $response = $kernel->handle(Request::json('POST', '/api/v1/registrations', ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR)));
        self::assertGreaterThanOrEqual(400, $response->status());
        self::assertLessThan(500, $response->status());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM registration_profiles WHERE role_key='platform_admin'")->fetchColumn());
    }

    /** @return array{string,string} */
    private function seedOwner(string $slug, string $role): array
    {
        $org = Identifier::generate();
        $user = Identifier::generate();
        $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:email,'hash','active',UTC_TIMESTAMP(6))")->execute(['id' => $user, 'email' => $slug . '@example.test']);
        $this->pdo->prepare("INSERT INTO organisations(id,name,slug,status) VALUES(UNHEX(:id),:name,:slug,'active')")->execute(['id' => $org, 'name' => $slug, 'slug' => $slug]);
        $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:u),'owner','active')")->execute(['id' => Identifier::generate(), 'o' => $org, 'u' => $user]);
        $this->pdo->prepare("INSERT INTO registration_profiles(id,user_id,organisation_id,full_name,role_key,profile) VALUES(UNHEX(:id),UNHEX(:u),UNHEX(:o),:n,:r,'{}')")->execute(['id' => Identifier::generate(), 'u' => $user, 'o' => $org, 'n' => $slug, 'r' => $role]);
        return [$org, $user];
    }
}
