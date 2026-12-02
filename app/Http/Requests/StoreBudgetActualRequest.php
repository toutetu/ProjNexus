<?php

namespace App\Http\Requests;

use App\Enums\BudgetActualCategory;
use App\Models\Project;
use App\Services\BudgetActualService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * 実績明細の登録の入力（設計 07-actual-entries.md の6.3）。
 *
 * 登録後の合計に対する上限（I10）は、行ロックの中で判定する必要があるため、BudgetActualService で検査する。
 */
class StoreBudgetActualRequest extends FormRequest
{
    /** 摘要の最大文字数 */
    public const DESCRIPTION_MAX = 100;

    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('updateBudget', $project) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');
        $maxAmount = max(1, (int) floor(BudgetActualService::totalLimit($project)));

        return [
            'amount' => ['required', 'integer', 'min:1', "max:{$maxAmount}"],
            'applied_on' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.BudgetActualService::approvedOn($project),
                'before_or_equal:'.Carbon::today()->toDateString(),
            ],
            'category' => ['required', Rule::in(BudgetActualCategory::values())],
            'description' => ['required', 'string', 'max:'.self::DESCRIPTION_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        /** @var Project $project */
        $project = $this->route('project');
        $range = sprintf(
            '計上日は、承認日（%s）から本日までの日付を入力してください。',
            str_replace('-', '/', BudgetActualService::approvedOn($project)),
        );

        return [
            'required' => ':attribute は必須です。',
            'integer' => ':attribute は小数なしの整数で入力してください。',
            'amount.min' => ':attribute は :min 以上で入力してください。',
            'amount.max' => ':attribute は :max 以下で入力してください。',
            'date_format' => ':attribute は YYYY-MM-DD の形式で入力してください。',
            'applied_on.after_or_equal' => $range,
            'applied_on.before_or_equal' => $range,
            'in' => ':attribute の値が不正です。',
            'description.max' => ':attribute は :max 文字以内で入力してください。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'amount' => '支出額',
            'applied_on' => '計上日',
            'category' => '費目',
            'description' => '摘要',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }
    }
}
