<?php

namespace Duitku\Laravel\Data;

use Duitku\Laravel\Exceptions\DuitkuApiException;
use Duitku\Laravel\Support\ResponseValidator;

class CardTokenDetail
{
    public function __construct(
        public string $tokenId,
        public string $merchantCustomerId,
        public string $status,
        public ?string $expiredDate = null,
        public ?string $registerDate = null,
        public ?string $merchantCode = null,
        public ?string $merchantCustomerEmail = null,
        public array $cardDetail = [],
        public string $resultCode = '00',
        public string $resultMessage = 'SUCCESS',
    ) {}

    public static function fromArray(array $data): self
    {
        if (isset($data['resultCode']) && is_scalar($data['resultCode']) && (string) $data['resultCode'] !== '00') {
            $message = isset($data['resultMessage']) && is_scalar($data['resultMessage'])
                ? (string) $data['resultMessage']
                : 'Duitku rejected the card token request.';

            throw new DuitkuApiException($message, (string) $data['resultCode']);
        }

        ResponseValidator::validate($data, [
            'resultCode' => ['required', 'regex:/\A[A-Za-z0-9_-]+\z/'],
            'resultMessage' => ['required', 'string'],
            'data' => ['required', 'array'],
            'data.tokenId' => ['required', 'string'],
            'data.merchantCustomerId' => ['required', 'string'],
            'data.status' => ['required', 'string'],
        ], 'card token detail');

        $detail = $data['data'];

        return new self(
            tokenId: (string) $detail['tokenId'],
            merchantCustomerId: (string) $detail['merchantCustomerId'],
            status: (string) $detail['status'],
            expiredDate: isset($detail['expiredDate']) && is_scalar($detail['expiredDate']) ? (string) $detail['expiredDate'] : null,
            registerDate: isset($detail['registerDate']) && is_scalar($detail['registerDate']) ? (string) $detail['registerDate'] : null,
            merchantCode: isset($detail['merchantCode']) && is_scalar($detail['merchantCode']) ? (string) $detail['merchantCode'] : null,
            merchantCustomerEmail: isset($detail['merchantCustomerEmail']) && is_scalar($detail['merchantCustomerEmail']) ? (string) $detail['merchantCustomerEmail'] : null,
            cardDetail: is_array($detail['cardDetail'] ?? null) ? $detail['cardDetail'] : [],
            resultCode: (string) $data['resultCode'],
            resultMessage: (string) $data['resultMessage'],
        );
    }
}
