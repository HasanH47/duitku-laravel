<?php

use Duitku\Laravel\Data\CardTokenDetail;
use Duitku\Laravel\Data\CreditCardActionResponse;
use Duitku\Laravel\Data\CreditCardDetail;
use Duitku\Laravel\Data\CustomerDetail;
use Duitku\Laravel\Data\PaymentRequest;
use Duitku\Laravel\Exceptions\DuitkuApiException;
use Duitku\Laravel\Facades\Duitku;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Config::set('duitku.merchant_code', 'D1234');
    Config::set('duitku.api_key', 'test-api-key');
    Config::set('duitku.sandbox_mode', true);
    Config::set('duitku.retry_times', 0);
    Config::set('duitku.retry_sleep', 0);
});

function ccPaymentRequest(?string $merchantCustomerId = 'CUST-001'): PaymentRequest
{
    return new PaymentRequest(
        amount: 50000,
        merchantOrderId: 'CC-ORDER-001',
        productDetails: 'Credit Card Purchase',
        email: 'buyer@example.test',
        paymentMethod: 'VC',
        customerVaName: 'Buyer Name',
        callbackUrl: 'https://merchant.test/callback',
        returnUrl: 'https://merchant.test/return',
        customerDetail: $merchantCustomerId !== null ? new CustomerDetail(
            firstName: 'Buyer',
            lastName: 'Name',
            email: 'buyer@example.test',
            phoneNumber: '08123456789',
            merchantCustomerId: $merchantCustomerId,
        ) : null,
        creditCardDetail: $merchantCustomerId !== null ? new CreditCardDetail(saveCardToken: 1) : null,
    );
}

test('createTransaction calls direct credit card endpoint with simple sha256 headers', function () {
    Http::fake([
        'https://api-sandbox.duitku.com/api/merchant/creditcard' => Http::response([
            'merchantCode' => 'D1234',
            'reference' => 'REF-CC-001',
            'paymentUrl' => 'https://sandbox.duitku.com/creditcard/REF-CC-001',
            'statusCode' => '00',
            'statusMessage' => 'SUCCESS',
        ], 200),
    ]);

    $response = Duitku::creditCard()->createTransaction(ccPaymentRequest());

    expect($response->reference)->toBe('REF-CC-001')
        ->and($response->paymentUrl)->toBe('https://sandbox.duitku.com/creditcard/REF-CC-001');

    Http::assertSent(function (Request $request) {
        $timestamp = $request->header('x-duitku-timestamp')[0] ?? '';
        $expectedSignature = hash('sha256', 'D1234'.$timestamp.'test-api-key');

        return $request->method() === 'POST'
            && $request->url() === 'https://api-sandbox.duitku.com/api/merchant/creditcard'
            && $request->hasHeader('x-duitku-merchantcode', 'D1234')
            && ! $request->hasHeader('x-duitku-merchant')
            && $request->header('x-duitku-signature')[0] === $expectedSignature
            && $request['merchantOrderId'] === 'CC-ORDER-001'
            && $request['paymentMethod'] === 'VC';
    });
});

test('chargeToken posts tokenId and merchantCustomerId with simple sha256 headers', function () {
    Http::fake([
        'https://api-sandbox.duitku.com/api/merchant/creditcard/payment-tokens' => Http::response([
            'merchantCode' => 'D1234',
            'reference' => 'REF-TOK-001',
            'paymentUrl' => 'https://sandbox.duitku.com/creditcard/REF-TOK-001',
            'statusCode' => '00',
            'statusMessage' => 'SUCCESS',
        ], 200),
    ]);

    $response = Duitku::creditCard()->chargeToken(ccPaymentRequest(), 'TOK-12345');

    expect($response->reference)->toBe('REF-TOK-001');

    Http::assertSent(function (Request $request) {
        $timestamp = $request->header('x-duitku-timestamp')[0] ?? '';
        $expectedSignature = hash('sha256', 'D1234'.$timestamp.'test-api-key');

        return $request->method() === 'POST'
            && $request->url() === 'https://api-sandbox.duitku.com/api/merchant/creditcard/payment-tokens'
            && $request->hasHeader('x-duitku-merchantcode', 'D1234')
            && $request->header('x-duitku-signature')[0] === $expectedSignature
            && $request['tokenId'] === 'TOK-12345'
            && $request['customerDetail']['merchantCustomerId'] === 'CUST-001';
    });
});

test('void signs exact transmitted json body with x-duitku-merchant header', function () {
    Http::fake([
        'https://api-sandbox.duitku.com/card/api/creditcard/void' => Http::response([
            'resultCode' => '00',
            'resultMessage' => 'SUCCESS',
            'amount' => '50000',
        ], 200),
    ]);

    $response = Duitku::creditCard()->void('REF-CC-001', 'TR-100');

    expect($response)->toBeInstanceOf(CreditCardActionResponse::class)
        ->and($response->isSuccessful())->toBeTrue()
        ->and($response->resultCode)->toBe('00')
        ->and($response->amount)->toBe('50000');

    Http::assertSent(function (Request $request) {
        $body = $request->body();
        $timestamp = $request->header('x-duitku-timestamp')[0] ?? '';
        $expectedSignature = hash('sha256', 'D1234'.$timestamp.$body.'test-api-key');

        return $request->method() === 'POST'
            && $request->url() === 'https://api-sandbox.duitku.com/card/api/creditcard/void'
            && $request->hasHeader('x-duitku-merchant', 'D1234')
            && ! $request->hasHeader('x-duitku-merchantcode')
            && $request->header('x-duitku-signature')[0] === $expectedSignature
            && $body === json_encode(['reference' => 'REF-CC-001', 'transNo' => 'TR-100']);
    });
});

test('refund supports full refund without amount and partial refund with string amount', function () {
    Http::fake([
        'https://api-sandbox.duitku.com/card/api/creditcard/refund' => Http::sequence()
            ->push(['resultCode' => '00', 'resultMessage' => 'FULL REFUND SUCCESS'], 200)
            ->push(['resultCode' => '00', 'resultMessage' => 'PARTIAL REFUND SUCCESS', 'amount' => '25000'], 200),
    ]);

    $full = Duitku::creditCard()->refund('REF-CC-001');
    $partial = Duitku::creditCard()->refund('REF-CC-001', amount: 25000, transNo: 'TR-200');

    expect($full->isSuccessful())->toBeTrue()
        ->and($full->amount)->toBeNull()
        ->and($partial->isSuccessful())->toBeTrue()
        ->and($partial->amount)->toBe('25000');

    $recorded = Http::recorded();
    expect($recorded)->toHaveCount(2);

    [$fullReq] = $recorded[0];
    $fullBody = $fullReq->body();
    $fullTs = $fullReq->header('x-duitku-timestamp')[0] ?? '';
    expect($fullReq->url())->toBe('https://api-sandbox.duitku.com/card/api/creditcard/refund')
        ->and($fullReq->hasHeader('x-duitku-merchant', 'D1234'))->toBeTrue()
        ->and($fullBody)->toBe(json_encode(['reference' => 'REF-CC-001', 'transNo' => '']))
        ->and($fullReq->header('x-duitku-signature')[0])->toBe(hash('sha256', 'D1234'.$fullTs.$fullBody.'test-api-key'));

    [$partialReq] = $recorded[1];
    $partialBody = $partialReq->body();
    $partialTs = $partialReq->header('x-duitku-timestamp')[0] ?? '';
    expect($partialBody)->toBe(json_encode(['reference' => 'REF-CC-001', 'transNo' => 'TR-200', 'amount' => '25000']))
        ->and($partialReq->header('x-duitku-signature')[0])->toBe(hash('sha256', 'D1234'.$partialTs.$partialBody.'test-api-key'));
});

test('capture signs exact body with PublisherOrderId key', function () {
    Http::fake([
        'https://api-sandbox.duitku.com/card/api/creditcard/capture' => Http::response([
            'resultCode' => '00',
            'resultMessage' => 'CAPTURED',
            'publisherOrderId' => 'PUB-001',
        ], 200),
    ]);

    $response = Duitku::creditCard()->capture('PUB-001');

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->publisherOrderId)->toBe('PUB-001');

    Http::assertSent(function (Request $request) {
        $body = $request->body();
        $timestamp = $request->header('x-duitku-timestamp')[0] ?? '';
        $expectedSignature = hash('sha256', 'D1234'.$timestamp.$body.'test-api-key');

        return $request->method() === 'POST'
            && $request->url() === 'https://api-sandbox.duitku.com/card/api/creditcard/capture'
            && $request->hasHeader('x-duitku-merchant', 'D1234')
            && $request->header('x-duitku-signature')[0] === $expectedSignature
            && $body === json_encode(['PublisherOrderId' => 'PUB-001']);
    });
});

test('getToken, updateToken, and deleteToken call token management endpoints with simple headers', function () {
    Http::fake([
        'https://api-sandbox.duitku.com/card/api/tokens/TOK_123.abc-1' => Http::sequence()
            ->push([
                'resultCode' => '00',
                'resultMessage' => 'SUCCESS',
                'data' => [
                    'tokenId' => 'TOK_123.abc-1',
                    'merchantCustomerId' => 'CUST-001',
                    'status' => 'ACTIVE',
                    'expiredDate' => '2028-12',
                    'registerDate' => '2026-10-22',
                    'merchantCode' => 'D1234',
                    'merchantCustomerEmail' => 'buyer@example.test',
                    'cardDetail' => ['maskedCard' => '411111******1111'],
                ],
            ], 200)
            ->push(['resultCode' => '00', 'resultMessage' => 'UPDATED'], 200)
            ->push(['resultCode' => '00', 'resultMessage' => 'DELETED'], 200),
    ]);

    $detail = Duitku::creditCard()->getToken('TOK_123.abc-1');
    $updated = Duitku::creditCard()->updateToken('TOK_123.abc-1', false);
    $deleted = Duitku::creditCard()->deleteToken('TOK_123.abc-1');

    expect($detail)->toBeInstanceOf(CardTokenDetail::class)
        ->and($detail->tokenId)->toBe('TOK_123.abc-1')
        ->and($detail->merchantCustomerId)->toBe('CUST-001')
        ->and($detail->status)->toBe('ACTIVE')
        ->and($detail->expiredDate)->toBe('2028-12')
        ->and($detail->registerDate)->toBe('2026-10-22')
        ->and($detail->merchantCode)->toBe('D1234')
        ->and($detail->merchantCustomerEmail)->toBe('buyer@example.test')
        ->and($detail->cardDetail)->toBe(['maskedCard' => '411111******1111'])
        ->and($updated->resultMessage)->toBe('UPDATED')
        ->and($deleted->resultMessage)->toBe('DELETED');

    $recorded = Http::recorded();
    expect($recorded)->toHaveCount(3);

    [$getReq] = $recorded[0];
    [$putReq] = $recorded[1];
    [$delReq] = $recorded[2];

    foreach ([$getReq, $putReq, $delReq] as $req) {
        $ts = $req->header('x-duitku-timestamp')[0] ?? '';
        expect($req->url())->toBe('https://api-sandbox.duitku.com/card/api/tokens/TOK_123.abc-1')
            ->and($req->hasHeader('x-duitku-merchantcode', 'D1234'))->toBeTrue()
            ->and($req->header('x-duitku-signature')[0])->toBe(hash('sha256', 'D1234'.$ts.'test-api-key'));
    }

    expect($getReq->method())->toBe('GET')
        ->and($putReq->method())->toBe('PUT')
        ->and($putReq['status'])->toBeFalse()
        ->and($delReq->method())->toBe('DELETE');
});

test('mutation endpoints do not retry on 500 even when retry_times is configured', function (string $action) {
    Config::set('duitku.retry_times', 2);
    Config::set('duitku.retry_sleep', 0);

    Http::fake([
        'https://api-sandbox.duitku.com/*' => Http::response(['message' => 'Server Error'], 500),
    ]);

    $call = match ($action) {
        'createTransaction' => fn () => Duitku::creditCard()->createTransaction(ccPaymentRequest()),
        'chargeToken' => fn () => Duitku::creditCard()->chargeToken(ccPaymentRequest(), 'TOK-1'),
        'void' => fn () => Duitku::creditCard()->void('REF-1'),
        'refund' => fn () => Duitku::creditCard()->refund('REF-1'),
        'capture' => fn () => Duitku::creditCard()->capture('PUB-1'),
    };

    expect($call)->toThrow(RequestException::class);
    Http::assertSentCount(1);
})->with(['createTransaction', 'chargeToken', 'void', 'refund', 'capture']);

test('getToken retries on transient 500 when retry_times is configured', function () {
    Config::set('duitku.retry_times', 2);
    Config::set('duitku.retry_sleep', 0);

    Http::fake([
        'https://api-sandbox.duitku.com/card/api/tokens/TOK-RETRY' => Http::sequence()
            ->push(['message' => 'Temporary Error'], 500)
            ->push([
                'resultCode' => '00',
                'resultMessage' => 'SUCCESS',
                'data' => [
                    'tokenId' => 'TOK-RETRY',
                    'merchantCustomerId' => 'CUST-001',
                    'status' => 'ACTIVE',
                ],
            ], 200),
    ]);

    $detail = Duitku::creditCard()->getToken('TOK-RETRY');

    expect($detail->tokenId)->toBe('TOK-RETRY');
    Http::assertSentCount(2);
});

test('validation rejects path traversal tokenId, missing merchantCustomerId, invalid refund amount, and empty identifiers', function () {
    Http::fake();

    expect(fn () => Duitku::creditCard()->getToken('../bad'))->toThrow(ValidationException::class);
    expect(fn () => Duitku::creditCard()->updateToken('../bad', true))->toThrow(ValidationException::class);
    expect(fn () => Duitku::creditCard()->deleteToken('../bad'))->toThrow(ValidationException::class);
    expect(fn () => Duitku::creditCard()->chargeToken(ccPaymentRequest(merchantCustomerId: null), 'TOK-1'))->toThrow(ValidationException::class);
    expect(fn () => Duitku::creditCard()->refund('REF-1', amount: 0))->toThrow(ValidationException::class);
    expect(fn () => Duitku::creditCard()->refund('REF-1', amount: -500))->toThrow(ValidationException::class);
    expect(fn () => Duitku::creditCard()->void(''))->toThrow(ValidationException::class);
    expect(fn () => Duitku::creditCard()->capture(''))->toThrow(ValidationException::class);

    Http::assertNothingSent();
});

test('non-00 resultCode throws DuitkuApiException for action and token responses', function () {
    Http::fake([
        'https://api-sandbox.duitku.com/card/api/creditcard/void' => Http::response([
            'resultCode' => '05',
            'resultMessage' => 'Transaction cannot be voided',
        ], 200),
        'https://api-sandbox.duitku.com/card/api/tokens/TOK-BAD' => Http::response([
            'resultCode' => '14',
            'resultMessage' => 'Token not found',
        ], 200),
    ]);

    expect(fn () => Duitku::creditCard()->void('REF-1'))
        ->toThrow(DuitkuApiException::class, 'Transaction cannot be voided');

    expect(fn () => Duitku::creditCard()->getToken('TOK-BAD'))
        ->toThrow(DuitkuApiException::class, 'Token not found');
});
