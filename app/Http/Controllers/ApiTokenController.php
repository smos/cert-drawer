<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Domain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ApiTokenController extends Controller
{
    public function index()
    {
        $tokens = ApiToken::with('creator')->latest('id')->get();
        $domains = Domain::whereDoesntHave('certificates', function ($q) {
            $q->where('is_ca', true);
        })->orderBy('name')->get(['id', 'name', 'is_enabled']);

        return view('api_tokens.index', compact('tokens', 'domains'))
            ->with('containerClass', 'container-fluid');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'allowed_domains' => ['required', 'array', 'min:1'],
            'allowed_domains.*' => ['required', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $domains = array_values(array_unique(array_map(
            fn ($d) => strtolower(trim($d)),
            $validated['allowed_domains']
        )));

        $secret = ApiToken::generateSecret();
        $token = ApiToken::create([
            'name' => trim($validated['name']),
            'token_prefix' => $secret['prefix'],
            'token_hash' => $secret['hash'],
            'allowed_domains' => $domains,
            'is_active' => true,
            'expires_at' => $validated['expires_at'] ?? null,
            'created_by' => Auth::id(),
        ]);

        AuditLog::log(
            'security_api_token_created',
            "Created API token '{$token->name}'",
            [
                'api_token_id' => $token->id,
                'token_prefix' => $token->token_prefix,
                'allowed_domains' => $domains,
                'expires_at' => $token->expires_at?->toIso8601String(),
                'source' => 'web',
            ]
        );

        return redirect()->route('api-tokens.index')
            ->with('success', "API token '{$token->name}' created.")
            ->with('revealed_token', [
                'name' => $token->name,
                'token' => $secret['plain'],
                'domains' => $domains,
                'action' => 'created',
            ]);
    }

    public function update(Request $request, ApiToken $apiToken)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'allowed_domains' => ['required', 'array', 'min:1'],
            'allowed_domains.*' => ['required', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $domains = array_values(array_unique(array_map(
            fn ($d) => strtolower(trim($d)),
            $validated['allowed_domains']
        )));

        $apiToken->update([
            'name' => trim($validated['name']),
            'allowed_domains' => $domains,
            'expires_at' => $validated['expires_at'] ?? null,
        ]);

        AuditLog::log(
            'security_api_token_updated',
            "Updated API token '{$apiToken->name}'",
            [
                'api_token_id' => $apiToken->id,
                'token_prefix' => $apiToken->token_prefix,
                'allowed_domains' => $domains,
                'expires_at' => $apiToken->expires_at?->toIso8601String(),
            ]
        );

        return redirect()->route('api-tokens.index')
            ->with('success', "API token '{$apiToken->name}' updated.");
    }

    public function rotate(ApiToken $apiToken)
    {
        $oldPrefix = $apiToken->token_prefix;
        $secret = ApiToken::generateSecret();

        $apiToken->update([
            'token_prefix' => $secret['prefix'],
            'token_hash' => $secret['hash'],
            'is_active' => true,
        ]);

        AuditLog::log(
            'security_api_token_rotated',
            "Rotated API token '{$apiToken->name}'",
            [
                'api_token_id' => $apiToken->id,
                'old_prefix' => $oldPrefix,
                'new_prefix' => $secret['prefix'],
            ]
        );

        return redirect()->route('api-tokens.index')
            ->with('success', "API token '{$apiToken->name}' rotated. Update the host with the new token.")
            ->with('revealed_token', [
                'name' => $apiToken->name,
                'token' => $secret['plain'],
                'domains' => $apiToken->allowed_domains ?? [],
                'action' => 'rotated',
            ]);
    }

    public function toggle(ApiToken $apiToken)
    {
        $apiToken->update(['is_active' => !$apiToken->is_active]);

        $action = $apiToken->is_active ? 'security_api_token_enabled' : 'security_api_token_revoked';
        $verb = $apiToken->is_active ? 'Re-enabled' : 'Revoked';

        AuditLog::log(
            $action,
            "{$verb} API token '{$apiToken->name}'",
            [
                'api_token_id' => $apiToken->id,
                'token_prefix' => $apiToken->token_prefix,
            ]
        );

        return redirect()->route('api-tokens.index')
            ->with('success', "API token '{$apiToken->name}' " . ($apiToken->is_active ? 'enabled.' : 'revoked.'));
    }

    public function destroy(ApiToken $apiToken)
    {
        $name = $apiToken->name;
        $id = $apiToken->id;
        $prefix = $apiToken->token_prefix;

        $apiToken->delete();

        AuditLog::log(
            'security_api_token_deleted',
            "Deleted API token '{$name}'",
            [
                'api_token_id' => $id,
                'token_prefix' => $prefix,
            ]
        );

        return redirect()->route('api-tokens.index')
            ->with('success', "API token '{$name}' permanently deleted.");
    }

    public function downloadScript()
    {
        $path = base_path('helpers/Sync-CertDrawerCertificate.ps1');
        if (!is_file($path)) {
            abort(404, 'PowerShell sync script not found.');
        }

        AuditLog::log(
            'security_api_script_download',
            'Downloaded Sync-CertDrawerCertificate.ps1 script'
        );

        return response()->download($path, 'Sync-CertDrawerCertificate.ps1', [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
