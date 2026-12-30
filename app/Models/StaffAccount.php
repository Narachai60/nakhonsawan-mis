<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\WorkspaceDatabase;
use Illuminate\Foundation\Auth\User as Authenticatable;

class StaffAccount extends Authenticatable
{
    protected $table = 'mis_staff_accounts';

    protected $fillable = [
        'cid_hash',
        'cid_last4',
        'display_name',
        'hosxp_source',
        'doctor_code',
        'password',
        'last_login_at',
        'last_login_ip',
    ];

    protected $hidden = [
        'password',
        'cid_hash',
        'provider_cid_hash',
        'totp_secret_encrypted',
        'totp_recovery_codes',
        'appt_session_token_hash',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
        'locked_until' => 'datetime',
        'totp_enabled_at' => 'datetime',
        'appt_session_expires_at' => 'datetime',
        'provider_linked_at' => 'datetime',
        'provider_ial' => 'float',
        'password_policy_version' => 'integer',
        'failed_login_count' => 'integer',
    ];

    public function getConnectionName(): string
    {
        return WorkspaceDatabase::name();
    }

    public function hasTotpEnabled(): bool
    {
        return !empty($this->totp_secret_encrypted) && $this->totp_enabled_at !== null;
    }

    public function hasUpgradedPasswordPolicy(): bool
    {
        return ((int) ($this->password_policy_version ?? 1)) >= 2;
    }

    public function isLockedOut(): bool
    {
        $lockedUntil = $this->locked_until;
        if ($lockedUntil === null) {
            return false;
        }
        if ($lockedUntil instanceof \DateTimeInterface) {
            return $lockedUntil->getTimestamp() > time();
        }
        $ts = strtotime((string) $lockedUntil);

        return $ts !== false && $ts > time();
    }

    public function hasProviderIdLinked(): bool
    {
        return !empty($this->provider_account_id);
    }

    public function maskedCid(): string
    {
        $last4 = trim((string) ($this->cid_last4 ?? ''));
        if ($last4 === '' || $last4 === '0000') {
            return 'Provider ID';
        }

        return '•••••••••' . $last4;
    }

    public static function hashCid(string $normalizedCid): string
    {
        $secret = function_exists('config') ? (string) config('app.key', '') : '';

        return hash_hmac('sha256', 'mis_staff_cid_v1|' . $normalizedCid, $secret);
    }
}
