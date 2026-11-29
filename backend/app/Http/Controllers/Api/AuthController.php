<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterTaxpayerRequest;
use App\Http\Resources\TaxpayerAccountRequestResource;
use App\Http\Resources\UserResource;
use App\Models\Setting;
use App\Models\User;
use App\Services\TaxpayerVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly TaxpayerVerificationService $verifications,
    ) {}

    public function register(RegisterTaxpayerRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->verifications->register($validated, $request->file('idFile'));

        /** @var User $user */
        $user = $result['user'];
        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'message' => 'Registration submitted. Your account is pending identity verification by an Assessment Clerk.',
            'token' => $token,
            'user' => new UserResource($user),
            'request' => new TaxpayerAccountRequestResource($result['request']),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('username', $data['username'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => ['Invalid credentials.'],
            ]);
        }

        $isPendingTaxpayer = $user->role === UserRole::Taxpayer && $user->status === UserStatus::Pending;

        if ($user->status !== UserStatus::Active && ! $isPendingTaxpayer) {
            $message = match ($user->status) {
                UserStatus::Locked => 'Account is locked or suspended. Please contact the Office of the Municipal Assessor.',
                default => 'Account is not active.',
            };

            throw ValidationException::withMessages([
                'username' => [$message],
            ]);
        }

        $user->last_login_at = now();
        $user->save();

        if ($user->role === UserRole::Taxpayer) {
            $user->load('accountRequest');
        }

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
            'sessionTimeout' => $this->resolveSessionTimeout(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user && $user->role === UserRole::Taxpayer) {
            $user->load('accountRequest');
        }

        return response()->json([
            'user' => new UserResource($user),
            'sessionTimeout' => $this->resolveSessionTimeout(),
        ]);
    }

    private function resolveSessionTimeout(): int
    {
        try {
            $val = Setting::query()->find('rptms')?->value['sessionTimeout'] ?? 30;

            return is_numeric($val) ? max(5, (int) $val) : 30;
        } catch (\Throwable) {
            return 30;
        }
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'username' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('users')->ignore($user->id)],
            'current_password' => ['nullable', 'string'],
            'new_password' => ['nullable', 'string', 'min:6'],
        ]);

        if (! empty($data['new_password'])) {
            if (empty($data['current_password']) || ! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['The current password provided is incorrect.'],
                ]);
            }
            $user->password = Hash::make($data['new_password']);
        }

        if (! empty($data['username']) && $data['username'] !== $user->username) {
            $user->username = $data['username'];
        }

        $user->save();

        return response()->json([
            'message' => 'Credentials updated successfully.',
            'user' => new UserResource($user),
        ]);
    }
}
