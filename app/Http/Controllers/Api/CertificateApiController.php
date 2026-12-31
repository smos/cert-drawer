<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Domain;
use App\Services\CertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class CertificateApiController extends Controller
{
    public function __construct(protected CertificateService $certService)
    {
    }

    public function metadata(Request $request, string $domain): JsonResponse|Response
    {
        /** @var ApiToken $apiToken */
        $apiToken = $request->attributes->get('api_token');
        /** @var Domain|null $resolvedDomain */
        $resolvedDomain = $request->attributes->get('resolved_domain');

        if (!$resolvedDomain || !$resolvedDomain->is_enabled) {
            return response()->json(['error' => 'Domain not found or disabled.'], 404);
        }

        $cert = $this->findActiveCertificate($resolvedDomain);
        if (!$cert) {
            return response()->json(['error' => 'No issued certificate found for this domain.'], 404);
        }

        try {
            $chain = $this->certService->getChain($cert, false);
            $extracted = $this->certService->extractCertificateMetadata($cert, $chain);
        } catch (\Throwable $e) {
            Log::error("API metadata extraction failed for domain {$resolvedDomain->name}: " . $e->getMessage());
            return response()->json(['error' => 'Unable to read certificate metadata.'], 500);
        }

        $etag = $extracted['etag'];
        $notModified = $this->etagMatches($request->headers->get('If-None-Match'), $etag);

        $this->recordTokenActivity($apiToken, $request, $notModified ? 'metadata_304' : 'metadata');

        if ($notModified) {
            return response('', 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'private, no-cache');
        }

        AuditLog::log(
            'cert_api_metadata_read',
            "API token '{$apiToken->name}' read metadata for domain: {$resolvedDomain->name}",
            [
                'api_token_id' => $apiToken->id,
                'domain' => $resolvedDomain->name,
                'certificate_id' => $cert->id,
                'thumbprint' => $extracted['metadata']['thumbprint'],
            ]
        );

        return response()->json($extracted['metadata'])
            ->header('ETag', $etag)
            ->header('Cache-Control', 'private, no-cache');
    }

    public function bundle(Request $request, string $domain): JsonResponse
    {
        $format = strtolower((string) $request->query('format', 'pfx'));
        if ($format !== 'pfx') {
            return response()->json([
                'error' => "Unsupported format '{$format}'. Only 'pfx' is supported.",
            ], 400);
        }

        /** @var ApiToken $apiToken */
        $apiToken = $request->attributes->get('api_token');
        /** @var Domain|null $resolvedDomain */
        $resolvedDomain = $request->attributes->get('resolved_domain');

        if (!$resolvedDomain || !$resolvedDomain->is_enabled) {
            return response()->json(['error' => 'Domain not found or disabled.'], 404);
        }

        $cert = $this->findActiveCertificate($resolvedDomain);
        if (!$cert) {
            return response()->json(['error' => 'No issued certificate found for this domain.'], 404);
        }

        if (empty($cert->private_key)) {
            return response()->json(['error' => 'No private key available for this certificate.'], 422);
        }

        try {
            $privateKeyPem = decrypt($cert->private_key);
        } catch (\Throwable $e) {
            Log::error("API private key decryption failed for cert {$cert->id}: " . $e->getMessage());
            return response()->json(['error' => 'Unable to access certificate private key.'], 500);
        }

        try {
            // Leaf + intermediate CA chain; root CA excluded
            $chain = $this->certService->getChain($cert, false);
            $extracted = $this->certService->extractCertificateMetadata($cert, $chain);

            // Fresh CSPRNG passphrase per response; NEVER overwrite $cert->pfx_password
            $pfxPassword = bin2hex(random_bytes(24));
            $pfxBytes = $this->certService->exportCompatiblePfx(
                $cert->certificate,
                $privateKeyPem,
                $pfxPassword,
                $chain
            );
            $sha256Pfx = hash('sha256', $pfxBytes);
            $pfxBase64 = base64_encode($pfxBytes);
        } catch (\Throwable $e) {
            Log::error("API PFX bundle generation failed for domain {$resolvedDomain->name}: " . $e->getMessage());
            return response()->json(['error' => 'Failed to generate PFX bundle.'], 500);
        }

        $this->recordTokenActivity($apiToken, $request, 'bundle_pfx');

        AuditLog::log(
            'cert_api_bundle_download',
            "API token '{$apiToken->name}' downloaded PFX bundle for domain: {$resolvedDomain->name}",
            [
                'api_token_id' => $apiToken->id,
                'domain' => $resolvedDomain->name,
                'certificate_id' => $cert->id,
                'thumbprint' => $extracted['metadata']['thumbprint'],
                'sha256_pfx' => $sha256Pfx,
                'chain_count' => count($chain),
            ]
        );

        $payload = array_merge($extracted['metadata'], [
            'pfx_base64' => $pfxBase64,
            'pfx_password' => $pfxPassword,
            'sha256_pfx' => $sha256Pfx,
        ]);

        return response()->json($payload)
            ->header('ETag', $extracted['etag'])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }

    protected function findActiveCertificate(Domain $domain): ?Certificate
    {
        return $domain->certificates()
            ->where('status', 'issued')
            ->where('is_ca', false)
            ->whereNull('archived_at')
            ->whereNotNull('certificate')
            ->latest('id')
            ->first();
    }

    protected function recordTokenActivity(ApiToken $apiToken, Request $request, string $action): void
    {
        $shouldPersist = $apiToken->last_used_at === null
            || $apiToken->last_action !== $action
            || $apiToken->last_used_at->lt(now()->subSeconds(60));

        if ($shouldPersist) {
            $apiToken->forceFill([
                'last_used_at' => now(),
                'last_used_ip' => $request->ip(),
                'last_action' => $action,
            ])->saveQuietly();
        }
    }

    protected function etagMatches(?string $ifNoneMatch, string $etag): bool
    {
        if ($ifNoneMatch === null || trim($ifNoneMatch) === '') {
            return false;
        }

        $normalize = fn (string $tag): string => trim(preg_replace('/^W\//i', '', trim($tag)), '"');
        $target = $normalize($etag);

        foreach (explode(',', $ifNoneMatch) as $candidate) {
            $trimmed = trim($candidate);
            if ($trimmed === '*') {
                return true;
            }
            if (hash_equals($target, $normalize($trimmed))) {
                return true;
            }
        }

        return false;
    }
}
