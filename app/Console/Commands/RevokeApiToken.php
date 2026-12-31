<?php

namespace App\Console\Commands;

use App\Models\ApiToken;
use App\Models\AuditLog;
use Illuminate\Console\Command;

class RevokeApiToken extends Command
{
    protected $signature = 'api-token:revoke
                            {identifier : Token ID or exact name}
                            {--delete : Permanently delete the token record instead of revoking it}';

    protected $description = 'Revoke (or delete) an API token by ID or name';

    public function handle(): int
    {
        $identifier = trim((string) $this->argument('identifier'));

        $token = is_numeric($identifier)
            ? ApiToken::find((int) $identifier)
            : ApiToken::where('name', $identifier)->first();

        if (!$token) {
            $this->error("API token '{$identifier}' not found.");
            return 1;
        }

        $name = $token->name;
        $id = $token->id;
        $prefix = $token->token_prefix;

        if ($this->option('delete')) {
            $token->delete();
            AuditLog::log(
                'security_api_token_deleted',
                "Deleted API token '{$name}' via CLI",
                ['api_token_id' => $id, 'token_prefix' => $prefix, 'source' => 'cli']
            );
            $this->info("API token '{$name}' (ID: {$id}) deleted.");
        } else {
            $token->update(['is_active' => false]);
            AuditLog::log(
                'security_api_token_revoked',
                "Revoked API token '{$name}' via CLI",
                ['api_token_id' => $id, 'token_prefix' => $prefix, 'source' => 'cli']
            );
            $this->info("API token '{$name}' (ID: {$id}) revoked.");
        }

        return 0;
    }
}
