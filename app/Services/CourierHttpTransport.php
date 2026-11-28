<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use RuntimeException;

final class CourierHttpTransport
{
    public function __construct(private readonly ?Closure $transport = null)
    {
    }

    public function send(string $url, array $headers, ?string $body, string $provider): array
    {
        if ($this->transport !== null) {
            return ($this->transport)($url, $headers, $body);
        }
        if (!function_exists('curl_init')) {
            return $this->sendWithCurlBinary($url, $headers, $body, $provider);
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException("Could not initialize the {$provider} API request.");
        }
        $options = [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
        ];
        if ($body === null) {
            $options[CURLOPT_HTTPGET] = true;
        } else {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);
        $responseBody = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($handle);
        curl_close($handle);

        if (!is_string($responseBody)) {
            throw new RuntimeException("Could not reach {$provider}: " . ($curlError ?: 'the request failed.'));
        }

        return ['status' => $status, 'body' => $responseBody];
    }

    private function sendWithCurlBinary(string $url, array $headers, ?string $body, string $provider): array
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException('PHP cURL is unavailable and the curl command cannot be started.');
        }

        $binary = $this->findCurlBinary();
        if ($binary === null) {
            throw new RuntimeException('PHP cURL is unavailable and no curl executable could be found.');
        }

        $config = [
            'url = ' . $this->quoteCurlConfig($url),
            'silent',
            'show-error',
            'connect-timeout = 5',
            'max-time = 20',
            'write-out = ' . $this->quoteCurlConfig("\n%{http_code}"),
        ];
        foreach ($headers as $header) {
            $config[] = 'header = ' . $this->quoteCurlConfig((string) $header);
        }
        $config[] = 'request = ' . $this->quoteCurlConfig($body === null ? 'GET' : 'POST');
        if ($body !== null) {
            $config[] = 'data = ' . $this->quoteCurlConfig($body);
        }

        $process = proc_open(
            [$binary, '--config', '-'],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            dirname($binary)
        );
        if (!is_resource($process)) {
            throw new RuntimeException("Could not start curl for the {$provider} request.");
        }

        $configuration = implode("\n", $config) . "\n";
        $written = 0;
        while ($written < strlen($configuration)) {
            $length = fwrite($pipes[0], substr($configuration, $written));
            if ($length === false || $length === 0) {
                fclose($pipes[0]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                throw new RuntimeException("Could not pass the {$provider} request to curl.");
            }
            $written += $length;
        }
        fclose($pipes[0]);
        $responseBody = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $curlError = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if (!is_string($responseBody) || !is_string($curlError) || $exitCode !== 0) {
            $message = trim((string) $curlError);
            throw new RuntimeException("Could not reach {$provider}: " . ($message !== '' ? $message : 'the request failed.'));
        }
        if (!preg_match('/\r?\n([0-9]{3})\s*$/', $responseBody, $matches, PREG_OFFSET_CAPTURE)) {
            throw new RuntimeException("Could not read the HTTP status from the {$provider} response.");
        }

        return [
            'status' => (int) $matches[1][0],
            'body' => substr($responseBody, 0, $matches[0][1]),
        ];
    }

    private function findCurlBinary(): ?string
    {
        $name = PHP_OS_FAMILY === 'Windows' ? 'curl.exe' : 'curl';
        $directories = [dirname(PHP_BINARY), PHP_BINDIR];
        if (PHP_OS_FAMILY === 'Windows') {
            $directories[] = dirname(PHP_BINDIR) . DIRECTORY_SEPARATOR . 'apache'
                . DIRECTORY_SEPARATOR . 'bin';
        }
        $path = getenv('PATH');
        if (is_string($path) && $path !== '') {
            $directories = array_merge($directories, explode(PATH_SEPARATOR, $path));
        }

        foreach (array_unique($directories) as $directory) {
            $candidate = rtrim($directory, "\\/") . DIRECTORY_SEPARATOR . $name;
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function quoteCurlConfig(string $value): string
    {
        return '"' . str_replace(
            ["\\", '"', "\r", "\n"],
            ["\\\\", '\\"', '\\r', '\\n'],
            $value
        ) . '"';
    }
}
