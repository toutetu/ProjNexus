<?php

namespace Database\Seeders;

use App\Models\Project;
use Database\Seeders\Demo\DemoCalendar;
use Database\Seeders\Demo\DemoProjectCatalog;
use Database\Seeders\Demo\DemoProjectWriter;
use Database\Seeders\Demo\DemoUsers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * 案件シーダー（PRJ-SEED-*）。
 *
 * 案件の定義は Demo\DemoProjectCatalog にまとめている（P-01〜P-15）。日付は投入日を基準に過去12か月へ分散する。
 * 承認履歴は本シーダーで投入する。実績明細・タスク・通知は DemoWorkloadSeeder が担当する。
 *
 * 仕様: materials/Design/seed_scenarios.md、materials/Design/budget-actuals/03-demo-data.md
 */
class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        // 承認履歴・タスク・実績明細・累計額の変更履歴は、外部キーにより案件と一緒に削除される
        Project::query()->where('project_code', 'like', 'PRJ-SEED-%')->delete();

        $writer = new DemoProjectWriter(DemoUsers::load(), new DemoCalendar(Carbon::now()));

        foreach (DemoProjectCatalog::seedProjects() as $definition) {
            $writer->write($definition);
        }
    }
}
