<?php

namespace App\Modules\Staff\Models;

use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Staff extends Model
{
    use BelongsToSchool, Auditable;

    protected $table = 'staff';

    public const TYPES = ['teacher', 'admin', 'service', 'other'];
    public const EMPLOYMENT = ['official', 'temporary', 'contract', 'hourly'];
    public const STATUSES = ['active', 'on_leave', 'left'];

    protected $fillable = [
        'user_id', 'personnel_code', 'first_name', 'last_name', 'father_name', 'national_id', 'gender',
        'birth_date', 'birth_place', 'mobile', 'phone', 'email', 'address', 'photo_path',
        'staff_type', 'job_title', 'employment_type', 'hired_on', 'status',
        'specialty', 'teaching_field', 'weekly_duty_hours', 'notes',
    ];

    protected $appends = ['full_name', 'photo_url'];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'hired_on' => 'date:Y-m-d',
            'weekly_duty_hours' => 'float',
        ];
    }

    public function auditSkip(): array
    {
        return ['qr_token', 'photo_path'];
    }

    protected static function booted(): void
    {
        static::creating(function (Staff $s) {
            $s->qr_token ??= (string) Str::uuid();
            if (empty($s->personnel_code)) {
                $s->personnel_code = static::nextCode($s->school_id);
            }
        });
    }

    public static function nextCode(?int $schoolId): string
    {
        $base = static::withoutGlobalScopes()->where('school_id', $schoolId);
        $n = (clone $base)->count() + 1;

        do {
            $code = str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while ((clone $base)->where('personnel_code', $code)->exists());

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(StaffQualification::class, 'staff_id')->orderByDesc('id');
    }

    public function responsibilities(): HasMany
    {
        return $this->hasMany(StaffResponsibility::class, 'staff_id')->orderByDesc('id');
    }

    public function trainings(): HasMany
    {
        return $this->hasMany(StaffTraining::class, 'staff_id')->orderByDesc('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class, 'staff_id')->orderByDesc('id');
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(StaffLeave::class, 'staff_id')->orderByDesc('id');
    }
}
