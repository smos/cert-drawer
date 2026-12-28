<?php

namespace App\Http\Controllers;

use App\Models\Automation;
use App\Models\Domain;
use App\Models\AuditLog;
use App\Services\KempService;
use App\Services\FortigateService;
use App\Services\PaloAltoService;
use Illuminate\Http\Request;

class AutomationController extends Controller
{
    public function index()
    {
        $automations = Automation::with('domain')->latest()->get();
        $domains = Domain::orderBy('name')->get();
        
        $schedulerLastRun = \App\Models\Setting::where('key', 'scheduler_last_run')->value('value');
        
        // Find last automation cleanup run
        $lastCleanup = \App\Models\AuditLog::where('action', 'automation_cleanup')
            ->latest()
            ->first();
            
        if (!$lastCleanup) {
            $lastCleanup = \App\Models\AutomationLog::where('message', 'like', '%Automated cleanup%')
                ->latest()
                ->first();
        }

        // Find last certificate archive run
        $lastArchive = \App\Models\AuditLog::where('action', 'cert_archive')
            ->latest()
            ->first();

        return view('automations.index', compact('automations', 'domains', 'schedulerLastRun', 'lastCleanup', 'lastArchive'))
            ->with('containerClass', 'container-fluid');
    }

    public function testConnection(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:kemp,fortigate,paloalto',
            'hostname' => ['required', 'string', 'regex:/^[a-zA-Z0-9.\-:\[\]]+$/'],
            'password' => 'required|string', // This is the API Key/Password
        ], [
            'hostname.regex' => 'Hostname must be a valid hostname or IP address (optionally with :port), without protocol, path, or credentials.',
        ]);

        // Create a temporary Automation object for the service
        $tempAuto = new Automation([
            'type' => $validated['type'],
            'hostname' => $validated['hostname'],
        ]);
        // Set password directly (it will be encrypted by the mutator)
        $tempAuto->password = $validated['password'];

        try {
            if ($validated['type'] === 'kemp') {
                $service = app(KempService::class);
                $certs = $service->listCerts($tempAuto);
                $permissions = $service->checkPermissions($tempAuto, $certs);
                $missing = array_values(array_filter($permissions, fn($p) => ($p['ok'] ?? null) === false));

                return response()->json([
                    'success' => true,
                    'message' => empty($missing)
                        ? 'Successfully connected to Kemp!'
                        : 'Connected to Kemp, but missing required API permissions.',
                    'count' => count($certs),
                    'certs' => $certs,
                    'permissions' => $permissions,
                    'warnings' => array_map(
                        fn($p) => $p['label'] . ($p['message'] ? ': ' . $p['message'] : ''),
                        $missing
                    ),
                ]);
            }

            if ($validated['type'] === 'fortigate') {
                $service = app(FortigateService::class);
                $certs = $service->listCerts($tempAuto);
                $permissions = $service->checkPermissions($tempAuto);
                $missing = array_values(array_filter($permissions, fn($p) => ($p['ok'] ?? null) === false));

                return response()->json([
                    'success' => true,
                    'message' => empty($missing)
                        ? 'Successfully connected to Fortigate!'
                        : 'Connected to Fortigate, but missing required API permissions.',
                    'count' => count($certs),
                    'certs' => $certs,
                    'permissions' => $permissions,
                    'warnings' => array_map(
                        fn($p) => $p['label'] . ($p['message'] ? ': ' . $p['message'] : ''),
                        $missing
                    ),
                ]);
            }

            if ($validated['type'] === 'paloalto') {
                $service = app(PaloAltoService::class);
                $certs = $service->listCerts($tempAuto);
                $permissions = $service->checkPermissions($tempAuto);
                $missing = array_values(array_filter($permissions, fn($p) => ($p['ok'] ?? null) === false));

                return response()->json([
                    'success' => true,
                    'message' => empty($missing)
                        ? 'Successfully connected to Palo Alto!'
                        : 'Connected to Palo Alto, but missing required API permissions.',
                    'count' => count($certs),
                    'certs' => $certs,
                    'permissions' => $permissions,
                    'warnings' => array_map(
                        fn($p) => $p['label'] . ($p['message'] ? ': ' . $p['message'] : ''),
                        $missing
                    ),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => "Manufacturer '{$validated['type']}' is not yet fully implemented for testing."
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Connection failed: ' . $e->getMessage()
            ], 400);
        }
    }

    public function checkCertificate(Request $request)
    {
        $validated = $request->validate([
            'domain_id' => 'required|exists:domains,id',
            'type' => 'required|in:kemp,fortigate,paloalto',
            'hostname' => ['required', 'string', 'regex:/^[a-zA-Z0-9.\-:\[\]]+$/'],
            'password' => 'nullable|string',
        ], [
            'hostname.regex' => 'Hostname must be a valid hostname or IP address (optionally with :port), without protocol, path, or credentials.',
        ]);

        if (empty($validated['password'])) {
            return response()->json([
                'success' => true,
                'exists' => 'unknown',
                'message' => 'Skipping device check (no API key provided). Existing certificate will be replaced if it exists when running.'
            ]);
        }

        $domain = Domain::findOrFail($validated['domain_id']);
        $certName = "auto_" . str_replace(['*', '.'], ['wildcard', '_'], $domain->name);

        $tempAuto = new Automation([
            'type' => $validated['type'],
            'hostname' => $validated['hostname'],
        ]);
        $tempAuto->password = $validated['password'];

        try {
            if ($validated['type'] === 'kemp') {
                $service = app(KempService::class);
                $certs = $service->listCerts($tempAuto);
                
                $latestCert = $domain->certificates()->where('status', 'issued')->latest()->first();
                $safeName = str_replace(['*', '.'], ['wildcard', '_'], $domain->name);
                $certName = $latestCert ? "auto_{$safeName}_{$latestCert->id}" : "auto_{$safeName}";

                $exists = false;
                foreach ($certs as $c) {
                    if (($c['name'] ?? '') === $certName) {
                        $exists = true;
                        break;
                    }
                }

                $chainWarning = "";
                if ($latestCert) {
                    $details = app(CertificateController::class)->show($latestCert)->getData();
                    if (isset($details->certificate->chain_incomplete) && $details->certificate->chain_incomplete) {
                        $chainWarning = "<div style='margin-top:10px; color:#856404; background:#fff3cd; padding:8px; border-radius:4px; border:1px solid #ffeeba;'>⚠️ <strong>Warning:</strong> The latest certificate for this domain has an incomplete chain. This may cause issues with device decryption/VPN services.</div>";
                    }
                }

                return response()->json([
                    'success' => true,
                    'exists' => $exists,
                    'cert_name' => $certName,
                    'message' => ($exists ? "Certificate '{$certName}' already exists on Kemp." : "Certificate '{$certName}' not found on Kemp. It will be uploaded and attached to matching Virtual Services.") . $chainWarning
                ]);
            }

            if ($validated['type'] === 'fortigate') {
                $service = app(FortigateService::class);
                $certs = $service->listCerts($tempAuto);
                
                $exists = false;
                foreach ($certs as $c) {
                    if (($c['name'] ?? '') === $certName) {
                        $exists = true;
                        break;
                    }
                }

                $latestCert = $domain->certificates()->where('status', 'issued')->latest()->first();
                $chainWarning = "";
                if ($latestCert) {
                    $details = app(CertificateController::class)->show($latestCert)->getData();
                    if (isset($details->certificate->chain_incomplete) && $details->certificate->chain_incomplete) {
                        $chainWarning = "<div style='margin-top:10px; color:#856404; background:#fff3cd; padding:8px; border-radius:4px; border:1px solid #ffeeba;'>⚠️ <strong>Warning:</strong> The latest certificate for this domain has an incomplete chain. This may cause issues with device decryption/VPN services.</div>";
                    }
                }

                return response()->json([
                    'success' => true,
                    'exists' => $exists,
                    'cert_name' => $certName,
                    'message' => ($exists ? "Local certificate '{$certName}' already exists on Fortigate." : "Certificate '{$certName}' not found on Fortigate. It will be imported.") . $chainWarning
                ]);
            }

            if ($validated['type'] === 'paloalto') {
                $service = app(PaloAltoService::class);
                $certs = $service->listCerts($tempAuto);
                
                $exists = false;
                foreach ($certs as $c) {
                    if (($c['name'] ?? '') === $certName) {
                        $exists = true;
                        break;
                    }
                }

                $latestCert = $domain->certificates()->where('status', 'issued')->latest()->first();
                $chainWarning = "";
                if ($latestCert) {
                    $details = app(CertificateController::class)->show($latestCert)->getData();
                    if (isset($details->certificate->chain_incomplete) && $details->certificate->chain_incomplete) {
                        $chainWarning = "<div style='margin-top:10px; color:#856404; background:#fff3cd; padding:8px; border-radius:4px; border:1px solid #ffeeba;'>⚠️ <strong>Warning:</strong> The latest certificate for this domain has an incomplete chain. This may cause issues with device decryption/VPN services.</div>";
                    }
                }

                return response()->json([
                    'success' => true,
                    'exists' => $exists,
                    'cert_name' => $certName,
                    'message' => ($exists ? "Certificate '{$certName}' already exists on Palo Alto." : "Certificate '{$certName}' not found on Palo Alto. It will be imported.") . $chainWarning
                ]);
            }

            return response()->json(['success' => true, 'exists' => false, 'cert_name' => $certName]);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'domain_id' => ['required', 'exists:domains,id'],
            'type' => ['required', 'in:kemp,fortigate,paloalto'],
            'hostname' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.\-:\[\]]+$/'],
            'password' => ['required', 'string'],
            'config' => ['required', 'array'],
        ], [
            'hostname.regex' => 'Hostname must be a valid hostname or IP address (optionally with :port), without protocol, path, or credentials.',
        ]);

        $automation = Automation::create($validated);
        
        $automation->logs()->create([
            'status' => 'success',
            'message' => 'Automation created',
        ]);

        AuditLog::log('automation_create', "Created {$automation->type} automation for: {$automation->domain->name}");

        return redirect()->route('automations.index')->with('success', 'Automation created successfully.');
    }

    public function show(Automation $automation)
    {
        return response()->json([
            'success' => true,
            'automation' => [
                'id' => $automation->id,
                'domain_id' => $automation->domain_id,
                'type' => $automation->type,
                'hostname' => $automation->hostname,
                'config' => $automation->config,
                // We don't send the password back for security, even encrypted
            ],
            'logs' => $automation->logs()->latest()->limit(10)->get()
        ]);
    }

    public function update(Request $request, Automation $automation)
    {
        $validated = $request->validate([
            'domain_id' => ['required', 'exists:domains,id'],
            'type' => ['required', 'in:kemp,fortigate,paloalto'],
            'hostname' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.\-:\[\]]+$/'],
            'password' => ['nullable', 'string'], // Password optional on update
            'config' => ['required', 'array'],
        ], [
            'hostname.regex' => 'Hostname must be a valid hostname or IP address (optionally with :port), without protocol, path, or credentials.',
        ]);

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $automation->update($validated);

        $automation->logs()->create([
            'status' => 'success',
            'message' => 'Automation settings updated',
        ]);

        AuditLog::log('automation_update', "Updated {$automation->type} automation for: {$automation->domain->name}");

        return redirect()->route('automations.index')->with('success', 'Automation updated successfully.');
    }

    public function run(Automation $automation)
    {
        $latestCert = $automation->domain->certificates()->where('status', 'issued')->latest()->first();
        
        if (!$latestCert) {
            return back()->withErrors(['error' => 'No issued certificate found for this domain.']);
        }

        try {
            $result = null;
            if ($automation->type === 'kemp') {
                $result = app(\App\Services\KempService::class)->deploy($automation, $latestCert);
            } elseif ($automation->type === 'fortigate') {
                $result = app(\App\Services\FortigateService::class)->deploy($automation, $latestCert);
            } elseif ($automation->type === 'paloalto') {
                $result = app(\App\Services\PaloAltoService::class)->deploy($automation, $latestCert);
            }

            $warnings = is_array($result) ? ($result['warnings'] ?? []) : [];
            $message = 'Manual deployment successful';
            if (!empty($warnings)) {
                $message .= ' (with warnings: ' . implode('; ', $warnings) . ')';
            }

            $details = is_array($result) ? $result : null;

            $automation->logs()->create([
                'status' => 'success',
                'message' => $message,
                'details' => $details
            ]);

            AuditLog::log('automation_run', "Manually triggered {$automation->type} deployment for: {$automation->domain->name}", [
                'automation_id' => $automation->id,
                'certificate_id' => $latestCert->id,
                'hostname' => $automation->hostname,
                'status' => 'success',
                'warnings' => $warnings,
                'details' => $details
            ]);

            return back()->with('success', 'Deployment successful.');
        } catch (\Exception $e) {
            $errorMessage = $e->getMessage();
            
            $automation->logs()->create([
                'status' => 'failure',
                'message' => 'Manual deployment failed',
                'details' => ['error' => $errorMessage, 'trace' => $e->getTraceAsString()]
            ]);

            AuditLog::log('automation_run_failed', "Manual {$automation->type} deployment failed for: {$automation->domain->name}", [
                'automation_id' => $automation->id,
                'certificate_id' => $latestCert->id,
                'error' => $errorMessage
            ]);

            // Send Email
            $recipientsString = \App\Models\Setting::where('key', 'automation_mail_recipients')->value('value') ?? '';
            $recipients = array_filter(array_map('trim', explode(',', $recipientsString)));
            
            if (!empty($recipients)) {
                try {
                    \Illuminate\Support\Facades\Mail::to($recipients)->send(new \App\Mail\AutomationFailed($automation, $latestCert, $errorMessage));
                } catch (\Exception $me) {
                    \Illuminate\Support\Facades\Log::error("Failed to send automation error email: " . $me->getMessage());
                }
            }

            return back()->withErrors(['error' => 'Deployment failed: ' . $errorMessage]);
        }
    }

    public function test(Automation $automation)
    {
        $latestCert = $automation->domain->certificates()->where('status', 'issued')->latest()->first();
        
        if (!$latestCert) {
            return response()->json([
                'success' => false,
                'message' => 'No issued certificate found for this domain.'
            ], 400);
        }

        try {
            $status = [];
            if ($automation->type === 'kemp') {
                $status = app(\App\Services\KempService::class)->checkStatus($automation, $latestCert);
            } elseif ($automation->type === 'fortigate') {
                $status = app(\App\Services\FortigateService::class)->checkStatus($automation, $latestCert);
            } elseif ($automation->type === 'paloalto') {
                $status = app(\App\Services\PaloAltoService::class)->checkStatus($automation, $latestCert);
            }

            $automation->logs()->create([
                'status' => 'success',
                'message' => 'Dry-run check (test) completed successfully',
                'details' => $status
            ]);

            AuditLog::log('automation_test', "Manual dry-run check completed for: {$automation->domain->name}", [
                'automation_id' => $automation->id,
                'status' => $status
            ]);

            return response()->json([
                'success' => true,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            $automation->logs()->create([
                'status' => 'failure',
                'message' => 'Dry-run check (test) failed',
                'details' => ['error' => $e->getMessage()]
            ]);

            AuditLog::log('automation_test_failed', "Dry-run check failed for: {$automation->domain->name}", [
                'automation_id' => $automation->id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Check failed: ' . $e->getMessage()
            ], 400);
        }
    }

    public function destroy(Automation $automation)
    {
        $type = $automation->type;
        $domainName = $automation->domain->name;
        $automation->delete();
        AuditLog::log('automation_delete', "Deleted {$type} automation for: {$domainName}");
        
        return back()->with('success', 'Automation removed.');
    }
}
