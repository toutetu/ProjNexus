<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Project extends Model
{
    use HasFactory;

    /** ダッシュボードの「予算消費 70% 超の案件」と、予算一覧の絞り込み「70%以上」のしきい値（%） */
    public const CONSUMPTION_ALERT_PERCENT = 70;

    /** 予算一覧の「要注意案件」のしきい値（%） */
    public const CONSUMPTION_WARNING_PERCENT = 86;

    /** 予算一覧の消費率の絞り込みで使える値 */
    public const CONSUMPTION_BANDS = ['safe', 'normal', 'warn', 'over', 'alert'];

    /** 進捗の区分（案件一覧の開発タブ）。絞り込みで使える値と同じ */
    public const PROGRESS_BANDS = ['not_started', 'in_progress', 'completing', 'completed'];

    /** 進捗の区分が「完了間近」になる進捗率（%） */
    public const PROGRESS_COMPLETING_PERCENT = 90;

    protected $fillable = [
        'parent_project_id',
        'revision',
        'project_code',
        'title',
        'purpose',
        'description',
        'applicant_id',
        'department_id',
        'primary_assignee_id',
        'status',
        'estimated_amount',
        'estimated_days',
        'budget_amount',
        'actual_amount',
        'submitted_at',
        'approved_at',
        'rejected_at',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Project $project): void {
            $paths = ProjectAttachment::query()
                ->where('project_id', $project->id)
                ->pluck('stored_path');
            foreach ($paths as $path) {
                if (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'estimated_amount' => 'decimal:2',
            'estimated_days' => 'integer',
            'budget_amount' => 'decimal:2',
            'actual_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function parentProject(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_project_id');
    }

    public function childProjects(): HasMany
    {
        return $this->hasMany(self::class, 'parent_project_id');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function primaryAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_assignee_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectWorkItem::class, 'project_id');
    }

    public function budgetHistories(): HasMany
    {
        return $this->hasMany(ProjectBudgetHistory::class, 'project_id');
    }

    /**
     * 実績明細。projects.actual_amount は、この明細の合計を保存した値。
     */
    public function budgetActuals(): HasMany
    {
        return $this->hasMany(BudgetActual::class, 'project_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectAttachment::class);
    }

    public function scopeForTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'dev', 'budget' => $query->where('status', ProjectStatus::Approved->value),
            default => $query,
        };
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasRole(Role::HqManager->value)) {
            $visibleQuery = $query;
        } elseif ($user->hasRole(Role::DeptManager->value)) {
            $visibleQuery = $query->where('department_id', $user->department_id);
        } else {
            $visibleQuery = $query->where(function (Builder $inner) use ($user) {
                $inner
                    ->where('applicant_id', $user->id)
                    ->orWhere('primary_assignee_id', $user->id);
            });
        }

        // 下書きは申請者本人のみ閲覧可能
        return $visibleQuery->where(function (Builder $inner) use ($user) {
            $inner
                ->where('status', '!=', ProjectStatus::Draft->value)
                ->orWhere('applicant_id', $user->id);
        });
    }

    /**
     * 完了：タスクが1件以上あり、すべてのタスクが完了（closed）の案件。
     * 案件一覧（開発タブ）の絞り込み「完了」と同じ定義。
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query
            ->whereHas('tasks')
            ->whereDoesntHave('tasks', static function (Builder $task): void {
                $task->where('status', '!=', TaskStatus::Closed->value);
            });
    }

    /**
     * 完了以外：未完了のタスクがある案件（進行中）と、タスクがない案件。
     */
    public function scopeNotCompleted(Builder $query): Builder
    {
        return $query->where(static function (Builder $inner): void {
            $inner
                ->whereDoesntHave('tasks')
                ->orWhereHas('tasks', static function (Builder $task): void {
                    $task->where('status', '!=', TaskStatus::Closed->value);
                });
        });
    }

    /**
     * 進捗率（%）：完了したタスクの件数 ÷ タスクの件数を、四捨五入した整数。
     *
     * 0 は完了したタスクが1件もない場合だけ、100 はすべて完了した場合だけ返す（途中の値は 1〜99 に収める）。
     * 小数の誤差を避けるため、整数で計算する。
     */
    public static function progressRate(int $taskCount, int $closedCount): int
    {
        if ($taskCount <= 0 || $closedCount <= 0) {
            return 0;
        }

        if ($closedCount >= $taskCount) {
            return 100;
        }

        // 四捨五入：floor(完了 ÷ 全体 × 100 + 0.5) を、整数の割り算で求める
        $rounded = intdiv(200 * $closedCount + $taskCount, 2 * $taskCount);

        return max(1, min(99, $rounded));
    }

    /**
     * 進捗の区分。PROGRESS_BANDS のいずれかを返す。
     * 案件一覧（開発タブ）の行の表示と、絞り込み（scopeProgressBand）の両方で使う。
     */
    public static function progressBand(int $taskCount, int $closedCount): string
    {
        $rate = self::progressRate($taskCount, $closedCount);

        return match (true) {
            $rate === 0 => 'not_started',
            $rate === 100 => 'completed',
            $rate >= self::PROGRESS_COMPLETING_PERCENT => 'completing',
            default => 'in_progress',
        };
    }

    /**
     * 進捗の区分での絞り込み。値は PROGRESS_BANDS のいずれか。progressBand() と同じ区分になる。
     *
     * WHERE 句で書く（集計関数のない問い合わせの HAVING 句は、SQLite ではエラーになるため）。
     * 割り算を使わずに比べる（SQLite では、整数どうしの割り算が切り捨てになるため）。
     */
    public function scopeProgressBand(Builder $query, string $band): Builder
    {
        $closedTask = static function (Builder $task): void {
            $task->where('status', TaskStatus::Closed->value);
        };
        $openTask = static function (Builder $task): void {
            $task->where('status', '!=', TaskStatus::Closed->value);
        };

        // 四捨五入した進捗率がしきい値 P 以上になる条件：完了の件数 × 200 >= タスクの件数 × (2P − 1)
        $closedCount = '(select count(*) from tasks where tasks.project_id = projects.id and tasks.status = ?)';
        $taskCount = '(select count(*) from tasks where tasks.project_id = projects.id)';
        $threshold = 2 * self::PROGRESS_COMPLETING_PERCENT - 1;

        return match ($band) {
            'not_started' => $query->whereDoesntHave('tasks', $closedTask),
            'in_progress' => $query
                ->whereHas('tasks', $closedTask)
                ->whereRaw("{$closedCount} * 200 < {$taskCount} * {$threshold}", [TaskStatus::Closed->value]),
            'completing' => $query
                ->whereHas('tasks', $openTask)
                ->whereRaw("{$closedCount} * 200 >= {$taskCount} * {$threshold}", [TaskStatus::Closed->value]),
            'completed' => $query->completed(),
            default => $query,
        };
    }

    /**
     * 消費率（実績 ÷ 予算）が、しきい値（%）以上の案件。予算額が 0 または未設定の案件は含めない。
     *
     * 割り算を使わずに比べる。SQLite では、金額が整数で保存されていると割り算の結果が切り捨てになるため。
     */
    public function scopeConsumptionAtLeast(Builder $query, int $percent): Builder
    {
        return $query
            ->where('budget_amount', '>', 0)
            ->whereRaw('COALESCE(actual_amount, 0) * 100 >= budget_amount * ?', [$percent]);
    }

    /**
     * 予算一覧の消費率の絞り込み。値は CONSUMPTION_BANDS のいずれか。
     * いずれの帯も、予算額が 0 または未設定の案件は含めない。
     */
    public function scopeConsumptionBand(Builder $query, string $band): Builder
    {
        $actual = 'COALESCE(actual_amount, 0) * 100';

        return match ($band) {
            'safe' => $query->where('budget_amount', '>', 0)
                ->whereRaw("{$actual} < budget_amount * 60"),
            'normal' => $query->where('budget_amount', '>', 0)
                ->whereRaw("{$actual} >= budget_amount * 60")
                ->whereRaw("{$actual} < budget_amount * ?", [self::CONSUMPTION_WARNING_PERCENT]),
            'warn' => $query->where('budget_amount', '>', 0)
                ->whereRaw("{$actual} >= budget_amount * ?", [self::CONSUMPTION_WARNING_PERCENT])
                ->whereRaw("{$actual} <= budget_amount * 100"),
            'over' => $query->where('budget_amount', '>', 0)
                ->whereRaw("{$actual} > budget_amount * 100"),
            'alert' => $query->consumptionAtLeast(self::CONSUMPTION_ALERT_PERCENT),
            default => $query,
        };
    }

    /**
     * 消費率の高い順に並べる。予算額が 0 より大きい案件に絞ってから使う。
     */
    public function scopeOrderByConsumptionDesc(Builder $query): Builder
    {
        return $query->orderByRaw('COALESCE(actual_amount, 0) * 1.0 / budget_amount DESC');
    }

    public function scopePendingFor(Builder $query, User $user): Builder
    {
        if ($user->hasRole(Role::HqManager->value)) {
            return $query->where('status', ProjectStatus::PendingHq->value);
        }

        if ($user->hasRole(Role::DeptManager->value)) {
            return $query
                ->where('status', ProjectStatus::PendingDept->value)
                ->where('department_id', $user->department_id);
        }

        return $query->where('applicant_id', $user->id)->whereIn('status', [
            ProjectStatus::PendingDept->value,
            ProjectStatus::PendingHq->value,
        ]);
    }
}
