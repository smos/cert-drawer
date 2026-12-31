<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiToken extends Model
{
    public const PREFIX = 'cd_';

    protected $fillable = [
        'name',
        'token_prefix',
        'token_hash',
        'allowed_domains',
        'is_active',
        'expires_at',
        'last_used_at',
        'last_used_ip',
        'last_action',
        'created_by',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected $casts = [
        'allowed_domains' => 'array',
        'is_active' => 'boolean',
        'expires_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Generate a new cryptographically secure bearer token and its storage fields.
     *
     * @return array{plain: string, prefix: string, hash: string}
     */
    public static function generateSecret(): array
    {
        $plain = self::PREFIX . bin2hex(random_bytes(32));

        return [
            'plain' => $plain,
            'prefix' => substr($plain, 0, 11),
            'hash' => hash('sha256', $plain),
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->is_active && !$this->isExpired();
    }

    /**
     * Strict case-insensitive exact match against allowed_domains.
     * Fail-closed: an empty allowed_domains list grants access to zero domains.
     * Wildcard records (e.g. "*.example.com") only match that exact literal record.
     */
    public function canAccessDomain(string $domainName): bool
    {
        $allowed = $this->allowed_domains;
        if (!is_array($allowed) || empty($allowed)) {
            return false;
        }

        $target = strtolower(trim($domainName));
        if ($target === '') {
            return false;
        }

        foreach ($allowed as $entry) {
            if (is_string($entry) && strtolower(trim($entry)) === $target) {
                return true;
            }
        }

        return false;
    }

    public function getStatusLabelAttribute(): string
    {
        if (!$this->is_active) {
            return 'revoked';
        }
        if ($this->isExpired()) {
            return 'expired';
        }
        if ($this->last_used_at === null) {
            return 'never_used';
        }
        if ($this->last_used_at->lt(now()->subDays(7))) {
            return 'stale';
        }

        return 'active';
    }
}
