<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Referrals API — enroll in and track the developer referral program.
 */
final class Referrals
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Returns the developer's current referral status.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->transport->request('GET', '/v1/referrals');
    }

    /**
     * Enrolls the developer in the referral program.
     *
     * @return array<string, mixed>
     */
    public function enroll(): array
    {
        return $this->transport->request('POST', '/v1/referrals/enroll');
    }

    /**
     * Redeems a referral code for the developer.
     *
     * @return array<string, mixed>
     */
    public function claim(string $referralCode): array
    {
        return $this->transport->request('POST', '/v1/referrals/claim', [
            'referral_code' => $referralCode,
        ]);
    }
}
