<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('position')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_active')->default(true);

            // 2FA TOTP của Filament; cả hai cột được mã hóa ở tầng model
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'position',
                'is_admin',
                'is_active',
                'app_authentication_secret',
                'app_authentication_recovery_codes',
            ]);
        });
    }
};
