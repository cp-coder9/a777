-- architex:migration-mode=ddl
-- ARC-3 / CORE-TRUST-01: external verification needs a platform-assigned verifier, and verifications can be revoked.
ALTER TABLE platform_authority_grants MODIFY authority ENUM('platform_governor','cpd_accreditor','trust_verifier') NOT NULL;
ALTER TABLE verification_records MODIFY grade ENUM('self_declared','document_uploaded','manually_reviewed','externally_verified','rejected','revoked') NOT NULL;
ALTER TABLE verification_records ADD COLUMN IF NOT EXISTS revoked_at DATETIME(6) NULL, ADD COLUMN IF NOT EXISTS revoked_by BINARY(16) NULL, ADD COLUMN IF NOT EXISTS revoke_reason VARCHAR(2000) NULL;
ALTER TABLE verification_reviews MODIFY decision ENUM('manually_reviewed','externally_verified','rejected','revoked') NOT NULL;
