<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\EntraApp;
use App\Models\EntraAppSecret;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EntraIdService
{
    protected $tenantId;
    protected $clientId;
    protected $clientSecret;
    protected $accessToken;
    protected $seenAppIds = [];
    protected $seenSecrets = [];
    protected $appRegData = [];

    public function __construct()
    {
        $this->tenantId = Setting::where('key', 'entra_tenant_id')->value('value');
        $this->clientId = Setting::where('key', 'entra_client_id')->value('value');
        $this->clientSecret = Setting::where('key', 'entra_client_secret')->value('value');
    }

    protected function getAccessToken()
    {
        if ($this->accessToken) return $this->accessToken;

        if (!$this->tenantId || !$this->clientId || !$this->clientSecret) {
            throw new \Exception("Entra ID configuration missing in settings.");
        }

        $response = Http::asForm()->post("https://login.microsoftonline.com/{$this->tenantId}/oauth2/v2.0/token", [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'scope' => 'https://graph.microsoft.com/.default',
            'grant_type' => 'client_credentials',
        ]);

        if (!$response->successful()) {
            Log::error("Entra ID Token Error: " . $response->body());
            throw new \Exception("Failed to get Entra ID access token.");
        }

        $this->accessToken = $response->json()['access_token'];
        return $this->accessToken;
    }

    public function syncApplications()
    {
        $token = $this->getAccessToken();

        $beforeApps = EntraApp::pluck('display_name', 'app_id')->toArray();
        
        $this->seenAppIds = [];
        $this->seenSecrets = [];
        $this->appRegData = [];

        // Sync App Registrations
        $this->syncAppRegistrations($token);

        // Sync Enterprise Apps (Service Principals)
        $this->syncEnterpriseApps($token);

        // Sync App Proxy Certificates (Beta endpoint)
        $this->syncAppProxyCertificates($token);

        // Prune secrets that were not seen in this sync
        $this->pruneUnseenSecrets();

        // Prune apps with no secrets and no notes/tags
        $this->pruneBoringApps();

        // Delete apps not seen in this sync (deleted from Entra)
        $this->deleteUnseenApps();

        $afterApps = EntraApp::pluck('display_name', 'app_id')->toArray();

        // Change Logging for Apps Added
        foreach (array_diff_key($afterApps, $beforeApps) as $appId => $name) {
            $app = EntraApp::where('app_id', $appId)->first();
            if ($app) {
                AuditLog::log('entra_app_added', "New Entra App discovered: {$name}", [], $app->id);
            }
        }
    }

    protected function syncAppRegistrations($token)
    {
        $url = "https://graph.microsoft.com/v1.0/applications?\$select=id,appId,displayName,passwordCredentials,keyCredentials";
        
        while ($url) {
            $response = Http::withToken($token)->get($url);
            
            if ($response->successful()) {
                $data = $response->json();
                foreach ($data['value'] as $appData) {
                    $hasOwnCredentials = !empty($appData['passwordCredentials']) || !empty($appData['keyCredentials']);
                    $existing = EntraApp::where('app_id', $appData['appId'])->first();

                    $updateData = [
                        'display_name' => $appData['displayName'],
                        'object_id' => $appData['id'], // Prefer App Reg ID for App Regs & App Proxy lookups
                        'last_sync' => now(),
                    ];

                    if (!$existing || $hasOwnCredentials || $existing->type !== 'app_proxy') {
                        $updateData['type'] = 'app_registration';
                    }

                    $app = EntraApp::updateOrCreate(
                        ['app_id' => $appData['appId']],
                        $updateData
                    );

                    $this->seenAppIds[] = $appData['appId'];
                    $this->appRegData[$app->id] = ['has_credentials' => $hasOwnCredentials];
                    $this->syncSecrets($app, $appData);
                }
                $url = $data['@odata.nextLink'] ?? null;
            } else {
                Log::error("Failed to sync App Registrations: " . $response->body());
                throw new \Exception("Failed to sync App Registrations: " . $response->body());
            }
        }
    }

    protected function syncEnterpriseApps($token)
    {
        $url = "https://graph.microsoft.com/v1.0/servicePrincipals?\$select=id,appId,displayName,appOwnerOrganizationId,servicePrincipalType,preferredSingleSignOnMode,tags,passwordCredentials,keyCredentials";
        
        while ($url) {
            $response = Http::withToken($token)->get($url);
            
            if ($response->successful()) {
                $data = $response->json();
                foreach ($data['value'] as $appData) {
                    if ($appData['appOwnerOrganizationId'] !== 'f8cdef31-a31e-4b4a-93e4-5f571e91255a') {
                        $app = EntraApp::where('app_id', $appData['appId'])->first();
                        
                        if ($app) {
                            // Already exists (probably from syncAppRegistrations)
                            // Keep the App Reg object_id as it is needed for App Proxy lookups,
                            // but classify as enterprise_app or app_proxy when credentials/SSO live on the SP.
                            $hasAppRegCredentials = $this->appRegData[$app->id]['has_credentials'] ?? false;
                            $hasSpCredentials = !empty($appData['passwordCredentials']) || !empty($appData['keyCredentials']);
                            $isSamlApp = ($appData['preferredSingleSignOnMode'] ?? null) === 'saml';
                            $isOnPremApp = in_array('WindowsAzureActiveDirectoryOnPremApp', $appData['tags'] ?? [], true);

                            $updateData = [
                                'display_name' => $appData['displayName'],
                                'last_sync' => now(),
                            ];

                            if (!$hasAppRegCredentials) {
                                if ($isOnPremApp) {
                                    $updateData['type'] = 'app_proxy';
                                } elseif ($isSamlApp || $hasSpCredentials) {
                                    $updateData['type'] = 'enterprise_app';
                                }
                            }

                            $app->update($updateData);
                        } else {
                            // New Enterprise App only
                            $app = EntraApp::create([
                                'app_id' => $appData['appId'],
                                'display_name' => $appData['displayName'],
                                'object_id' => $appData['id'],
                                'type' => 'enterprise_app',
                                'last_sync' => now(),
                            ]);
                        }

                        $this->seenAppIds[] = $appData['appId'];

                        if (!empty($appData['passwordCredentials']) || !empty($appData['keyCredentials'])) {
                            $this->syncSecrets($app, $appData);
                        }
                    }
                }
                $url = $data['@odata.nextLink'] ?? null;
            } else {
                Log::error("Failed to sync Enterprise Apps: " . $response->body());
                throw new \Exception("Failed to sync Enterprise Apps: " . $response->body());
            }
        }
    }

    protected function syncAppProxyCertificates($token)
    {
        // Microsoft Graph list endpoints often omit onPremisesPublishing content.
        // We must fetch it individually for each app that has an Application object in /applications.
        $appIds = array_keys($this->appRegData);
        if (empty($appIds)) {
            return;
        }

        $apps = EntraApp::whereIn('id', $appIds)
            ->whereIn('app_id', $this->seenAppIds)
            ->get();
        
        foreach ($apps as $app) {
            $url = "https://graph.microsoft.com/beta/applications/{$app->object_id}?\$select=onPremisesPublishing";
            $response = Http::withToken($token)->get($url);
            
            if ($response->status() == 403) {
                Log::warning("EntraIdService: No permission to read onPremisesPublishing for {$app->display_name}. Update Entra ID App permissions.");
                // Mark existing app proxy certs as seen to prevent deletion due to permission error
                $existingProxyCerts = $app->secrets()->where('type', 'app_proxy_certificate')->pluck('key_id')->toArray();
                foreach ($existingProxyCerts as $keyId) {
                    $this->seenSecrets[$app->id][] = $keyId;
                }
                continue;
            }

            if ($response->successful()) {
                $appData = $response->json();
                if (!empty($appData['onPremisesPublishing'])) {
                    if ($app->type !== 'app_proxy') {
                        $app->update(['type' => 'app_proxy']);
                    }
                    if (isset($appData['onPremisesPublishing']['verifiedCustomDomainCertificatesMetadata'])) {
                        $this->syncSecrets($app, $appData);
                    }
                }
            } else {
                Log::error("Failed to sync App Proxy Cert for {$app->display_name}: " . $response->body());
                // Mark existing app proxy certs as seen to prevent deletion due to temp error
                $existingProxyCerts = $app->secrets()->where('type', 'app_proxy_certificate')->pluck('key_id')->toArray();
                foreach ($existingProxyCerts as $keyId) {
                    $this->seenSecrets[$app->id][] = $keyId;
                }
            }
        }
    }

    protected function pruneBoringApps()
    {
        // Delete apps that have no secrets, no notes, and no tags
        EntraApp::doesntHave('secrets')
            ->whereNull('notes')
            ->whereDoesntHave('tags')
            ->delete();
    }

    protected function deleteUnseenApps()
    {
        $unseenApps = EntraApp::whereNotIn('app_id', $this->seenAppIds)->get();

        foreach ($unseenApps as $app) {
            // Log removal of secrets
            foreach ($app->secrets as $secret) {
                AuditLog::log('entra_secret_removed', "Secret/cert removed from app {$app->display_name}: {$secret->display_name}", [], $app->id);
            }

            // Log removal of the app
            AuditLog::log('entra_app_removed', "Entra App removed: {$app->display_name}", []);

            $app->secrets()->delete();
            $app->tags()->delete();
            $app->delete();
        }
    }

    protected function pruneUnseenSecrets()
    {
        $apps = EntraApp::whereIn('app_id', $this->seenAppIds)->get();

        foreach ($apps as $app) {
            $seenIds = $this->seenSecrets[$app->id] ?? [];

            // Secrets to delete: any secret belonging to this app whose key_id is not in $seenIds
            $unseenSecrets = $app->secrets()->whereNotIn('key_id', $seenIds)->get();

            foreach ($unseenSecrets as $secret) {
                AuditLog::log('entra_secret_removed', "Secret/cert removed from app {$app->display_name}: {$secret->display_name}", [], $app->id);
                $secret->delete();
            }
        }
    }

    protected function syncSecrets(EntraApp $app, array $data)
    {
        // BUG FIX: Only sync (and delete) secrets if the data actually contains the fields.
        // Graph API might omit them if not requested or if certain permissions are missing.
        if (!array_key_exists('passwordCredentials', $data) && !array_key_exists('keyCredentials', $data) && !isset($data['onPremisesPublishing'])) {
            return;
        }

        if (!isset($this->seenSecrets[$app->id])) {
            $this->seenSecrets[$app->id] = [];
        }

        // Secrets
        if (isset($data['passwordCredentials'])) {
            $keyCredentialIds = array_filter(array_column($data['keyCredentials'] ?? [], 'keyId'));
            $keyCredentialCustomIds = array_filter(array_column($data['keyCredentials'] ?? [], 'customKeyIdentifier'));

            foreach ($data['passwordCredentials'] as $secret) {
                $keyId = $secret['keyId'];

                // Entra ID mirrors SAML/signing certificates' private-key companion entry in passwordCredentials
                // with the same keyId and customKeyIdentifier as the corresponding keyCredential.
                if (in_array($keyId, $keyCredentialIds, true)) {
                    continue;
                }
                if (!empty($secret['customKeyIdentifier']) && in_array($secret['customKeyIdentifier'], $keyCredentialCustomIds, true)) {
                    continue;
                }

                $this->seenSecrets[$app->id][] = $keyId;

                $exists = EntraAppSecret::where('entra_app_id', $app->id)->where('key_id', $keyId)->exists();

                EntraAppSecret::updateOrCreate(
                    ['entra_app_id' => $app->id, 'key_id' => $keyId],
                    [
                        'display_name' => $secret['displayName'],
                        'hint' => $secret['hint'] ?? null,
                        'type' => 'secret',
                        'start_date' => isset($secret['startDateTime']) ? now()->parse($secret['startDateTime']) : null,
                        'end_date' => isset($secret['endDateTime']) ? now()->parse($secret['endDateTime']) : null,
                    ]
                );

                if (!$exists) {
                    $expiredBefore = $app->secrets()->where('end_date', '<=', now())->where('type', 'secret')->exists();
                    $action = $expiredBefore ? 'entra_secret_remediated' : 'entra_secret_added';
                    $msg = $expiredBefore 
                        ? "Secret/cert remediated (replaced expired) for app {$app->display_name}: {$secret['displayName']}"
                        : "New secret/cert added to app {$app->display_name}: {$secret['displayName']}";
                    AuditLog::log($action, $msg, [], $app->id);
                }
            }
        }

        // Certificates
        if (isset($data['keyCredentials'])) {
            foreach ($data['keyCredentials'] as $key) {
                $keyId = $key['keyId'];
                $thumbprint = isset($key['customKeyIdentifier']) ? bin2hex(base64_decode($key['customKeyIdentifier'])) : null;
                $endDate = isset($key['endDateTime']) ? now()->parse($key['endDateTime']) : null;

                // Check for existing certificate with same thumbprint and end date to avoid duplicates
                // (Sometimes Entra ID has multiple key IDs for the same actual certificate)
                $existing = $app->secrets()
                    ->where('type', 'certificate')
                    ->where('thumbprint', $thumbprint)
                    ->where('end_date', $endDate)
                    ->first();

                $targetKeyId = $existing->key_id ?? $keyId;
                $this->seenSecrets[$app->id][] = $targetKeyId;

                $exists = EntraAppSecret::where('entra_app_id', $app->id)->where('key_id', $targetKeyId)->exists();

                EntraAppSecret::updateOrCreate(
                    ['entra_app_id' => $app->id, 'key_id' => $targetKeyId],
                    [
                        'display_name' => $key['displayName'],
                        'type' => 'certificate',
                        'thumbprint' => $thumbprint,
                        'start_date' => isset($key['startDateTime']) ? now()->parse($key['startDateTime']) : null,
                        'end_date' => $endDate,
                    ]
                );

                if (!$exists) {
                    $expiredBefore = $app->secrets()->where('end_date', '<=', now())->where('type', 'certificate')->exists();
                    $action = $expiredBefore ? 'entra_secret_remediated' : 'entra_secret_added';
                    $msg = $expiredBefore 
                        ? "Secret/cert remediated (replaced expired) for app {$app->display_name}: {$key['displayName']}"
                        : "New secret/cert added to app {$app->display_name}: {$key['displayName']}";
                    AuditLog::log($action, $msg, [], $app->id);
                }
            }
        }

        // App Proxy Certificates (if provided via syncAppProxyCertificates)
        if (isset($data['onPremisesPublishing']['verifiedCustomDomainCertificatesMetadata'])) {
            $certs = $data['onPremisesPublishing']['verifiedCustomDomainCertificatesMetadata'];
            // If it's a single object (has thumbprint directly), wrap it in an array
            if (isset($certs['thumbprint'])) {
                $certs = [$certs];
            }

            foreach ($certs as $index => $cert) {
                $thumbprint = $cert['thumbprint'] ?? null;
                $endDate = isset($cert['expiryDate']) ? now()->parse($cert['expiryDate']) : null;
                
                // We use a synthetic key_id for these as they don't have a stable keyId in Graph
                $keyId = "app_proxy_" . ($thumbprint ?? $index);
                $this->seenSecrets[$app->id][] = $keyId;

                $exists = EntraAppSecret::where('entra_app_id', $app->id)->where('key_id', $keyId)->exists();

                EntraAppSecret::updateOrCreate(
                    ['entra_app_id' => $app->id, 'key_id' => $keyId],
                    [
                        'display_name' => $cert['subjectName'] ?? "App Proxy Certificate",
                        'type' => 'app_proxy_certificate',
                        'thumbprint' => $thumbprint,
                        'start_date' => isset($cert['issueDate']) ? now()->parse($cert['issueDate']) : null,
                        'end_date' => $endDate,
                    ]
                );

                if (!$exists) {
                    $expiredBefore = $app->secrets()->where('end_date', '<=', now())->where('type', 'app_proxy_certificate')->exists();
                    $action = $expiredBefore ? 'entra_secret_remediated' : 'entra_secret_added';
                    $msg = $expiredBefore 
                        ? "Secret/cert remediated (replaced expired) for app {$app->display_name}: " . ($cert['subjectName'] ?? "App Proxy Certificate")
                        : "New secret/cert added to app {$app->display_name}: " . ($cert['subjectName'] ?? "App Proxy Certificate");
                    AuditLog::log($action, $msg, [], $app->id);
                }
            }
        }
    }

    public function getExpiringItems($daysThreshold = 30)
    {
        $thresholdDate = now()->addDays($daysThreshold);
        $ignoreExpiredDays = (int) (Setting::where('key', 'entra_ignore_expired_days')->value('value') ?? 30);
        $now = now();
        
        $allExpiringOrExpired = EntraAppSecret::with('app')
            ->where('end_date', '<=', $thresholdDate)
            ->whereHas('app', function($q) {
                $q->where('is_enabled', true);
            })
            ->get();

        $filtered = $allExpiringOrExpired->filter(function($item) use ($now, $ignoreExpiredDays) {
            // Check if there's a valid replacement of the same type that is NOT expiring soon
            // (i.e., its end_date is beyond our yellow threshold)
            $yellowThreshold = (int) (Setting::where('key', 'expiry_yellow')->value('value') ?? 30);
            $replacementThreshold = now()->addDays($yellowThreshold);

            $hasValidReplacement = $item->app->secrets()
                ->where('type', $item->type)
                ->where('end_date', '>', $replacementThreshold)
                ->where('id', '!=', $item->id)
                ->exists();

            // If there's a valid replacement already in place, we don't need to alert on the old one
            if ($hasValidReplacement) {
                return false;
            }

            // If it's expiring soon but not yet expired, include it
            if ($item->end_date > $now) {
                // If there are multiple expiring ones of same type (unlikely but possible), 
                // only show the one that expires SOONEST
                $soonestExpiring = $item->app->secrets()
                    ->where('type', $item->type)
                    ->where('end_date', '>', $now)
                    ->orderBy('end_date', 'asc')
                    ->first();
                
                return $item->id === $soonestExpiring->id;
            }

            // If it's already expired, check if it's too old
            if ($ignoreExpiredDays > 0 && $item->end_date < $now->copy()->subDays($ignoreExpiredDays)) {
                return false;
            }

            // If it's already expired, we only want to report it if there is NO active replacement at all
            $hasAnyActive = $item->app->secrets()
                ->where('type', $item->type)
                ->where('end_date', '>', $now)
                ->exists();

            if ($hasAnyActive) {
                return false;
            }

            // If there's no active replacement, we want to report only the MOST RECENT expired one
            $mostRecentExpired = $item->app->secrets()
                ->where('type', $item->type)
                ->where('end_date', '<=', $now)
                ->orderBy('end_date', 'desc')
                ->first();

            return $item->id === $mostRecentExpired->id;
        });

        return $filtered;
    }
}
