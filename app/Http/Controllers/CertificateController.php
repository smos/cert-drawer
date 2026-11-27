<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\Domain;
use App\Models\AuditLog;
use App\Services\CertificateService;
use App\Services\AcmeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use App\Services\AdcsService;
use App\Models\Setting;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CertificateController extends Controller
{
    protected $certService;
    protected $adcsService;
    protected $acmeService;

    public function __construct(CertificateService $certService, AdcsService $adcsService, AcmeService $acmeService)
    {
        $this->certService = $certService;
        $this->adcsService = $adcsService;
        $this->acmeService = $acmeService;
    }

    protected function authorizeAccess(Domain $domain)
    {
        if (!Auth::user()->canAccess($domain)) {
            abort(403, 'Unauthorized access to this domain.');
        }
    }

    protected function getDownloadFilename(Certificate $certificate, string $suffix): string
    {
        $domainName = str_replace('*', 'wildcard', $certificate->domain->name);
        return $domainName . '_' . $certificate->id . $suffix;
    }

    public function previewCsrConfig(Request $request, Domain $domain)
    {
        $this->authorizeAccess($domain);

        $validated = $request->validate([
            'csr_option' => ['required', Rule::in(['auto', 'custom', 'upload'])],
            'cn' => [
                'required_if:csr_option,custom',
                'nullable',
                'string',
                'max:255',
                'regex:#^(\*\.)?([a-zA-Z0-9- \._]+\.)*[a-zA-Z0-9- \._]+$#'
            ],
            'sans' => 'nullable|array',
        ]);

        $settings = Setting::all()->pluck('value', 'key');
        $altNames = [];
        $commonName = $domain->name;
        $organization = $settings['dn_organization'] ?? "Organization";
        $ou = $settings['dn_ou'] ?? "IT Department";

        if ($validated['csr_option'] === 'custom') {
            $commonName = $validated['cn'];
            $altNames = $validated['sans'] ?? [];
        } else {
            // Auto: Try to get SANs and other details from latest issued certificate
            $latestCert = $domain->certificates()->where('status', 'issued')->whereNotNull('certificate')->latest()->first();
            if ($latestCert) {
                $info = $this->certService->getCertInfo($latestCert->certificate);
                $altNames = $this->certService->extractSansFromCert($info);
                $commonName = $info['subject']['CN'] ?? $domain->name;
                $organization = $info['subject']['O'] ?? $organization;
                $ou = $info['subject']['OU'] ?? $ou;
                if (is_array($ou)) $ou = implode(' / ', $ou);
            }
        }

        $dn = [
            "countryName" => $settings['dn_country'] ?? "NL",
            "stateOrProvinceName" => $settings['dn_state'] ?? "State",
            "localityName" => $settings['dn_locality'] ?? "Locality",
            "organizationName" => $organization,
            "organizationalUnitName" => $ou,
            "commonName" => $commonName,
        ];

        $config = $this->certService->getOpenSslConfig($dn, $altNames);

        return response()->json([
            'config' => $config,
            'dn' => $dn,
            'altNames' => $altNames
        ]);
    }

    public function initiateRequest(Request $request, Domain $domain)
    {
        $this->authorizeAccess($domain);

        $validated = $request->validate([
            'csr_option' => ['required', Rule::in(['auto', 'custom', 'upload', 'manual_config'])],
            'cn' => [
                'required_if:csr_option,custom',
                'nullable',
                'string',
                'max:255',
                'regex:#^(\*\.)?([a-zA-Z0-9- \._]+\.)*[a-zA-Z0-9- \._]+$#'
            ],
            'sans' => 'nullable|array',
            'csr' => 'required_if:csr_option,upload|string',
            'config' => 'required_if:csr_option,manual_config|string',
        ]);

        $csr = null;
        $privateKey = null;
        $settings = Setting::all()->pluck('value', 'key');

        try {
            if ($validated['csr_option'] === 'manual_config') {
                $res = $this->certService->generateCsrWithConfig($validated['config']);
                $csr = $res['csr'];
                $privateKey = $res['private_key'];
            } elseif ($validated['csr_option'] === 'custom') {
                $dn = [
                    "countryName" => $settings['dn_country'] ?? "NL",
                    "stateOrProvinceName" => $settings['dn_state'] ?? "State",
                    "localityName" => $settings['dn_locality'] ?? "Locality",
                    "organizationName" => $settings['dn_organization'] ?? "Organization",
                    "organizationalUnitName" => $settings['dn_ou'] ?? "IT Department",
                    "commonName" => $validated['cn'],
                ];
                $res = $this->certService->generateCsr($dn, $validated['sans']);
                $csr = $res['csr'];
                $privateKey = $res['private_key'];
            } elseif ($validated['csr_option'] === 'upload') {
                if (!$this->certService->isValidCsr($validated['csr'])) {
                    throw new \Exception("The uploaded CSR is invalid or improperly formatted.");
                }
                $csr = $this->certService->cleanCsr($validated['csr']);
            } else { // auto
                $dn = [
                    "countryName" => $settings['dn_country'] ?? "NL",
                    "stateOrProvinceName" => $settings['dn_state'] ?? "State",
                    "localityName" => $settings['dn_locality'] ?? "Locality",
                    "organizationName" => $settings['dn_organization'] ?? "Organization",
                    "organizationalUnitName" => $settings['dn_ou'] ?? "IT Department",
                    "commonName" => $domain->name,
                ];
                $res = $this->certService->generateCsr($dn);
                $csr = $res['csr'];
                $privateKey = $res['private_key'];
            }
        } catch (\Exception $e) {
            \Log::error("CSR Generation Error: " . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        if (!$csr) {
            return response()->json(['success' => false, 'message' => 'Failed to generate or retrieve CSR.'], 400);
        }

        $certificate = $domain->certificates()->create([
            'request_type' => 'unknown',
            'csr' => $csr,
            'private_key' => $privateKey ? encrypt($privateKey) : null,
            'status' => 'requested',
        ]);

        $path = "certificates/" . $domain->name . "/" . $certificate->created_at->format('Y-m-d_H-i-s');
        Storage::disk('local')->put($path . "/request.csr", $csr);

        AuditLog::log('csr_initiate', "Initiated CSR for domain: {$domain->name}", ['option' => $validated['csr_option']]);

        return response()->json(['success' => true, 'message' => 'CSR successfully created.', 'certificate' => $certificate]);
    }

    public function requestAdcs(Request $request, Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);

        $domain = $certificate->domain;
        $validated = $request->validate([
            'adcs_username' => 'required|string',
            'adcs_password' => 'required|string',
        ]);

        $settings = Setting::all()->pluck('value', 'key');
        $adcsEndpoint = $settings['adcs_endpoint'] ?? null;
        if ($adcsEndpoint) {
            if (!str_contains($adcsEndpoint, '/certsrv')) {
                $adcsEndpoint = rtrim($adcsEndpoint, '/') . '/certsrv';
            }
        }
        $adcsTemplate = $settings['adcs_template'] ?? null;

        try {
            $issuedCert = $this->adcsService->requestCertificate(
                $adcsEndpoint,
                $adcsTemplate,
                $certificate->csr,
                $validated['adcs_username'],
                $validated['adcs_password']
            );

            $path = "certificates/" . $domain->name . "/" . $certificate->created_at->format('Y-m-d_H-i-s');
            Storage::disk('local')->put($path . "/certificate.cer", $issuedCert);

            $certInfo = $this->certService->getCertInfo($issuedCert);
            $expiry = isset($certInfo['validTo_time_t']) ? date('Y-m-d H:i:s', $certInfo['validTo_time_t']) : null;
            $issuer = $certInfo['issuer']['CN'] ?? 'Unknown';

            $certificate->update([
                'certificate' => $issuedCert,
                'status' => 'issued',
                'request_type' => 'adcs',
                'expiry_date' => $expiry,
                'issuer' => $issuer,
                'thumbprint_sha1' => $this->certService->extractThumbprint($issuedCert, 'sha1'),
                'thumbprint_sha256' => $this->certService->extractThumbprint($issuedCert, 'sha256'),
            ]);

            $certificate->linkIssuer();

            AuditLog::log('cert_fulfill_adcs', "Fulfilled certificate via ADCS for domain: {$domain->name}");

            return response()->json(['success' => true, 'message' => 'Certificate issued by ADCS.']);
        } catch (\SoapFault $sf) {
            \Log::error("ADCS SOAP Fault: " . $sf->getMessage());
            return response()->json(['success' => false, 'message' => 'ADCS SOAP Fault: ' . $sf->faultstring], 400);
        } catch (\Exception $e) {
            \Log::error("ADCS Request General Error: " . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Internal Server Error: ' . $e->getMessage()], 500);
        }
    }

    public function requestAcme(Request $request, Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);
        
        $validated = $request->validate([
            'acme_type' => 'nullable|string|in:dv,ov',
        ]);
        $acmeType = strtolower($validated['acme_type'] ?? 'dv');

        $certificate->update([
            'request_type' => 'acme',
            'acme_type' => $acmeType,
            'status' => 'pending_verification'
        ]);

        $acmeTypeUpper = strtoupper($acmeType);
        AuditLog::log('acme_order_initiate', "Initiated ACME ({$acmeTypeUpper}) fulfillment for: {$certificate->domain->name}");

        return response()->json(['success' => true, 'message' => "Ready to verify via ACME ({$acmeTypeUpper}) service."]);
    }

    public function fulfillAcme(Request $request, Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);

        @set_time_limit(360);
        ignore_user_abort(true);

        try {
            $this->acmeService->issueCertificate($certificate);

            return response()->json(['success' => true, 'message' => 'Certificate issued successfully via ACME service.']);
        } catch (\Exception $e) {
            Log::error("ACME fulfill error: " . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function show(Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);

        $details = [
            'id' => $certificate->id,
            'status' => $certificate->status,
            'request_type' => $certificate->request_type,
            'acme_type' => $certificate->acme_type,
            'effective_acme_type' => $certificate->request_type === 'acme' ? $certificate->effective_acme_type : null,
            'created_at' => $certificate->created_at->toDateTimeString(),
            'issuer' => $certificate->issuer,
            'expiry_date' => $certificate->expiry_date ? $certificate->expiry_date->toDateTimeString() : null,
            'metadata' => $certificate->metadata,
            'chain_incomplete' => false,
            'issuer_certificate_id' => $certificate->issuer_certificate_id,
            'thumbprint_sha1' => $certificate->thumbprint_sha1,
            'thumbprint_sha256' => $certificate->thumbprint_sha256,
            'is_ca' => (bool) $certificate->is_ca,
            'certificate' => $certificate->certificate,
            'common_name' => $certificate->domain->name,
        ];

        if ($certificate->certificate) {
            $info = $this->certService->getCertInfo($certificate->certificate);
            $details['type'] = 'Certificate';
            if ($info) {
                $details['common_name'] = $info['subject']['CN'] ?? $certificate->domain->name;
                $details['serial_number'] = $info['serialNumber'] ?? 'Unknown';
                $details['signature_type'] = $info['signatureTypeSN'] ?? 'Unknown';
                $details['valid_from'] = isset($info['validFrom_time_t']) ? date('Y-m-d H:i:s', $info['validFrom_time_t']) : 'Unknown';
                $details['sans'] = $this->certService->extractSansFromCert($info);
                $details['full_subject'] = json_encode($info['subject'] ?? []);
            } else {
                $details['common_name'] = $certificate->domain->name;
                $details['serial_number'] = 'Invalid/Unparseable';
                $details['sans'] = [];
            }

            // Check chain completeness (simplified for details view)
            if (!$certificate->is_ca) {
                if (!$certificate->issuer_certificate_id) {
                    $details['chain_incomplete'] = true;
                } else {
                    $curr = $certificate;
                    $safety = 0;
                    $complete = false;
                    while($curr && $curr->issuer_certificate_id && $safety < 10) {
                        $safety++;
                        $curr = Certificate::find($curr->issuer_certificate_id);
                        if ($curr) {
                            $sub = $this->certService->extractFullSubjectDn($curr->certificate);
                            $iss = $this->certService->extractFullIssuerDn($curr->certificate);
                            if ($sub === $iss) {
                                $complete = true;
                                break;
                            }
                        }
                    }
                    $details['chain_incomplete'] = !$complete;
                }
            }
        } elseif ($certificate->csr) {
            $details['type'] = 'CSR';
            $details['csr_body'] = $certificate->csr;
            
            $subject = $this->certService->getCertInfoFromCsr($certificate->csr);
            $details['common_name'] = $subject['CN'] ?? $certificate->domain->name;
            $details['full_subject'] = json_encode($subject ?: []);
            $details['sans'] = $this->certService->extractSansFromCsr($certificate->csr);
        }

        return response()->json([
            'success' => true,
            'certificate' => $details
        ]);
    }

    public function destroy(Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);

        if ($certificate->certificate) {
            return response()->json(['success' => false, 'message' => 'Cannot delete a CSR that already has an issued certificate.'], 400);
        }

        $domainName = $certificate->domain->name;
        $timestamp = $certificate->created_at->format('Y-m-d_H-i-s');
        $path = "certificates/{$domainName}/{$timestamp}";

        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->deleteDirectory($path);
        }

        AuditLog::log('csr_delete', "Deleted CSR for domain: {$domainName}");
        
        $certificate->delete();

        return response()->json(['success' => true, 'message' => 'CSR deleted successfully.']);
    }

    public function generatePfx(Request $request, Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);

        if (!$request->isMethod('post')) {
            abort(405, 'Method Not Allowed. Please use POST to transmit sensitive data.');
        }
        $password = $request->input('password');

        if (!$password) {
            return response()->json(['error' => 'Password required'], 400);
        }

        if ($certificate->pfx_password) {
            try {
                if ($password !== decrypt($certificate->pfx_password)) {
                    return response()->json(['error' => 'Invalid PFX password.'], 403);
                }
            } catch (\Exception $e) {
                return response()->json(['error' => 'Unable to verify stored PFX password.'], 500);
            }
        }

        if (!$certificate->private_key) {
            return response()->json(['error' => 'No private key available for this certificate.'], 400);
        }

        try {
            $chain = $this->certService->getChain($certificate, false);
            $pfxData = $this->certService->generatePfx(
                $certificate->certificate,
                decrypt($certificate->private_key),
                $password,
                $chain
            );

            $certificate->update(['pfx_password' => encrypt($password)]);
            
            AuditLog::log('pfx_generate', "Generated PFX for domain: {$certificate->domain->name}");

            return response($pfxData)
                ->header('Content-Type', 'application/x-pkcs12')
                ->header('Content-Disposition', 'attachment; filename="' . $this->getDownloadFilename($certificate, '.pfx') . '"');

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    public function generateLegacyPfx(Request $request, Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);

        if (!$request->isMethod('post')) {
            abort(405, 'Method Not Allowed. Please use POST to transmit sensitive data.');
        }
        $password = $request->input('password');

        if (!$password) {
            return response()->json(['error' => 'Password required'], 400);
        }

        if ($certificate->pfx_password) {
            try {
                if ($password !== decrypt($certificate->pfx_password)) {
                    return response()->json(['error' => 'Invalid PFX password.'], 403);
                }
            } catch (\Exception $e) {
                return response()->json(['error' => 'Unable to verify stored PFX password.'], 500);
            }
        }

        if (!$certificate->private_key) {
            return response()->json(['error' => 'No private key available for this certificate.'], 400);
        }

        try {
            $chain = $this->certService->getChain($certificate, false);
            $pfxData = $this->certService->generateLegacyPfx(
                $certificate->certificate,
                decrypt($certificate->private_key),
                $password,
                $chain
            );

            $certificate->update(['pfx_password' => encrypt($password)]);
            
            AuditLog::log('pfx_legacy_generate', "Generated Legacy PFX for domain: {$certificate->domain->name}");

            return response($pfxData)
                ->header('Content-Type', 'application/x-pkcs12')
                ->header('Content-Disposition', 'attachment; filename="' . $this->getDownloadFilename($certificate, '-legacy.pfx') . '"');

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    public function upload(Request $request, Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);

        $request->validate([
            'certificate' => 'required|string',
        ]);

        $certData = $this->certService->ensurePem($request->input('certificate'));

        if ($certificate->csr && !$this->certService->comparePublicKeys($certificate->csr, $certData)) {
            return response()->json(['success' => false, 'message' => 'The uploaded certificate does not match the public key of the CSR.'], 400);
        }

        $path = "certificates/" . $certificate->domain->name . "/" . $certificate->created_at->format('Y-m-d_H-i-s');
        Storage::disk('local')->put($path . "/certificate.cer", $certData);

        $certInfo = $this->certService->getCertInfo($certData);
        $expiry = isset($certInfo['validTo_time_t']) ? date('Y-m-d H:i:s', $certInfo['validTo_time_t']) : null;
        $issuer = $certInfo['issuer']['CN'] ?? 'Unknown';

        $certificate->update([
            'certificate' => $certData,
            'status' => 'issued',
            'request_type' => 'manual',
            'expiry_date' => $expiry,
            'issuer' => $issuer,
            'thumbprint_sha1' => $this->certService->extractThumbprint($certData, 'sha1'),
            'thumbprint_sha256' => $this->certService->extractThumbprint($certData, 'sha256'),
        ]);

        $certificate->linkIssuer();

        AuditLog::log('cert_fulfill_manual', "Fulfilled certificate manually for domain: {$certificate->domain->name}");

        return response()->json($certificate);
    }

    public function fixChain(Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);
        
        $linked = $certificate->linkIssuer(true);
        
        if ($linked) {
            return response()->json(['success' => true, 'message' => 'Chain linked successfully. Missing certificates were downloaded.']);
        } else {
            return response()->json(['success' => false, 'message' => 'Could not find or download a matching issuer.']);
        }
    }

    public function download(Certificate $certificate, $type)
    {
        $this->authorizeAccess($certificate->domain);

        switch ($type) {
            case 'cert':
                AuditLog::log('cert_download', "Downloaded certificate for domain: {$certificate->domain->name}");
                return response($certificate->certificate)
                    ->header('Content-Type', 'application/x-x509-ca-cert')
                    ->header('Content-Disposition', 'attachment; filename="' . $this->getDownloadFilename($certificate, '.cer') . '"');
            case 'chain':
                $chain = $this->certService->getChain($certificate);
                $content = $certificate->certificate . "\n" . implode("\n", $chain);
                AuditLog::log('cert_chain_download', "Downloaded certificate chain for domain: {$certificate->domain->name}");
                return response($content)
                    ->header('Content-Type', 'application/x-pem-file')
                    ->header('Content-Disposition', 'attachment; filename="' . $this->getDownloadFilename($certificate, '-chain.pem') . '"');
            case 'csr':
                AuditLog::log('csr_download', "Downloaded CSR for domain: {$certificate->domain->name}");
                return response($certificate->csr)
                    ->header('Content-Type', 'application/x-pem-file')
                    ->header('Content-Disposition', 'attachment; filename="' . $this->getDownloadFilename($certificate, '.csr') . '"');
            case 'pfx':
                return $this->generatePfx(request(), $certificate);
            case 'key':
                if (!request()->isMethod('post')) {
                    abort(405, 'Method Not Allowed. Please use POST to transmit sensitive data.');
                }
                $password = request('password');
                if (!$password || !$certificate->pfx_password) {
                    return response()->json(['error' => 'Password required or no PFX generated yet.'], 403);
                }
                
                try {
                    if ($password !== decrypt($certificate->pfx_password)) {
                        return response()->json(['error' => 'Invalid PFX password.'], 403);
                    }
                } catch (\Exception $e) {
                    return response()->json(['error' => 'Unable to verify stored PFX password.'], 500);
                }

                AuditLog::log('key_download', "Downloaded private key for domain: {$certificate->domain->name}");
                return response(decrypt($certificate->private_key))
                    ->header('Content-Type', 'application/x-pem-file')
                    ->header('Content-Disposition', 'attachment; filename="' . $this->getDownloadFilename($certificate, '.key') . '"');
        }
    }

    public function switchToManual(Certificate $certificate)
    {
        $this->authorizeAccess($certificate->domain);

        if ($certificate->request_type !== 'acme') {
            return response()->json(['success' => false, 'message' => 'Only ACME certificates can be switched to manual.'], 400);
        }

        $certificate->update(['request_type' => 'manual']);
        
        AuditLog::log('cert_type_change', "Switched certificate from ACME to Manual for domain: {$certificate->domain->name}", ['cert_id' => $certificate->id]);

        return response()->json(['success' => true, 'message' => 'Certificate switched to Manual. Auto-renewal is now disabled.']);
    }
}
