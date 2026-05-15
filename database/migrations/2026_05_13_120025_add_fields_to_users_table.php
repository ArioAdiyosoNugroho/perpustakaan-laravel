<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['user', 'admin'])->default('user')->after('email');
            $table->string('avatar')->nullable()->after('role');
            $table->string('phone', 20)->nullable()->after('avatar');
            $table->text('address')->nullable()->after('phone');
            $table->string('google_id')->nullable()->unique()->after('address');
            $table->string('google_token')->nullable()->after('google_id');
            $table->boolean('is_active')->default(true)->after('google_token');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'role', 'avatar', 'phone', 'address',
                'google_id', 'google_token', 'is_active', 'last_login_at'
            ]);
        });
    }
};
