<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use JsonException;
use RuntimeException;

final class PathaoCourierClient
{
    private const API_ROOT = 'https://api-hermes.pathao.com/aladdin/api/v1';

    private readonly CourierHttpTransport $transport;

    public function __construct(?Closure $transport = null)
    {
        $this->transport = new CourierHttpTransport($transport);
    }

    public function createOrder(array $credentials, array $order): array
    {
        $clientId = trim((string) ($credentials['client_id'] ?? ''));
        $clientSecret = trim((string) ($credentials['client_secret'] ?? ''));
        $username = trim((string) ($credentials['username'] ?? ''));
        $password = (string) ($credentials['password'] ?? '');
        $storeId = filter_var($credentials['store_id'] ?? null, FILTER_VALIDATE_INT);
        if (
            $clientId === '' || $clientSecret === '' || $username === '' || $password === ''
            || strlen($clientId) > 500 || strlen($clientSecret) > 500 || strlen($username) > 255
            || strlen($password) > 1000 || $storeId === false || $storeId < 1
        ) {
            throw new RuntimeException('Pathao credentials and a valid store ID are required. Update the Pathao account settings.');
        }

        $recipientName = trim((string) ($order['customer_name'] ?? ''));
        $recipientPhone = preg_replace('/\D+/', '', (string) ($order['customer_phone'] ?? '')) ?? '';
        if (strlen($recipientPhone) === 13 && str_starts_with($recipientPhone, '880')) {
            $recipientPhone = '0' . substr($recipientPhone, 3);
        }
        $recipientAddress = trim((string) ($order['shipping_address'] ?? ''));
        if (
            mb_strlen($recipientName) < 3 || mb_strlen($recipientName) > 100
            || preg_match('/^\d{11}$/', $recipientPhone) !== 1
            || mb_strlen($recipientAddress) < 10 || mb_strlen($recipientAddress) > 220
        ) {
            throw new RuntimeException('Pathao requires a recipient name (3-100 characters), 11-digit phone number, and address (10-220 characters).');
        }

        $items = is_array($order['items'] ?? null) ? $order['items'] : [];
        $quantity = 0.0;
        $descriptions = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $quantity += max(0, (float) ($item['quantity'] ?? 0));
            $description = trim((string) ($item['product_name'] ?? ''));
            $variant = trim((string) ($item['variant_description'] ?? ''));
            if ($variant !== '') {
                $description .= ' (' . $variant . ')';
            }
            if ($description !== '') {
                $descriptions[] = $description;
            }
        }
        if ($quantity <= 0) {
            throw new RuntimeException('Pathao needs at least one product item on the order.');
        }

        $itemWeight = filter_var($order['item_weight'] ?? '0.5', FILTER_VALIDATE_FLOAT);
        if ($itemWeight === false || $itemWeight < 0.5 || $itemWeight > 10) {
            throw new RuntimeException('Pathao parcel weight must be between 0.5 and 10 kg.');
        }

        $orderNumber = trim((string) ($order['order_number'] ?? ''));
        if ($orderNumber === '') {
            throw new RuntimeException('Pathao requires an order number.');
        }
        $notes = trim((string) ($order['notes'] ?? ''));
        $payload = [
            'store_id' => $storeId,
            'merchant_order_id' => mb_substr($orderNumber, 0, 50),
            'recipient_name' => $recipientName,
            'recipient_phone' => $recipientPhone,
            'recipient_address' => $recipientAddress,
            'delivery_type' => 48,
            'item_type' => 2,
            'item_quantity' => (int) ceil($quantity),
            'item_weight' => number_format($itemWeight, 2, '.', ''),
            'amount_to_collect' => max(0, (int) round((float) ($order['total'] ?? 0) - (float) ($order['paid_amount'] ?? 0))),
            'item_description' => mb_substr(implode(', ', array_unique($descriptions)), 0, 500),
        ];
        if ($notes !== '') {
            $payload['special_instruction'] = mb_substr($notes, 0, 500);
        }

        $accessToken = $this->issueAccessToken($clientId, $clientSecret, $username, $password);
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $response = $this->transport->send(
            self::API_ROOT . '/orders',
            [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Bearer ' . $accessToken,
            ],
            $body,
            'Pathao'
        );
        $decoded = $this->decodeResponse($response, 'order booking');
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $consignmentId = $data['consignment_id'] ?? $decoded['consignment_id'] ?? null;
        if (!is_scalar($consignmentId) || (string) $consignmentId === '') {
            throw new RuntimeException('Pathao did not return a consignment ID. Check the Pathao merchant portal before retrying.');
        }

        return [
            'consignment_id' => (string) $consignmentId,
            'delivery_charge' => $this->extractCourierCharge($decoded),
            'payload' => $decoded,
        ];
    }

    private function extractCourierCharge(array $response): ?float
    {
        $sources = [$response];
        foreach (['data', 'order'] as $key) {
            if (is_array($response[$key] ?? null)) {
                $sources[] = $response[$key];
            }
        }
        if (is_array($response['data']['order'] ?? null)) {
            $sources[] = $response['data']['order'];
        }
        foreach ($sources as $source) {
            foreach (['delivery_charge', 'delivery_fee', 'courier_charge'] as $key) {
                $amount = $source[$key] ?? null;
                if (is_numeric($amount) && (float) $amount >= 0 && is_finite((float) $amount)) {
                    return (float) $amount;
                }
            }
        }
        return null;
    }

    private function issueAccessToken(string $clientId, string $clientSecret, string $username, string $password): string
    {
        $body = json_encode([
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'grant_type' => 'password',
            'username' => $username,
            'password' => $password,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $response = $this->transport->send(
            self::API_ROOT . '/issue-token',
            ['Content-Type: application/json', 'Accept: application/json'],
            $body,
            'Pathao'
        );
        $decoded = $this->decodeResponse($response, 'token request');
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $accessToken = $decoded['access_token'] ?? $data['access_token'] ?? null;
        if (!is_string($accessToken) || trim($accessToken) === '' || strpbrk($accessToken, "\r\n") !== false) {
            throw new RuntimeException('Pathao token response did not include an access token.');
        }

        return trim($accessToken);
    }

    private function decodeResponse(array $response, string $action): array
    {
        try {
            $decoded = json_decode((string) ($response['body'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException("Pathao returned an unreadable response during {$action}.");
        }
        if (!is_array($decoded)) {
            throw new RuntimeException("Pathao returned an unexpected response during {$action}.");
        }

        $type = strtolower(trim((string) ($decoded['type'] ?? '')));
        $code = $decoded['code'] ?? null;
        $hasError = !empty($decoded['errors']) || !empty($decoded['error'])
            || in_array($type, ['error', 'failed', 'fail'], true)
            || (is_numeric($code) && ((int) $code < 200 || (int) $code >= 300));
        if (($response['status'] ?? 0) < 200 || ($response['status'] ?? 0) >= 300 || $hasError) {
            $message = $decoded['message'] ?? $decoded['error'] ?? null;
            if (is_array($message)) {
                $message = implode('; ', array_map('strval', array_values($message)));
            }
            if (!is_string($message) || trim($message) === '') {
                $message = "HTTP " . (int) ($response['status'] ?? 0);
            }
            throw new RuntimeException('Pathao API request failed: ' . mb_substr(trim($message), 0, 500));
        }

        return $decoded;
    }
}
