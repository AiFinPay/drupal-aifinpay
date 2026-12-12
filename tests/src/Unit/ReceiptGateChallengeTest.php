<?php

declare(strict_types=1);

namespace Drupal\Tests\aifinpay\Unit;

use Drupal\aifinpay\Protocol\ReceiptGate;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The 402 steps, as the hosted 402 and @aifinpay/gate 0.17.1 word them.
 */
#[Group('aifinpay')]
final class ReceiptGateChallengeTest extends UnitTestCase {

  public function testHowToPayIsTheHostedText(): void {
    $body = ReceiptGate::challenge('mrc_test', '/articles/one', 'complex', 'https://api.aifinpay.io/');
    $this->assertSame([
      'POST https://api.aifinpay.io/v1/quote {"merchant_id":"mrc_test","resource":"/articles/one","tier":"complex","scope":"exact","requests":10,"payer":"<your wallet address>","quote_authorization":"<signed by the payer wallet>"} — payer and quote_authorization are required: quote_authorization is {payer, nonce, expires_at, signature}, the payer wallet\'s signature of the statement documented for POST /v1/quote in https://api.aifinpay.io/openapi.json; raise requests to buy more than the minimum batch; check amount, scope, expiry and payer before paying',
      'settle the quoted batch on-chain from your own wallet by sending the quote\'s settlement_call exactly as returned; a quote without settlement_call is not payable',
      'POST https://api.aifinpay.io/v1/pay {quote_id, chain, asset, tx_ref, payment_authorization} + Idempotency-Key header -> quota receipt (wallet-signature-v1). Keep the quote until you hold the receipt; on a timeout retry with the same key and tx_ref — never pay again',
      'retry this request with headers: AIFP-Receipt: <receipt JWT> and AIFP-Agent-Id: <the address that paid>',
    ], $body['how_to_pay']);
  }

  public function testQuoteExampleIsTheRequestToSend(): void {
    foreach (ReceiptGate::MIN_REQUESTS as $tier => $min) {
      $step = ReceiptGate::challenge('mrc_test', '/paid/*', $tier, 'https://api.example')['how_to_pay'][0];
      $this->assertSame(1, preg_match('/^POST https:\/\/api\.example\/v1\/quote (\{.*?\}) — /u', $step, $m), $tier);
      $this->assertSame([
        'merchant_id' => 'mrc_test',
        'resource' => '/paid/*',
        'tier' => $tier,
        'scope' => 'exact',
        'requests' => $min,
        'payer' => '<your wallet address>',
        'quote_authorization' => '<signed by the payer wallet>',
      ], json_decode($m[1], TRUE, 4, JSON_THROW_ON_ERROR), $tier);
      $this->assertStringContainsString(' in https://api.example/openapi.json;', $step, $tier);
    }
  }

}
