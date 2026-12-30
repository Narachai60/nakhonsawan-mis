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
            $schema->table('mis_staff_accounts', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('mis_staff_accounts', 'provider_account_id')) {
                    $table->string('provider_account_id', 120)->nullable()->unique()->after('cid_last4');
                }
                if (!$schema->hasColumn('mis_staff_accounts', 'provider_id')) {
                    $table->string('provider_id', 64)->nullable()->index()->after('provider_account_id');
                }
                if (!$schema->hasColumn('mis_staff_accounts', 'provider_cid_hash')) {
                    $table->string('provider_cid_hash', 64)->nullable()->index()->after('provider_id');
                }
                if (!$schema->hasColumn('mis_staff_accounts', 'provider_hcode')) {
                    $table->string('provider_hcode', 20)->nullable()->after('provider_cid_hash');
                }
                if (!$schema->hasColumn('mis_staff_accounts', 'provider_position')) {
                    $table->string('provider_position', 120)->nullable()->after('provider_hcode');
                }
                if (!$schema->hasColumn('mis_staff_accounts', 'provider_ial')) {
                    $table->decimal('provider_ial', 4, 2)->nullable()->after('provider_position');
                }
                if (!$schema->hasColumn('mis_staff_accounts', 'auth_source')) {
                    $table->string('auth_source', 24)->default('local')->after('provider_ial');
                }
                if (!$schema->hasColumn('mis_staff_accounts', 'provider_linked_at')) {
                    $table->timestamp('provider_linked_at')->nullable()->after('auth_source');
                }
            });
        }

        if ($schema->hasTable('users')) {
            $schema->table('users', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('users', 'provider_account_id')) {
                    $table->string('provider_account_id', 120)->nullable()->unique()->after('cid');
                }
                if (!$schema->hasColumn('users', 'provider_cid_hash')) {
                    $table->string('provider_cid_hash', 64)->nullable()->index()->after('provider_account_id');
                }
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection(WorkspaceDatabase::name());

        if ($schema->hasTable('mis_staff_accounts')) {
            $schema->table('mis_staff_accounts', function (Blueprint $table) use ($schema) {
                $cols = [
                    'provider_linked_at',
                    'auth_source',
                    'provider_ial',
                    'provider_position',
                    'provider_hcode',
                    'provider_cid_hash',
                    'provider_id',
                    'provider_account_id',
                ];
                foreach ($cols as $col) {
                    if ($schema->hasColumn('mis_staff_accounts', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if ($schema->hasTable('users')) {
            $schema->table('users', function (Blueprint $table) use ($schema) {
                foreach (['provider_cid_hash', 'provider_account_id'] as $col) {
                    if ($schema->hasColumn('users', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
