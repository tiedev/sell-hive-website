<?php

use Noodlehaus\Config;
use Psr\Log\LoggerInterface as Logger;

/**
 * SumUp Cloud API for the SumUp Solo (https://developer.sumup.com/terminal-payments/cloud-api): pair readers,
 * start and terminate a checkout on a reader, look up the transaction. Access from the settings (page
 * "Einstellungen", SettingService::sumUp()).
 *
 * The HTTP requests go through a transport (default: curl), replaceable in tests:
 * fn(string $method, string $url, array $headers, ?string $body): array{status: int, body: string}
 */
class SumUpClient
{
    public const BASE_URL = 'https://api.sumup.com';

    private Logger $logger;
    private SettingService $settings;
    private string $baseUrl;
    /** @var callable */
    private $transport;

    public function __construct(Logger $logger, SettingService $settings, Config $config, ?callable $transport = null)
    {
        // config sumup.baseUrl: only for tests against a mock server
        $this->baseUrl = rtrim((string)($config->get('sumup.baseUrl') ?: self::BASE_URL), '/');
        $this->logger = $logger;
        $this->settings = $settings;
        $this->transport = $transport ?? self::curlTransport(...);
    }

    /** the four settings are filled */
    public function isConfigured(): bool
    {
        return $this->settings->sumUp() !== null;
    }

    /** readers of the account (id, name, status, device {identifier, model}, ...) */
    public function listReaders(): array
    {
        $out = $this->request('GET', $this->merchantPath('/readers'));
        return is_array($out['items'] ?? null) ? $out['items'] : [];
    }

    /** pairs a Solo with the code it shows (Connections > API > Connect, valid for 5 minutes) */
    public function createReader(string $pairingCode, string $name): array
    {
        return $this->request('POST', $this->merchantPath('/readers'), ['pairing_code' => $pairingCode, 'name' => $name]);
    }

    public function deleteReader(string $readerId): void
    {
        $this->request('DELETE', $this->merchantPath('/readers/' . rawurlencode($readerId)));
    }

    /** last known status of the reader: status (ONLINE / OFFLINE), state, battery_level, ... */
    public function readerStatus(string $readerId): array
    {
        $out = $this->request('GET', $this->merchantPath('/readers/' . rawurlencode($readerId) . '/status'));
        return is_array($out['data'] ?? null) ? $out['data'] : [];
    }

    /**
     * Starts a card payment on the reader; the result comes later (webhook to $returnUrl or findTransaction()).
     *
     * @param int $amount cent
     * @param string $reference own id of the payment (affiliate foreign_transaction_id)
     * @return string client_transaction_id
     */
    public function checkout(string $readerId, int $amount, string $description, string $reference, ?string $returnUrl): string
    {
        $sumUp = $this->access();
        $body = [
            'total_amount' => ['value' => $amount, 'currency' => 'EUR'],
            'description' => $description,
            'affiliate' => [
                'app_id' => $sumUp['affiliate_app_id'],
                'key' => $sumUp['affiliate_key'],
                'foreign_transaction_id' => $reference,
            ],
        ];
        if ($returnUrl !== null) {
            $body['return_url'] = $returnUrl;
        }
        $out = $this->request('POST', $this->merchantPath('/readers/' . rawurlencode($readerId) . '/checkout'), $body);
        $id = $out['data']['client_transaction_id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new SumUpException('checkout without client_transaction_id', 'invalid_response', 502);
        }
        return $id;
    }

    /** cancels the payment waiting on the reader (only while it waits for the card or PIN; no confirmation) */
    public function terminate(string $readerId): void
    {
        $this->request('POST', $this->merchantPath('/readers/' . rawurlencode($readerId) . '/terminate'));
    }

    /**
     * the transaction of a checkout (status SUCCESSFUL, FAILED, CANCELLED, PENDING, ...; transaction_code, amount in
     * euro), null if SumUp does not know it (yet)
     */
    public function findTransaction(string $clientTransactionId): ?array
    {
        try {
            return $this->request('GET', '/v2.1/merchants/' . rawurlencode($this->access()['merchant_code'])
                . '/transactions?client_transaction_id=' . rawurlencode($clientTransactionId));
        } catch (SumUpException $e) {
            if ($e->getStatus() === 404) {
                return null;
            }
            throw $e;
        }
    }

    private function merchantPath(string $path): string
    {
        return '/v0.1/merchants/' . rawurlencode($this->access()['merchant_code']) . $path;
    }

    private function access(): array
    {
        $sumUp = $this->settings->sumUp();
        if ($sumUp === null) {
            throw new SumUpException('SumUp is not configured (page Einstellungen)', 'not_configured', 409);
        }
        return $sumUp;
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        $headers = [
            'Authorization: Bearer ' . $this->access()['api_key'],
            'Accept: application/json',
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        try {
            $answer = ($this->transport)($method, $this->baseUrl . $path, $headers,
                $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES));
        } catch (Throwable $e) {
            $this->logger->error("SumUp $method $path failed: " . $e->getMessage());
            throw new SumUpException('SumUp not reachable', 'unreachable', 502, $e);
        }
        $status = $answer['status'];
        $decoded = json_decode($answer['body'], true);
        $decoded = is_array($decoded) ? $decoded : [];
        if ($status >= 200 && $status < 300) {
            $this->logger->debug("SumUp $method $path: $status");
            return $decoded;
        }
        $error = self::errorOf($decoded, $status);
        $this->logger->warning("SumUp $method $path: $status {$error['code']} {$error['detail']}");
        throw new SumUpException($error['detail'], $error['code'], $status);
    }

    /**
     * code and text of an error answer: {"errors": {"type", "detail"}}, problem+json {"type", "title", "detail"} or
     * {"error_code", "message"}; code e.g. READER_OFFLINE, READER_BUSY, INVALID_AFFILIATE_KEY
     *
     * @return array{code: string, detail: string}
     */
    public static function errorOf(array $body, int $status): array
    {
        $errors = is_array($body['errors'] ?? null) ? $body['errors'] : $body;
        $code = $errors['type'] ?? $errors['error_code'] ?? $body['error_code'] ?? null;
        if (is_string($code) && str_starts_with($code, 'http')) {
            // problem type URL like https://developer.sumup.com/problem/reader-offline
            $code = strtoupper(str_replace('-', '_', basename($code)));
        }
        $detail = $errors['detail'] ?? $errors['message'] ?? $body['title'] ?? $body['message'] ?? null;
        if ($detail === null && $errors !== $body) {
            // validation errors: {"errors": {"field": ["is invalid"]}}
            $detail = json_encode($errors, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        return [
            'code' => is_string($code) && $code !== '' ? $code : 'HTTP_' . $status,
            'detail' => is_string($detail) ? mb_substr($detail, 0, 250) : 'HTTP status ' . $status,
        ];
    }

    private static function curlTransport(string $method, string $url, array $headers, ?string $body): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $answer = curl_exec($curl);
        if ($answer === false) {
            $error = curl_error($curl);
            throw new RuntimeException($error);
        }
        return ['status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'body' => $answer];
    }
}
