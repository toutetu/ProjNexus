<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\BudgetActualCategory;
use App\Enums\BudgetActualSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 実績明細。1件が1回の計上を表す（負の金額は訂正・取消）。
 *
 * 登録・更新は App\Services\BudgetActualService だけが行う（シーダーと移行処理を除く）。
 * 設計: materials/Design/budget-actuals/01-database-design.md、07-actual-entries.md
 */
class BudgetActual extends Model
{
    protected $fillable = [
        'project_id',
        'amount',
        'applied_on',
        'category',
        'source',
        'external_id',
        'reverses_id',
        'description',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'applied_on' => DateOnly::class,
            'category' => BudgetActualCategory::class,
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

    /**
     * 取消の明細の場合に、取り消した元の明細。
     */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /**
     * この明細を取り消した明細（取り消されていなければ null）。
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public function isReversal(): bool
    {
        return $this->reverses_id !== null;
    }

    /**
     * 取消の対象にできる明細か（I9）。取り消し済みかどうか（I8）は含まない。
     * 手入力で金額が正の、取消ではない明細だけを取り消せる。
     */
    public function isReversibleKind(): bool
    {
        return $this->source === BudgetActualSource::Manual
            && ! $this->isReversal()
            && (float) $this->amount > 0;
    }
}
