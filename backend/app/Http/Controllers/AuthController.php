<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        if (! Auth::guard('web')->attempt(['email' => Str::lower($data['email']), 'password' => $data['password'], 'status' => 'active'], (bool) ($data['remember'] ?? false))) {
            return response()->json(['error' => ['code' => 'INVALID_CREDENTIALS', 'message' => 'Email or password is incorrect.']], 422);
        }

        $request->session()->regenerate();
        $request->session()->put('leadova_last_seen', time());
        $user = $request->user();
        $user->forceFill(['last_login_at' => now('UTC')])->save();

        return response()->json(['data' => $this->userData($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['data' => ['signed_out' => true]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userData($request->user())]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $email = Str::lower($data['email']);
        if (User::query()->where('email', $email)->where('status', 'active')->exists()) {
            Password::sendResetLink(['email' => $email]);
        }

        return response()->json(['data' => ['message' => 'If this address has an active account, a reset link will be sent.']]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ]);

        $result = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill([
                'password_hash' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            event(new PasswordReset($user));
        });

        if ($result !== Password::PasswordReset) {
            return response()->json(['error' => ['code' => 'INVALID_RESET_TOKEN', 'message' => 'This reset link is invalid or expired.']], 422);
        }

        return response()->json(['data' => ['message' => 'Password updated. Sign in with your new password.']]);
    }

    private function userData(User $user): array
    {
        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'role' => $user->role,
            'status' => $user->status,
            'workspace_id' => (string) $user->workspace_id,
        ];
    }
}
