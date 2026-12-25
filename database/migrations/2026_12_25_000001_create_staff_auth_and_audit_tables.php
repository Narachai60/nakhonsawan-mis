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

        if (!$schema->hasTable('mis_staff_accounts')) {
            $schema->create('mis_staff_accounts', function (Blueprint $t) {
                $t->id();
                $t->string('cid_hash', 64)->unique();
                $t->string('cid_last4', 4);
                $t->string('display_name', 150);
                $t->string('hosxp_source', 32)->default('officer');
                $t->string('doctor_code', 32)->nullable();
                $t->string('password', 255);
                $t->boolean('is_active')->default(true);
                $t->timestamp('last_login_at')->nullable();
                $t->string('last_login_ip', 45)->nullable();
                $t->timestamps();
            });
        }

        if (!$schema->hasTable('mis_access_audit_logs')) {
            $schema->create('mis_access_audit_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('staff_account_id')->nullable()->index();
                $t->string('action', 64)->index();
                $t->string('route_name', 100)->nullable();
                $t->string('ip_address', 45)->nullable();
                $t->string('user_agent', 255)->nullable();
                $t->text('meta_json')->nullable();
                $t->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection(WorkspaceDatabase::name());
        $schema->dropIfExists('mis_access_audit_logs');
        $schema->dropIfExists('mis_staff_accounts');
    }
};
