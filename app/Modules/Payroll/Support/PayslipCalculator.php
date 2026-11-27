<?php

namespace App\Modules\Payroll\Support;

/**
 * محاسبه فیش حقوقی (ساده و شفاف؛ درصدهای بیمه و مالیات را حسابدار در قرارداد تنظیم می‌کند).
 *
 * پایه        = حقوق ماهانه  یا  (ساعت کارکرد × نرخ ساعتی)
 * ناخالص      = پایه + مزایا + اضافه‌کاری + مزایای دستی − کسر مرخصی بدون حقوق
 * بیمه        = ناخالص × درصد بیمه
 * مالیات      = (ناخالص − بیمه) × درصد مالیات
 * خالص پرداخت = ناخالص − بیمه − مالیات − کسورات ثابت − کسورات دستی
 */
final class PayslipCalculator
{
    /**
     * @param array{
     *   pay_type:string, base_salary:int, hourly_rate:int, overtime_rate:?int,
     *   insurance_percent:float, tax_percent:float, month_days:int, items:array,
     *   worked_hours:float, overtime_hours:float, unpaid_leave_days:float,
     *   extra_allowance:int, extra_deduction:int
     * } $s
     * @return array<string,int>
     */
    public static function compute(array $s): array
    {
        $base = $s['pay_type'] === 'hourly'
            ? (int) round($s['worked_hours'] * $s['hourly_rate'])
            : (int) $s['base_salary'];

        $allowances = 0;
        $deductions = 0;
        foreach ($s['items'] ?? [] as $item) {
            if (($item['type'] ?? '') === 'allowance') {
                $allowances += (int) $item['amount'];
            } elseif (($item['type'] ?? '') === 'deduction') {
                $deductions += (int) $item['amount'];
            }
        }

        $overtime = (int) round($s['overtime_hours'] * ($s['overtime_rate'] ?? 0));

        $unpaid = ($s['pay_type'] === 'monthly' && $s['month_days'] > 0)
            ? (int) round($s['base_salary'] / $s['month_days'] * $s['unpaid_leave_days'])
            : 0;

        $gross = $base + $allowances + $overtime + (int) $s['extra_allowance'] - $unpaid;
        $insurance = (int) round($gross * $s['insurance_percent'] / 100);
        $tax = (int) round(max(0, $gross - $insurance) * $s['tax_percent'] / 100);
        $net = $gross - $insurance - $tax - $deductions - (int) $s['extra_deduction'];

        return [
            'base_amount' => $base,
            'allowances_total' => $allowances,
            'overtime_amount' => $overtime,
            'unpaid_deduction' => $unpaid,
            'gross' => $gross,
            'insurance' => $insurance,
            'tax' => $tax,
            'deductions_total' => $deductions,
            'net' => $net,
        ];
    }
}
