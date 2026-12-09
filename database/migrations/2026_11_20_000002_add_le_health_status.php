<?php

use App\Services\WorkspaceDatabase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        $schema = Schema::connection(WorkspaceDatabase::name());
        $schema->table('le_datasets', function (Blueprint $t) {
            $t->string('health_source', 500)->nullable();
            $t->unsignedSmallInteger('health_year_ad')->nullable();
            $t->string('health_scope', 20)->nullable();
        });
        $schema->table('le_age_rows', function (Blueprint $t) {
            $t->decimal('health_weight', 9, 8)->nullable();
        });
    }

    public function down()
    {
        $schema = Schema::connection(WorkspaceDatabase::name());
        $schema->table('le_age_rows', fn (Blueprint $t) => $t->dropColumn('health_weight'));
        $schema->table('le_datasets', fn (Blueprint $t) => $t->dropColumn(['health_source', 'health_year_ad', 'health_scope']));
    }
};
