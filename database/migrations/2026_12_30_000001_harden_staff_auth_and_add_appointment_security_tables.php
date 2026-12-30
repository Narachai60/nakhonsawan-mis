<?php

declare(strict_types=1);

use App\Services\WorkspaceDatabase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $schema = Schema::connection(WorkspaceDatabase::name());

        if ($schema->hasTable('mis_staff_accounts')) {
            $missing = [
                'password_policy_version' => !$schema->hasColumn('mis_staff_accounts', 'password_policy_version'),
                'failed_login_count' => !$schema->hasColumn('mis_staff_accounts', 'failed_login_count'),
                'locked_until' => !$schema->hasColumn('mis_staff_accounts', 'locked_until'),
                'totp_secret_encrypted' => !$schema->hasColumn('mis_staff_accounts', 'totp_secret_encrypted'),
                'totp_enabled_at' => !$schema->hasColumn('mis_staff_accounts', 'totp_enabled_at'),
                'totp_last_step' => !$schema->hasColumn('mis_staff_accounts', 'totp_last_step'),
                'totp_recovery_codes' => !$schema->hasColumn('mis_staff_accounts', 'totp_recovery_codes'),
                'appt_session_token_hash' => !$schema->hasColumn('mis_staff_accounts', 'appt_session_token_hash'),
                'appt_session_expires_at' => !$schema->hasColumn('mis_staff_accounts', 'appt_session_expires_at'),
            ];

            if (in_array(true, $missing, true)) {
                $schema->table('mis_staff_accounts', function (Blueprint $t) use ($missing): void {
                    if ($missing['password_policy_version']) {
                        $t->tinyInteger('password_policy_version')->default(1);
                    }
                    if ($missing['failed_login_count']) {
                        $t->unsignedSmallInteger('failed_login_count')->default(0);
                    }
                    if ($missing['locked_until']) {
                        $t->timestamp('locked_until')->nullable();
                    }
                    if ($missing['totp_secret_encrypted']) {
                        $t->text('totp_secret_encrypted')->nullable();
                    }
                    if ($missing['totp_enabled_at']) {
                        $t->timestamp('totp_enabled_at')->nullable();
                    }
                    if ($missing['totp_last_step']) {
                        $t->unsignedBigInteger('totp_last_step')->nullable();
                    }
                    if ($missing['totp_recovery_codes']) {
                        $t->text('totp_recovery_codes')->nullable();
                    }
                    if ($missing['appt_session_token_hash']) {
                        $t->char('appt_session_token_hash', 64)->nullable();
                    }
                    if ($missing['appt_session_expires_at']) {
                        $t->timestamp('appt_session_expires_at')->nullable();
                    }
                });
            }
        }

        if (!$schema->hasTable('mis_appt_audit_logs')) {
            $schema->create('mis_appt_audit_logs', function (Blueprint $t): void {
                $t->id();
                $t->char('event_uuid', 36)->unique();
                $t->unsignedBigInteger('staff_account_id')->nullable()->index();
                $t->string('action', 64)->index();
                $t->string('route_name', 120)->nullable();
                $t->string('http_method', 10)->nullable();
                $t->smallInteger('http_status')->default(200);
                $t->string('ip_address', 45)->nullable();
                $t->string('ip_prefix', 45)->nullable();
                $t->char('user_agent_hash', 64)->nullable();
                $t->string('session_token_tail', 12)->nullable();
                $t->text('meta_json')->nullable();
                $t->char('prev_hash', 64);
                $t->char('entry_hash', 64)->unique();
                $t->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection(WorkspaceDatabase::name());

        $schema->dropIfExists('mis_appt_audit_logs');

        if ($schema->hasTable('mis_staff_accounts')) {
            $columns = [
                'password_policy_version',
                'failed_login_count',
                'locked_until',
                'totp_secret_encrypted',
                'totp_enabled_at',
                'totp_last_step',
                'totp_recovery_codes',
                'appt_session_token_hash',
                'appt_session_expires_at',
            ];

            $existing = array_values(array_filter(
                $columns,
                static fn (string $col): bool => $schema->hasColumn('mis_staff_accounts', $col)
            ));

            if ($existing !== []) {
                $schema->table('mis_staff_accounts', function (Blueprint $t) use ($existing): void {
                    $t->dropColumn($existing);
                });
            }
        }
    }
};
