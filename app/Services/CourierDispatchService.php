<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class CourierDispatchService
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** Books a single packed order and records the shipment atomically in the ERP. */
    public function dispatch(
        int $businessId,
        int $orderId,
        int $accountId,
        string $deliveryZone,
        string $weight,
        ?int $userId,
        ?int $dispatchJobId = null
    ): array {
        $this->db->beginTransaction();
        try {
            $order = $this->db->prepare(
                'SELECT id,order_number,customer_name,customer_phone,shipping_address,notes,total,paid_amount,delivery_charge,
                        order_status,fulfillment_status
                 FROM orders WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL FOR UPDATE'
            );
            $order->execute(['id' => $orderId, 'business_id' => $businessId]);
            $orderRow = $order->fetch(PDO::FETCH_ASSOC);

            $account = $this->db->prepare(
                'SELECT ca.id,ca.environment,ca.enabled,ca.credentials_json,cp.code AS provider_code,cp.name AS provider_name
                 FROM courier_accounts ca INNER JOIN courier_providers cp ON cp.id=ca.provider_id
                 WHERE ca.id=:id AND ca.business_id=:business_id AND ca.deleted_at IS NULL'
            );
            $account->execute(['id' => $accountId, 'business_id' => $businessId]);
            $accountRow = $account->fetch(PDO::FETCH_ASSOC);
            if (!$orderRow || !$accountRow || !(int) $accountRow['enabled']) {
                throw new RuntimeException('Order or enabled courier account not found.');
            }
            if ($orderRow['fulfillment_status'] !== 'packed') {
                throw new RuntimeException('Only fulfilled and packed orders can be sent to a courier.');
            }
            if (!in_array($accountRow['provider_code'], ['steadfast', 'pathao'], true)) {
                throw new RuntimeException('This courier account does not support automatic booking.');
            }
            if ($dispatchJobId === null) {
                $queued = $this->db->prepare('SELECT 1 FROM courier_dispatch_jobs WHERE business_id=:business_id AND order_id=:order_id AND status IN ("queued","processing") LIMIT 1');
                $queued->execute(['business_id' => $businessId, 'order_id' => $orderId]);
                if ($queued->fetchColumn()) {
                    throw new RuntimeException('This order is already waiting in the courier dispatch queue.');
                }
            }
            $existing = $this->db->prepare('SELECT id FROM shipments WHERE business_id=:business_id AND order_id=:order_id LIMIT 1');
            $existing->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            if ($existing->fetchColumn()) {
                throw new RuntimeException('A shipment already exists for this order.');
            }

            $booking = null;
            if ($accountRow['provider_code'] === 'steadfast') {
                $booking = (new SteadfastCourierClient())->createOrder(
                    CredentialVault::decrypt((string) $accountRow['credentials_json']),
                    $orderRow
                );
            } else {
                $items = $this->db->prepare('SELECT product_name,variant_description,quantity FROM order_items WHERE business_id=:business_id AND order_id=:order_id ORDER BY id');
                $items->execute(['business_id' => $businessId, 'order_id' => $orderId]);
                $pathaoOrder = $orderRow;
                $pathaoOrder['items'] = $items->fetchAll(PDO::FETCH_ASSOC);
                $pathaoOrder['item_weight'] = $weight;
                $booking = (new PathaoCourierClient())->createOrder(
                    CredentialVault::decrypt((string) $accountRow['credentials_json']),
                    $pathaoOrder
                );
            }

            $status = 'submitted';
            $payload = json_encode($booking['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $shipment = $this->db->prepare(
                'INSERT INTO shipments
                 (business_id,order_id,courier_account_id,consignment_id,status,cod_amount,delivery_charge,courier_charge,delivery_zone,parcel_weight_kg,idempotency_key,provider_payload,booked_at)
                 VALUES (:business_id,:order_id,:account_id,:consignment,:status,:cod,:delivery,:courier_charge,:delivery_zone,:parcel_weight,:key,:payload,:booked)'
            );
            $shipment->execute([
                'business_id' => $businessId,
                'order_id' => $orderId,
                'account_id' => $accountId,
                'consignment' => $booking['consignment_id'] ?: null,
                'status' => $status,
                'cod' => max(0, (float) $orderRow['total'] - (float) $orderRow['paid_amount']),
                'delivery' => (float) $orderRow['delivery_charge'],
                'courier_charge' => $booking['delivery_charge'] ?? null,
                'delivery_zone' => $deliveryZone,
                'parcel_weight' => (float) $weight,
                'key' => 'ship-' . $orderId,
                'payload' => $payload,
                'booked' => gmdate('Y-m-d H:i:s'),
            ]);
            $shipmentId = (int) $this->db->lastInsertId();
            $this->db->prepare('INSERT INTO tracking_events (shipment_id,status,description,occurred_at) VALUES (:shipment_id,:status,:description,UTC_TIMESTAMP())')->execute([
                'shipment_id' => $shipmentId,
                'status' => $status,
                'description' => 'Shipment booked with ' . $accountRow['provider_name'],
            ]);
            $this->db->prepare('UPDATE orders SET order_status="shipped",fulfillment_status="shipped" WHERE id=:id AND business_id=:business_id')->execute(['id' => $orderId, 'business_id' => $businessId]);
            $this->db->prepare(
                'INSERT INTO order_status_histories (business_id,order_id,from_status,to_status,notes,created_by)
                 VALUES (:business_id,:order_id,:from_status,"shipped",:notes,:created_by)'
            )->execute([
                'business_id' => $businessId,
                'order_id' => $orderId,
                'from_status' => $orderRow['order_status'],
                'notes' => 'Booked with ' . $accountRow['provider_name'],
                'created_by' => $userId,
            ]);
            $this->db->commit();
            return ['shipment_id' => $shipmentId, 'consignment_id' => (string) $booking['consignment_id'], 'provider_name' => (string) $accountRow['provider_name']];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }
}
