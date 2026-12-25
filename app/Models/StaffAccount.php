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
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
    ];

    public function getConnectionName(): string
    {
        return WorkspaceDatabase::name();
    }

    public function maskedCid(): string
    {
        return '•••••••••' . $this->cid_last4;
    }

    public static function hashCid(string $normalizedCid): string
    {
        $secret = function_exists('config') ? (string) config('app.key', '') : '';

        return hash_hmac('sha256', 'mis_staff_cid_v1|' . $normalizedCid, $secret);
    }
}
