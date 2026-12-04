<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedBigInteger('limit_amount');
            $table->boolean('alerted_75')->default(false);
            $table->boolean('alerted_90')->default(false);
            $table->boolean('alerted_100')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'category_id', 'period_month', 'period_year'], 'budgets_user_cat_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
