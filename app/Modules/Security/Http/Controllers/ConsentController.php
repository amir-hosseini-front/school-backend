<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Security\Models\Consent;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** تعریف متن‌های رضایت و حریم خصوصی و گزارش پذیرش */
class ConsentController extends Controller
{
    private function find(int $id): Consent
    {
        return Tenant::scope(Consent::query())->findOrFail($id);
    }

    public function index(): JsonResponse
    {
        $rows = Tenant::scope(Consent::query())->orderBy('id')->get();
        $accepted = DB::table('security_consent_acceptances')->whereIn('consent_id', $rows->pluck('id')->all() ?: [0])
            ->groupBy('consent_id', 'version')->selectRaw('consent_id, version, COUNT(*) as c')->get();

        return response()->json(['data' => $rows->map(fn (Consent $c) => $c->toArray() + [
            'accepted_count' => (int) ($accepted->first(fn ($a) => (int) $a->consent_id === $c->id && (int) $a->version === $c->version)->c ?? 0),
        ])->values()]);
    }

    private function rules(): array
    {
        return ['title' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:20000'], 'audience' => ['required', 'in:all,guardian,student,staff'], 'is_required' => ['boolean'], 'is_active' => ['boolean']];
    }

    public function store(Request $request): JsonResponse
    {
        $c = new Consent($request->validate($this->rules()));
        $c->school_id = Tenant::requireId();
        $c->save();
        SecLog::event('consent.created', 'info', ['title' => $c->title], null, $c->school_id, 'consent', $c->id);

        return response()->json($c, 201);
    }

    /** با تغییر متن، نسخه بالا می‌رود و همه باید دوباره بپذیرند */
    public function update(Request $request, int $id): JsonResponse
    {
        $c = $this->find($id);
        $data = $request->validate($this->rules());
        if ($data['body'] !== $c->body) {
            $data['version'] = $c->version + 1;
        }
        $c->update($data);
        SecLog::event('consent.updated', 'info', ['title' => $c->title, 'version' => $c->version], null, $c->school_id, 'consent', $c->id);

        return response()->json($c->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        $c = $this->find($id);
        $c->delete();
        SecLog::event('consent.deleted', 'warning', ['title' => $c->title], null, $c->school_id, 'consent', $id);

        return response()->json(null, 204);
    }

    public function report(int $id): JsonResponse
    {
        $c = $this->find($id);
        $users = User::query()->where('school_id', $c->school_id)->where('is_active', true);
        match ($c->audience) {
            'guardian' => $users->role('guardian'),
            'student' => $users->role('student'),
            'staff' => $users->whereDoesntHave('roles', fn ($r) => $r->whereIn('name', ['guardian', 'student'])),
            default => null,
        };
        $acc = DB::table('security_consent_acceptances')->where('consent_id', $c->id)->where('version', $c->version)->pluck('user_id')->all();

        return response()->json([
            'total' => (clone $users)->count(),
            'accepted' => (clone $users)->whereIn('id', $acc ?: [0])->count(),
            'pending' => (clone $users)->whereNotIn('id', $acc ?: [0])->orderBy('name')->limit(100)->get(['id', 'name', 'mobile']),
        ]);
    }
}
