<?php
declare(strict_types=1);

// Grant, revoke or list platform roles (ARC-1). Usage: see docs/deployment/platform-roles.md

use Architex\Platform\Authorization\PlatformRoleService;
use Architex\Platform\Identity\Identifier;

require dirname(__DIR__) . '/bootstrap.php';
$environment = getenv();
$pdo = \Architex\Infrastructure\Database\ConnectionFactory::create(\Architex\Infrastructure\Config\AppConfig::fromEnvironment(is_array($environment) ? $environment : []));

[$script, $command, $email, $role, $reason] = array_pad($argv, 5, null);
if ($command === 'list') {
    foreach ($pdo->query("SELECT u.email,r.role,r.grant_reason,r.granted_at FROM platform_roles r JOIN users u ON u.id=r.user_id WHERE r.revoked_at IS NULL ORDER BY u.email,r.role") as $row) {
        echo implode("\t", [$row['email'], $row['role'], $row['granted_at'], $row['grant_reason']]), "\n";
    }
    exit(0);
}
if (!in_array($command, ['grant','revoke'], true) || !is_string($email) || !in_array($role, PlatformRoleService::ROLES, true) || !is_string($reason) || trim($reason) === '') {
    fwrite(STDERR, "Usage: platform-role.php grant|revoke <email> <" . implode('|', PlatformRoleService::ROLES) . "> \"<reason>\"\n       platform-role.php list\n");
    exit(1);
}
$find = $pdo->prepare('SELECT LOWER(HEX(id)) FROM users WHERE email=:e');
$find->execute(['e' => strtolower(trim($email))]);
$userId = $find->fetchColumn();
if (!is_string($userId)) { fwrite(STDERR, "No user with that email.\n"); exit(1); }
if ($command === 'grant') {
    $pdo->prepare('INSERT INTO platform_roles(id,user_id,role,grant_reason) VALUES(UNHEX(:id),UNHEX(:u),:r,:why)')->execute(['id' => Identifier::generate(), 'u' => $userId, 'r' => $role, 'why' => substr(trim($reason), 0, 500)]);
    echo "Granted {$role} to {$email}.\n";
} else {
    $update = $pdo->prepare('UPDATE platform_roles SET revoked_at=UTC_TIMESTAMP(6),revoke_reason=:why WHERE user_id=UNHEX(:u) AND role=:r AND revoked_at IS NULL');
    $update->execute(['u' => $userId, 'r' => $role, 'why' => substr(trim($reason), 0, 500)]);
    echo $update->rowCount() > 0 ? "Revoked {$role} from {$email}.\n" : "{$email} did not hold {$role}.\n";
}
