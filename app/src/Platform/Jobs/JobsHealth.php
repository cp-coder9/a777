<?php
declare(strict_types=1);

namespace Architex\Platform\Jobs;

use PDO;

/**
 * Module 4: "jobs ready" now means the dispatcher has actually run in the last few minutes and nothing
 * due has been left waiting, not just that the tables exist.
 */
final class JobsHealth
{
    public const STALE_SECONDS = 300;

    public function __construct(private readonly PDO $pdo) {}

    public static function recordRun(PDO $pdo, int $claimed, int $succeeded, int $dead): void
    {
        $pdo->prepare('INSERT INTO dispatcher_heartbeats(name,last_run_at,last_claimed,last_succeeded,last_dead) VALUES(\'mail\',UTC_TIMESTAMP(6),:c,:s,:d) ON DUPLICATE KEY UPDATE last_run_at=VALUES(last_run_at),last_claimed=VALUES(last_claimed),last_succeeded=VALUES(last_succeeded),last_dead=VALUES(last_dead)')
            ->execute(['c' => $claimed, 's' => $succeeded, 'd' => $dead]);
    }

    public function isReady(): bool
    {
        $tables = (int)$this->pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('scheduled_jobs','scheduled_job_deduplication_keys','dispatcher_heartbeats')")->fetchColumn();
        if ($tables !== 3) return false;
        $heartbeat = $this->pdo->query("SELECT TIMESTAMPDIFF(SECOND,last_run_at,UTC_TIMESTAMP(6)) FROM dispatcher_heartbeats WHERE name='mail'")->fetchColumn();
        if ($heartbeat === false || (int)$heartbeat > self::STALE_SECONDS) return false;
        $stale = (int)$this->pdo->query("SELECT COUNT(*) FROM scheduled_jobs WHERE status='pending' AND available_at < UTC_TIMESTAMP(6) - INTERVAL " . self::STALE_SECONDS . " SECOND")->fetchColumn();
        return $stale === 0;
    }
}
