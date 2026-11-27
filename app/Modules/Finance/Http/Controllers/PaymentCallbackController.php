<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Support\Billing;
use App\Modules\Finance\Support\Gateways\GatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * بازگشت از درگاه پرداخت: تأیید تراکنش، نهایی‌کردن پرداخت و هدایت کاربر به فرانت.
 * این مسیر عمومی است (بدون توکن) چون درگاه کاربر را با مرورگر به آن برمی‌گرداند.
 */
class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $authority = (string) ($request->query('Authority') ?? $request->query('authority') ?? '');
        $status = strtoupper((string) ($request->query('Status') ?? $request->query('status') ?? ''));

        $return = (string) config('payment.return_url');
        $payment = $authority !== '' ? Billing::findByAuthority($authority) : null;

        if (! $payment) {
            return redirect($return.'?payment=failed&reason=not_found');
        }

        if ($status !== 'OK') {
            Billing::failPending($payment, 'پرداخت توسط کاربر لغو شد یا درگاه آن را نپذیرفت.');

            return redirect($return.'?payment=failed&reason=canceled');
        }

        if ($payment->status === 'completed') {
            // بازگشت دوباره (refresh) — دوباره پردازش نکن
            return redirect($return.'?payment=ok&receipt='.$payment->id);
        }

        if ($payment->status !== 'pending') {
            return redirect($return.'?payment=failed&reason=expired');
        }

        $gateway = GatewayManager::for($payment->gateway);
        $result = $gateway->verify($authority, (int) $payment->amount);

        if (! $result['ok']) {
            Billing::failPending($payment, $result['message'] ?? 'تراکنش تأیید نشد.');

            return redirect($return.'?payment=failed&reason=verify');
        }

        try {
            Billing::completePending($payment, $result['ref_id']);
        } catch (\Throwable $e) {
            Billing::failPending($payment, 'ثبت پرداخت انجام نشد: '.$e->getMessage());

            return redirect($return.'?payment=failed&reason=error');
        }

        return redirect($return.'?payment=ok&receipt='.$payment->id);
    }
}
