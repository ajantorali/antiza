<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\CredentialVault;
use App\Services\SteadfastCourierClient;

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
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . trim(trim($value), "\"'"));
        }
    }
}

$db = Database::connection();
$lockName = 'todaycommerce_steadfast_status_sync';
$lock = $db->prepare('SELECT GET_LOCK(:name, 0)');
$lock->execute(['name' => $lockName]);
if ((int) $lock->fetchColumn() !== 1) {
    exit(0);
}

$failures = 0;
try {
    $due = $db->query(
        'SELECT s.id AS shipment_id,s.business_id,s.order_id,s.consignment_id,s.status AS current_status,
                ca.credentials_json
         FROM shipments s
         INNER JOIN orders o ON o.id=s.order_id
         INNER JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id
         INNER JOIN courier_providers cp ON cp.id=ca.provider_id
         WHERE cp.code="steadfast" AND ca.enabled=1 AND s.consignment_id IS NOT NULL
           AND s.manual_status_override=0
           AND s.status NOT IN ("delivered","exceptional","cancelled_return_received","partial_delivered_return_received")
           AND s.updated_at <= UTC_TIMESTAMP() - INTERVAL 60 SECOND
         ORDER BY s.updated_at ASC
         LIMIT 900'
    )->fetchAll();

    if (in_array('--dry-run', $argv, true)) {
        fwrite(STDOUT, 'Due Steadfast shipment statuses: ' . count($due) . PHP_EOL);
        $due = [];
    }

    $client = new SteadfastCourierClient();
    $requestCount = 0;
    foreach ($due as $shipment) {
        if ($requestCount >= 900) {
            break;
        }
        try {
            $credentials = CredentialVault::decrypt($shipment['credentials_json']);
            $requestCount++;
            $result = $client->getStatusByConsignmentId($credentials, (string) $shipment['consignment_id']);
            $status = $result['delivery_status'];
            $providerPayload = ['delivery' => $result['payload']];
            if (in_array($status, ['partial_delivered', 'cancelled'], true)) {
                if ($requestCount >= 900) {
                    break;
                }
                $requestCount++;
                $return = $client->getStatusWithReturnByConsignmentId($credentials, (string) $shipment['consignment_id']);
                $status = $return['return_status'];
                $providerPayload['return'] = $return['payload'];
            }
            $payload = json_encode($providerPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $db->beginTransaction();
            $currentShipment = $db->prepare(
                'SELECT manual_status_override FROM shipments
                 WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $currentShipment->execute([
                'id' => $shipment['shipment_id'],
                'business_id' => $shipment['business_id'],
            ]);
            $currentManualOverride = $currentShipment->fetchColumn();
            if ($currentManualOverride === false || (int) $currentManualOverride !== 0) {
                $db->rollBack();
                continue;
            }
            $update = $db->prepare(
                'UPDATE shipments
                 SET status=:status,provider_payload=:payload,
                     delivered_at=CASE WHEN :delivered_status="delivered" THEN COALESCE(delivered_at,UTC_TIMESTAMP()) ELSE delivered_at END,
                     updated_at=UTC_TIMESTAMP()
                 WHERE id=:id AND business_id=:business_id'
            );
            $update->execute([
                'status' => $status,
                'payload' => $payload,
                'delivered_status' => $status,
                'id' => $shipment['shipment_id'],
                'business_id' => $shipment['business_id'],
            ]);

            if ($status !== $shipment['current_status']) {
                $event = $db->prepare(
                    'INSERT INTO tracking_events (shipment_id,status,description,occurred_at,payload_json)
                     VALUES (:shipment_id,:status,:description,UTC_TIMESTAMP(),:payload)'
                );
                $event->execute([
                    'shipment_id' => $shipment['shipment_id'],
                    'status' => $status,
                    'description' => 'Status synced automatically from Steadfast',
                    'payload' => $payload,
                ]);
            }

            $syncedOrderStatus = match ($status) {
                'delivered' => 'delivered',
                'cancelled_return_received' => 'returned',
                default => null,
            };
            if ($syncedOrderStatus !== null) {
                $order = $db->prepare(
                    'SELECT order_status FROM orders WHERE id=:id AND business_id=:business_id FOR UPDATE'
                );
                $order->execute(['id' => $shipment['order_id'], 'business_id' => $shipment['business_id']]);
                $oldStatus = $order->fetchColumn();
                if ($oldStatus !== false && $oldStatus !== $syncedOrderStatus) {
                    $reservations = $db->prepare(
                        'SELECT id,warehouse_id,variant_id,quantity FROM stock_reservations
                         WHERE business_id=:business_id AND reference_type="order"
                           AND reference_id=:order_id AND status="reserved" FOR UPDATE'
                    );
                    $reservations->execute([
                        'business_id' => $shipment['business_id'],
                        'order_id' => $shipment['order_id'],
                    ]);
                    foreach ($reservations->fetchAll() as $reservation) {
                        $stock = $db->prepare(
                            'SELECT id,quantity,reserved_quantity FROM stock_levels
                             WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id
                             FOR UPDATE'
                        );
                        $stock->execute([
                            'business_id' => $shipment['business_id'],
                            'warehouse_id' => $reservation['warehouse_id'],
                            'variant_id' => $reservation['variant_id'],
                        ]);
                        $level = $stock->fetch();
                        if (!$level) {
                            throw new RuntimeException('Reserved stock level missing for shipment #' . $shipment['shipment_id']);
                        }
                        $isDelivered = $syncedOrderStatus === 'delivered';
                        $quantity = $isDelivered
                            ? max(0, (float) $level['quantity'] - (float) $reservation['quantity'])
                            : (float) $level['quantity'];
                        $reserved = max(0, (float) $level['reserved_quantity'] - (float) $reservation['quantity']);
                        $db->prepare(
                            'UPDATE stock_levels SET quantity=:quantity,reserved_quantity=:reserved
                             WHERE id=:id AND business_id=:business_id'
                        )->execute([
                            'quantity' => $quantity,
                            'reserved' => $reserved,
                            'id' => $level['id'],
                            'business_id' => $shipment['business_id'],
                        ]);
                        $db->prepare(
                            'UPDATE stock_reservations SET status=:status
                             WHERE id=:id AND business_id=:business_id'
                        )->execute([
                            'status' => $isDelivered ? 'consumed' : 'released',
                            'id' => $reservation['id'],
                            'business_id' => $shipment['business_id'],
                        ]);
                        $db->prepare(
                            'INSERT INTO stock_movements
                             (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,
                              reference_type,reference_id,notes,created_by)
                             VALUES (:business_id,:warehouse_id,:variant_id,:movement_type,:delta,:balance,
                                     "order",:reference_id,:notes,NULL)'
                        )->execute([
                            'business_id' => $shipment['business_id'],
                            'warehouse_id' => $reservation['warehouse_id'],
                            'variant_id' => $reservation['variant_id'],
                            'movement_type' => $isDelivered ? 'sold' : 'released',
                            'delta' => $isDelivered ? -(float) $reservation['quantity'] : (float) $reservation['quantity'],
                            'balance' => $quantity - $reserved,
                            'reference_id' => $shipment['order_id'],
                            'notes' => $isDelivered ? 'Delivered order stock deduction' : 'Returned order reservation released',
                        ]);
                    }
                    $db->prepare(
                        'UPDATE orders SET order_status=:status,fulfillment_status=:fulfillment
                         WHERE id=:id AND business_id=:business_id'
                    )->execute([
                        'status' => $syncedOrderStatus,
                        'fulfillment' => $syncedOrderStatus,
                        'id' => $shipment['order_id'],
                        'business_id' => $shipment['business_id'],
                    ]);
                    $db->prepare(
                        'INSERT INTO order_status_histories (business_id,order_id,from_status,to_status,notes,created_by)
                         VALUES (:business_id,:order_id,:from_status,:to_status,"Synced from Steadfast",NULL)'
                    )->execute([
                        'business_id' => $shipment['business_id'],
                        'order_id' => $shipment['order_id'],
                        'from_status' => $oldStatus,
                        'to_status' => $syncedOrderStatus,
                    ]);
                }
            }

            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $failures++;
            fwrite(STDERR, 'Steadfast status sync failed for shipment #' . $shipment['shipment_id'] . ': ' . $error->getMessage() . PHP_EOL);
        }
    }
} finally {
    $release = $db->prepare('SELECT RELEASE_LOCK(:name)');
    $release->execute(['name' => $lockName]);
}

if ($failures > 0) {
    exit(1);
}
