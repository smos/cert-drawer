<?php

namespace App\Console\Commands;

use App\Models\ApiToken;
use Illuminate\Console\Command;

class ListApiTokens extends Command
{
    protected $signature = 'api-token:list';

    protected $description = 'List all API tokens and their domain scopes and liveness';

    public function handle(): int
    {
        $tokens = ApiToken::orderBy('id')->get();

        if ($tokens->isEmpty()) {
            $this->info('No API tokens configured.');
            return 0;
        }

        $rows = $tokens->map(function (ApiToken $token) {
            return [
                $token->id,
                $token->name,
                $token->token_prefix . '…',
                implode(', ', $token->allowed_domains ?? []),
                strtoupper($token->status_label),
                $token->expires_at ? $token->expires_at->toDateTimeString() : 'Never',
                $token->last_used_at ? $token->last_used_at->toDateTimeString() : 'Never',
                $token->last_used_ip ?? '-',
                $token->last_action ?? '-',
            ];
        })->all();

        $this->table(
            ['ID', 'Name', 'Prefix', 'Allowed Domains', 'Status', 'Expires', 'Last Used', 'Last IP', 'Last Action'],
            $rows
        );

        return 0;
    }
}
