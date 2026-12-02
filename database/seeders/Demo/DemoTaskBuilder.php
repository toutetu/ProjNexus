<?php

namespace Database\Seeders\Demo;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Project;
use App\Models\ProjectWorkItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 承認済みのデモ案件に、工程別のタスクと変更履歴を作る（5章）。
 */
final class DemoTaskBuilder
{
    /**
     * 工程（5.1）：タスク名（%s はキーワード）、種別、優先度、期間の割合（開始・期限）、工数の割合、説明
     *
     * @var list<array{0: string, 1: string, 2: string, 3: float, 4: float, 5: float, 6: string}>
     */
    private const PHASES = [
        ['実装計画作成', 'task', 'medium', 0.00, 0.05, 0.03, '体制・スケジュール・リスクを整理し、実装計画を作成する。'],
        ['要件定義：%sの業務ヒアリングと要件整理', 'task', 'high', 0.03, 0.18, 0.12, '関係部署へのヒアリング結果をもとに、要件を整理する。'],
        ['基本設計：%sの画面・データ設計', 'task', 'medium', 0.15, 0.32, 0.15, '画面とデータの構成を設計し、レビューを受ける。'],
        ['詳細設計：%sの処理設計とレビュー', 'task', 'medium', 0.28, 0.45, 0.15, '処理の流れと例外時の扱いを設計し、レビューを受ける。'],
        ['実装：%sの主要機能の開発', 'feature', 'high', 0.40, 0.72, 0.30, '設計にもとづいて主要機能を開発する。'],
        ['結合テスト：%sと既存システムの連携確認', 'task', 'high', 0.68, 0.85, 0.12, '既存システムとの連携を含めて動作を確認する。'],
        ['受入テストと不具合対応', 'bug', 'high', 0.82, 0.95, 0.08, '利用部門の受入テストを支援し、見つかった不具合を修正する。'],
        ['リリース準備・本番移行', 'task', 'medium', 0.92, 1.00, 0.05, '本番環境への移行手順を整え、リリースする。'],
    ];

    /** 工数の端数を調整する工程（実装） */
    private const ADJUSTED_PHASE = 4;

    /** 遅延の案件の工程6〜8の状態（5.3） */
    private const DELAYED_STATES = [5 => ['in_progress', 70], 6 => ['in_progress', 40], 7 => ['open', 0]];

    /** 完了したタスクの実績工数の倍率（工程の番号を3で割った余りで決める。5.7） */
    private const ACTUAL_FACTORS = [0.9, 1.0, 1.1];

    private const STATUS_LABELS = [
        'open' => '未着手',
        'in_progress' => '進行中',
        'resolved' => '確認待ち',
        'closed' => '完了',
    ];

    /**
     * @param  array<string, User>  $users
     */
    public function __construct(
        private readonly array $users,
        private readonly DemoCalendar $calendar,
    ) {
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function build(Project $project, array $definition): void
    {
        $today = $this->calendar->today();
        $applicant = $this->users[$definition['applicant']];
        [$manager, $members, $cycle] = $this->team($applicant);

        $approvedAt = CarbonImmutable::instance($project->approved_at);
        $start = $approvedAt->startOfDay()->addDays(2);
        $completedAt = $definition['completed'] !== null ? $this->calendar->at($definition['completed'], '17:00') : null;
        $end = $completedAt !== null ? $completedAt->startOfDay() : $start->addMonths((int) $definition['months']);
        $span = $end->getTimestamp() - $start->getTimestamp();
        $estimates = $this->phaseEstimates((int) $definition['estimated_days']);

        foreach (self::PHASES as $i => [$title, $type, $priority, $from, $to, , $description]) {
            $startDate = $start->addSeconds((int) ($span * $from))->startOfDay();
            $dueDate = $start->addSeconds((int) ($span * $to))->startOfDay();
            [$status, $progress] = $this->phaseState($i, $startDate, $dueDate, $completedAt !== null, (bool) $definition['delayed'], $today);
            $assignee = $i === 0 ? $applicant : $cycle[$i % count($cycle)];

            $this->createTask($project, [
                'title' => sprintf($title, $definition['keyword']),
                'description' => $description,
                'task_type' => $type,
                'priority' => $priority,
                'status' => $status,
                'progress' => $progress,
                'start' => $startDate,
                'due' => $dueDate,
                'assignee' => $assignee,
                'reviewer' => $this->reviewerFor($assignee, $manager, $members, $i === 0),
                // 工程1は、本部承認のときにアプリが自動で作るタスクと同じ作り方にする
                'created_by' => $i === 0 ? $this->users['hq'] : $applicant,
                'created_at' => $i === 0 ? $approvedAt : $start->setTime(10, 0),
                'estimate' => $estimates[$i],
                'factor' => self::ACTUAL_FACTORS[$i % 3],
            ]);
        }

        $this->createExtras($project, $definition, $applicant, $manager, $members, $cycle, $start);
        $this->createScenarioTasks($project, $definition, $applicant, $manager, $cycle);
    }

    /**
     * 部門管理者、メンバー、担当者の巡回の順（5.6）。
     *
     * @return array{0: User, 1: list<User>, 2: list<User>}
     */
    private function team(User $applicant): array
    {
        $departmentName = $applicant->department?->name;
        $manager = $this->users[DemoUsers::MANAGERS[$departmentName]];
        $members = array_map(fn (string $alias) => $this->users[$alias], DemoUsers::MEMBERS[$departmentName]);

        // メンバーが1名の部門は、部門管理者も担当に加える。巡回は主担当（申請者）から始める
        $cycle = count($members) > 1 ? $members : [$members[0], $manager];
        foreach ($cycle as $index => $user) {
            if ($user->id === $applicant->id) {
                $cycle = [...array_slice($cycle, $index), ...array_slice($cycle, 0, $index)];
                break;
            }
        }

        return [$manager, $members, $cycle];
    }

    /**
     * @param  list<User>  $members
     */
    private function reviewerFor(?User $assignee, User $manager, array $members, bool $initialTask): User
    {
        // 担当者が部門管理者の場合は、部門のメンバーを確認者にする（工程1はアプリの自動作成と同じく部門管理者）
        if (! $initialTask && $assignee !== null && $assignee->id === $manager->id) {
            return $members[0];
        }

        return $manager;
    }

    /**
     * 工程ごとの見積工数（0.5 人日単位）。端数は工程5（実装）で調整し、合計を概算工数にそろえる。
     *
     * @return list<float>
     */
    private function phaseEstimates(int $days): array
    {
        $values = [];
        foreach (self::PHASES as $i => $phase) {
            $values[$i] = $i === self::ADJUSTED_PHASE ? 0.0 : self::roundHalf($days * $phase[5]);
        }
        $values[self::ADJUSTED_PHASE] = max(0.5, $days - array_sum($values));

        return $values;
    }

    /**
     * 工程の状態と進捗率（5.3）。
     *
     * @return array{0: string, 1: int}
     */
    private function phaseState(
        int $index,
        CarbonImmutable $startDate,
        CarbonImmutable $dueDate,
        bool $projectCompleted,
        bool $delayed,
        CarbonImmutable $today,
    ): array {
        if ($projectCompleted) {
            return ['closed', 100];
        }

        if ($delayed && isset(self::DELAYED_STATES[$index])) {
            return self::DELAYED_STATES[$index];
        }

        if ($dueDate->lessThan($today)) {
            $daysPast = (int) round(($today->getTimestamp() - $dueDate->getTimestamp()) / 86400);

            return $daysPast <= 14 ? ['resolved', 100] : ['closed', 100];
        }

        if ($startDate->lessThanOrEqualTo($today)) {
            $ratio = ($today->getTimestamp() - $startDate->getTimestamp())
                / max(1, $dueDate->getTimestamp() - $startDate->getTimestamp());
            if ($ratio >= 0.85) {
                return ['resolved', 100];
            }

            return ['in_progress', max(10, (int) (round($ratio * 100 / 5) * 5))];
        }

        return ['open', 0];
    }

    /**
     * 改善とバックログのタスク（5.4）。
     *
     * @param  array<string, mixed>  $definition
     * @param  list<User>  $members
     * @param  list<User>  $cycle
     */
    private function createExtras(
        Project $project,
        array $definition,
        User $applicant,
        User $manager,
        array $members,
        array $cycle,
        CarbonImmutable $start,
    ): void {
        $extras = (int) $definition['extras'];
        $createdAt = $start->setTime(10, 0);

        if ($extras >= 1) {
            $assignee = $cycle[count($cycle) > 1 ? 1 : 0];
            $this->createTask($project, [
                'title' => '改善：'.$definition['keyword'].'の操作性改善（利用者要望）',
                'description' => '利用者から寄せられた要望をもとに、操作性を改善する。',
                'task_type' => 'improvement',
                'priority' => 'low',
                'status' => 'open',
                'progress' => 0,
                'start' => null,
                'due' => null,
                'assignee' => $assignee,
                'reviewer' => $this->reviewerFor($assignee, $manager, $members, false),
                'created_by' => $applicant,
                'created_at' => $createdAt,
                'estimate' => 2.0,
                'factor' => 1.0,
            ]);
        }

        if ($extras >= 2) {
            $this->createTask($project, [
                'title' => 'バックログ：追加要望の整理',
                'description' => '追加の要望を整理し、対応の要否を判断する。',
                'task_type' => 'task',
                'priority' => 'low',
                'status' => 'open',
                'progress' => 0,
                'start' => null,
                'due' => null,
                'assignee' => null,
                'reviewer' => $manager,
                'created_by' => $applicant,
                'created_at' => $createdAt,
                'estimate' => 2.0,
                'factor' => 1.0,
            ]);
        }
    }

    /**
     * 状態を確認するためのタスク（5.5）。
     *
     * @param  array<string, mixed>  $definition
     * @param  list<User>  $cycle
     */
    private function createScenarioTasks(Project $project, array $definition, User $applicant, User $manager, array $cycle): void
    {
        foreach (DemoProjectCatalog::scenarioTasks()[$definition['code']] ?? [] as $scenario) {
            $assignee = $cycle[count($cycle) > 2 ? 2 : 0];
            $reviewer = $scenario['peer_review'] && $cycle[0]->id !== $assignee->id ? $cycle[0] : $manager;
            $startDate = $this->calendar->relativeDay($scenario['start']);

            $this->createTask($project, [
                'title' => $scenario['title'],
                'description' => $scenario['description'],
                'task_type' => $scenario['task_type'],
                'priority' => $scenario['priority'],
                'status' => $scenario['status'],
                'progress' => $scenario['progress'],
                'start' => $startDate,
                'due' => $this->calendar->relativeDay($scenario['due']),
                'assignee' => $assignee,
                'reviewer' => $reviewer,
                'created_by' => $applicant,
                'created_at' => $startDate->setTime(10, 0),
                'estimate' => 2.5,
                'factor' => 1.0,
            ]);
        }
    }

    /**
     * タスクと変更履歴を作る（5.7〜5.9）。
     *
     * @param  array{title: string, description: string, task_type: string, priority: string, status: string, progress: int, start: ?CarbonImmutable, due: ?CarbonImmutable, assignee: ?User, reviewer: User, created_by: User, created_at: CarbonImmutable, estimate: float, factor: float}  $spec
     */
    private function createTask(Project $project, array $spec): void
    {
        $events = $this->events($spec);

        $task = new ProjectWorkItem([
            'project_id' => $project->id,
            'parent_id' => null,
            'assignee_id' => $spec['assignee']?->id,
            'reviewer_id' => $spec['reviewer']->id,
            'created_by' => $spec['created_by']->id,
            'milestone_id' => null,
            'title' => $spec['title'],
            'description' => $spec['description'],
            'task_type' => TaskType::from($spec['task_type']),
            'priority' => TaskPriority::from($spec['priority']),
            'category' => null,
            'status' => TaskStatus::from($spec['status']),
            'progress_rate' => $spec['progress'],
            'estimated_days' => $spec['estimate'],
            'actual_days' => $this->actualDays($spec),
            'start_date' => $spec['start'],
            'due_date' => $spec['due'],
        ]);
        $task->created_at = $events[0]['at'];
        $task->updated_at = $events[array_key_last($events)]['at'];
        $task->save();

        DB::table('task_histories')->insert(array_map(static fn (array $event): array => [
            'task_id' => $task->id,
            'user_id' => $event['user']->id,
            'field_name' => $event['field'],
            'old_value' => $event['old'],
            'new_value' => $event['new'],
            'created_at' => $event['at'],
        ], $events));
    }

    /**
     * 変更履歴の出来事（5.9）。時刻の順序を保ち、投入日時を超えないようにそろえる。
     *
     * @param  array<string, mixed>  $spec
     * @return list<array{at: CarbonImmutable, user: User, field: string, old: ?string, new: string}>
     */
    private function events(array $spec): array
    {
        $status = $spec['status'];
        $yesterdayEvening = $this->calendar->today()->subDay()->setTime(17, 0);
        $labels = self::STATUS_LABELS;

        $events = [['at' => $spec['created_at'], 'user' => $spec['created_by'], 'field' => 'created', 'old' => null, 'new' => 'タスクを新規作成']];

        if ($status !== 'open') {
            $events[] = ['at' => $spec['start']->setTime(9, 30), 'user' => $spec['assignee'], 'field' => 'status', 'old' => $labels['open'], 'new' => $labels['in_progress']];
        }

        if ($status === 'in_progress') {
            $events[] = ['at' => $yesterdayEvening, 'user' => $spec['assignee'], 'field' => 'progress_rate', 'old' => '0%', 'new' => $spec['progress'].'%'];
        }

        if ($status === 'resolved') {
            $resolvedAt = $spec['due']->lessThan($this->calendar->today()) ? $spec['due']->setTime(17, 0) : $yesterdayEvening;
            $events[] = ['at' => $resolvedAt, 'user' => $spec['assignee'], 'field' => 'status', 'old' => $labels['in_progress'], 'new' => $labels['resolved']];
        }

        if ($status === 'closed') {
            $events[] = ['at' => $spec['due']->subDay()->setTime(17, 0), 'user' => $spec['assignee'], 'field' => 'status', 'old' => $labels['in_progress'], 'new' => $labels['resolved']];
            $events[] = ['at' => $spec['due']->setTime(11, 0), 'user' => $spec['reviewer'], 'field' => 'status', 'old' => $labels['resolved'], 'new' => $labels['closed']];
        }

        $previous = null;
        foreach ($events as $i => $event) {
            $at = $previous !== null && $event['at']->lessThan($previous) ? $previous : $event['at'];
            $events[$i]['at'] = $previous = $this->calendar->notAfterNow($at);
        }

        return $events;
    }

    /**
     * 実績工数（5.7）。
     *
     * @param  array<string, mixed>  $spec
     */
    private function actualDays(array $spec): float
    {
        return match ($spec['status']) {
            'closed' => self::roundHalf($spec['estimate'] * $spec['factor']),
            'resolved' => $spec['estimate'],
            'in_progress' => self::roundHalf($spec['estimate'] * $spec['progress'] / 100),
            default => 0.0,
        };
    }

    private static function roundHalf(float $value): float
    {
        return max(0.5, round($value * 2) / 2);
    }
}
