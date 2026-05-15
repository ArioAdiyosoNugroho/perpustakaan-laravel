<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends ApiController
{
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'phone'    => ['nullable', 'string', 'max:20'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'phone'    => $request->phone,
            'role'     => 'user',
        ]);

        $user->sendEmailVerificationNotification();

        $token = $user->createToken('auth_token')->plainTextToken;

        return $this->success([
            'user'  => new UserResource($user),
            'token' => $token,
        ], 'Registrasi berhasil. Silakan verifikasi email Anda.', 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return $this->error('Email atau password tidak valid.', 401);
        }

        if (! $user->is_active) {
            return $this->error('Akun Anda telah dinonaktifkan. Hubungi admin.', 403);
        }

        $user->tokens()->delete();
        $user->update(['last_login_at' => now()]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return $this->success([
            'user'  => new UserResource($user),
            'token' => $token,
        ], 'Login berhasil.');
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token) {
            $token->delete();
        } else {
            $request->user()->tokens()->delete();
        }

        return $this->success(null, 'Logout berhasil.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['activeLoans', 'unreadNotifications']);

        return $this->success(new UserResource($user));
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'exists:users,email'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $status = Password::sendResetLink(['email' => $request->email]);

        if ($status === Password::RESET_LINK_SENT) {
            return $this->success(null, 'Link reset password telah dikirim ke email Anda.');
        }

        return $this->error('Gagal mengirim email reset password. Coba lagi.', 500);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token'    => ['required', 'string'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password'       => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return $this->success(null, 'Password berhasil direset. Silakan login.');
        }

        return $this->error('Token tidak valid atau sudah kadaluarsa.', 422);
    }

    public function googleRedirect(): JsonResponse
    {
        return $this->success([
            'client_id'    => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
        ]);
    }

    public function googleCallback(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_token'  => ['required_without:access_token', 'string'],
            'google_id' => ['required', 'string'],
            'email'     => ['required', 'email'],
            'name'      => ['required', 'string'],
            'avatar'    => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $googleId = $request->google_id;
        $email = $request->email;

        $user = User::where('google_id', $googleId)->first()
            ?? User::where('email', $email)->first();

        if ($user && ! $user->is_active) {
            return $this->error('Akun Anda telah dinonaktifkan.', 403);
        }

        if ($user) {
            $user->fill([
                'name'           => $request->name,
                'email'          => $email,
                'avatar'         => $request->avatar,
                'google_id'      => $googleId,
                'google_token'    => $request->id_token ?? $request->access_token,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ]);

            if (empty($user->password)) {
                $user->password = Hash::make(Str::random(32));
            }

            $user->save();
        } else {
            $user = User::create([
                'name'              => $request->name,
                'email'             => $email,
                'avatar'            => $request->avatar,
                'google_id'         => $googleId,
                'google_token'      => $request->id_token ?? $request->access_token,
                'email_verified_at' => now(),
                'password'          => Hash::make(Str::random(32)),
                'role'              => 'user',
            ]);
        }

        $user->tokens()->delete();
        $user->update(['last_login_at' => now()]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return $this->success([
            'user'  => new UserResource($user),
            'token' => $token,
        ], 'Login dengan Google berhasil.');
    }

    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals($hash, sha1($user->email))) {
            return $this->error('Link verifikasi tidak valid.', 403);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->success(null, 'Email sudah terverifikasi sebelumnya.');
        }

        $user->markEmailAsVerified();

        return $this->success(null, 'Email berhasil diverifikasi.');
    }

    public function resendVerification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $this->success(null, 'Email sudah terverifikasi.');
        }

        $request->user()->sendEmailVerificationNotification();

        return $this->success(null, 'Email verifikasi telah dikirim ulang.');
    }
}
