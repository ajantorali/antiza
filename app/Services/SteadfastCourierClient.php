<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use JsonException;
use RuntimeException;

final class SteadfastCourierClient
{
    private const API_ROOT = 'https://portal.packzy.com/api/v1';

    private readonly CourierHttpTransport $transport;

    public function __construct(?Closure $transport = null)
    {
        $this->transport = new CourierHttpTransport($transport);
    }

    public function createOrder(array $credentials, array $order): array
    {
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));
        $apiSecret = trim((string) ($credentials['api_secret'] ?? ''));
        if ($apiKey === '' || $apiSecret === '' || strpbrk($apiKey . $apiSecret, "\r\n") !== false) {
            throw new RuntimeException('Steadfast API credentials are missing or invalid. Update the courier account keys.');
        }

        $invoice = trim((string) ($order['order_number'] ?? ''));
        $recipientName = trim((string) ($order['customer_name'] ?? ''));
        $recipientPhone = trim((string) ($order['customer_phone'] ?? ''));
        $recipientAddress = trim((string) ($order['shipping_address'] ?? ''));
        if ($invoice === '' || $recipientName === '' || $recipientPhone === '' || $recipientAddress === '') {
            throw new RuntimeException('The order needs an invoice number, recipient name, phone, and shipping address before booking.');
        }

        $payload = [
            'invoice' => mb_substr($invoice, 0, 100),
            'recipient_name' => mb_substr($recipientName, 0, 100),
            'recipient_phone' => mb_substr($recipientPhone, 0, 40),
            'recipient_address' => mb_substr($recipientAddress, 0, 490),
            'cod_amount' => max(0, (float) ($order['total'] ?? 0) - (float) ($order['paid_amount'] ?? 0)),
        ];
        $note = trim((string) ($order['notes'] ?? ''));
        if ($note !== '') {
            $payload['note'] = mb_substr($note, 0, 480);
        }

        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $response = $this->send(
            self::API_ROOT . '/create_order',
            [
                'Api-Key: ' . $apiKey,
                'Secret-Key: ' . $apiSecret,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            $body
        );

        $decoded = $this->decodeResponse($response, 'consignment');
        $consignmentId = $this->extractConsignmentId($decoded);
        if (!is_scalar($consignmentId) || (string) $consignmentId === '') {
            throw new RuntimeException('Steadfast did not return a consignment ID. Check the courier portal before retrying.');
        }

        return [
            'consignment_id' => (string) $consignmentId,
            'delivery_charge' => $this->extractCourierCharge($decoded),
            'payload' => $decoded,
        ];
    }

    public function getStatusByInvoice(array $credentials, string $invoice): array
    {
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));
        $apiSecret = trim((string) ($credentials['api_secret'] ?? ''));
        $invoice = trim($invoice);
        if ($apiKey === '' || $apiSecret === '' || strpbrk($apiKey . $apiSecret, "\r\n") !== false || $invoice === '') {
            throw new RuntimeException('Steadfast API credentials or invoice are missing or invalid.');
        }

        $response = $this->send(
            self::API_ROOT . '/status_by_invoice/' . rawurlencode($invoice),
            [
                'Api-Key: ' . $apiKey,
                'Secret-Key: ' . $apiSecret,
                'Accept: application/json',
            ],
            null
        );
        $decoded = $this->decodeResponse($response, 'delivery_status');
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $consignment = is_array($decoded['consignment'] ?? null) ? $decoded['consignment'] : [];
        $status = $decoded['delivery_status']
            ?? $data['delivery_status']
            ?? $consignment['delivery_status']
            ?? null;
        if (!is_string($status) || trim($status) === '') {
            throw new RuntimeException('Steadfast status response did not include a delivery status.');
        }

        return [
            'delivery_status' => strtolower(trim($status)),
            'delivery_charge' => $this->extractCourierCharge($decoded),
            'payload' => $decoded,
        ];
    }

    public function getStatusByConsignmentId(array $credentials, string $consignmentId): array
    {
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));
        $apiSecret = trim((string) ($credentials['api_secret'] ?? ''));
        $consignmentId = trim($consignmentId);
        if ($apiKey === '' || $apiSecret === '' || strpbrk($apiKey . $apiSecret, "\r\n") !== false || $consignmentId === '') {
            throw new RuntimeException('Steadfast API credentials or consignment ID are missing or invalid.');
        }

        $response = $this->send(
            self::API_ROOT . '/status_by_cid/' . rawurlencode($consignmentId),
            [
                'Api-Key: ' . $apiKey,
                'Secret-Key: ' . $apiSecret,
                'Accept: application/json',
            ],
            null
        );
        $decoded = $this->decodeResponse($response, 'delivery_status');
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $consignment = is_array($decoded['consignment'] ?? null) ? $decoded['consignment'] : [];
        $status = $decoded['delivery_status']
            ?? $data['delivery_status']
            ?? $consignment['delivery_status']
            ?? null;
        if (!is_string($status) || trim($status) === '') {
            throw new RuntimeException('Steadfast status response did not include a delivery status.');
        }

        return [
            'delivery_status' => strtolower(trim($status)),
            'delivery_charge' => $this->extractCourierCharge($decoded),
            'payload' => $decoded,
        ];
    }

    public function getStatusWithReturnByConsignmentId(array $credentials, string $consignmentId): array
    {
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));
        $apiSecret = trim((string) ($credentials['api_secret'] ?? ''));
        $consignmentId = trim($consignmentId);
        if ($apiKey === '' || $apiSecret === '' || strpbrk($apiKey . $apiSecret, "\r\n") !== false || $consignmentId === '') {
            throw new RuntimeException('Steadfast API credentials or consignment ID are missing or invalid.');
        }

        $response = $this->send(
            self::API_ROOT . '/status_with_return_status_by_cid/' . rawurlencode($consignmentId),
            [
                'Api-Key: ' . $apiKey,
                'Secret-Key: ' . $apiSecret,
                'Accept: application/json',
            ],
            null
        );
        $decoded = $this->decodeResponse($response, 'return_status');
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $consignment = is_array($decoded['consignment'] ?? null) ? $decoded['consignment'] : [];
        $returnStatus = $decoded['return_status']
            ?? $data['return_status']
            ?? $consignment['return_status']
            ?? null;
        if (!is_string($returnStatus) || trim($returnStatus) === '') {
            throw new RuntimeException('Steadfast return-status response did not include a return status.');
        }

        return [
            'return_status' => strtolower(trim($returnStatus)),
            'delivery_charge' => $this->extractCourierCharge($decoded),
            'payload' => $decoded,
        ];
    }

    private function extractCourierCharge(array $response): ?float
    {
        $sources = [$response];
        foreach (['data', 'consignment'] as $key) {
            if (is_array($response[$key] ?? null)) {
                $sources[] = $response[$key];
            }
        }
        if (is_array($response['data']['consignment'] ?? null)) {
            $sources[] = $response['data']['consignment'];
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

    private function decodeResponse(array $response, string $expectedPayloadField): array
    {
        try {
            $decoded = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('Steadfast returned an unreadable response. Check the courier portal before retrying.');
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Steadfast returned an unexpected response. Check the courier portal before retrying.');
        }

        $apiStatus = $decoded['status'] ?? null;
        $success = is_string($apiStatus) && strtolower(trim($apiStatus)) === 'success';
        $hasApiError = !empty($decoded['errors']) || !empty($decoded['error']);
        $numericSuccess = is_numeric($apiStatus) && (int) $apiStatus >= 200 && (int) $apiStatus < 300;
        $successStatusShape = $apiStatus === null || $apiStatus === '' || $numericSuccess;
        if (!$success && !$hasApiError && $successStatusShape) {
            $success = $expectedPayloadField === 'consignment'
                ? $this->isConsignmentCreatedResponse($decoded)
                : $this->hasPayloadField($decoded, $expectedPayloadField);
        }
        if ($response['status'] < 200 || $response['status'] >= 300 || !$success) {
            $message = $this->errorMessage($decoded);
            if ($response['status'] === 401) {
                $message = 'Steadfast rejected the API credentials. Check the API key and secret.';
            } elseif ($response['status'] === 429) {
                $message = 'Steadfast rate limit reached. Wait before trying again.';
            }
            throw new RuntimeException('Steadfast API request failed: ' . $message);
        }

        return $decoded;
    }

    private function isConsignmentCreatedResponse(array $response): bool
    {
        $message = $response['message'] ?? null;

        return is_string($message)
            && preg_match('/^consignment has been created successfully[.!]?$/i', trim($message)) === 1
            && is_scalar($this->extractConsignmentId($response))
            && (string) $this->extractConsignmentId($response) !== '';
    }

    private function hasPayloadField(array $response, string $field): bool
    {
        $sources = [$response];
        foreach (['data', 'consignment'] as $key) {
            if (is_array($response[$key] ?? null)) {
                $sources[] = $response[$key];
            }
        }
        if (is_array($response['data']['consignment'] ?? null)) {
            $sources[] = $response['data']['consignment'];
        }
        foreach ($sources as $source) {
            if (is_string($source[$field] ?? null) && trim($source[$field]) !== '') {
                return true;
            }
        }

        return false;
    }

    private function extractConsignmentId(array $response): mixed
    {
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $consignment = is_array($response['consignment'] ?? null) ? $response['consignment'] : [];
        $dataConsignment = is_array($data['consignment'] ?? null) ? $data['consignment'] : [];

        return $consignment['consignment_id']
            ?? $dataConsignment['consignment_id']
            ?? $response['consignment_id']
            ?? $data['consignment_id']
            ?? null;
    }

    private function send(string $url, array $headers, ?string $body): array
    {
        return $this->transport->send($url, $headers, $body, 'Steadfast');
    }

    private function errorMessage(array $response): string
    {
        $messages = [];
        foreach (['message', 'errors', 'error'] as $key) {
            if (isset($response[$key])) {
                $this->collectMessages($response[$key], $messages);
            }
        }

        return $messages === [] ? 'The courier rejected the request. Review the order and credentials.' : implode('; ', array_slice($messages, 0, 5));
    }

    private function collectMessages(mixed $value, array &$messages): void
    {
        if (is_string($value) || is_numeric($value)) {
            $message = trim((string) $value);
            if ($message !== '') {
                $messages[] = mb_substr($message, 0, 240);
            }
            return;
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_string($key) && !is_int($key) && is_string($item)) {
                    $messages[] = mb_substr($key . ': ' . trim($item), 0, 240);
                } else {
                    $this->collectMessages($item, $messages);
                }
            }
        }
    }
}
