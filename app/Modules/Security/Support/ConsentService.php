<?php

namespace App\Modules\Security\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** رضایت‌نامه‌ها و حریم خصوصی: کدام متن‌ها برای کاربر لازم است و کدام را پذیرفته */
final class ConsentService
{
    public static function audiences(User $u): array
    {
        $a = ['all'];
        try {
            $a[] = $u->hasRole('guardian') ? 'guardian' : ($u->hasRole('student') ? 'student' : 'staff');
        } catch (\Throwable) {
            $a[] = 'staff';
        }

        return $a;
    }

    public static function forUser(User $u): Collection
    {
        if (! $u->school_id) {
            return collect();
        }

        $rows = DB::table('security_consents')->where('school_id', $u->school_id)->where('is_active', true)
            ->whereIn('audience', self::audiences($u))->orderBy('id')->get();
        $acc = DB::table('security_consent_acceptances')->where('user_id', $u->id)->whereIn('consent_id', $rows->pluck('id')->all() ?: [0])->get()->groupBy('consent_id');

        return $rows->map(function ($c) use ($acc) {
            $a = ($acc[$c->id] ?? collect())->firstWhere('version', (int) $c->version);

            return [
                'id' => (int) $c->id, 'title' => $c->title, 'body' => $c->body, 'version' => (int) $c->version,
                'is_required' => (bool) $c->is_required, 'accepted' => (bool) $a, 'accepted_at' => $a->accepted_at ?? null,
            ];
        })->values();
    }

    public static function pendingRequired(User $u): int
    {
        return self::forUser($u)->where('is_required', true)->where('accepted', false)->count();
    }
}
