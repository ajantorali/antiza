<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\CourierDispatchService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
$envFile = $root . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if ($key !== '' && getenv($key) === false) putenv($key . '=' . trim(trim($value), "\"'"));
    }
}

$db = Database::connection();
$lockName = 'todaycommerce_courier_dispatch_queue';
$lock = $db->prepare('SELECT GET_LOCK(:name,0)');
$lock->execute(['name' => $lockName]);
if ((int) $lock->fetchColumn() !== 1) exit(0);

$processed = 0;
$failures = 0;
$maxJobs = 1000;

$refreshBatch = static function (PDO $db, int $batchId): void {
    $counts = $db->prepare(
        'SELECT SUM(status="sent") AS sent_count,
                SUM(status IN ("failed","uncertain")) AS failed_count,
                SUM(status IN ("queued","processing")) AS remaining_count
         FROM courier_dispatch_jobs WHERE batch_id=:batch_id'
    );
    $counts->execute(['batch_id' => $batchId]);
    $row = $counts->fetch(PDO::FETCH_ASSOC) ?: [];
    $sent = (int) ($row['sent_count'] ?? 0);
    $failed = (int) ($row['failed_count'] ?? 0);
    $remaining = (int) ($row['remaining_count'] ?? 0);
    $status = $remaining > 0 ? 'processing' : ($failed > 0 ? 'completed_with_errors' : 'completed');
    $update = $db->prepare(
        'UPDATE courier_dispatch_batches SET sent_count=:sent,failed_count=:failed,status=:status,
             completed_at=CASE WHEN :remaining=0 THEN COALESCE(completed_at,UTC_TIMESTAMP()) ELSE NULL END
         WHERE id=:id'
    );
    $update->execute(['sent' => $sent, 'failed' => $failed, 'status' => $status, 'remaining' => $remaining, 'id' => $batchId]);
};

try {
    // A worker killed during a live API request must never auto-send that parcel again.
    $stale = $db->query(
        'SELECT id,batch_id FROM courier_dispatch_jobs WHERE status="processing"
         AND started_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE'
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($stale as $job) {
        $db->prepare('UPDATE courier_dispatch_jobs SET status="uncertain",last_error="Worker stopped during booking; check courier portal before any manual retry.",completed_at=UTC_TIMESTAMP() WHERE id=:id AND status="processing"')
            ->execute(['id' => $job['id']]);
        $refreshBatch($db, (int) $job['batch_id']);
    }

    while ($processed < $maxJobs) {
        $db->beginTransaction();
        $next = $db->query(
            'SELECT j.id,j.batch_id,j.business_id,j.order_id,j.courier_account_id,j.delivery_zone,j.parcel_weight_kg,b.created_by
             FROM courier_dispatch_jobs j INNER JOIN courier_dispatch_batches b ON b.id=j.batch_id
             WHERE j.status="queued" ORDER BY j.id ASC LIMIT 1 FOR UPDATE'
        )->fetch(PDO::FETCH_ASSOC);
        if (!$next) {
            $db->commit();
            break;
        }
        $db->prepare('UPDATE courier_dispatch_jobs SET status="processing",attempt_count=attempt_count+1,started_at=UTC_TIMESTAMP(),last_error=NULL WHERE id=:id AND status="queued"')
            ->execute(['id' => $next['id']]);
        $db->prepare('UPDATE courier_dispatch_batches SET status="processing",started_at=COALESCE(started_at,UTC_TIMESTAMP()) WHERE id=:id')
            ->execute(['id' => $next['batch_id']]);
        $db->commit();

        try {
            $booking = (new CourierDispatchService($db))->dispatch(
                (int) $next['business_id'],
                (int) $next['order_id'],
                (int) $next['courier_account_id'],
                (string) $next['delivery_zone'],
                (string) $next['parcel_weight_kg'],
                $next['created_by'] !== null ? (int) $next['created_by'] : null,
                (int) $next['id']
            );
            $db->prepare('UPDATE courier_dispatch_jobs SET status="sent",shipment_id=:shipment_id,completed_at=UTC_TIMESTAMP() WHERE id=:id AND status="processing"')
                ->execute(['shipment_id' => $booking['shipment_id'], 'id' => $next['id']]);
            fwrite(STDOUT, 'Sent job #' . $next['id'] . ' as ' . $booking['consignment_id'] . PHP_EOL);
        } catch (RuntimeException $error) {
            $failures++;
            $errorMessage = $error->getMessage() . ' Verify the courier portal before any manual retry; this worker will not auto-retry.';
            $db->prepare('UPDATE courier_dispatch_jobs SET status="failed",last_error=:error,completed_at=UTC_TIMESTAMP() WHERE id=:id AND status="processing"')
                ->execute(['error' => mb_substr($errorMessage, 0, 4000), 'id' => $next['id']]);
            fwrite(STDERR, 'Failed job #' . $next['id'] . ': ' . $error->getMessage() . PHP_EOL);
        } catch (Throwable $error) {
            $failures++;
            $db->prepare('UPDATE courier_dispatch_jobs SET status="uncertain",last_error=:error,completed_at=UTC_TIMESTAMP() WHERE id=:id AND status="processing"')
                ->execute(['error' => mb_substr($error->getMessage(), 0, 4000), 'id' => $next['id']]);
            fwrite(STDERR, 'Uncertain job #' . $next['id'] . '; verify the courier portal before retrying: ' . $error->getMessage() . PHP_EOL);
        }

        $refreshBatch($db, (int) $next['batch_id']);
        $processed++;
        if ($processed < $maxJobs) sleep(2);
    }
} finally {
    $release = $db->prepare('SELECT RELEASE_LOCK(:name)');
    $release->execute(['name' => $lockName]);
}

fwrite(STDOUT, 'Courier dispatch worker finished. Processed: ' . $processed . ', failed/uncertain: ' . $failures . PHP_EOL);
