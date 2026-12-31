<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Domain;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();
        if (!$plainToken || !is_string($plainToken)) {
            $this->logAuthFailure('Missing bearer token', $request);
            return response()->json([
                'error' => 'Authentication required.',
            ], 401);
        }

        $candidateHash = hash('sha256', $plainToken);
        $apiToken = ApiToken::where('token_hash', $candidateHash)->first();

        if (!$apiToken || !hash_equals($apiToken->token_hash, $candidateHash)) {
            $this->logAuthFailure('Invalid bearer token', $request);
            return response()->json([
                'error' => 'Invalid API token.',
            ], 401);
        }

        if (!$apiToken->is_active) {
            $this->logAuthFailure('Revoked bearer token used', $request, $apiToken);
            return response()->json([
                'error' => 'API token has been revoked.',
            ], 401);
        }

        if ($apiToken->isExpired()) {
            $this->logAuthFailure('Expired bearer token used', $request, $apiToken);
            return response()->json([
                'error' => 'API token has expired.',
            ], 401);
        }

        // Resolve canonical domain name from route parameter (supports wildcard.<domain> -> *.<domain>)
        $routeDomain = $request->route('domain');
        if ($routeDomain !== null) {
            $resolvedDomain = $this->resolveDomain((string) $routeDomain);
            $canonicalName = $resolvedDomain ? $resolvedDomain->name : $this->normalizeRequestedDomain((string) $routeDomain);

            if (!$apiToken->canAccessDomain($canonicalName)) {
                AuditLog::log(
                    'security_api_scope_denied',
                    "API token '{$apiToken->name}' denied access to domain: {$canonicalName}",
                    [
                        'api_token_id' => $apiToken->id,
                        'requested_domain' => (string) $routeDomain,
                        'canonical_domain' => $canonicalName,
                    ]
                );
                return response()->json([
                    'error' => 'API token is not authorized for this domain.',
                ], 403);
            }

            $request->attributes->set('resolved_domain', $resolvedDomain);
        }

        $request->attributes->set('api_token', $apiToken);

        return $next($request);
    }

    /**
     * Resolve domain record using exact match first, then leading "wildcard." -> "*." translation.
     */
    protected function resolveDomain(string $requested): ?Domain
    {
        $needle = strtolower(trim($requested));
        if ($needle === '') {
            return null;
        }

        $domain = Domain::whereRaw('LOWER(name) = ?', [$needle])->first();
        if ($domain) {
            return $domain;
        }

        if (str_starts_with($needle, 'wildcard.') && strlen($needle) > strlen('wildcard.')) {
            $wildcardName = '*.' . substr($needle, strlen('wildcard.'));
            return Domain::whereRaw('LOWER(name) = ?', [$wildcardName])->first();
        }

        return null;
    }

    protected function normalizeRequestedDomain(string $requested): string
    {
        $needle = strtolower(trim($requested));
        if (str_starts_with($needle, 'wildcard.') && strlen($needle) > strlen('wildcard.')) {
            return '*.' . substr($needle, strlen('wildcard.'));
        }

        return $needle;
    }

    protected function logAuthFailure(string $reason, Request $request, ?ApiToken $token = null): void
    {
        AuditLog::log(
            'security_api_auth_failed',
            "API authentication failed: {$reason}",
            array_filter([
                'path' => $request->path(),
                'api_token_id' => $token?->id,
                'api_token_name' => $token?->name,
            ])
        );
    }
}
