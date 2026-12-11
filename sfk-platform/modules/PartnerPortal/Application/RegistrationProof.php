<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Modules\PartnerPortal\Domain\RegistrationMethod;

/**
 * What a 取引先 proved at はじめてご利用の方 (PP-14), kept in the session (plain values) until the account is made.
 */
final readonly class RegistrationProof
{
    public function __construct(
        public int $partnerId,
        public RegistrationMethod $method,
        public string $proof,
        public ?int $signupCodeId = null,
    ) {}

    /** @return array{partner_id: int, method: string, proof: string, signup_code_id: int|null} */
    public function toArray(): array
    {
        return ['partner_id' => $this->partnerId, 'method' => $this->method->value, 'proof' => $this->proof, 'signup_code_id' => $this->signupCodeId];
    }

    /** @param  mixed  $data  the session's copy */
    public static function fromArray(mixed $data): ?self
    {
        if (! is_array($data) || ! isset($data['partner_id'], $data['method'], $data['proof'])) {
            return null;
        }
        $method = RegistrationMethod::tryFrom((string) $data['method']);

        return $method === null ? null : new self((int) $data['partner_id'], $method, (string) $data['proof'], isset($data['signup_code_id']) ? (int) $data['signup_code_id'] : null);
    }
}
