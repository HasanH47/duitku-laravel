<?php

namespace Duitku\Laravel\Services;

use Duitku\Laravel\Concerns\InteractsWithApi;
use Duitku\Laravel\Data\CardTokenDetail;
use Duitku\Laravel\Data\CreditCardActionResponse;
use Duitku\Laravel\Data\PaymentRequest;
use Duitku\Laravel\Data\PaymentResponse;
use Duitku\Laravel\Http\Client;
use Duitku\Laravel\Support\DuitkuConfig;
use Illuminate\Support\Facades\Validator;

class CreditCard
{
    use InteractsWithApi;

    public function __construct(private DuitkuConfig $config) {}

    public function createTransaction(PaymentRequest $request): PaymentResponse
    {
        $payload = $request->validatedPayload($this->config->getDefaultExpiry());
        $client = new Client($this->config);

        $response = $client->request($this->config->getApiHost(), retryable: false)
            ->withHeaders($this->simpleHeaders())
            ->post('/api/merchant/creditcard', $payload);

        return PaymentResponse::fromArray($client->json($response))->throwIfFailed();
    }

    public function chargeToken(PaymentRequest $request, string $tokenId): PaymentResponse
    {
        $payload = $request->validatedPayload($this->config->getDefaultExpiry());

        Validator::make([
            'tokenId' => $tokenId,
            'merchantCustomerId' => $payload['customerDetail']['merchantCustomerId'] ?? null,
        ], [
            'tokenId' => ['required', 'string', 'max:255'],
            'merchantCustomerId' => ['required', 'string', 'min:1'],
        ])->validate();

        $payload['tokenId'] = $tokenId;

        $client = new Client($this->config);

        $response = $client->request($this->config->getApiHost(), retryable: false)
            ->withHeaders($this->simpleHeaders())
            ->post('/api/merchant/creditcard/payment-tokens', $payload);

        return PaymentResponse::fromArray($client->json($response))->throwIfFailed();
    }

    public function getToken(string $tokenId): CardTokenDetail
    {
        $this->validateTokenId($tokenId);
        $client = new Client($this->config);

        $response = $client->request($this->config->getApiHost(), retryable: true)
            ->withHeaders($this->simpleHeaders())
            ->get('/card/api/tokens/'.rawurlencode($tokenId));

        return CardTokenDetail::fromArray($client->json($response));
    }

    public function updateToken(string $tokenId, bool $active): CreditCardActionResponse
    {
        $this->validateTokenId($tokenId);
        $client = new Client($this->config);

        $response = $client->request($this->config->getApiHost(), retryable: false)
            ->withHeaders($this->simpleHeaders())
            ->put('/card/api/tokens/'.rawurlencode($tokenId), ['status' => $active]);

        return CreditCardActionResponse::fromArray($client->json($response))->throwIfFailed();
    }

    public function deleteToken(string $tokenId): CreditCardActionResponse
    {
        $this->validateTokenId($tokenId);
        $client = new Client($this->config);

        $response = $client->request($this->config->getApiHost(), retryable: false)
            ->withHeaders($this->simpleHeaders())
            ->delete('/card/api/tokens/'.rawurlencode($tokenId));

        return CreditCardActionResponse::fromArray($client->json($response))->throwIfFailed();
    }

    public function void(string $reference, string $transNo = ''): CreditCardActionResponse
    {
        Validator::make(['reference' => $reference], [
            'reference' => ['required', 'string', 'max:255'],
        ])->validate();

        return $this->postBodySigned('/card/api/creditcard/void', [
            'reference' => $reference,
            'transNo' => $transNo,
        ]);
    }

    public function refund(string $reference, ?int $amount = null, string $transNo = ''): CreditCardActionResponse
    {
        Validator::make([
            'reference' => $reference,
            'amount' => $amount,
        ], [
            'reference' => ['required', 'string', 'max:255'],
            'amount' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $payload = [
            'reference' => $reference,
            'transNo' => $transNo,
        ];

        if ($amount !== null) {
            $payload['amount'] = (string) $amount;
        }

        return $this->postBodySigned('/card/api/creditcard/refund', $payload);
    }

    public function capture(string $publisherOrderId): CreditCardActionResponse
    {
        Validator::make(['publisherOrderId' => $publisherOrderId], [
            'publisherOrderId' => ['required', 'string', 'max:255'],
        ])->validate();

        return $this->postBodySigned('/card/api/creditcard/capture', [
            'PublisherOrderId' => $publisherOrderId,
        ]);
    }

    private function postBodySigned(string $endpoint, array $payload): CreditCardActionResponse
    {
        $encodedBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $client = new Client($this->config);

        $response = $client->request($this->config->getApiHost(), retryable: false)
            ->withHeaders($this->bodySignedHeaders($encodedBody))
            ->withBody($encodedBody, 'application/json')
            ->post($endpoint);

        return CreditCardActionResponse::fromArray($client->json($response))->throwIfFailed();
    }

    /** @return array<string, string> */
    private function simpleHeaders(): array
    {
        $this->config->assertPaymentCredentials();
        $merchantCode = $this->config->getMerchantCode();
        $timestamp = (string) $this->getTimestamp();

        return [
            'x-duitku-merchantcode' => $merchantCode,
            'x-duitku-timestamp' => $timestamp,
            'x-duitku-signature' => $this->generateSignature(
                $merchantCode.$timestamp.$this->config->getApiKey(),
                'sha256',
            ),
        ];
    }

    /** @return array<string, string> */
    private function bodySignedHeaders(string $encodedBody): array
    {
        $this->config->assertPaymentCredentials();
        $merchantCode = $this->config->getMerchantCode();
        $timestamp = (string) $this->getTimestamp();

        return [
            'x-duitku-merchant' => $merchantCode,
            'x-duitku-timestamp' => $timestamp,
            'x-duitku-signature' => $this->generateSignature(
                $merchantCode.$timestamp.$encodedBody.$this->config->getApiKey(),
                'sha256',
            ),
        ];
    }

    private function validateTokenId(string $tokenId): void
    {
        Validator::make(['tokenId' => $tokenId], [
            'tokenId' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9._-]+\z/', 'not_in:.,..'],
        ])->validate();
    }
}
