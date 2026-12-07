-- architex:migration-mode=ddl
-- ARC-1 / CORE-AUTH-01: platform authority is granted per user by the platform, never derived from tenant membership.
-- platform_governor: platform-wide governance (grants other authority, decides any CPD accreditation).
-- cpd_accreditor: CPD accreditation partner, scoped to one professional body and optionally one tenant organisation.
CREATE TABLE IF NOT EXISTS platform_authority_grants (
  id BINARY(16) PRIMARY KEY,
  user_id BINARY(16) NOT NULL,
  authority ENUM('platform_governor','cpd_accreditor') NOT NULL,
  professional_body ENUM('SACAP','ECSA','SACQSP','SACPCMP','SACPLAN','SACLAP','SAGC','SACPVP') NULL,
  organisation_id BINARY(16) NULL,
  reason VARCHAR(2000) NOT NULL,
  granted_by BINARY(16) NULL,
  granted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  revoked_by BINARY(16) NULL,
  revoked_at DATETIME(6) NULL,
  revoke_reason VARCHAR(2000) NULL,
  KEY idx_platform_authority_user (user_id,authority,revoked_at),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (organisation_id) REFERENCES organisations(id),
  FOREIGN KEY (professional_body) REFERENCES cpd_professional_body_rules(body_code),
  FOREIGN KEY (granted_by) REFERENCES users(id),
  FOREIGN KEY (revoked_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
