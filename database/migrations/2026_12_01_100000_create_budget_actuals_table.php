<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 実績明細テーブルを作成し、既存の実績額を明細に移す。
 * 設計: materials/Design/budget-actuals/01-database-design.md（4章・11章）
 *
 * 移行処理はモデルではなくクエリビルダーで書く（将来モデルが変わっても、この migration が動くように）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_actuals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('applied_on');
            $table->string('source', 20)->default('manual');
            $table->string('external_id', 100)->nullable();
            $table->string('description', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'applied_on']);
            $table->unique(['source', 'external_id']);
        });

        $this->backfill();
    }

    public function down(): void
    {
        // projects.actual_amount は変更しないため、累計額は失われない
        Schema::dropIfExists('budget_actuals');
    }

    /**
     * 実績額が 0 でない案件について、累計額の変更履歴から明細を作る。
     * 履歴で説明できない残額は、承認日（なければ登録日）の明細1件にする。
     */
    public function backfill(): void
    {
        $projects = DB::table('projects')
            ->whereNotNull('actual_amount')
            ->where('actual_amount', '!=', 0)
            ->orderBy('id')
            ->get(['id', 'actual_amount', 'approved_at', 'created_at']);

        $now = Carbon::now();

        foreach ($projects as $project) {
            $histories = DB::table('project_budget_histories')
                ->where('project_id', $project->id)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['user_id', 'old_actual_amount', 'new_actual_amount', 'created_at']);

            $rows = [];
            $explained = 0.0;

            foreach ($histories as $history) {
                $difference = round((float) $history->new_actual_amount - (float) ($history->old_actual_amount ?? 0), 2);
                if (abs($difference) < 0.005) {
                    continue;
                }

                $recordedAt = $history->created_at !== null ? Carbon::parse($history->created_at) : $now;
                $rows[] = [
                    'project_id' => $project->id,
                    'amount' => $difference,
                    'applied_on' => $recordedAt->toDateString(),
                    'source' => 'manual',
                    'external_id' => null,
                    'description' => '移行：更新履歴から作成',
                    'created_by' => $history->user_id,
                    'created_at' => $recordedAt,
                    'updated_at' => $recordedAt,
                ];
                $explained += $difference;
            }

            $rest = round((float) $project->actual_amount - $explained, 2);
            if (abs($rest) >= 0.005) {
                $baseAt = $project->approved_at ?? $project->created_at;
                $rows[] = [
                    'project_id' => $project->id,
                    'amount' => $rest,
                    'applied_on' => ($baseAt !== null ? Carbon::parse($baseAt) : $now)->toDateString(),
                    'source' => 'manual',
                    'external_id' => null,
                    'description' => '移行：履歴のない実績額',
                    'created_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('budget_actuals')->insert($rows);
            }
        }
    }
};
