<?php

declare(strict_types=1);

namespace Architex\Tests\Integration\Trust;

use Architex\Platform\Identity\Identifier;
use Architex\Platform\Trust\TrustException;
use Architex\Platform\Trust\VerificationService;
use Architex\Tests\Support\MariaDbTestCase;

final class ProfessionalVerificationTest extends MariaDbTestCase
{
    public function testPublishesSafeDirectoryProfileAndPreservesVerificationGrades(): void
    {
        [$organisationId, $ownerId] = $this->seedTenant('trust-alpha');
        // ARC-3: the reviewer is an independent platform trust verifier in another organisation.
        [$verifierOrganisationId, $reviewerId] = $this->seedTenant('trust-alpha-verifier');
        $this->grantPlatformRole($reviewerId, 'trust_verifier');
        $tenantAdminId = $this->seedMember($organisationId, 'trust-alpha-admin', 'admin');
        $service = new VerificationService($this->pdo);
        $evidenceFileId = $this->seedEvidenceFile($organisationId, $ownerId);

        $profile = $service->saveProfile($organisationId, $ownerId, [
            'displayName' => 'Example Architects',
            'profession' => 'architect',
            'bio' => 'Public practice profile.',
            'serviceAreas' => ['Gauteng', 'Western Cape'],
            'directoryVisible' => true,
        ]);
        $verification = $service->submit($organisationId, $ownerId, [
            'kind' => 'professional_registration',
            'registrationBody' => 'SACAP',
            'registrationNumber' => 'PR-12345',
            'grade' => 'document_uploaded',
            'evidenceFileId' => $evidenceFileId,
            'consentGiven' => true,
            'purpose' => 'Professional directory verification',
            'retentionUntil' => '2031-08-27',
            'expiresOn' => '2030-12-31',
        ]);

        self::assertSame('document_uploaded', $verification['grade']);
        try {
            $service->review($organisationId, $tenantAdminId, $verification['id'], ['decision' => 'manually_reviewed', 'note' => 'Colleague approval.']);
            self::fail('A firm admin must not approve a colleague.');
        } catch (TrustException $exception) {
            self::assertSame('review_permission_denied', $exception->reason);
        }
        try {
            $service->review($verifierOrganisationId, $reviewerId, $verification['id'], ['decision' => 'manually_reviewed']);
            self::fail('A review must store its evidence.');
        } catch (TrustException $exception) {
            self::assertSame('review_evidence_required', $exception->reason);
        }
        $queue=$service->reviewQueue($verifierOrganisationId,$reviewerId);
        self::assertCount(1,$queue);
        self::assertSame($ownerId,$queue[0]['subject_user_id']);
        self::assertSame($organisationId,$queue[0]['subject_organisation_id']);
        $reviewed = $service->review($verifierOrganisationId, $reviewerId, $verification['id'], [
            'decision' => 'manually_reviewed',
            'note' => 'Registration document inspected.',
        ]);
        self::assertSame('manually_reviewed', $reviewed['grade']);

        $results = $service->searchDirectory('architect', 'Gauteng');
        self::assertCount(1, $results);
        self::assertSame($profile['id'], $results[0]['profileId']);
        self::assertSame($ownerId, $results[0]['userId']);
        self::assertSame('manually_reviewed', $results[0]['verificationGrade']);
        self::assertArrayNotHasKey('purpose', $results[0]);
        self::assertArrayNotHasKey('reviewNote', $results[0]);
        self::assertSame(3, (int) $this->pdo->query('SELECT COUNT(*) FROM audit_events')->fetchColumn());

        // ARC-3 revoke (ported from 93843eb): a plain member cannot revoke, the firm admin can, and a revoked
        // record loses its directory badge and can no longer be reviewed.
        $memberId = $this->seedMember($organisationId, 'trust-alpha-member', 'member');
        try {
            $service->revoke($organisationId, $memberId, $verification['id'], ['reason' => 'No.', 'humanConfirmed' => true]);
            self::fail('A plain member must not revoke.');
        } catch (TrustException $exception) {
            self::assertSame('review_permission_denied', $exception->reason);
        }
        try {
            $service->revoke($organisationId, $tenantAdminId, $verification['id'], ['reason' => '', 'humanConfirmed' => true]);
            self::fail('A revoke must give a reason.');
        } catch (TrustException $exception) {
            self::assertSame('revoke_reason_required', $exception->reason);
        }
        $revoked = $service->revoke($organisationId, $tenantAdminId, $verification['id'], ['reason' => 'Registration lapsed.', 'humanConfirmed' => true]);
        self::assertSame('revoked', $revoked['grade']);
        self::assertSame('manually_reviewed', $revoked['previousGrade']);
        $afterRevoke = $service->searchDirectory('architect', 'Gauteng');
        self::assertCount(1, $afterRevoke);
        self::assertNull($afterRevoke[0]['verificationGrade']);
        try {
            $service->review($verifierOrganisationId, $reviewerId, $verification['id'], ['decision' => 'manually_reviewed', 'note' => 'Again.']);
            self::fail('A revoked record must not be reviewed again.');
        } catch (TrustException $exception) {
            self::assertSame('verification_revoked', $exception->reason);
        }
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM audit_events WHERE action='verification.revoked'")->fetchColumn());
    }

    public function testRequiresPopiaMetadataAndNeverUpgradesExternalStatusWithoutProviderEvidence(): void
    {
        [$organisationId, $ownerId] = $this->seedTenant('trust-beta');
        [$verifierOrganisationId, $reviewerId] = $this->seedTenant('trust-beta-verifier');
        $this->grantPlatformRole($reviewerId, 'trust_verifier');
        $this->grantPlatformRole($ownerId, 'trust_verifier');
        $service = new VerificationService($this->pdo);

        try {
            $service->submit($organisationId, $ownerId, [
                'kind' => 'professional_registration',
                'grade' => 'document_uploaded',
                'registrationBody' => 'SACAP',
                'registrationNumber' => 'MISSING-POPIA',
                'consentGiven' => false,
                'purpose' => '',
                'retentionUntil' => '',
            ]);
            self::fail('Sensitive verification evidence must require POPIA metadata.');
        } catch (TrustException $exception) {
            self::assertSame('popia_metadata_required', $exception->reason);
        }
        try {
            $service->submit($organisationId, $ownerId, [
                'kind'=>'insurance_compliance','grade'=>'self_declared','consentGiven'=>true,'purpose'=>'Legacy generic insurance record','retentionUntil'=>'2031-08-27',
            ]);
            self::fail('Insurance evidence must use the structured compliance workflow.');
        } catch (TrustException $exception) {
            self::assertSame('invalid_verification_kind', $exception->reason);
        }

        $verification = $service->submit($organisationId, $ownerId, [
            'kind' => 'professional_registration',
            'grade' => 'self_declared',
            'registrationBody' => 'SACAP',
            'registrationNumber' => 'DECLARED-1',
            'consentGiven' => true,
            'purpose' => 'Credential verification',
            'retentionUntil' => '2031-08-27',
        ]);
        try {
            $service->review($organisationId, $ownerId, $verification['id'], ['decision' => 'manually_reviewed', 'note' => 'Own record.']);
            self::fail('A subject must not review their own verification.');
        } catch (TrustException $exception) {
            self::assertSame('self_review_forbidden', $exception->reason);
        }
        $this->expectException(TrustException::class);
        $this->expectExceptionMessage('external_provider_evidence_required');
        $service->review($verifierOrganisationId, $reviewerId, $verification['id'], ['decision' => 'externally_verified']);
    }

    public function testReviewAndReadAreTenantScopedAndExpiredEvidenceIsLabelled(): void
    {
        [$organisationId, $ownerId] = $this->seedTenant('trust-gamma');
        [$otherOrganisationId, $otherOwnerId] = $this->seedTenant('trust-delta');
        $service = new VerificationService($this->pdo);
        $verification = $service->submit($organisationId, $ownerId, [
            'kind' => 'professional_registration',
            'grade' => 'self_declared',
            'registrationBody' => 'ECSA',
            'registrationNumber' => 'EXP-1',
            'consentGiven' => true,
            'purpose' => 'Project risk assessment',
            'retentionUntil' => '2031-08-27',
            'expiresOn' => '2020-01-01',
        ]);
        self::assertSame('expired', $service->listForUser($organisationId, $ownerId)[0]['effectiveGrade']);

        // Another firm's owner without the platform role cannot review.
        try {
            $service->review($otherOrganisationId, $otherOwnerId, $verification['id'], ['decision' => 'manually_reviewed', 'note' => 'Must not cross tenant boundary.']);
            self::fail('A tenant owner is not a trust verifier.');
        } catch (TrustException $exception) {
            self::assertSame('review_permission_denied', $exception->reason);
        }
        // A trust verifier who belongs to the subject's own firm cannot review it either.
        $colleagueId = $this->seedMember($organisationId, 'trust-gamma-colleague', 'member');
        $this->grantPlatformRole($colleagueId, 'trust_verifier');
        self::assertSame([], $service->reviewQueue($organisationId, $colleagueId));
        $this->expectException(TrustException::class);
        $this->expectExceptionMessage('same_organisation_review_forbidden');
        $service->review($organisationId, $colleagueId, $verification['id'], ['decision' => 'manually_reviewed', 'note' => 'Colleague.']);
    }

    /** @return array{string,string} */
    private function seedTenant(string $slug): array
    {
        $organisationId = Identifier::generate();
        $userId = Identifier::generate();
        $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:email,'hash','active',UTC_TIMESTAMP(6))")
            ->execute(['id' => $userId, 'email' => $slug . '@example.test']);
        $this->pdo->prepare("INSERT INTO organisations(id,name,slug,status) VALUES(UNHEX(:id),:name,:slug,'active')")
            ->execute(['id' => $organisationId, 'name' => ucfirst($slug), 'slug' => $slug]);
        $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status) VALUES(UNHEX(:id),UNHEX(:organisation_id),UNHEX(:user_id),'owner','active')")
            ->execute(['id' => Identifier::generate(), 'organisation_id' => $organisationId, 'user_id' => $userId]);
        return [$organisationId, $userId];
    }

    private function seedEvidenceFile(string $organisationId, string $userId): string
    {
        $projectId = Identifier::generate();
        $fileId = Identifier::generate();
        $this->pdo->prepare("INSERT INTO projects(id,organisation_id,project_code,project_name,client_name,municipality,property_reference,property_use,land_use_notes,lead_professional_role,created_by) VALUES(UNHEX(:id),UNHEX(:organisation_id),'VERIFY','Verification evidence','Internal','Internal','N/A','N/A','','architect',UNHEX(:user_id))")
            ->execute(['id' => $projectId, 'organisation_id' => $organisationId, 'user_id' => $userId]);
        $this->pdo->prepare("INSERT INTO stored_files(id,organisation_id,project_id,uploaded_by,original_name,storage_name,mime_type,byte_size,sha256) VALUES(UNHEX(:id),UNHEX(:organisation_id),UNHEX(:project_id),UNHEX(:user_id),'registration.pdf',:storage_name,'application/pdf',4,:sha256)")
            ->execute(['id' => $fileId, 'organisation_id' => $organisationId, 'project_id' => $projectId, 'user_id' => $userId, 'storage_name' => str_repeat('a', 48), 'sha256' => hash('sha256', 'test')]);
        return $fileId;
    }

    private function seedMember(string $organisationId, string $slug, string $role): string
    {
        $userId = Identifier::generate();
        $this->pdo->prepare("INSERT INTO users(id,email,password_hash,status,email_verified_at) VALUES(UNHEX(:id),:email,'hash','active',UTC_TIMESTAMP(6))")
            ->execute(['id'=>$userId,'email'=>$slug . '@example.test']);
        $this->pdo->prepare("INSERT INTO organisation_memberships(id,organisation_id,user_id,role,status) VALUES(UNHEX(:id),UNHEX(:organisation_id),UNHEX(:user_id),:role,'active')")
            ->execute(['id'=>Identifier::generate(),'organisation_id'=>$organisationId,'user_id'=>$userId,'role'=>$role]);
        return $userId;
    }
}
