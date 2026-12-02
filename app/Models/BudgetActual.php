<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\BudgetActualSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 実績明細。1件が1回の計上を表す（負の金額は訂正・取消）。
 *
 * 登録・更新は App\Services\BudgetActualService だけが行う（シーダーと移行処理を除く）。
 * 設計: materials/Design/budget-actuals/01-database-design.md
 */
class BudgetActual extends Model
{
    protected $fillable = [
        'project_id',
        'amount',
        'applied_on',
        'source',
        'external_id',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'applied_on' => DateOnly::class,
            'source' => BudgetActualSource::class,
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
