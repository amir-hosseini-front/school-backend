<?php

namespace App\Modules\Services\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Portal\Models\Camp;
use App\Modules\Portal\Models\CampConsent;
use App\Modules\Services\Models\CampParticipant;
use App\Modules\Services\Support\Fees;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ثبت‌نام و حضور در اردو/بازدید.
 * خود اردو و رضایت‌نامهٔ الکترونیکی ولی در ماژول پنل (portal_camps) تعریف می‌شود؛
 * ثبت‌نام فقط با رضایت‌نامهٔ «تأییدشده»، با ظرفیت و لیست انتظار انجام می‌شود.
 */
class CampController extends Controller
{
    private function counts(Camp $c): array
    {
        return [
            'registered' => CampParticipant::where('camp_id', $c->id)->where('status', 'registered')->count(),
            'waitlist' => CampParticipant::where('camp_id', $c->id)->where('status', 'waitlist')->count(),
            'consents_approved' => CampConsent::where('camp_id', $c->id)->where('decision', 'approved')->count(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $q = Camp::whereIn('status', ['published', 'closed'])->orderByDesc('starts_at');
        if ($s = trim((string) $request->input('search', ''))) {
            $q->where('title', 'like', '%'.$s.'%');
        }
        $page = $q->paginate(min(100, max(5, (int) $request->input('per_page', 20))));
        $page->getCollection()->transform(fn ($c) => $c->toArray() + $this->counts($c));

        return response()->json($page);
    }

    /** ثبت‌نام یک دانش‌آموز (مشترک با پنل اولیا). رضایت تأییدشده شرط است. */
    public static function register(int $campId, int $studentId, bool $respectDeadline): CampParticipant
    {
        return DB::transaction(function () use ($campId, $studentId, $respectDeadline) {
            $camp = Camp::lockForUpdate()->findOrFail($campId);
            abort_unless($camp->status === 'published', 422, 'این برنامه برای ثبت‌نام باز نیست.');
            abort_if($respectDeadline && $camp->consent_deadline && now()->gt($camp->consent_deadline->endOfDay()), 422, 'مهلت ثبت‌نام تمام شده است.');
            abort_unless(CampConsent::where('camp_id', $camp->id)->where('student_id', $studentId)->where('decision', 'approved')->exists(), 422, 'ابتدا رضایت‌نامهٔ ولی باید در بخش اردوی پنل تأیید شود.');

            $p = CampParticipant::where('camp_id', $camp->id)->where('student_id', $studentId)->first();
            abort_if($p && $p->status !== 'cancelled', 422, 'این دانش‌آموز قبلاً ثبت‌نام شده است.');
            $full = $camp->capacity && CampParticipant::where('camp_id', $camp->id)->where('status', 'registered')->count() >= $camp->capacity;
            $feeId = (! $full && (float) $camp->cost > 0) ? Fees::charge($studentId, 'اردو/بازدید — '.$camp->title, (float) $camp->cost) : null;
            $attrs = ['status' => $full ? 'waitlist' : 'registered', 'attended' => false, 'student_fee_id' => $feeId];

            return $p ? tap($p)->update($attrs) : CampParticipant::create(['camp_id' => $camp->id, 'student_id' => $studentId] + $attrs);
        });
    }

    /** لغو، بازگشت هزینهٔ پرداخت‌نشده، و ارتقای نفر اول لیست انتظار */
    public static function cancel(CampParticipant $p): void
    {
        DB::transaction(function () use ($p) {
            $was = $p->status;
            Fees::cancel($p->student_fee_id);
            $p->update(['status' => 'cancelled', 'student_fee_id' => null]);
            if ($was === 'registered') {
                $next = CampParticipant::where('camp_id', $p->camp_id)->where('status', 'waitlist')->orderBy('id')->first();
                if ($next) {
                    $camp = Camp::find($p->camp_id);
                    $next->update(['status' => 'registered', 'student_fee_id' => (float) $camp->cost > 0 ? Fees::charge($next->student_id, 'اردو/بازدید — '.$camp->title, (float) $camp->cost) : null]);
                }
            }
        });
    }

    public function participants(int $id): JsonResponse
    {
        $camp = Camp::findOrFail($id);
        $rows = CampParticipant::with('student:id,first_name,last_name,student_code')->where('camp_id', $camp->id)->orderBy('id')->get();
        $consent = CampConsent::where('camp_id', $camp->id)->pluck('decision', 'student_id');

        return response()->json(['camp' => $camp->toArray() + $this->counts($camp), 'data' => $rows->map(fn ($p) => $p->toArray() + ['consent' => $consent[$p->student_id] ?? null])->values()]);
    }

    public function addParticipant(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['student_id' => ['required', 'integer', 'exists:students,id']]);

        return response()->json(self::register($id, $d['student_id'], false)->load('student:id,first_name,last_name'), 201);
    }

    public function removeParticipant(int $participantId): JsonResponse
    {
        self::cancel(CampParticipant::findOrFail($participantId));

        return response()->json(null, 204);
    }

    public function attendance(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['attended' => ['present', 'array'], 'attended.*' => ['integer']]);
        $camp = Camp::findOrFail($id);
        CampParticipant::where('camp_id', $camp->id)->where('status', 'registered')->update(['attended' => false]);
        CampParticipant::where('camp_id', $camp->id)->where('status', 'registered')->whereIn('student_id', $d['attended'])->update(['attended' => true]);

        return response()->json(['updated' => count($d['attended'])]);
    }
}
