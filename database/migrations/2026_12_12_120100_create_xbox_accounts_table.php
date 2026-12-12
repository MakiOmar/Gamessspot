<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xbox_accounts')) {
            return;
        }

        Schema::create('xbox_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('mail');
            $table->string('password')->nullable();
            $table->string('region', 2);
            $table->decimal('cost', 8, 2)->default(0);
            $table->longText('login_code')->nullable();
            $table->date('birthdate')->nullable();
            $table->boolean('is_full')->default(false)->index();
            $table->integer('signin_stock')->default(0);
            $table->integer('home_stock')->default(0);
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignId('trader_id')->nullable()->constrained('traders')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('trader_purchase_orders')->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('trader_purchase_order_items')->restrictOnDelete();
            $table->date('purchase_date')->nullable()->index();
            $table->decimal('original_cost', 12, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xbox_accounts');
    }
};
