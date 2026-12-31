<?php

use App\Http\Controllers\DomainController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [HealthController::class, 'check']);

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::get('/setup', [SetupController::class, 'index'])->name('setup.index');
Route::post('/setup', [SetupController::class, 'store'])->name('setup.store');

Route::middleware('auth')->group(function () {
    Route::get('/', [\App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/domains', [DomainController::class, 'index'])->name('domains.index');
    Route::get('/authorities', [DomainController::class, 'caIndex'])->name('domains.authorities');
    Route::post('/domains', [DomainController::class, 'store'])->name('domains.store');
    Route::post('/domains/import-cert', [DomainController::class, 'importCert'])->name('domains.import-cert');
    Route::post('/domains/import-pfx', [DomainController::class, 'importPfx'])->name('domains.import-pfx');
    Route::get('/domains/{domain}', [DomainController::class, 'show'])->name('domains.show');
    Route::delete('/domains/{domain}', [DomainController::class, 'destroy'])->name('domains.destroy');
    Route::post('/domains/{domain}/tags', [DomainController::class, 'addTag'])->name('domains.tags.add');
    Route::post('/domains/{domain}/groups', [DomainController::class, 'updateGroups'])->name('domains.groups.update');
    Route::post('/domains/{domain}/notes', [DomainController::class, 'updateNotes'])->name('domains.notes.update');
    Route::post('/domains/{domain}/toggle-status', [DomainController::class, 'toggleStatus'])->name('domains.toggle-status');
    Route::post('/domains/{domain}/toggle-dns-monitoring', [DomainController::class, 'toggleDnsMonitoring'])->name('domains.toggle-dns-monitoring');
    Route::post('/domains/{domain}/toggle-cert-monitoring', [DomainController::class, 'toggleCertMonitoring'])->name('domains.toggle-cert-monitoring');
    Route::delete('/tags/{tag}', [DomainController::class, 'removeTag'])->name('tags.remove');
    Route::get('/domains/{domain}/preview-csr-config', [CertificateController::class, 'previewCsrConfig'])->name('domains.preview-csr-config');
    Route::post('/domains/{domain}/initiate-request', [CertificateController::class, 'initiateRequest'])->name('domains.initiate-request');

    Route::get('/certificates/{certificate}', [CertificateController::class, 'show'])->name('certificates.show');
    Route::delete('/certificates/{certificate}', [CertificateController::class, 'destroy'])->name('certificates.destroy');
    Route::post('/certificates/{certificate}/adcs-request', [CertificateController::class, 'requestAdcs'])->name('certificates.adcs-request');
    Route::post('/certificates/{certificate}/acme-request', [CertificateController::class, 'requestAcme'])->name('certificates.acme-request');
    Route::post('/certificates/{certificate}/acme-fulfill', [CertificateController::class, 'fulfillAcme'])->name('certificates.acme-fulfill');
    Route::post('/certificates/{certificate}/switch-to-manual', [CertificateController::class, 'switchToManual'])->name('certificates.switch-to-manual');

    Route::match(['get', 'post'], '/certificates/{certificate}/download/{type}', [CertificateController::class, 'download'])->name('certificates.download');
    Route::match(['get', 'post'], '/certificates/{certificate}/pfx', [CertificateController::class, 'generatePfx'])->name('certificates.pfx');
    Route::post('/certificates/{certificate}/legacy-pfx', [CertificateController::class, 'generateLegacyPfx'])->name('certificates.legacy-pfx');
    Route::post('/certificates/{certificate}/upload', [CertificateController::class, 'upload'])->name('certificates.upload');
    Route::post('/certificates/{certificate}/fix-chain', [CertificateController::class, 'fixChain'])->name('certificates.fix-chain');

    Route::middleware('admin:auth')->group(function () {
        Route::get('/settings/auth', [\App\Http\Controllers\AuthController::class, 'index'])->name('auth.settings.index');
        Route::post('/settings/auth', [\App\Http\Controllers\AuthController::class, 'update'])->name('auth.settings.update');
        Route::post('/settings/auth/test-ldap', [\App\Http\Controllers\AuthController::class, 'testLdap'])->name('auth.settings.test-ldap');
        Route::get('/settings/auth/search-groups', [\App\Http\Controllers\AuthController::class, 'searchGroups'])->name('auth.settings.search-groups');
    });

    Route::middleware('admin:settings')->group(function () {
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/settings/test-email', [SettingController::class, 'testEmail'])->middleware('throttle:5,1')->name('settings.test-email');
        Route::post('/settings/test-webhook', [SettingController::class, 'testWebhook'])->middleware('throttle:10,1')->name('settings.test-webhook');
        Route::get('/settings/search-groups', [SettingController::class, 'searchGroups'])->name('settings.search-groups');
    });

    Route::middleware('admin:audit')->group(function () {
        Route::get('/audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])->name('audit.index');
    });
    
    Route::middleware('admin:dns')->group(function () {
        Route::get('/dns-health', [\App\Http\Controllers\DnsController::class, 'health'])->name('dns.health');
        Route::post('/dns-health/check-all', [\App\Http\Controllers\DnsController::class, 'runGlobalCheck'])->name('dns.check-all');
        Route::post('/dns-health/{domain}/check', [\App\Http\Controllers\DnsController::class, 'runDomainCheck'])->name('dns.check-domain');
        Route::get('/dns-health/{domain}/logs', [\App\Http\Controllers\DnsController::class, 'showLogs'])->name('dns.domain-logs');
    });

    Route::middleware('admin:cert_health')->group(function () {
        Route::get('/cert-health', [\App\Http\Controllers\CertHealthController::class, 'index'])->name('cert-health.index');
        Route::post('/cert-health/check-all', [\App\Http\Controllers\CertHealthController::class, 'runCheck'])->name('cert-health.check-all');
        Route::post('/cert-health/{domain}/check', [\App\Http\Controllers\CertHealthController::class, 'runDomainCheck'])->name('cert-health.check-domain');
        Route::delete('/cert-health/{domain}', [\App\Http\Controllers\CertHealthController::class, 'purgeLogs'])->name('cert-health.purge');
        Route::post('/cert-health/import-log/{log}', [\App\Http\Controllers\CertHealthController::class, 'importFromLog'])->name('cert-health.import-log');
    });

    Route::middleware('admin:entra')->group(function () {
        Route::get('/entra', [\App\Http\Controllers\EntraAppController::class, 'index'])->name('entra.index');
        Route::post('/entra/sync', [\App\Http\Controllers\EntraAppController::class, 'sync'])->name('entra.sync');
        Route::get('/entra/{app}', [\App\Http\Controllers\EntraAppController::class, 'show'])->name('entra.show');
        Route::post('/entra/{app}/notes', [\App\Http\Controllers\EntraAppController::class, 'updateNotes'])->name('entra.notes');
        Route::post('/entra/{app}/tags', [\App\Http\Controllers\EntraAppController::class, 'addTag'])->name('entra.tags');
    });

    Route::middleware('admin:automations')->group(function () {
        Route::get('/automations', [\App\Http\Controllers\AutomationController::class, 'index'])->name('automations.index');
        Route::post('/automations', [\App\Http\Controllers\AutomationController::class, 'store'])->name('automations.store');
        Route::get('/automations/{automation}', [\App\Http\Controllers\AutomationController::class, 'show'])->name('automations.show');
        Route::put('/automations/{automation}', [\App\Http\Controllers\AutomationController::class, 'update'])->name('automations.update');
        Route::post('/automations/test', [\App\Http\Controllers\AutomationController::class, 'testConnection'])->middleware('throttle:10,1')->name('automations.test');
        Route::post('/automations/check-cert', [\App\Http\Controllers\AutomationController::class, 'checkCertificate'])->name('automations.check-cert');
        Route::post('/automations/{automation}/run', [\App\Http\Controllers\AutomationController::class, 'run'])->name('automations.run');
        Route::post('/automations/{automation}/test', [\App\Http\Controllers\AutomationController::class, 'test'])->name('automations.test-run');
        Route::get('/automations/{automation}/test', function() {
            return response()->json(['success' => false, 'message' => 'Invalid request method. Please refresh the page (Ctrl+F5).'], 405);
        });
        Route::delete('/automations/{automation}', [\App\Http\Controllers\AutomationController::class, 'destroy'])->name('automations.destroy');
    });

    Route::middleware('admin:api_tokens')->group(function () {
        Route::get('/api-tokens', [\App\Http\Controllers\ApiTokenController::class, 'index'])->name('api-tokens.index');
        Route::get('/api-tokens/download-script', [\App\Http\Controllers\ApiTokenController::class, 'downloadScript'])->name('api-tokens.download-script');
        Route::post('/api-tokens', [\App\Http\Controllers\ApiTokenController::class, 'store'])->name('api-tokens.store');
        Route::put('/api-tokens/{apiToken}', [\App\Http\Controllers\ApiTokenController::class, 'update'])->name('api-tokens.update');
        Route::post('/api-tokens/{apiToken}/rotate', [\App\Http\Controllers\ApiTokenController::class, 'rotate'])->name('api-tokens.rotate');
        Route::post('/api-tokens/{apiToken}/toggle', [\App\Http\Controllers\ApiTokenController::class, 'toggle'])->name('api-tokens.toggle');
        Route::delete('/api-tokens/{apiToken}', [\App\Http\Controllers\ApiTokenController::class, 'destroy'])->name('api-tokens.destroy');
    });
});
