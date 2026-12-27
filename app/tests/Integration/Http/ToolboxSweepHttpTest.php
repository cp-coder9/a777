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
 * Tools module (missed in the first audit): every tool the toolbox lists is run through the real HTTP
 * kernel with input built from its own inputSchema, saved against a project, found in the saved run history (there is no single-run GET route; the front end reads the list), exported and
 * each export downloaded and checked against its stored hash. Tools whose schema needs a governed source
 * (fees, compliance, engineering rule versions) are listed and must answer with a clean 4xx, never a 500.
 * A JSON report of every tool's result is written to ARCHITEX_TOOL_SWEEP_REPORT when set.
 */
final class ToolboxSweepHttpTest extends MariaDbTestCase
{
    public function testEveryListedToolRunsSavesExportsAndNeverServerErrors(): void
    {
        $notifier = new class implements RegistrationNotifier, PasswordResetNotifier { public function isAvailable(): bool { return false; } public function send(string $email, string $token, string $expiresAt): void {} };
        $kernel = (new AuthenticationKernelFactory($this->pdo, $notifier, $notifier))->create();
        $org = Identifier::generate(); $owner = Identifier::generate();
        $this->pdo->prepare("INSERT INTO organisations(id,name,slug,status) VALUES(UNHEX(:id),'Tool sweep firm',:s,'active')")->execute(['id'=>$org,'s'=>'sweep-'.substr($org,0,10)]);
        $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:e,'test-fixture-not-a-login','active',UTC_TIMESTAMP(6))")->execute(['id'=>$owner,'e'=>'sweep-'.substr($org,0,8).'@example.test']);
        $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:u),'owner','active')")->execute(['id'=>Identifier::generate(),'o'=>$org,'u'=>$owner]);
        $s = (new SessionService($this->pdo))->rotate($owner);
        $h = ['Cookie'=>'architex_session='.$s->token,'X-Organisation-Id'=>$org,'X-CSRF-Token'=>$s->csrfToken];
        $project = $kernel->handle($this->post('/api/v1/projects', $h, ['projectCode'=>'SWEEP-1','projectName'=>'Tool sweep','clientName'=>'Synthetic','municipality'=>'Synthetic','propertyReference'=>'Synthetic','propertyUse'=>'Residential','landUseNotes'=>'Synthetic','leadProfessionalRole'=>'architect']));
        self::assertSame(201, $project->status(), $project->body());
        $projectId = (string)$project->json()["data"]["projectId"];

        $definitions = $kernel->handle(Request::json('GET', '/api/v1/toolbox/definitions', $h));
        self::assertSame(200, $definitions->status(), $definitions->body());
        $tools = $definitions->json()['data'];
        self::assertGreaterThan(30, count($tools));
        $catalogue = $kernel->handle(Request::json('GET', '/api/v1/tools', $h));
        self::assertSame(200, $catalogue->status(), $catalogue->body());

        $report = [];
        $serverErrors = [];
        foreach ($tools as $tool) {
            $id = (string)$tool['id'];
            $input = [];
            $generic = true;
            foreach ((array)($tool['inputSchema'] ?? []) as $field => $type) {
                $value = $this->sample((string)$field, (string)$type);
                if ($value === null) { $generic = false; continue; }
                $input[$field] = $value;
            }
            $run = $kernel->handle($this->post('/api/v1/toolbox/runs', $h, ['toolId'=>$id,'input'=>$input,'assignment'=>['mode'=>'internal_project','projectId'=>$projectId],'issueImmediately'=>false]));
            $row = ['tool'=>$id,'name'=>$tool['name'] ?? '','status'=>$run->status()];
            if ($run->status() >= 500) $serverErrors[] = $id.': '.$run->body();
            if ($run->status() === 200 || $run->status() === 201) {
                $runId = $run->json()['data']['id'];
                $history = $kernel->handle(Request::json('GET', '/api/v1/toolbox/runs?limit=100', $h));
                self::assertSame(200, $history->status(), $id.' history: '.$history->body());
                $savedIds = array_map(static fn (array $r): string => (string)($r['id'] ?? ''), $history->json()['data']);
                self::assertContains((string)$runId, $savedIds, $id.' run not found in saved history');
                $exports = $kernel->handle(Request::json('GET', '/api/v1/toolbox/runs/'.$runId.'/exports', $h));
                self::assertSame(200, $exports->status(), $id.' exports: '.$exports->body());
                $row['exports'] = [];
                foreach ($exports->json()['data'] as $export) {
                    $download = $kernel->handle(Request::json('GET', '/api/v1/toolbox/exports/'.$export['id'], $h));
                    self::assertSame(200, $download->status(), $id.' download '.$export['mime_type']);
                    self::assertSame($export['sha256'], hash('sha256', $download->body()), $id.' '.$export['mime_type'].' hash');
                    self::assertGreaterThan(0, strlen($download->body()));
                    $row['exports'][] = $export['mime_type'];
                }
                $row['savedInHistory'] = true;
            } else {
                $row['error'] = $run->json()['error']['code'] ?? substr($run->body(), 0, 120);
                $row['needsGovernedInput'] = !$generic;
                $expectedRule = self::REAL_MODULE_PRECONDITIONS[$id] ?? null;
                if ($expectedRule !== null) {
                    // Wired tools act on real module records; synthetic input must be refused with this exact rule, never a 5xx or another error.
                    self::assertSame(422, $run->status(), $id.': '.$run->body());
                    self::assertStringStartsWith($expectedRule, (string)$row['error'], $id.' rejected for an unexpected reason');
                    $row['needsGovernedInput'] = true;
                    $row['realModulePrecondition'] = $expectedRule;
                }
            }
            $report[] = $row;
        }
        $path = getenv('ARCHITEX_TOOL_SWEEP_REPORT');
        if (is_string($path) && $path !== '') file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        self::assertSame([], $serverErrors, 'No tool may answer with a server error.');
        $generic = array_filter($report, static fn (array $r): bool => !isset($r['needsGovernedInput']) || $r['needsGovernedInput'] === false);
        $failedGeneric = array_values(array_filter($generic, static fn (array $r): bool => !in_array($r['status'], [200, 201], true)));
        self::assertSame([], $failedGeneric, 'Every tool with a plain input schema must run with valid input.');
    }

    /**
     * Tools wired into real modules (rounds 7 to 10) refuse synthetic input until the real record they act on exists.
     * Each is run end to end with real records in its own test (Toolbox, SupplierProcurement, Freelancer and Agent tests)
     * and in the browser check; here the sweep only proves the refusal is the expected business rule.
     * @var array<string,string>
     */
    private const REAL_MODULE_PRECONDITIONS = [
        'drawing_register' => 'document_issue_purpose_unrecognised',
        'doc_control_issue' => 'transmittal_document_not_approved',
        'cpd_standalone' => 'cpd_date_in_future',
        'payment_dashboard' => 'payment_claim_not_found',
        'material_procurement' => 'material_documents_required',
        'payment_claim_builder' => 'commercial_baseline_required_for_claim',
        'shop_drawing_submission' => 'shop_drawing_submission_type_invalid',
        'package_scope_viewer' => 'procurement_package_not_found',
        'snag_evidence_upload' => 'site_snag_not_found',
        'catalogue_manager' => 'supplier_profile_not_found',
        'quote_response' => 'supplier_profile_not_found',
        'delivery_note' => 'delivery_po_not_found',
        'freelancer_timesheet' => 'freelancer_engagement_not_linked_to_project', // sweep runs inside a project: only an engagement linked to it may be used
        'deliverable_submission' => 'freelancer_engagement_not_linked_to_project',
    ];

    private function sample(string $field, string $type): mixed
    {
        // rfi_response answers a real open RFI; rfi_generator runs earlier in the sweep with reference 'Synthetic reference'.
        if ($field === 'rfiReference') return 'Synthetic reference';
        // Masonry refuses a brick or block over 1 m: use a real 222 x 73 mm brick.
        if ($field === 'unitLengthM') return 0.222;
        if ($field === 'unitHeightM') return 0.073;
        if ($type === 'enum') return match ($field) { 'discipline' => 'architectural', 'priority' => 'medium', default => null };
        return match ($type) {
            'string' => 'Synthetic '.$field,
            'optional_string' => 'Synthetic '.$field,
            'text' => 'Synthetic '.$field.' for the tool sweep.',
            'lines' => ['Synthetic line one', 'Synthetic line two'],
            'date' => gmdate('Y-m-d', time() + 86400 * (str_contains(strtolower($field), 'start') || str_contains(strtolower($field), 'from') ? 1 : 10)),
            'money' => 12500.5,
            'percentage' => 12.5,
            'positive_number' => 8,
            'non_negative_number' => 4,
            'integer' => 3,
            'boolean' => true,
            default => null,
        };
    }

    /** @param array<string,string> $headers @param array<string,mixed> $body */
    private function post(string $path, array $headers, array $body): Request
    {
        return Request::json('POST', $path, $headers + ['Content-Type'=>'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }
}
