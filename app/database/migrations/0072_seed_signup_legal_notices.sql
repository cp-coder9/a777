-- architex:migration-mode=dml
-- Module 8: registration needs an active version of each signup notice. Before this a fresh database had none,
-- so nobody could register. These are the same rows the dev database (archite4_dev_rel1) holds today, with the
-- same ids and hashes, so applying this where they already exist changes nothing (INSERT IGNORE on the unique key).
-- Replace with the final published wording before public launch by adding a new version and retiring this one.
INSERT IGNORE INTO legal_notices (id,notice_type,version,title,content_sha256,published_at,effective_at,retired_at) VALUES
(UNHEX('3B1834624C6E6533F1BF3A45A0CF94E0'),'signup_privacy_notice','development-draft-2026-09-01','Architex Signup Privacy Notice - development draft','3bfb7df90687aa98039d8c53a34618bf049cae3346b3e2325ccc3890d0138b83','2026-08-31 23:28:35.898352','2026-08-31 23:28:35.898352',NULL),
(UNHEX('5D41FBA82C3C449E78BA3A99DCF3C823'),'privacy_policy','development-draft-2026-09-01','Architex Privacy Policy - development draft','e5e4ff48ea9e2b25c08aed5dbd134e4ece52fc604ee33782260cd1a7c9d566e8','2026-08-31 23:28:35.898352','2026-08-31 23:28:35.898352',NULL),
(UNHEX('747DA716A42912ED64057A6F7DD91A6F'),'platform_disclaimer','development-draft-2026-09-01','Architex Platform Disclaimer - development draft','f101e267ffebbc3b1ff0751ea5a0306f0f33d8f48c8ca55ccdd18a0db4334c12','2026-08-31 23:28:35.898352','2026-08-31 23:28:35.898352',NULL),
(UNHEX('74A7C4735B0245094113A950FA2BA682'),'terms_of_service','development-draft-2026-09-01','Architex Terms of Service - development draft','afc98a20369d6727cce17408eedf309f2072b1cd6d797a00d5d72e9bd9642850','2026-08-31 23:28:35.898352','2026-08-31 23:28:35.898352',NULL);
