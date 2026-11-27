<?php

namespace App\Modules\Finance\Support\Gateways;

/** انتخاب درایور درگاه بر اساس config/payment.php */
final class GatewayManager
{
    public static function driver(): Gateway
    {
        return self::for((string) config('payment.driver'));
    }

    public static function for(?string $name): Gateway
    {
        return match ($name) {
            'zarinpal' => new ZarinpalGateway(),
            default => new SimulatedGateway(),
        };
    }
}
