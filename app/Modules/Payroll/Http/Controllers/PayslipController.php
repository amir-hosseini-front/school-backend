<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payroll\Models\Contract;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Support\PayslipCalculator;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffLeave;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Structure\Models\AcademicYear;
use App\Support\Audit\AuditLog;
use App\Support\Jalali;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class PayslipController extends Controller
{
    /** تعداد هفته‌های هر ماه برای تبدیل ساعات هفتگی به ساعات ماهانه (حق‌التدریس) */
    private const WEEKS_PER_MONTH = 4;

    private const WITH = ['staff:id,first_name,last_name,personnel_code,job_title,national_id'];

    public function index(Request $request): JsonResponse
    {
        $query = Payslip::query()->with(self::WITH);

        foreach (['staff_id', 'status'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }
        if ($request->filled('year')) {
            $query->where('jalali_year', (int) $request->query('year'));
        }
        if ($request->filled('month')) {
            $query->where('jalali_month', (int) $request->query('month'));
        }

        $rows = $query->orderByDesc('jalali_year')->orderByDesc('jalali_month')->orderBy('id')->limit(1000)->get();

        return response()->json([
            'data' => $rows,
            'totals' => ['count' => $rows->count(), 'gross' => $rows->sum('gross'), 'net' => $rows->sum('net')],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(Payslip::with(self::WITH)->findOrFail($id));
    }

    /** ساخت پیش‌نویس فیش برای همه کارکنان دارای قرارداد فعال */
    public function generate(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $data = $request->validate([
            'year' => ['required', 'integer', 'min:1380', 'max:1500'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        [$start, $end, $days] = Jalali::monthRange($data['year'], $data['month']);
        $currentYear = AcademicYear::where('is_current', true)->first();

        $created = 0;
        $skipped = ['no_contract' => 0, 'exists' => 0];

        foreach (Staff::whereIn('status', ['active', 'on_leave'])->get() as $staff) {
            $contract = Contract::with('items')
                ->where('staff_id', $staff->id)
                ->where('is_active', true)
                ->whereDate('starts_on', '<=', $end)
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $start))
                ->orderByDesc('starts_on')
                ->first();

            if (! $contract) {
                $skipped['no_contract']++;
                continue;
            }

            if (Payslip::where('staff_id', $staff->id)->where('jalali_year', $data['year'])->where('jalali_month', $data['month'])->exists()) {
                $skipped['exists']++;
                continue;
            }

            $slip = new Payslip;
            $slip->forceFill([
                'staff_id' => $staff->id,
                'contract_id' => $contract->id,
                'jalali_year' => $data['year'],
                'jalali_month' => $data['month'],
                'status' => 'draft',
                'pay_type' => $contract->pay_type,
                'base_salary' => $contract->base_salary,
                'hourly_rate' => $contract->hourly_rate,
                'overtime_rate' => $contract->overtime_rate,
                'insurance_percent' => $contract->insurance_percent,
                'tax_percent' => $contract->tax_percent,
                'month_days' => $days,
                'items' => $contract->items->map(fn ($i) => ['type' => $i->type, 'title' => $i->title, 'amount' => $i->amount])->all(),
                'worked_hours' => $contract->pay_type === 'hourly' ? $this->monthlyHours($staff, $currentYear) : 0,
                'overtime_hours' => 0,
                'unpaid_leave_days' => $this->unpaidDays($staff, $start, $end),
                'extra_allowance' => 0,
                'extra_deduction' => 0,
            ]);
            $this->calculate($slip);
            $slip->save();
            $created++;
        }

        return response()->json(['created' => $created, 'skipped' => $skipped]);
    }

    /** ویرایش ورودی‌های پیش‌نویس و محاسبه مجدد */
    public function update(Request $request, int $id): JsonResponse
    {
        $slip = Payslip::findOrFail($id);
        $this->assertDraft($slip);

        $data = $request->validate([
            'worked_hours' => ['required', 'numeric', 'min:0', 'max:744'],
            'overtime_hours' => ['required', 'numeric', 'min:0', 'max:744'],
            'extra_allowance' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'extra_deduction' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $slip->fill($data);
        $this->calculate($slip);
        $slip->save();

        return response()->json($slip->load(self::WITH));
    }

    public function finalize(int $id): JsonResponse
    {
        $slip = Payslip::findOrFail($id);
        $this->assertDraft($slip);

        $slip->forceFill(['status' => 'final', 'finalized_at' => now()])->save();
        AuditLog::note($slip, 'finalized');

        return response()->json($slip->load(self::WITH));
    }

    public function markPaid(int $id): JsonResponse
    {
        $slip = Payslip::findOrFail($id);
        abort_unless($slip->status === 'final', 422, 'فقط فیش نهایی‌شده را می‌توان «پرداخت‌شده» کرد.');

        $slip->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        AuditLog::note($slip, 'paid');

        return response()->json($slip->load(self::WITH));
    }

    public function destroy(int $id): JsonResponse
    {
        $slip = Payslip::findOrFail($id);
        $this->assertDraft($slip);
        $slip->delete();

        return response()->json(null, 204);
    }

    // ---------- ابزارها ----------

    private function assertDraft(Payslip $slip): void
    {
        abort_unless($slip->status === 'draft', 422, 'فیش نهایی‌شده قابل تغییر نیست.');
    }

    private function calculate(Payslip $slip): void
    {
        $slip->forceFill(PayslipCalculator::compute([
            'pay_type' => $slip->pay_type,
            'base_salary' => (int) $slip->base_salary,
            'hourly_rate' => (int) $slip->hourly_rate,
            'overtime_rate' => $slip->overtime_rate === null ? null : (int) $slip->overtime_rate,
            'insurance_percent' => (float) $slip->insurance_percent,
            'tax_percent' => (float) $slip->tax_percent,
            'month_days' => (int) $slip->month_days,
            'items' => $slip->items ?? [],
            'worked_hours' => (float) $slip->worked_hours,
            'overtime_hours' => (float) $slip->overtime_hours,
            'unpaid_leave_days' => (float) $slip->unpaid_leave_days,
            'extra_allowance' => (int) $slip->extra_allowance,
            'extra_deduction' => (int) $slip->extra_deduction,
        ]));
    }

    /** ساعات تدریس موظفی هفتگی در سال تحصیلی جاری × هفته‌های ماه */
    private function monthlyHours(Staff $staff, ?AcademicYear $year): float
    {
        if (! $year) {
            return 0;
        }

        $weekly = TeachingAssignment::where('staff_id', $staff->id)
            ->where('academic_year_id', $year->id)
            ->where('kind', 'regular')
            ->sum('weekly_hours');

        return (float) $weekly * self::WEEKS_PER_MONTH;
    }

    /** تعداد روزهای مرخصی بدون حقوقِ تأییدشده در بازه ماه */
    private function unpaidDays(Staff $staff, Carbon $start, Carbon $end): float
    {
        /** @var Collection<int, StaffLeave> $leaves */
        $leaves = StaffLeave::where('staff_id', $staff->id)
            ->where('type', 'unpaid')
            ->where('status', 'approved')
            ->whereDate('starts_on', '<=', $end)
            ->whereDate('ends_on', '>=', $start)
            ->get();

        $days = 0;
        foreach ($leaves as $leave) {
            $from = $leave->starts_on->copy()->max($start);
            $to = $leave->ends_on->copy()->min($end);
            if ($from->lte($to)) {
                $days += (int) $from->diffInDays($to) + 1;
            }
        }

        return (float) $days;
    }
}
