<?php

namespace App\Modules\Finance\Support\Gateways;

/** قرارداد درگاه پرداخت: درخواست پرداخت و تأیید تراکنش */
interface Gateway
{
    public function name(): string;

    /**
     * شروع تراکنش.
     *
     * @return array{authority: string, redirect_url: string}
     */
    public function request(int $amount, string $description, string $callbackUrl, ?string $mobile = null, ?string $email = null): array;

    /**
     * تأیید تراکنش پس از بازگشت از درگاه.
     *
     * @return array{ok: bool, ref_id: ?string, message: ?string}
     */
    public function verify(string $authority, int $amount): array;
}
