<?php

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class SumUpClientTest extends TestCase
{
    private const ACCESS = [
        'api_key' => 'sup_sk_test',
        'merchant_code' => 'M1234567',
        'affiliate_app_id' => 'org.example.sellhive',
        'affiliate_key' => 'aff_key',
    ];

    /** @var list<array{method: string, url: string, headers: array, body: ?string}> */
    private array $requests = [];

    private static function config(): Noodlehaus\Config
    {
        return new Noodlehaus\Config('{}', new Noodlehaus\Parser\Json(), true);
    }

    /** client with the given answers (status, body) in order of the requests */
    private function client(array $answers, ?array $access = self::ACCESS): SumUpClient
    {
        $settings = new class(new NullLogger(), $access) extends SettingService {
            public function __construct(NullLogger $logger, private ?array $access)
            {
                parent::__construct($logger);
            }

            public function sumUp(): ?array
            {
                return $this->access;
            }
        };
        $transport = function (string $method, string $url, array $headers, ?string $body) use (&$answers): array {
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
            $answer = array_shift($answers);
            return ['status' => $answer[0], 'body' => is_string($answer[1]) ? $answer[1] : json_encode($answer[1])];
        };
        return new SumUpClient(new NullLogger(), $settings, self::config(), $transport);
    }

    public function testCheckout(): void
    {
        $client = $this->client([[201, ['data' => ['client_transaction_id' => 'ctid-1', 'checkout_id' => 'ctid-1']]]]);

        $id = $client->checkout('rdr_1', 1350, 'Flohmarkt: 2 Spiele', 'sellhive-payment-7', 'https://example.org/backend/sumup/webhook');

        $this->assertSame('ctid-1', $id);
        $request = $this->requests[0];
        $this->assertSame('POST', $request['method']);
        $this->assertSame('https://api.sumup.com/v0.1/merchants/M1234567/readers/rdr_1/checkout', $request['url']);
        $this->assertContains('Authorization: Bearer sup_sk_test', $request['headers']);
        $this->assertSame([
            'total_amount' => ['value' => 1350, 'currency' => 'EUR'],
            'description' => 'Flohmarkt: 2 Spiele',
            'affiliate' => ['app_id' => 'org.example.sellhive', 'key' => 'aff_key', 'foreign_transaction_id' => 'sellhive-payment-7'],
            'return_url' => 'https://example.org/backend/sumup/webhook',
        ], json_decode($request['body'], true));
    }

    public function testCheckoutWithoutReturnUrl(): void
    {
        $client = $this->client([[201, ['data' => ['client_transaction_id' => 'ctid-2']]]]);
        $client->checkout('rdr_1', 500, 'x', 'ref', null);
        $this->assertArrayNotHasKey('return_url', json_decode($this->requests[0]['body'], true));
    }

    public function testCheckoutReaderOffline(): void
    {
        $client = $this->client([[422, ['errors' => ['type' => 'READER_OFFLINE', 'detail' => 'The device is offline.']]]]);
        try {
            $client->checkout('rdr_1', 500, 'x', 'ref', null);
            $this->fail('no exception');
        } catch (SumUpException $e) {
            $this->assertSame('READER_OFFLINE', $e->getErrorCode());
            $this->assertSame(422, $e->getStatus());
            $this->assertSame('The device is offline.', $e->getMessage());
        }
    }

    public function testCheckoutWithoutTransactionId(): void
    {
        $this->expectException(SumUpException::class);
        $this->client([[201, ['data' => []]]])->checkout('rdr_1', 500, 'x', 'ref', null);
    }

    public function testNotConfigured(): void
    {
        $client = $this->client([], null);
        $this->assertFalse($client->isConfigured());
        try {
            $client->listReaders();
            $this->fail('no exception');
        } catch (SumUpException $e) {
            $this->assertSame('not_configured', $e->getErrorCode());
            $this->assertSame(409, $e->getStatus());
        }
        $this->assertSame([], $this->requests);
    }

    public function testUnreachable(): void
    {
        $settings = new class(new NullLogger()) extends SettingService {
            public function sumUp(): ?array
            {
                return ['api_key' => 'k', 'merchant_code' => 'M1', 'affiliate_app_id' => 'a', 'affiliate_key' => 'b'];
            }
        };
        $client = new SumUpClient(new NullLogger(), $settings, self::config(), fn() => throw new RuntimeException('timeout'));
        try {
            $client->terminate('rdr_1');
            $this->fail('no exception');
        } catch (SumUpException $e) {
            $this->assertSame('unreachable', $e->getErrorCode());
            $this->assertSame(502, $e->getStatus());
        }
    }

    public function testFindTransaction(): void
    {
        $client = $this->client([
            [200, ['status' => 'SUCCESSFUL', 'transaction_code' => 'TX123', 'amount' => 13.5]],
            [404, ['message' => 'Resource not found', 'error_code' => 'NOT_FOUND']],
        ]);

        $this->assertSame('SUCCESSFUL', $client->findTransaction('ctid 1')['status']);
        $this->assertSame('https://api.sumup.com/v2.1/merchants/M1234567/transactions?client_transaction_id=ctid%201',
            $this->requests[0]['url']);
        $this->assertNull($client->findTransaction('ctid-2'));
    }

    public function testReaders(): void
    {
        $client = $this->client([
            [200, ['items' => [['id' => 'rdr_1', 'name' => 'Solo 1', 'status' => 'paired']]]],
            [200, ['data' => ['status' => 'ONLINE', 'state' => 'IDLE', 'battery_level' => 80]]],
            [201, ['id' => 'rdr_2', 'name' => 'Solo 2', 'status' => 'processing']],
            [200, ''],
        ]);

        $this->assertSame('rdr_1', $client->listReaders()[0]['id']);
        $this->assertSame('ONLINE', $client->readerStatus('rdr_1')['status']);
        $this->assertSame('rdr_2', $client->createReader('ABCD1234', 'Solo 2')['id']);
        $this->assertSame(['pairing_code' => 'ABCD1234', 'name' => 'Solo 2'], json_decode($this->requests[2]['body'], true));
        $client->deleteReader('rdr_2');
        $this->assertSame(['GET', 'GET', 'POST', 'DELETE'], array_column($this->requests, 'method'));
        $this->assertSame('https://api.sumup.com/v0.1/merchants/M1234567/readers/rdr_1/status', $this->requests[1]['url']);
    }

    public function testErrorFormats(): void
    {
        $this->assertSame(['code' => 'READER_BUSY', 'detail' => 'There is a pending checkout for the device.'],
            SumUpClient::errorOf(['errors' => ['type' => 'READER_BUSY', 'detail' => 'There is a pending checkout for the device.']], 422));
        $this->assertSame(['code' => 'READER_OFFLINE', 'detail' => 'The device is offline.'],
            SumUpClient::errorOf(['type' => 'https://developer.sumup.com/problem/reader-offline', 'title' => 'Offline', 'detail' => 'The device is offline.'], 422));
        $this->assertSame(['code' => 'NOT_FOUND', 'detail' => 'Resource not found'],
            SumUpClient::errorOf(['message' => 'Resource not found', 'error_code' => 'NOT_FOUND'], 404));
        $this->assertSame(['code' => 'HTTP_422', 'detail' => '{"return_url":["must be a valid URL"]}'],
            SumUpClient::errorOf(['errors' => ['return_url' => ['must be a valid URL']]], 422));
        $this->assertSame(['code' => 'HTTP_500', 'detail' => 'HTTP status 500'], SumUpClient::errorOf([], 500));
    }

    public function testSumUpSettings(): void
    {
        $settings = [
            'sumup_api_key' => 'k', 'sumup_merchant_code' => 'M1', 'sumup_affiliate_app_id' => 'a', 'sumup_affiliate_key' => 'b',
        ];
        $this->assertSame(['api_key' => 'k', 'merchant_code' => 'M1', 'affiliate_app_id' => 'a', 'affiliate_key' => 'b'],
            SettingService::sumUpOf($settings));
        $this->assertNull(SettingService::sumUpOf(['sumup_affiliate_key' => ''] + $settings));
        $this->assertNull(SettingService::sumUpOf([]));

        $masked = SettingService::masked(['sumup_api_key' => 'sup_sk_secret', 'sumup_affiliate_key' => '', 'sumup_merchant_code' => 'M1']);
        $this->assertSame(['sumup_api_key' => '***', 'sumup_affiliate_key' => '', 'sumup_merchant_code' => 'M1'], $masked);

        $checked = SettingService::validate(['sumup_api_key' => ' sup_sk_1 ', 'sumup_merchant_code' => "M\n1"],
            ['sumup_api_key', 'sumup_merchant_code']);
        $this->assertSame(['sumup_api_key' => 'sup_sk_1'], $checked['values']);
        $this->assertSame(['sumup_merchant_code'], $checked['invalid']);
    }

    public function testEntriesOfItems(): void
    {
        $this->assertSame([
            ['reported' => 4, 'id' => 4, 'donation' => 0],
            ['reported' => 5, 'id' => 5, 'donation' => 150],
            ['reported' => 7, 'id' => null, 'donation' => 0],
            ['reported' => ['donation' => 1], 'id' => null, 'donation' => 1],
        ], SaleBookingService::entriesOf([['id' => 4], ['id' => 5, 'donation' => 150], 7, ['donation' => 1]]));
    }
}
