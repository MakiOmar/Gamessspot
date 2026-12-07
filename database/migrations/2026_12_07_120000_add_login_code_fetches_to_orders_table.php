<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // How many replacement login codes were fetched for this order (capped in AccountLoginCodeService).
            $table->unsignedTinyInteger('login_code_fetches')->default(0)->after('login_code');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('login_code_fetches');
        });
    }
};
