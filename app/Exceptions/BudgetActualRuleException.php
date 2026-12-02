<?php

namespace App\Exceptions;

use DomainException;

/**
 * 実績明細の登録・取消の規則（設計 07 の 5.3）に反するときの例外。
 *
 * メッセージは利用者に表示する文面。$field は、画面でエラーを表示する入力項目。
 */
class BudgetActualRuleException extends DomainException
{
    public function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }
}
