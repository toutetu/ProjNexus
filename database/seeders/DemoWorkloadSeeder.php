<?php

namespace Database\Seeders;

use App\Enums\NotificationType;
use App\Enums\ProjectStatus;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use App\Services\BudgetActualService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoBudgetActuals;
use Database\Seeders\Demo\DemoCalendar;
use Database\Seeders\Demo\DemoProjectCatalog;
use Database\Seeders\Demo\DemoProjectWriter;
use Database\Seeders\Demo\DemoTaskBuilder;
use Database\Seeders\Demo\DemoUsers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * デモ用ワークロードシーダー。
 *
 * 担当範囲（`materials/Design/seed_scenarios.md`、`materials/Design/budget-actuals/03-demo-data.md` 準拠）：
 *  - PRJ-DEMO-* の承認済案件 3 件（EAM / DASH / AUTH）の維持
 *  - 承認済みのデモ案件（PRJ-SEED-* + PRJ-DEMO-*）への、月1回の実績入力（実績明細と累計額の変更履歴）
 *  - 承認済みのデモ案件への、工程別のタスクと変更履歴
 *  - 通知 N-01〜N-09 を 9 タイプ × 未読/既読 × 全ユーザー網羅で投入
 *
 * 利用者が画面から作った案件と、そのタスクは変更しない。
 */
class DemoWorkloadSeeder extends Seeder
{
    /** @var array<string, User> */
    private array $users = [];

    /** @var array<int, User> 通知の未読保証用の順序付きリスト */
    private array $userCycle = [];

    public function run(): void
    {
        $this->loadUsers();
        $calendar = new DemoCalendar(Carbon::now());

        $writer = new DemoProjectWriter($this->users, $calendar);
        foreach (DemoProjectCatalog::demoProjects() as $definition) {
            $writer->write($definition);
        }

        // タスクはデモ案件の配下だけを作り直す。通知は全件を作り直す
        ProjectWorkItem::query()->whereIn('project_id', $this->demoProjectIds())->delete();
        Notification::query()->delete();

        $this->seedActivities($calendar);
        $this->seedNotifications();
    }

    // ─────────────────────────────────────────────────────────────
    // ユーザーのロード
    // ─────────────────────────────────────────────────────────────
    private function loadUsers(): void
    {
        $this->users = DemoUsers::load();

        // 巡回用：開発1部・開発2部・開発3部・本部の順で 10 名
        $this->userCycle = [
            $this->users['kobayashi'],
            $this->users['sato'],
            $this->users['inoue'],
            $this->users['suzuki'],
            $this->users['natsume'],
            $this->users['jiro'],
            $this->users['shinji'],
            $this->users['saburo'],
            $this->users['yumi'],
            $this->users['hq'],
        ];
    }

    /**
     * @return Collection<int, int>
     */
    private function demoProjectIds(): Collection
    {
        return Project::query()
            ->where(static function ($query): void {
                $query->where('project_code', 'like', 'PRJ-SEED-%')
                    ->orWhere('project_code', 'like', 'PRJ-DEMO-%');
            })
            ->pluck('id');
    }

    // ─────────────────────────────────────────────────────────────
    // 承認済みのデモ案件：実績入力とタスク
    // ─────────────────────────────────────────────────────────────
    private function seedActivities(DemoCalendar $calendar): void
    {
        $budgetActuals = new DemoBudgetActuals(app(BudgetActualService::class), $calendar);
        $taskBuilder = new DemoTaskBuilder($this->users, $calendar);

        $definitions = array_filter(
            DemoProjectCatalog::all(),
            static fn (array $definition): bool => $definition['status'] === ProjectStatus::Approved,
        );
        $projects = Project::query()
            ->whereIn('project_code', array_column($definitions, 'code'))
            ->get()
            ->keyBy('project_code');

        foreach ($definitions as $definition) {
            /** @var Project $project */
            $project = $projects[$definition['code']];

            $lastEntryAt = $budgetActuals->record($project, $definition, $this->users[$definition['applicant']]);
            $taskBuilder->build($project->fresh(), $definition);

            // 更新日時は、最後の実績入力（なければ承認）の日時にする
            $approvedAt = CarbonImmutable::instance($project->approved_at);
            DB::table('projects')->where('id', $project->id)->update([
                'updated_at' => $lastEntryAt !== null && $lastEntryAt->greaterThan($approvedAt) ? $lastEntryAt : $approvedAt,
            ]);
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 通知（N-01〜N-09 × 未読/既読 × 全ユーザー網羅）
    // ─────────────────────────────────────────────────────────────
    private function seedNotifications(): void
    {
        $now = Carbon::now();

        $entries = [
            // N-01: 申請提出
            ...$this->buildNotificationPair(
                type: NotificationType::ProjectSubmitted,
                title: '申請を受け付けました',
                bodyFor: fn (Project $p) => sprintf('案件「%s」を申請しました。', $p->title),
                receiversUnread: ['kobayashi', 'jiro'],
                receiversRead: ['saburo', 'natsume'],
                poolUnread: 'pending_hq',
                poolRead: 'approved',
                readShiftDays: 3,
                now: $now,
            ),

            // N-02: 承認完了
            ...$this->buildNotificationPair(
                type: NotificationType::ProjectApproved,
                title: '本部承認が完了しました',
                bodyFor: fn (Project $p) => sprintf('案件「%s」の本部承認が完了しました。', $p->title),
                receiversUnread: ['kobayashi', 'sato'],
                receiversRead: ['jiro', 'inoue'],
                poolUnread: 'approved',
                poolRead: 'approved',
                readShiftDays: 5,
                now: $now,
            ),

            // N-03: 却下
            ...$this->buildNotificationPair(
                type: NotificationType::ProjectRejected,
                title: '案件が却下されました',
                bodyFor: fn (Project $p) => sprintf('案件「%s」が却下されました。コメントを確認してください。', $p->title),
                receiversUnread: ['sato', 'jiro'],
                receiversRead: ['inoue', 'saburo'],
                poolUnread: 'rejected',
                poolRead: 'rejected',
                readShiftDays: 7,
                now: $now,
            ),

            // N-04: 取り戻し
            ...$this->buildNotificationPair(
                type: NotificationType::ProjectReturned,
                title: '申請が下書きへ戻されました',
                bodyFor: fn (Project $p) => sprintf('案件「%s」が申請者により取り戻されました。', $p->title),
                receiversUnread: ['natsume', 'shinji'],
                receiversRead: ['yumi', 'hq'],
                poolUnread: 'pending_hq',
                poolRead: 'approved',
                readShiftDays: 4,
                now: $now,
            ),

            // N-05: タスク担当割当
            ...$this->buildNotificationPair(
                type: NotificationType::TaskAssigned,
                title: 'タスクが割り当てられました',
                bodyFor: fn (Project $p) => sprintf('案件「%s」で新しいタスクの担当に設定されました。', $p->title),
                receiversUnread: ['inoue', 'suzuki'],
                receiversRead: ['kobayashi', 'sato'],
                poolUnread: 'approved',
                poolRead: 'approved',
                withTaskMeta: true,
                readShiftDays: 2,
                now: $now,
            ),

            // N-06: タスク期限間近
            ...$this->buildNotificationPair(
                type: NotificationType::TaskDueSoon,
                title: 'タスク期限が近づいています',
                bodyFor: fn (Project $p) => sprintf('案件「%s」のタスクが期限間近です。', $p->title),
                receiversUnread: ['suzuki', 'kobayashi'],
                receiversRead: ['sato', 'jiro'],
                poolUnread: 'approved',
                poolRead: 'approved',
                withTaskMeta: true,
                readShiftDays: 1,
                now: $now,
            ),

            // N-07: 確認依頼（resolved）
            ...$this->buildNotificationPair(
                type: NotificationType::TaskResolved,
                title: 'タスクの確認依頼があります',
                bodyFor: fn (Project $p) => sprintf('案件「%s」で確認待ちのタスクがあります。', $p->title),
                receiversUnread: ['natsume', 'shinji'],
                receiversRead: ['yumi', 'natsume'],
                poolUnread: 'approved',
                poolRead: 'approved',
                withTaskMeta: true,
                readShiftDays: 3,
                now: $now,
            ),

            // N-08: 確認OK
            ...$this->buildNotificationPair(
                type: NotificationType::TaskReviewed,
                title: 'タスクが確認OKになりました',
                bodyFor: fn (Project $p) => sprintf('案件「%s」のタスクが確認 OK でクローズされました。', $p->title),
                receiversUnread: ['kobayashi', 'inoue'],
                receiversRead: ['jiro', 'sato'],
                poolUnread: 'approved',
                poolRead: 'approved',
                withTaskMeta: true,
                readShiftDays: 6,
                now: $now,
            ),

            // N-09: タスク完了（互換）
            ...$this->buildNotificationPair(
                type: NotificationType::TaskCompleted,
                title: 'タスクが完了しました',
                bodyFor: fn (Project $p) => sprintf('案件「%s」のタスクが完了しました。', $p->title),
                receiversUnread: ['suzuki', 'saburo'],
                receiversRead: ['kobayashi', 'hq'],
                poolUnread: 'approved',
                poolRead: 'approved',
                withTaskMeta: true,
                readShiftDays: 8,
                now: $now,
            ),
        ];

        // 全ユーザー網羅の保険：全員に最低 1 件の未読を保証
        $this->topUpUnreadPerUser($now);

        foreach ($entries as $entry) {
            Notification::query()->create($entry);
        }
    }

    /**
     * @param  list<string>  $receiversUnread
     * @param  list<string>  $receiversRead
     * @return list<array<string, mixed>>
     */
    private function buildNotificationPair(
        NotificationType $type,
        string $title,
        \Closure $bodyFor,
        array $receiversUnread,
        array $receiversRead,
        string $poolUnread,
        string $poolRead,
        int $readShiftDays,
        Carbon $now,
        bool $withTaskMeta = false,
    ): array {
        $entries = [];

        foreach ($receiversUnread as $i => $alias) {
            $user = $this->users[$alias];
            $project = $this->pickProjectForUser($user, $poolUnread, $i);
            if ($project === null) {
                continue;
            }
            $entries[] = [
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $bodyFor($project),
                'meta' => $this->buildNotificationMeta($user, $project, $withTaskMeta, $i, 'A_unread'),
                'read_at' => null,
            ];
        }

        foreach ($receiversRead as $i => $alias) {
            $user = $this->users[$alias];
            $project = $this->pickProjectForUser($user, $poolRead, $i);
            if ($project === null) {
                continue;
            }
            $entries[] = [
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $bodyFor($project),
                'meta' => $this->buildNotificationMeta($user, $project, $withTaskMeta, $i, 'B_read'),
                'read_at' => $now->copy()->subDays($readShiftDays),
            ];
        }

        return $entries;
    }

    private function pickProjectForUser(User $user, string $pool, int $index): ?Project
    {
        $status = match ($pool) {
            'approved' => ProjectStatus::Approved,
            'rejected' => ProjectStatus::Rejected,
            'pending_hq' => ProjectStatus::PendingHq,
            default => null,
        };

        if ($status === null) {
            return null;
        }

        $visible = $this->visibleProjectsFor($user, $status);
        if ($visible->isEmpty()) {
            return null;
        }

        return $visible[$index % $visible->count()];
    }

    /**
     * @return Collection<int, Project>
     */
    private function visibleProjectsFor(User $user, ProjectStatus $status): Collection
    {
        return Project::query()
            ->where('status', $status->value)
            ->orderBy('id')
            ->get()
            ->filter(fn (Project $project) => Gate::forUser($user)->allows('view', $project))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildNotificationMeta(
        User $user,
        Project $project,
        bool $withTaskMeta,
        int $index,
        string $pattern,
    ): array {
        $meta = [
            'project_id' => $project->id,
            'pattern' => $pattern,
        ];

        if (! $withTaskMeta) {
            return $meta;
        }

        $task = ProjectWorkItem::query()
            ->where('project_id', $project->id)
            ->where(function ($query) use ($user): void {
                $query
                    ->where('assignee_id', $user->id)
                    ->orWhere('reviewer_id', $user->id);
            })
            ->orderBy('id')
            ->first();

        if ($task === null) {
            $task = ProjectWorkItem::query()
                ->where('project_id', $project->id)
                ->orderBy('id')
                ->skip($index)
                ->first();
        }

        if ($task !== null) {
            $meta['task_id'] = $task->id;
        }

        return $meta;
    }

    /**
     * 全ユーザー網羅の保険：未読通知を一切受け取らないユーザーが出ないよう、追加で未読通知を入れる。
     */
    private function topUpUnreadPerUser(Carbon $now): void
    {
        foreach ($this->userCycle as $i => $user) {
            $project = $this->pickProjectForUser($user, 'approved', $i);
            if ($project === null) {
                continue;
            }

            Notification::query()->create([
                'user_id' => $user->id,
                'type' => NotificationType::TaskAssigned,
                'title' => 'タスクが割り当てられました',
                'body' => sprintf('案件「%s」のタスクが新しく割り当てられました。', $project->title),
                'meta' => $this->buildNotificationMeta($user, $project, true, $i, 'top_up_unread'),
                'read_at' => null,
            ]);
        }
    }
}
