<?php

declare(strict_types=1);

namespace App\Services;

final class CredentialVault
{
    public static function encrypt(array $credentials): string
    {
        $key = self::key();
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt(json_encode($credentials, JSON_THROW_ON_ERROR), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            throw new \RuntimeException('Courier credentials could not be encrypted.');
        }
        $mac = hash_hmac('sha256', $iv . $ciphertext, $key, true);
        return 'openssl:' . base64_encode($iv . $mac . $ciphertext);
    }

    public static function decrypt(?string $encrypted): array
    {
        if ($encrypted === null || !str_starts_with($encrypted, 'openssl:')) {
            return [];
        }
        $raw = base64_decode(substr($encrypted, 8), true);
        if ($raw === false || strlen($raw) < 48) {
            return [];
        }
        $iv = substr($raw, 0, 16);
        $mac = substr($raw, 16, 32);
        $ciphertext = substr($raw, 48);
        try {
            $key = self::key();
            $expected = hash_hmac('sha256', $iv . $ciphertext, $key, true);
            if (!hash_equals($mac, $expected)) {
                return [];
            }
            $json = openssl_decrypt($ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
            return is_string($json) ? (json_decode($json, true) ?: []) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function key(): string
    {
        $configured = (string) (getenv('CREDENTIALS_ENCRYPTION_KEY') ?: '');
        if ($configured === '') {
            throw new \RuntimeException('CREDENTIALS_ENCRYPTION_KEY is required before storing courier credentials.');
        }
        $decoded = base64_decode($configured, true);
        if ($decoded !== false && strlen($decoded) === 32) {
            return $decoded;
        }
        return hash('sha256', $configured, true);
    }
}
