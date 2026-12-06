<?php

declare(strict_types=1);

namespace Architex\Tests\Integration\CPD;

use Architex\Infrastructure\AI\WingmanModel;
use Architex\Platform\CPD\CPDAssessmentException;
use Architex\Platform\Authorization\PlatformAuthority;
use Architex\Platform\Authorization\PlatformAuthorityException;
use Architex\Platform\CPD\CPDAssessmentService;
use Architex\Platform\Identity\Identifier;
use Architex\Tests\Support\MariaDbTestCase;

final class CPDGovernanceServiceTest extends MariaDbTestCase
{
    public function testParticipationRolesDriveSeparateServerSideCapabilities(): void
    {
        [$organisation, $users] = $this->tenantWithRoles();
        $service = new CPDAssessmentService($this->pdo);
        $authority = new PlatformAuthority($this->pdo);

        foreach (['learner','content_creator','cpd_reviewer','accreditation_partner'] as $participationRole) {
            $this->saveLearnerProfile($service, $organisation, $users[$participationRole], $participationRole);
        }
        // ARC-1: a tenant owner cannot make themselves platform admin.
        $this->expectReason('cpd_platform_role_forbidden', fn() => $service->saveProfile($organisation, $users['tenant_owner'], 'owner', $this->profile('platform_admin')));
        $service->saveProfile($organisation, $users['tenant_owner'], 'owner', $this->profile('tenant_admin'));

        foreach (['content_creator','cpd_reviewer'] as $participationRole) {
            $assigned = $service->assignParticipationRole(
                $organisation,
                $users['tenant_owner'],
                'owner',
                $users[$participationRole],
                ['participationRole'=>$participationRole,'reason'=>'Verified CPD responsibility.','humanConfirmed'=>true],
            );
            self::assertSame($participationRole, $assigned['participationRole']);
        }
        // ARC-1: accreditation partners and platform admins are not tenant-assignable.
        foreach (['accreditation_partner','platform_admin'] as $platformRole) {
            $this->expectReason('cpd_platform_role_forbidden', fn() => $service->assignParticipationRole(
                $organisation, $users['tenant_owner'], 'owner', $users['accreditation_partner'],
                ['participationRole'=>$platformRole,'reason'=>'Tenant attempt.','humanConfirmed'=>true],
            ));
        }
        $this->expectPlatformReason('platform_authority_grant_forbidden', fn() => $authority->grant($users['tenant_owner'], $users['accreditation_partner'], 'cpd_accreditor', 'SACAP', null, 'Tenant attempt.'));
        $authority->bootstrapFirstGovernor($users['governor'], 'Platform operator bootstrap.');
        $this->expectPlatformReason('platform_governor_already_exists', fn() => $authority->bootstrapFirstGovernor($users['tenant_owner'], 'Second bootstrap.'));
        $this->expectPlatformReason('platform_authority_scope_required', fn() => $authority->grant($users['governor'], $users['accreditation_partner'], 'cpd_accreditor', null, null, 'Unscoped partner.'));
        $grant = $authority->grant($users['governor'], $users['accreditation_partner'], 'cpd_accreditor', 'SACAP', $organisation, 'SACAP accreditation partner for this tenant.');

        $expected = [
            'learner' => ['learner', ['canLearn'=>true,'canCreateContent'=>false,'canReviewAssessments'=>false,'canDecideAccreditation'=>false,'canPublishCourses'=>false,'canManageCommercial'=>false]],
            'content_creator' => ['content_creator', ['canLearn'=>true,'canCreateContent'=>true,'canReviewAssessments'=>false,'canDecideAccreditation'=>false,'canPublishCourses'=>false,'canManageCommercial'=>false]],
            'cpd_reviewer' => ['cpd_reviewer', ['canLearn'=>true,'canCreateContent'=>false,'canReviewAssessments'=>true,'canDecideAccreditation'=>false,'canPublishCourses'=>false,'canManageCommercial'=>false]],
            'accreditation_partner' => ['learner', ['canLearn'=>true,'canCreateContent'=>false,'canReviewAssessments'=>false,'canDecideAccreditation'=>true,'canPublishCourses'=>true,'canManageCommercial'=>false]],
            'tenant_owner' => ['tenant_admin', ['canLearn'=>true,'canCreateContent'=>true,'canReviewAssessments'=>true,'canDecideAccreditation'=>false,'canPublishCourses'=>false,'canManageCommercial'=>true]],
        ];
        foreach ($expected as $user => [$participationRole, $capabilities]) {
            $workspace = $service->workspace($organisation, $users[$user], $user === 'tenant_owner' ? 'owner' : 'member');
            self::assertSame($participationRole, $workspace['participationRole'], $user);
            foreach ($capabilities as $capability => $allowed) self::assertSame($allowed, $workspace['capabilities'][$capability], $user . ':' . $capability);
        }
        self::assertSame(['SACAP'], $service->workspace($organisation, $users['accreditation_partner'], 'member')['platformAuthority']['accreditationBodies']);
        self::assertFalse($service->workspace($organisation, $users['tenant_owner'], 'owner')['platformAuthority']['platformGovernor']);

        $this->expectReason('cpd_content_create_forbidden', fn() => $service->createContent(
            $organisation,
            $users['learner'],
            'member',
            $this->content(),
        ));
        $content = $service->createContent($organisation, $users['content_creator'], 'member', $this->content());
        $assessment = $service->createAssessmentDraft($organisation, $users['content_creator'], 'member', $content['id'], $this->assessment());
        $this->expectReason('cpd_assessment_review_forbidden', fn() => $service->reviewAssessment(
            $organisation,
            $users['content_creator'],
            'member',
            $assessment['id'],
            ['decision'=>'approved_for_accreditation','reason'=>'Not a reviewer.','humanConfirmed'=>true],
        ));
        $reviewed = $service->reviewAssessment($organisation, $users['cpd_reviewer'], 'member', $assessment['id'], [
            'decision'=>'approved_for_accreditation','reason'=>'Every item checked against the source.','humanConfirmed'=>true,
        ]);
        self::assertSame('approved_for_accreditation', $reviewed['status']);

        $application = $service->createAccreditationApplication($organisation, $users['content_creator'], 'member', $assessment['id'], [
            'professionalBody'=>'SACAP','connectorMode'=>'document_export','requestedCategory'=>'category_1',
            'requestedCredits'=>'0.1','providerName'=>'CPD Partner','humanConfirmed'=>true,
        ]);
        foreach ([['cpd_reviewer','member'],['tenant_owner','owner']] as [$user, $role]) {
            $this->expectReason('cpd_accreditation_decision_forbidden', fn() => $service->decideAccreditation(
                $organisation,
                $users[$user],
                $role,
                $application['id'],
                $this->accreditationDecision(),
            ));
        }
        $approved = $service->decideAccreditation($organisation, $users['accreditation_partner'], 'member', $application['id'], $this->accreditationDecision());
        self::assertSame('accredited', $approved['status']);
        $publish = ['priceCents'=>0,'currency'=>'ZAR','commercialModel'=>'free_funnel','humanConfirmed'=>true];
        $this->expectReason('cpd_course_publish_forbidden', fn() => $service->publishCourse($organisation, $users['tenant_owner'], 'owner', $application['id'], $publish));

        // Out of scope: an ECSA application is not the SACAP partner's to decide.
        $ecsa = $service->createAccreditationApplication($organisation, $users['content_creator'], 'member', $assessment['id'], [
            'professionalBody'=>'ECSA','connectorMode'=>'document_export','requestedCategory'=>'engineering_category_1_developmental_activity',
            'requestedCredits'=>'0.1','providerName'=>'CPD Partner','humanConfirmed'=>true,
        ]);
        $this->expectReason('cpd_accreditation_decision_forbidden', fn() => $service->decideAccreditation($organisation, $users['accreditation_partner'], 'member', $ecsa['id'], $this->accreditationDecision()));

        // Revocation is immediate.
        $this->expectPlatformReason('platform_authority_revoke_forbidden', fn() => $authority->revoke($users['tenant_owner'], $grant, 'Tenant attempt.'));
        $authority->revoke($users['governor'], $grant, 'Partnership ended.');
        $this->expectReason('cpd_course_publish_forbidden', fn() => $service->publishCourse($organisation, $users['accreditation_partner'], 'member', $application['id'], $publish));
        self::assertFalse($service->workspace($organisation, $users['accreditation_partner'], 'member')['capabilities']['canDecideAccreditation']);
    }

    public function testAccreditorGrantScopedToAnotherOrganisationConfersNothingHere(): void
    {
        [$organisation, $users] = $this->tenantWithRoles();
        $authority = new PlatformAuthority($this->pdo);
        $authority->bootstrapFirstGovernor($users['governor'], 'Platform operator bootstrap.');
        $other = Identifier::generate();
        $this->pdo->prepare("INSERT INTO organisations(id,name,slug,status) VALUES(UNHEX(:id),'Other CPD Org',:slug,'active')")->execute(['id'=>$other,'slug'=>'cpd-other-'.substr($other,0,8)]);
        $authority->grant($users['governor'], $users['accreditation_partner'], 'cpd_accreditor', 'SACAP', $other, 'Partner for the other tenant only.');
        self::assertFalse($authority->canAccredit($users['accreditation_partner'], 'SACAP', $organisation));
        self::assertTrue($authority->canAccredit($users['accreditation_partner'], 'SACAP', $other));
        self::assertTrue($authority->canAccredit($users['governor'], 'ECSA', $organisation));
        self::assertFalse($authority->isPlatformGovernor($users['tenant_owner']));
    }

    public function testLegacyStoredPlatformAdminProfileConfersNoPlatformAuthority(): void
    {
        [$organisation, $users] = $this->tenantWithRoles();
        $service = new CPDAssessmentService($this->pdo);
        $service->saveProfile($organisation, $users['learner'], 'member', $this->profile('learner'));
        $this->pdo->prepare("UPDATE cpd_professional_profiles SET participation_role='platform_admin' WHERE user_id=UNHEX(:u)")->execute(['u'=>$users['learner']]);
        $workspace = $service->workspace($organisation, $users['learner'], 'member');
        self::assertFalse($workspace['capabilities']['canDecideAccreditation']);
        self::assertFalse($workspace['capabilities']['canPublishCourses']);
        self::assertFalse($workspace['capabilities']['canManageCommercial']);
    }

    public function testNemotronDraftIsValidatedVersionedAndKeepsAnswerKeysOutOfLearnerWorkspace(): void
    {
        [$organisation, $users] = $this->tenantWithRoles();
        $model = new class implements WingmanModel {
            public function complete(array $messages, array $tools = []): array
            {
                return [
                    'content'=>json_encode([
                        'title'=>'Responsible AI knowledge check',
                        'passPercent'=>75,
                        'timeLimitMinutes'=>25,
                        'riskFlags'=>['Confirm statutory wording with the source owner.'],
                        'questions'=>[
                            [
                                'type'=>'single_choice','prompt'=>'Who retains professional responsibility?','points'=>1,
                                'options'=>[['text'=>'Registered professional','correct'=>true],['text'=>'AI provider','correct'=>false]],
                                'explanation'=>'Professional judgment remains human-owned.','learningOutcome'=>'Preserve professional accountability',
                                'sourceReference'=>'Transcript section 2','difficulty'=>'medium','modelAnswer'=>'Registered professional',
                            ],
                            [
                                'type'=>'text_review','prompt'=>'Explain the required review gate.','points'=>2,'options'=>[],
                                'explanation'=>'A human checks the exact output.','learningOutcome'=>'Apply review gates',
                                'sourceReference'=>'Transcript section 3','difficulty'=>'hard','modelAnswer'=>'Human review before formal action.',
                            ],
                        ],
                    ], JSON_THROW_ON_ERROR),
                    'toolCalls'=>[],'requestId'=>'nvidia-request-22','model'=>'nvidia/nemotron-3.5-lightning-30b-a3b',
                    'finishReason'=>'stop','usage'=>['input'=>321,'output'=>144],
                ];
            }
        };
        $service = new CPDAssessmentService($this->pdo, $model);
        $this->saveLearnerProfile($service, $organisation, $users['learner'], 'learner');
        $service->saveProfile($organisation, $users['tenant_owner'], 'owner', $this->profile('tenant_admin'));
        $this->saveLearnerProfile($service, $organisation, $users['content_creator'], 'content_creator');
        $service->assignParticipationRole($organisation, $users['tenant_owner'], 'owner', $users['content_creator'], [
            'participationRole'=>'content_creator','reason'=>'Approved lecturer.','humanConfirmed'=>true,
        ]);
        $content = $service->createContent($organisation, $users['content_creator'], 'member', $this->content());

        $draft = $service->generateAssessmentDraft($organisation, $users['content_creator'], 'member', $content['id'], [
            'questionCount'=>2,'attemptLimit'=>3,'humanConfirmed'=>true,
        ]);
        self::assertTrue($draft['generatedWithAi']);
        self::assertSame('nvidia/nemotron-3.5-lightning-30b-a3b', $draft['generationModel']);
        self::assertSame('nvidia-request-22', $draft['generationRequestId']);
        self::assertSame(25, $draft['timeLimitMinutes']);
        self::assertSame('Transcript section 2', $draft['questions'][0]['sourceReference']);
        self::assertSame('Professional judgment remains human-owned.', $draft['questions'][0]['rationale']);
        self::assertSame(1, $draft['version']);

        $revision = $service->createAssessmentDraft($organisation, $users['content_creator'], 'member', $content['id'], $this->assessment());
        self::assertSame(2, $revision['version']);
        self::assertSame($draft['id'], $revision['supersedesAssessmentId']);

        $learnerWorkspace = $service->workspace($organisation, $users['learner'], 'member');
        $question = $learnerWorkspace['assessments'][0]['questions'][0];
        self::assertArrayNotHasKey('modelAnswer', $question);
        self::assertArrayNotHasKey('rationale', $question);
        self::assertArrayNotHasKey('isCorrect', $question['options'][0]);
    }

    public function testAiGenerationFailsClosedWithoutAConfiguredModel(): void
    {
        [$organisation, $users] = $this->tenantWithRoles();
        $service = new CPDAssessmentService($this->pdo);
        $service->saveProfile($organisation, $users['tenant_owner'], 'owner', $this->profile('tenant_admin'));
        $content = $service->createContent($organisation, $users['tenant_owner'], 'owner', $this->content());
        $this->expectReason('cpd_ai_generation_integration_required', fn() => $service->generateAssessmentDraft(
            $organisation,
            $users['tenant_owner'],
            'owner',
            $content['id'],
            ['questionCount'=>5,'attemptLimit'=>3,'humanConfirmed'=>true],
        ));
    }

    /** @return array{string,array<string,string>} */
    private function tenantWithRoles(): array
    {
        $organisation=Identifier::generate();
        $this->pdo->prepare("INSERT INTO organisations(id,name,slug,status) VALUES(UNHEX(:id),'CPD Governance Org',:slug,'active')")->execute(['id'=>$organisation,'slug'=>'cpd-governance-'.substr($organisation,0,8)]);
        $users=[];
        foreach (['learner','content_creator','cpd_reviewer','accreditation_partner','tenant_owner','governor'] as $participationRole) {
            $user=Identifier::generate();$users[$participationRole]=$user;$membershipRole=$participationRole==='tenant_owner'?'owner':'member';
            $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:email,'hash','active',UTC_TIMESTAMP(6))")->execute(['id'=>$user,'email'=>$participationRole.'-'.$user.'@example.test']);
            $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status) VALUES(UNHEX(:id),UNHEX(:o),UNHEX(:u),:role,'active')")->execute(['id'=>Identifier::generate(),'o'=>$organisation,'u'=>$user,'role'=>$membershipRole]);
        }
        return [$organisation,$users];
    }

    private function saveLearnerProfile(CPDAssessmentService $service,string $organisation,string $user,string $_desired): void
    {
        $service->saveProfile($organisation,$user,'member',$this->profile('learner'));
    }

    /** @return array<string,mixed> */
    private function profile(string $participationRole): array
    {
        return ['fullName'=>'CPD Participant','profession'=>'Architect','professionalBody'=>'SACAP','registrationNumber'=>'SACAP-22','registrationCategory'=>'PrArch','cycleStart'=>'2026-01-01','cycleEnd'=>'2030-12-31','participationRole'=>$participationRole,'popiaConsent'=>true];
    }

    /** @return array<string,mixed> */
    private function content(): array
    {
        return ['title'=>'Responsible AI practice','contentType'=>'webinar','providerName'=>'Architex','durationMinutes'=>60,'permissionStatus'=>'owned','learningOutcomes'=>['Preserve professional accountability','Apply review gates'],'sourceText'=>'Section 2 states that registered professionals retain responsibility. Section 3 requires human review before formal action.','targetBodies'=>['SACAP'],'humanConfirmed'=>true];
    }

    /** @return array<string,mixed> */
    private function assessment(): array
    {
        return ['title'=>'Human edited knowledge check','passPercent'=>70,'attemptLimit'=>3,'timeLimitMinutes'=>20,'questions'=>[['prompt'=>'Who signs off?','type'=>'single_choice','points'=>1,'explanation'=>'The professional signs off.','learningOutcome'=>'Preserve professional accountability','sourceReference'=>'Section 2','difficulty'=>'easy','options'=>[['text'=>'Professional','correct'=>true],['text'=>'Model','correct'=>false]]]],'generatedWithAi'=>false];
    }

    /** @return array<string,mixed> */
    private function accreditationDecision(): array
    {
        return ['decision'=>'accredited','approvedCategory'=>'category_1','approvedCredits'=>'0.1','reference'=>'CPD-ROLE-22','validFrom'=>'2026-01-01','validUntil'=>'2027-12-31','reason'=>'Accreditation partner checked the evidence.','humanConfirmed'=>true];
    }

    private function expectPlatformReason(string $reason, callable $callback): void
    {
        try {
            $callback();
            self::fail('Expected ' . $reason);
        } catch (PlatformAuthorityException $exception) {
            self::assertSame($reason, $exception->reason);
        }
    }

    private function expectReason(string $reason, callable $callback): void
    {
        try {$callback();self::fail('Expected '.$reason);} catch (CPDAssessmentException $exception) {self::assertSame($reason,$exception->reason);}
    }
}
