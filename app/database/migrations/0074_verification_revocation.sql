-- architex:migration-mode=ddl
-- ARC-3 / CORE-TRUST-01: a professional registration verification can be revoked. Ported from 93843eb
-- (feature/ARC-2-ARC-3) onto the platform_roles model from 0071.
ALTER TABLE verification_records MODIFY grade ENUM('self_declared','document_uploaded','manually_reviewed','externally_verified','rejected','revoked') NOT NULL;
ALTER TABLE verification_records ADD COLUMN IF NOT EXISTS revoked_at DATETIME(6) NULL, ADD COLUMN IF NOT EXISTS revoked_by BINARY(16) NULL, ADD COLUMN IF NOT EXISTS revoke_reason VARCHAR(2000) NULL;
ALTER TABLE verification_reviews MODIFY decision ENUM('manually_reviewed','externally_verified','rejected','revoked') NOT NULL;
