<?php

namespace App\Console\Commands;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Domain;
use Illuminate\Console\Command;

class CreateApiToken extends Command
{
    protected $signature = 'api-token:create
                            {name : Host or client label for this token}
                            {--domains=* : Exact domain name(s) allowed (repeatable, e.g. --domains=mail.example.com)}
                            {--expires-days= : Optional number of days until expiration}';

    protected $description = 'Create a domain-scoped bearer token for the certificate API';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));
        if ($name === '') {
            $this->error('Token name cannot be empty.');
            return 1;
        }

        $domains = array_values(array_unique(array_filter(array_map(
            fn ($d) => strtolower(trim((string) $d)),
            (array) $this->option('domains')
        ))));

        if (empty($domains)) {
            $this->error('At least one --domains=<domain> option is required (fail-closed).');
            return 1;
        }

        // Warn if a domain doesn't currently exist in the DB (still allow creation for pre-provisioning)
        foreach ($domains as $d) {
            if (!Domain::whereRaw('LOWER(name) = ?', [$d])->exists()) {
                $this->warn("Note: Domain '{$d}' does not currently exist in Cert Drawer.");
            }
        }

        $expiresAt = null;
        $expiresDays = $this->option('expires-days');
        if ($expiresDays !== null && $expiresDays !== '') {
            if (!is_numeric($expiresDays) || (int) $expiresDays <= 0) {
                $this->error('--expires-days must be a positive integer.');
                return 1;
            }
            $expiresAt = now()->addDays((int) $expiresDays);
        }

        $secret = ApiToken::generateSecret();
        $token = ApiToken::create([
            'name' => $name,
            'token_prefix' => $secret['prefix'],
            'token_hash' => $secret['hash'],
            'allowed_domains' => $domains,
            'is_active' => true,
            'expires_at' => $expiresAt,
        ]);

        AuditLog::log(
            'security_api_token_created',
            "Created API token '{$token->name}' via CLI",
            [
                'api_token_id' => $token->id,
                'token_prefix' => $token->token_prefix,
                'allowed_domains' => $domains,
                'expires_at' => $expiresAt?->toIso8601String(),
                'source' => 'cli',
            ]
        );

        $this->info("API token created successfully (ID: {$token->id}).");
        $this->line('Name:            ' . $token->name);
        $this->line('Allowed domains: ' . implode(', ', $domains));
        $this->line('Expires at:      ' . ($expiresAt ? $expiresAt->toDateTimeString() : 'Never'));
        $this->newLine();
        $this->warn('Store this token securely now — it will NOT be shown again:');
        $this->line($secret['plain']);

        return 0;
    }
}
