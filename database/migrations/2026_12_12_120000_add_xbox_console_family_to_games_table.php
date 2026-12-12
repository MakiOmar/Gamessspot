<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('console_family', 16)->default('playstation')->after('product_type');
            $table->decimal('xbox_signin_price', 10, 2)->default(0)->after('full_price');
            $table->boolean('xbox_signin_status')->default(false)->after('xbox_signin_price');
            $table->decimal('xbox_home_price', 10, 2)->default(0)->after('xbox_signin_status');
            $table->boolean('xbox_home_status')->default(false)->after('xbox_home_price');
            $table->string('xbox_image_url')->nullable()->after('ps5_image_url');
            $table->index('console_family');
        });

        DB::table('games')->whereNull('console_family')->orWhere('console_family', '')->update([
            'console_family' => 'playstation',
        ]);
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex(['console_family']);
            $table->dropColumn([
                'console_family',
                'xbox_signin_price',
                'xbox_signin_status',
                'xbox_home_price',
                'xbox_home_status',
                'xbox_image_url',
            ]);
        });
    }
};
