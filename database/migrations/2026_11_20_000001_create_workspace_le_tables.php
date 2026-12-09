<?php

use App\Services\WorkspaceDatabase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        $schema = Schema::connection(WorkspaceDatabase::name());
        $schema->create('workspace_user_permissions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->string('module', 50); $t->timestamps();
            $t->unique(['user_id', 'module']);
        });
        $schema->create('le_datasets', function (Blueprint $t) {
            $t->id(); $t->unsignedSmallInteger('year_ad')->unique();
            $t->string('source', 500); $t->text('notes')->nullable();
            $t->unsignedInteger('births_male')->nullable(); $t->unsignedInteger('births_female')->nullable();
            $t->string('status', 15)->default('draft'); $t->string('method', 50);
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('created_by'); $t->unsignedBigInteger('updated_by');
            $t->timestamp('published_at')->nullable(); $t->timestamps();
        });
        $schema->create('le_age_rows', function (Blueprint $t) {
            $t->id(); $t->foreignId('dataset_id')->constrained('le_datasets')->cascadeOnDelete();
            $t->string('sex', 6); $t->unsignedSmallInteger('age_start');
            $t->unsignedInteger('population')->nullable(); $t->unsignedInteger('deaths')->nullable();
            $t->timestamps(); $t->unique(['dataset_id', 'sex', 'age_start']);
        });
        $schema->create('le_month_rows', function (Blueprint $t) {
            $t->id(); $t->foreignId('dataset_id')->constrained('le_datasets')->cascadeOnDelete();
            $t->unsignedTinyInteger('month');
            foreach (['births_male', 'births_female', 'deaths_male', 'deaths_female'] as $field) $t->unsignedInteger($field)->nullable();
            $t->timestamps(); $t->unique(['dataset_id', 'month']);
        });
    }

    public function down()
    {
        $schema = Schema::connection(WorkspaceDatabase::name());
        $schema->dropIfExists('le_month_rows'); $schema->dropIfExists('le_age_rows'); $schema->dropIfExists('le_datasets'); $schema->dropIfExists('workspace_user_permissions');
    }
};
