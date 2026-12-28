<?php

namespace Tests\Unit\Services\MercadoPago;

use App\Services\MercadoPago\WebhookSignature;
use Tests\TestCase;

class WebhookSignatureTest extends TestCase
{
    private const SECRET = 'segredo-da-aplicacao';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.mercadopago.webhook_secret' => self::SECRET]);
    }

    /**
     * Build the header that the gateway would send for the given parts.
     */
    private function header(string $message, string $timestamp = '1704908010', string $secret = self::SECRET): string
    {
        return 'ts='.$timestamp.',v1='.hash_hmac('sha256', $message, $secret);
    }

    public function testAcceptsTheNotificationSignedWithTheSecretOverTheThreeParts(): void
    {
        $header = $this->header('id:123456;request-id:req-1;ts:1704908010;');

        $this->assertTrue((new WebhookSignature())->isValid($header, 'req-1', '123456'));
    }

    public function testLeavesOutThePartThatTheRequestDidNotBring(): void
    {
        $withoutRequestId = $this->header('id:123456;ts:1704908010;');
        $withoutDataId = $this->header('request-id:req-1;ts:1704908010;');

        $this->assertTrue((new WebhookSignature())->isValid($withoutRequestId, null, '123456'));
        $this->assertTrue((new WebhookSignature())->isValid($withoutRequestId, '', '123456'));
        $this->assertTrue((new WebhookSignature())->isValid($withoutDataId, 'req-1', null));
    }

    public function testTheIdOfThePaymentIsComparedInLowercase(): void
    {
        $header = $this->header('id:abc123;request-id:req-1;ts:1704908010;');

        $this->assertTrue((new WebhookSignature())->isValid($header, 'req-1', 'ABC123'));
    }

    public function testRefusesAnotherPaymentIdAnotherRequestIdOrAnotherTimestamp(): void
    {
        $header = $this->header('id:123456;request-id:req-1;ts:1704908010;');
        $signature = new WebhookSignature();

        $this->assertFalse($signature->isValid($header, 'req-1', '654321'));
        $this->assertFalse($signature->isValid($header, 'req-2', '123456'));
        $this->assertFalse($signature->isValid(str_replace('ts=1704908010', 'ts=1704908011', $header), 'req-1', '123456'));
    }

    public function testRefusesASignatureMadeWithAnotherSecret(): void
    {
        $header = $this->header('id:123456;request-id:req-1;ts:1704908010;', secret: 'outro-segredo');

        $this->assertFalse((new WebhookSignature())->isValid($header, 'req-1', '123456'));
    }

    public function testRefusesAHeaderThatIsMissingOrIncomplete(): void
    {
        $signature = new WebhookSignature();

        $this->assertFalse($signature->isValid(null, 'req-1', '123456'));
        $this->assertFalse($signature->isValid('', 'req-1', '123456'));
        $this->assertFalse($signature->isValid('ts=1704908010', 'req-1', '123456'));
        $this->assertFalse($signature->isValid('v1=abc', 'req-1', '123456'));
        $this->assertFalse($signature->isValid('ts=,v1=', 'req-1', '123456'));
        $this->assertFalse($signature->isValid('lixo', 'req-1', '123456'));
    }

    public function testWithoutAConfiguredSecretNothingIsValid(): void
    {
        $header = $this->header('id:123456;request-id:req-1;ts:1704908010;', secret: '');

        foreach ([null, ''] as $secret) {
            config(['services.mercadopago.webhook_secret' => $secret]);

            $this->assertFalse((new WebhookSignature())->isValid($header, 'req-1', '123456'));
        }
    }
}
