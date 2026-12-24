# Platform roles (ARC-1)

Platform authority is separate from organisation roles. Owning or administering a firm gives no platform rights.

| Role | What it allows |
|---|---|
| `platform_admin` | Platform-wide administration, CPD governance. |
| `trust_verifier` | Reviewing professional registrations in any firm except their own (ARC-3). |
| `cpd_reviewer` | CPD assessment review. Also needs the CPD profile role. |
| `accreditation_partner` | CPD accreditation partner. Also needs the CPD profile role. |

New accounts get no platform role. Grants are made by hand, with a reason, and kept with a full history (a revoke sets `revoked_at`, nothing is deleted).

## Grant

```
php app/bin/platform-role.php grant someone@example.com trust_verifier "SACAP register checker, appointed 2027-01-05"
```

## Revoke

```
php app/bin/platform-role.php revoke someone@example.com trust_verifier "Left the role"
```

## List

```
php app/bin/platform-role.php list
```

The script reads the same `config/env.php` / environment as the site. Run it on the server shell after migration `0071_platform_roles.sql` is applied.

## Project access (ARC-2)

- Firm owners and admins see every project in their firm.
- Members and viewers see only the projects they created or where they are an **active** project team member (invited and accepted).
- Removing a team member takes their access away on their next request.
- A project someone cannot access answers 404 `project_not_found`, the same as a project that does not exist.
