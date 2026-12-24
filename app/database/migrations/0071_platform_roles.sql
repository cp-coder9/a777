-- architex:migration-mode=ddl
-- ARC-1 / CORE-AUTH-01: platform authority that is separate from tenant (organisation) roles.
-- A firm owner or admin is NOT a platform admin. Rows are granted by hand (see docs/deployment/platform-roles.md).
CREATE TABLE IF NOT EXISTS platform_roles (
  id BINARY(16) PRIMARY KEY,
  user_id BINARY(16) NOT NULL,
  role ENUM('platform_admin','trust_verifier','cpd_reviewer','accreditation_partner') NOT NULL,
  granted_by BINARY(16) NULL,
  grant_reason VARCHAR(500) NOT NULL,
  granted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  revoked_by BINARY(16) NULL,
  revoked_at DATETIME(6) NULL,
  revoke_reason VARCHAR(500) NULL,
  active_slot TINYINT AS (CASE WHEN revoked_at IS NULL THEN 1 ELSE NULL END) PERSISTENT,
  UNIQUE KEY uq_platform_roles_active (user_id, role, active_slot),
  KEY idx_platform_roles_role (role, revoked_at),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
