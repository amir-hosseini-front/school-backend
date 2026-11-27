<?php

namespace App\Modules\Students\Models;

use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Grade;
use App\Modules\Structure\Models\Subject;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Student extends Model
{
    use BelongsToSchool, Auditable;

    public const STATUSES = ['active', 'transferred', 'graduated', 'dropped'];

    protected $fillable = [
        'user_id', 'student_code', 'file_number', 'first_name', 'last_name', 'father_name', 'national_id',
        'gender', 'birth_date', 'birth_place', 'mobile', 'phone', 'address', 'photo_path',
        'field_of_study', 'status', 'current_grade_id', 'current_classroom_id', 'enrolled_on', 'notes',
    ];

    protected $appends = ['full_name', 'photo_url'];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'enrolled_on' => 'date:Y-m-d',
        ];
    }

    public function auditSkip(): array
    {
        return ['qr_token', 'photo_path'];
    }

    protected static function booted(): void
    {
        static::creating(function (Student $s) {
            $s->qr_token ??= (string) Str::uuid();
            if (empty($s->student_code)) {
                $s->student_code = static::nextCode($s->school_id);
            }
        });
    }

    /** کد دانش‌آموزی بعدی به‌صورت ۵ رقمی (۰۰۰۰۱، ۰۰۰۰۲، …) */
    public static function nextCode(?int $schoolId): string
    {
        $base = static::withoutGlobalScopes()->where('school_id', $schoolId);
        $n = (clone $base)->count() + 1;

        do {
            $code = str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
        } while ((clone $base)->where('student_code', $code)->exists());

        return $code;
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}"));
    }

    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null);
    }

    /** دانش‌آموزان یک کلاس: کلاس اصلی (current_classroom_id) یا عضو کلاس‌های فوق‌برنامه/جبرانی */
    public function scopeInClassroom(Builder $query, int $classroomId): Builder
    {
        return $query->where(function (Builder $w) use ($classroomId) {
            $w->where('current_classroom_id', $classroomId)
                ->orWhereIn('id', DB::table('classroom_student')->where('classroom_id', $classroomId)->select('student_id'));
        });
    }

    /** شناسه همه کلاس‌هایی که دانش‌آموز در آن‌هاست */
    public function classroomIds(): array
    {
        $ids = DB::table('classroom_student')->where('student_id', $this->id)->pluck('classroom_id')->all();
        if ($this->current_classroom_id) {
            $ids[] = $this->current_classroom_id;
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'current_grade_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'current_classroom_id');
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student')
            ->withPivot(['relation', 'is_primary', 'is_emergency', 'can_view_grades', 'can_view_attendance', 'can_pay', 'receive_sms']);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)->orderByDesc('id');
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'student_subject')->withPivot('academic_year_id');
    }

    public function medical(): HasOne
    {
        return $this->hasOne(StudentMedical::class);
    }
}
