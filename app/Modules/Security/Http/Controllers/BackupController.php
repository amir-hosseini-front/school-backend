<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Security\Models\SecurityBackup;
use App\Modules\Security\Support\BackupAccess;
use App\Modules\Security\Support\BackupService;
use App\Modules\Security\Support\SecLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless(BackupAccess::allowed($request->user()), 403, 'پشتیبان‌گیری فقط برای مدیر کل سامانه (یا در نصب تک‌مدرسه‌ای) مجاز است؛ چون کل پایگاه‌داده را دربر دارد.');
    }

    public function index(Request $request): JsonResponse
    {
        $this->guard($request);

        return response()->json(['data' => SecurityBackup::query()->orderByDesc('id')->limit(100)->get(), 'driver' => \Illuminate\Support\Facades\DB::getDriverName()]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->guard($request);
        $kind = $request->input('kind') === 'pre_update' ? 'pre_update' : 'manual';
        $b = BackupService::create($kind, $request->user()->id);
        abort_if($b->status !== 'ok', 500, 'پشتیبان‌گیری ناموفق بود: '.$b->error);

        return response()->json($b, 201);
    }

    public function download(Request $request, int $id): BinaryFileResponse
    {
        $this->guard($request);
        $b = SecurityBackup::query()->where('status', 'ok')->findOrFail($id);
        abort_unless(is_file(BackupService::fullPath($b)), 404, 'فایل پیدا نشد.');
        SecLog::event('backup.downloaded', 'warning', [], null, null, 'backup', $b->id);

        return response()->download(BackupService::fullPath($b), $b->name);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->guard($request);
        BackupService::delete(SecurityBackup::query()->findOrFail($id));
        SecLog::event('backup.deleted', 'warning', [], null, null, 'backup', $id);

        return response()->json(null, 204);
    }

    public function restore(Request $request, int $id): JsonResponse
    {
        $this->guard($request);
        $request->validate(['password' => ['required', 'string'], 'confirm' => ['required', 'in:RESTORE']]);
        abort_unless(Hash::check((string) $request->input('password'), $request->user()->password), 422, 'رمز عبور نادرست است.');

        try {
            $pre = BackupService::restore(SecurityBackup::query()->findOrFail($id), $request->user()->id);
        } catch (\RuntimeException $e) {
            abort(500, $e->getMessage());
        }

        return response()->json(['message' => 'بازیابی انجام شد. برای اطمینان دوباره وارد شوید.', 'safety_backup_id' => $pre->id]);
    }
}
