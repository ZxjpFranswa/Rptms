<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerifiedTaxpayer
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role !== UserRole::Taxpayer) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($user->status !== UserStatus::Active || empty($user->taxpayer_id)) {
            return response()->json([
                'message' => 'Your taxpayer account is pending identity verification and owner record linking by the Office of the Municipal Assessor.',
                'code' => 'ACCOUNT_PENDING_VERIFICATION',
            ], 403);
        }

        return $next($request);
    }
}
