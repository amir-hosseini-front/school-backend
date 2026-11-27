<?php

namespace App\Modules\Platform\Support\Importers;

use App\Modules\Staff\Models\Staff;
use App\Support\Digits;
use App\Support\Jalali;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** ورود گروهی معلمان و کارکنان */
final class StaffImporter implements Importer
{
    private const GENDERS = ['male' => 'male', 'm' => 'male', 'مرد' => 'male', 'آقا' => 'male', 'female' => 'female', 'f' => 'female', 'زن' => 'female', 'خانم' => 'female'];

    private const TYPES = ['teacher' => 'teacher', 'معلم' => 'teacher', 'دبیر' => 'teacher', 'admin' => 'admin', 'اداری' => 'admin', 'service' => 'service', 'خدماتی' => 'service', 'خدمات' => 'service', 'other' => 'other', 'سایر' => 'other'];

    private const EMPLOYMENT = ['official' => 'official', 'رسمی' => 'official', 'temporary' => 'temporary', 'موقت' => 'temporary', 'پیمانی' => 'temporary', 'contract' => 'contract', 'قراردادی' => 'contract', 'hourly' => 'hourly', 'ساعتی' => 'hourly', 'حق‌التدریس' => 'hourly', 'حق التدریس' => 'hourly'];

    private const STATUSES = ['active' => 'active', 'فعال' => 'active', 'on_leave' => 'on_leave', 'مرخصی' => 'on_leave', 'left' => 'left', 'ترک خدمت' => 'left', 'خارج‌شده' => 'left'];

    public function label(): string
    {
        return 'معلمان و کارکنان';
    }

    public function permission(): string
    {
        return 'staff.manage';
    }

    public function columns(): array
    {
        return ['first_name', 'last_name', 'father_name', 'national_id', 'personnel_code', 'gender', 'birth_date', 'birth_place', 'mobile', 'phone', 'email', 'address',
            'staff_type', 'job_title', 'employment_type', 'hired_on', 'status', 'specialty', 'teaching_field', 'weekly_duty_hours', 'notes'];
    }

    public function required(): array
    {
        return ['first_name', 'last_name', 'gender'];
    }

    public function example(): array
    {
        return ['مریم', 'احمدی', 'حسن', '0012345678', '', 'زن', '1365/03/20', 'تهران', '09121234567', '', '', 'تهران', 'معلم', 'دبیر ریاضی', 'رسمی', '1395/07/01', 'فعال', 'ریاضی', 'ریاضی', '24', ''];
    }

    public function notes(): array
    {
        return [
            'ستون‌های اجباری: first_name، last_name، gender (زن/مرد). تاریخ‌ها شمسی (مثل 1365/03/20) یا میلادی (1986-06-10).',
            'اگر staff_type خالی باشد «معلم»، employment_type خالی «قراردادی» و status خالی «فعال» می‌شود. کد پرسنلی خالی = شماره‌گذاری خودکار.',
            'نوع: معلم/اداری/خدماتی/سایر — استخدام: رسمی/پیمانی/قراردادی/ساعتی — وضعیت: فعال/مرخصی/ترک خدمت.',
            'فایل اکسل را با «Save As ← CSV UTF-8» ذخیره کنید. کد ملی و موبایل با ارقام فارسی هم پذیرفته می‌شود.',
        ];
    }

    public function parse(array $row, array &$context): array
    {
        $school = SchoolContext::id();
        $errors = [];
        $get = fn (string $k) => ($row[$k] ?? null) === null ? null : (string) $row[$k];
        $map = fn (array $m, ?string $v, ?string $default) => $v === null ? $default : ($m[mb_strtolower($v)] ?? null);

        $gender = $map(self::GENDERS, $get('gender'), null);
        $type = $map(self::TYPES, $get('staff_type'), 'teacher');
        $emp = $map(self::EMPLOYMENT, $get('employment_type'), 'contract');
        $status = $map(self::STATUSES, $get('status'), 'active');
        $birth = Jalali::parseToIso($get('birth_date'));
        $hired = Jalali::parseToIso($get('hired_on'));

        if (! $gender) { $errors[] = 'جنسیت معتبر نیست (زن/مرد).'; }
        if (! $type) { $errors[] = 'نوع کارمند معتبر نیست.'; }
        if (! $emp) { $errors[] = 'نوع استخدام معتبر نیست.'; }
        if (! $status) { $errors[] = 'وضعیت معتبر نیست.'; }
        if ($birth === false) { $errors[] = 'تاریخ تولد معتبر نیست.'; }
        if ($hired === false) { $errors[] = 'تاریخ استخدام معتبر نیست.'; }

        $data = [
            'first_name' => $get('first_name'), 'last_name' => $get('last_name'), 'father_name' => $get('father_name'),
            'national_id' => Digits::toLatin($get('national_id')), 'personnel_code' => Digits::toLatin($get('personnel_code')),
            'gender' => $gender, 'birth_date' => $birth ?: null, 'birth_place' => $get('birth_place'),
            'mobile' => Digits::toLatin($get('mobile')), 'phone' => Digits::toLatin($get('phone')), 'email' => $get('email'), 'address' => $get('address'),
            'staff_type' => $type, 'job_title' => $get('job_title'), 'employment_type' => $emp, 'hired_on' => $hired ?: null, 'status' => $status,
            'specialty' => $get('specialty'), 'teaching_field' => $get('teaching_field'),
            'weekly_duty_hours' => $get('weekly_duty_hours') === null ? null : Digits::toLatin($get('weekly_duty_hours')), 'notes' => $get('notes'),
        ];

        $v = Validator::make($data, [
            'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'], 'father_name' => ['nullable', 'string', 'max:100'],
            'national_id' => ['nullable', 'digits:10', Rule::unique('staff', 'national_id')->where('school_id', $school)],
            'personnel_code' => ['nullable', 'string', 'max:30', Rule::unique('staff', 'personnel_code')->where('school_id', $school)],
            'birth_date' => ['nullable', 'date', 'before:today'], 'mobile' => ['nullable', 'regex:/^09\d{9}$/'], 'email' => ['nullable', 'email', 'max:150'],
            'weekly_duty_hours' => ['nullable', 'numeric', 'min:0', 'max:60'],
        ], [], ['first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'national_id' => 'کد ملی', 'personnel_code' => 'کد پرسنلی', 'mobile' => 'موبایل', 'email' => 'ایمیل', 'weekly_duty_hours' => 'ساعت موظفی', 'birth_date' => 'تاریخ تولد']);
        if ($v->fails()) {
            $errors = array_merge($errors, $v->errors()->all());
        }

        // تکراری بودن داخل خود فایل
        foreach (['national_id', 'personnel_code'] as $k) {
            if ($data[$k]) {
                if (isset($context[$k][$data[$k]])) {
                    $errors[] = 'مقدار «'.$data[$k].'» در این فایل تکراری است (ردیف '.$context[$k][$data[$k]].').';
                }
                $context[$k][$data[$k]] = $context['line'];
            }
        }

        return [$errors ? null : $data, $errors];
    }

    public function store(array $data): void
    {
        Staff::create($data);
    }

    public function summary(array $data): array
    {
        return ['نام' => trim($data['first_name'].' '.$data['last_name']), 'کد ملی' => $data['national_id'], 'سمت' => $data['job_title'], 'نوع' => $data['staff_type'], 'موبایل' => $data['mobile']];
    }
}
