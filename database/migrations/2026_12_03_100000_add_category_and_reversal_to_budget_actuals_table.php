<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 実績明細に、費目と取消元の列を追加する。既存の行は、どちらも NULL（未分類、通常の明細）のままにする。
 * 設計: materials/Design/budget-actuals/07-actual-entries.md（5章）
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_actuals', function (Blueprint $table) {
            $table->string('category', 20)->nullable()->after('applied_on');
            $table->foreignId('reverses_id')
                ->nullable()
                ->after('external_id')
                ->constrained('budget_actuals')
                ->nullOnDelete();

            // 1つの明細を取り消せるのは1回だけ（NULL の行は制約の対象にならない）
            $table->unique('reverses_id');
        });
    }

    public function down(): void
    {
        Schema::table('budget_actuals', function (Blueprint $table) {
            $table->dropForeign(['reverses_id']);
            $table->dropUnique(['reverses_id']);
            $table->dropColumn(['reverses_id', 'category']);
        });
    }
};
