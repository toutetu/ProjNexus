<?php

namespace Database\Seeders\Demo;

use App\Enums\ApprovalAction;
use App\Enums\ApprovalLevel;
use App\Enums\ProjectStatus;
use App\Models\Approval;
use App\Models\BudgetActual;
use App\Models\Project;
use App\Models\ProjectBudgetHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * DemoProjectCatalog の定義から、案件と承認履歴を作る（3章）。
 * 実績明細とタスクは、すべてのデモ案件がそろった後に DemoWorkloadSeeder が作る。
 */
final class DemoProjectWriter
{
    /** 出来事ごとの時刻（2章） */
    private const TIME_CREATED = '10:00';

    private const TIME_SUBMITTED = '11:00';

    private const TIME_DEPT_DECISION = '14:00';

    private const TIME_FINAL_DECISION = '16:00';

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
    public function write(array $definition): Project
    {
        $applicant = $this->users[$definition['applicant']];
        /** @var ProjectStatus $status */
        $status = $definition['status'];

        $submittedAt = $this->at($definition['submitted'], self::TIME_SUBMITTED);
        $deptAt = $this->at($definition['dept_decision'], self::TIME_DEPT_DECISION);
        $finalAt = $this->at($definition['final_decision'], self::TIME_FINAL_DECISION);
        // 再申請は、申請と同時に新しい案件が作られる
        $createdAt = $definition['parent'] !== null && $submittedAt !== null
            ? $submittedAt
            : $this->at($definition['created'], self::TIME_CREATED);

        $parentId = $definition['parent'] !== null
            ? Project::query()->where('project_code', $definition['parent'])->value('id')
            : null;

        $project = Project::query()->updateOrCreate(
            ['project_code' => $definition['code']],
            [
                'parent_project_id' => $parentId,
                'revision' => $definition['revision'],
                'title' => $definition['title'],
                'purpose' => $definition['purpose'],
                'description' => $definition['description'],
                'applicant_id' => $applicant->id,
                'department_id' => $applicant->department_id,
                'primary_assignee_id' => $applicant->id,
                'status' => $status,
                'estimated_amount' => $definition['estimated_amount'],
                'estimated_days' => $definition['estimated_days'],
                'budget_amount' => $status === ProjectStatus::Approved ? $definition['budget'] : null,
                // 実績額は実績明細から計算する（DemoBudgetActuals）
                'actual_amount' => 0,
                'submitted_at' => $submittedAt,
                'approved_at' => $status === ProjectStatus::Approved ? $finalAt : null,
                'rejected_at' => $status === ProjectStatus::Rejected ? $finalAt : null,
            ],
        );

        // 再投入に備えて作り直す（PRJ-DEMO-* は削除せずに上書きするため）
        Approval::query()->where('project_id', $project->id)->delete();
        BudgetActual::query()->where('project_id', $project->id)->delete();
        ProjectBudgetHistory::query()->where('project_id', $project->id)->delete();

        $this->writeApprovals($project, $definition, $applicant, $deptAt, $finalAt);

        $updatedAt = match ($status) {
            ProjectStatus::Draft => $createdAt,
            ProjectStatus::PendingDept, ProjectStatus::PendingHq => $deptAt ?? $submittedAt,
            // 承認済みは、実績明細を作った後に最後の入力日時で上書きする
            ProjectStatus::Approved, ProjectStatus::Rejected => $finalAt,
        };

        DB::table('projects')->where('id', $project->id)->update([
            'created_at' => $createdAt,
            'updated_at' => $updatedAt ?? $createdAt,
        ]);

        return $project->refresh();
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function writeApprovals(
        Project $project,
        array $definition,
        User $applicant,
        ?CarbonImmutable $deptAt,
        ?CarbonImmutable $finalAt,
    ): void {
        $manager = $this->departmentManager($applicant);
        $comments = $definition['comments'];

        if ($deptAt !== null) {
            $this->approval($project, ApprovalLevel::Dept, ApprovalAction::Approved, $manager, $comments['dept'] ?? null, $deptAt);
        }

        if ($definition['status'] === ProjectStatus::Approved && $finalAt !== null) {
            $this->approval($project, ApprovalLevel::Hq, ApprovalAction::Approved, $this->users['hq'], $comments['final'] ?? null, $finalAt);
        }

        if ($definition['status'] === ProjectStatus::Rejected && $finalAt !== null) {
            $byDept = $definition['rejected_by'] === 'dept';
            $this->approval(
                $project,
                $byDept ? ApprovalLevel::Dept : ApprovalLevel::Hq,
                ApprovalAction::Rejected,
                $byDept ? $manager : $this->users['hq'],
                $comments['final'] ?? null,
                $finalAt,
            );
        }
    }

    private function approval(
        Project $project,
        ApprovalLevel $level,
        ApprovalAction $action,
        User $approver,
        ?string $comment,
        CarbonImmutable $actedAt,
    ): void {
        $approval = new Approval([
            'project_id' => $project->id,
            'level' => $level,
            'action' => $action,
            'approver_id' => $approver->id,
            'comment' => $comment,
            'acted_at' => $actedAt,
        ]);
        $approval->created_at = $actedAt;
        $approval->updated_at = $actedAt;
        $approval->save();
    }

    private function departmentManager(User $applicant): User
    {
        foreach (DemoUsers::MANAGERS as $alias) {
            if ($this->users[$alias]->department_id === $applicant->department_id) {
                return $this->users[$alias];
            }
        }

        throw new RuntimeException("部門管理者が見つかりません（利用者 ID {$applicant->id}）");
    }

    /**
     * @param  array{0: int|string, 1: int}|null  $spec
     */
    private function at(?array $spec, string $time): ?CarbonImmutable
    {
        return $spec === null ? null : $this->calendar->at($spec, $time);
    }
}
