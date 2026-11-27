<?php

namespace App\Modules\Finance\Support\Gateways;

use Illuminate\Support\Str;

/**
 * درگاه شبیه‌سازی‌شده (پیش‌فرض توسعه): کاربر به یک مسیر داخلی هدایت می‌شود
 * و همان‌جا تراکنش «موفق» اعلام می‌گردد. هیچ پول واقعی جابه‌جا نمی‌شود.
 */
final class SimulatedGateway implements Gateway
{
    public function name(): string
    {
        return 'simulated';
    }

    public function request(int $amount, string $description, string $callbackUrl, ?string $mobile = null, ?string $email = null): array
    {
        $authority = 'SIM'.strtoupper(Str::random(16));

        return [
            'authority' => $authority,
            'redirect_url' => $callbackUrl.'?Authority='.$authority.'&Status=OK&simulated=1',
        ];
    }

    public function verify(string $authority, int $amount): array
    {
        return ['ok' => true, 'ref_id' => 'SIM-REF-'.substr($authority, -8), 'message' => null];
    }
}
