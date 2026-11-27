<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $login = $this->normalizeDigits(trim($data['login']));

        $user = User::where('mobile', $login)->orWhere('email', $login)->orWhere('username', $login)->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['login' => ['اطلاعات ورود نادرست است.']]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['login' => ['حساب کاربری شما غیرفعال است.']]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'token' => $user->createToken($data['device_name'] ?? 'web')->plainTextToken,
            'user' => $this->payload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->payload($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(null, 204);
    }

    private function payload(User $user): array
    {
        $user->loadMissing('school:id,name');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'mobile' => $user->mobile,
            'email' => $user->email,
            'username' => $user->username,
            'school_id' => $user->school_id,
            'school' => $user->school?->only(['id', 'name']),
            'roles' => $user->getRoleNames()->values(),
            // مدیر کل: '*' یعنی همه مجوزها
            'permissions' => $user->hasRole('super-admin')
                ? ['*']
                : $user->getAllPermissions()->pluck('name')->values(),
        ];
    }

    /** تبدیل ارقام فارسی/عربی به لاتین (برای شماره موبایل) */
    private function normalizeDigits(string $value): string
    {
        return strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }
}
