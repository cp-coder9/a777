<?php
// ARC-1: operator-only bootstrap of the first platform governor. Needs direct database access; there is no HTTP route.
// Usage: php tools/grant-platform-authority.php <user-email> "<reason>"
// Reads DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD from the environment.
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';

use Architex\Platform\Authorization\PlatformAuthority;

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php tools/grant-platform-authority.php <user-email> \"<reason>\"\n");
    exit(2);
}
$pdo = new PDO('mysql:host='.getenv('DB_HOST').';port='.(getenv('DB_PORT') ?: '3306').';dbname='.getenv('DB_NAME').';charset=utf8mb4', (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$find = $pdo->prepare("SELECT LOWER(HEX(id)) FROM users WHERE email=:email AND status='active'");
$find->execute(['email' => strtolower(trim($argv[1]))]);
$userId = $find->fetchColumn();
if (!is_string($userId)) {
    fwrite(STDERR, "No active user with that email.\n");
    exit(1);
}
$grantId = (new PlatformAuthority($pdo))->bootstrapFirstGovernor($userId, $argv[2]);
echo json_encode(['grantId' => $grantId, 'userId' => $userId, 'authority' => 'platform_governor'], JSON_THROW_ON_ERROR).PHP_EOL;
