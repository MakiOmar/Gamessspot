<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_prices', function (Blueprint $table) {
            $table->decimal('xbox_signin_price', 10, 2)->default(0)->after('ps5_offline_price');
            $table->decimal('xbox_home_price', 10, 2)->default(0)->after('xbox_signin_price');
        });
    }

    public function down(): void
    {
        Schema::table('special_prices', function (Blueprint $table) {
            $table->dropColumn(['xbox_signin_price', 'xbox_home_price']);
        });
    }
};
