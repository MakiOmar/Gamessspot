<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('next_load_orders', function (Blueprint $table) {
            // Completed sale codes that must not become sellable stock until an admin decides.
            $table->timestamp('held_at')->nullable()->after('consumed_at');
            $table->string('hold_reason', 500)->nullable()->after('held_at');
        });
    }

    public function down(): void
    {
        Schema::table('next_load_orders', function (Blueprint $table) {
            $table->dropColumn(['held_at', 'hold_reason']);
        });
    }
};
