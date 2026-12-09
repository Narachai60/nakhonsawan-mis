<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('cid')->nullable();
            $table->string('mobile')->nullable();
            $table->string('lineid')->nullable(); // Make nullable if you expect empty values
            $table->string('hospcode')->nullable(); // Make nullable if you expect empty values
            $table->string('userlevel')->nullable();
            $table->string('email')->unique();
            $table->string('username')->unique();
            $table->timestamp('email_verified_at')->nullable(); // Nullable if needed
            $table->string('password')->nullable();
            $table->string('tel')->nullable(); // Make nullable if you expect empty values
            $table->string('avatar')->nullable(); // Make nullable if you expect empty values
            $table->boolean('is_admin');
            $table->tinyInteger('role')->default(2); // Can be changed to integer if needed
            $table->rememberToken(); // Only one remember_token field is needed
            $table->timestamps();
        });
        
        DB::table('users')->insert(
            array(
                [   'firstname'=> 'Admin',
                    'lastname'=> 'Nakhonsawan',
                    'cid'=>'9-9999-99999-99-9',
                    'mobile'=>'(084) 688-7671',
                    'lineid'=>'0846887671',
                    'hospcode'=>'00046',
                    'userlevel'=>'1',
                    'email'=>'admin@google.com',
                    'username'=>'admin',
                    'email_verified_at'=>'2025-03-26 06:06:06',
                    'password'=>'$2y$10$yzRR6ixUF4ouDNXoe9rJquAXeYmGCjJrZ2e6zAJApRE/UU6zddf3W',
                    'tel'=>'0846887671',
                    'avatar'=>'avatar',
                    'created_at'=> date("Y-m-d H:i:s"),
                    'updated_at'=> date("Y-m-d H:i:s")]
            )
        );
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('users');
    }
};
