<?php
declare(strict_types=1);
namespace Architex\Tests\Unit\Infrastructure\Database;

use PHPUnit\Framework\TestCase;

/**
 * Every MariaDB-backed test must keep the shared guarded lifecycle: if it declares its own
 * setUp or tearDown it has to call the parent, so the disposable-database guard always runs
 * before any connection or destructive SQL.
 *
 * The original version named three fixtures (FeedbackHttpTest, FeedbackServiceTest,
 * ProjectDetailsCasTest) that no longer exist in the repo, so it failed with a
 * ReflectionException. This version scans the test tree instead.
 */
final class IntegrationFixtureGuardTest extends TestCase
{
    public function testEveryMariaDbFixtureKeepsTheSharedGuardedDatabaseLifecycle(): void
    {
        $root = dirname(__DIR__, 3);
        $checked = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') continue;
            $source = (string)file_get_contents($file->getPathname());
            if (!str_contains($source, 'extends MariaDbTestCase')) continue;
            $checked++;
            foreach (['setUp', 'tearDown'] as $method) {
                if (preg_match('/function\s+' . $method . '\s*\(/', $source) === 1) {
                    self::assertStringContainsString('parent::' . $method . '()', $source, $file->getPathname() . ' must call parent::' . $method . '()');
                }
            }
        }
        self::assertGreaterThan(0, $checked, 'No MariaDB fixtures were found to check.');
    }
}
