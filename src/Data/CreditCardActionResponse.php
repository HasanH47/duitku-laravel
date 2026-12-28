<?php

namespace Duitku\Laravel\Data;

use Duitku\Laravel\Exceptions\DuitkuApiException;
use Duitku\Laravel\Support\ResponseValidator;

class CreditCardActionResponse
{
    public function __construct(
        public string $resultCode,
        public string $resultMessage,
        public ?string $amount = null,
        public ?string $publisherOrderId = null,
    ) {}

    public static function fromArray(array $data): self
    {
        if (isset($data['resultCode']) && is_scalar($data['resultCode']) && (string) $data['resultCode'] !== '00') {
            $message = isset($data['resultMessage']) && is_scalar($data['resultMessage'])
                ? (string) $data['resultMessage']
                : 'Duitku rejected the credit card request.';

            throw new DuitkuApiException($message, (string) $data['resultCode']);
        }

        ResponseValidator::validate($data, [
            'resultCode' => ['required', 'regex:/\A[A-Za-z0-9_-]+\z/'],
            'resultMessage' => ['required', 'string'],
        ], 'credit card action');

        return new self(
            resultCode: (string) $data['resultCode'],
            resultMessage: (string) $data['resultMessage'],
            amount: isset($data['amount']) && is_scalar($data['amount']) ? (string) $data['amount'] : null,
            publisherOrderId: isset($data['publisherOrderId']) && is_scalar($data['publisherOrderId']) ? (string) $data['publisherOrderId'] : null,
        );
    }

    public function isSuccessful(): bool
    {
        return $this->resultCode === '00';
    }

    /**
     * Throw an exception if the response indicates a failure.
     *
     * @throws DuitkuApiException
     */
    public function throwIfFailed(): self
    {
        if ($this->isSuccessful()) {
            return $this;
        }

        throw new DuitkuApiException($this->resultMessage, $this->resultCode);
    }
}
