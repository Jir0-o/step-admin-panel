<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class DiscountClientAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1) Preferred/current path: a real Sanctum Bearer token.
        $guard = Auth::guard('sanctum');
        $user = $guard->user();

        if ($user) {
            Auth::shouldUse('sanctum');
            $request->setUserResolver(static fn () => $user);

            return $this->withMode($next($request), 'bearer');
        }

        $legacyEnabled = (bool) config('discount_api.legacy.enabled', false);
        if (! $legacyEnabled) {
            return $this->unauthorized('A valid Bearer token is required.', 'AUTH_REQUIRED');
        }

        // 2) Optional legacy shared-token path.
        // If a caller explicitly sends any auth token, a wrong token must NOT
        // fall through to anonymous compatibility. This keeps expired/invalid
        // new Bearer tokens from being silently accepted as legacy traffic.
        $presentedLegacyToken = $this->presentedLegacyToken($request);
        if ($presentedLegacyToken !== null) {
            $configuredLegacyToken = trim((string) config('discount_api.legacy.token', ''));

            if ($configuredLegacyToken !== '' && hash_equals($configuredLegacyToken, $presentedLegacyToken)) {
                $this->logLegacyRequest($request, 'legacy-token');

                return $this->withMode($next($request), 'legacy-token');
            }

            return $this->unauthorized('The legacy discount API token is invalid.', 'INVALID_LEGACY_TOKEN');
        }

        // 3) Temporary fallback for the original old POS builds. The uploaded
        // legacy salesForm called only request + status and sent no API auth.
        if ((bool) config('discount_api.legacy.allow_unauthenticated', false)) {
            $this->logLegacyRequest($request, 'legacy-anonymous');

            return $this->withMode($next($request), 'legacy-anonymous');
        }

        return $this->unauthorized('A valid Bearer token or legacy token is required.', 'AUTH_REQUIRED');
    }

    private function presentedLegacyToken(Request $request): ?string
    {
        foreach (['X-Discount-Token', 'X-Mother-Token', 'X-API-Token'] as $header) {
            $value = trim((string) $request->header($header, ''));
            if ($value !== '') {
                return $value;
            }
        }

        $authorization = trim((string) $request->header('Authorization', ''));
        if ($authorization !== '' && preg_match('/^(?:Bearer|Token|Legacy)\s+(.+)$/i', $authorization, $matches)) {
            $value = trim((string) ($matches[1] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        foreach (['legacy_token', 'api_token', 'token'] as $key) {
            $value = trim((string) $request->input($key, ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function logLegacyRequest(Request $request, string $mode): void
    {
        // Avoid filling the log every five seconds for old status polling.
        if (! $request->isMethod('post')) {
            return;
        }

        Log::notice('Legacy POS discount compatibility used.', [
            'mode' => $mode,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
            'temp_cart_id' => $request->input('temp_cart_id'),
        ]);
    }

    private function withMode(Response $response, string $mode): Response
    {
        $response->headers->set('X-Discount-Auth-Mode', $mode);

        return $response;
    }

    private function unauthorized(string $message, string $code): Response
    {
        return response()->json([
            'ok' => false,
            'message' => $message,
            'code' => $code,
        ], 401);
    }
}
