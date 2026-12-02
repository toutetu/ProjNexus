import { router } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import {
    categoryLabel,
    formatDate,
    formatSignedAmount,
    type BudgetActualEntry,
    type BudgetCategoryOption,
} from '@/lib/budgetActuals';

/**
 * 明細の取消の確認（設計 07-actual-entries.md の 7.3）。反対の金額の明細を登録する。
 */
interface BudgetActualReverseDialogProps {
    projectId: number;
    /** 取り消す明細。null のときは閉じている */
    entry: BudgetActualEntry | null;
    categoryOptions: BudgetCategoryOption[];
    onClose: () => void;
}

export default function BudgetActualReverseDialog({
    projectId,
    entry,
    categoryOptions,
    onClose,
}: BudgetActualReverseDialogProps) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    // 閉じる間の表示を保つため、最後に開いた明細を覚えておく
    const [shown, setShown] = useState<BudgetActualEntry | null>(entry);

    useEffect(() => {
        if (entry) {
            setShown(entry);
            setError(null);
            setProcessing(false);
        }
    }, [entry]);

    const submit = () => {
        if (!entry || processing) return;
        setProcessing(true);
        router.post(
            route('projects.budget-actuals.reverse', [projectId, entry.id]),
            {},
            {
                preserveScroll: true,
                onSuccess: () => onClose(),
                onError: (errors) => setError(errors.entry ?? Object.values(errors)[0] ?? null),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <Dialog open={entry !== null} onOpenChange={(nextOpen) => !nextOpen && onClose()}>
            <DialogContent className="gap-3 p-5 sm:max-w-md">
                <DialogHeader className="gap-1">
                    <DialogTitle className="flex items-center gap-2 text-base">
                        <Undo2 className="h-5 w-5 text-brand-red" />
                        実績の取消
                    </DialogTitle>
                    <DialogDescription className="text-xs">
                        反対の金額の明細を登録します。元の明細は残ります。
                    </DialogDescription>
                </DialogHeader>

                {shown && (
                    <dl className="grid grid-cols-[72px_minmax(0,1fr)] gap-x-3 gap-y-1.5 rounded-lg border border-brand-border bg-gray-50 px-4 py-3 text-sm">
                        <dt className="text-brand-muted">計上日</dt>
                        <dd className="font-mono">{formatDate(shown.appliedOn)}</dd>
                        <dt className="text-brand-muted">費目</dt>
                        <dd>{categoryLabel(shown.category, categoryOptions)}</dd>
                        <dt className="text-brand-muted">摘要</dt>
                        <dd className="break-words">{shown.description ?? '—'}</dd>
                        <dt className="text-brand-muted">金額</dt>
                        <dd className="font-mono font-semibold">¥{formatSignedAmount(shown.amount)}</dd>
                    </dl>
                )}

                {error && (
                    <p role="alert" className="text-xs font-semibold text-brand-red">
                        {error}
                    </p>
                )}

                <DialogFooter>
                    <Button type="button" variant="secondary" onClick={onClose}>
                        キャンセル
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        className="gap-1.5"
                        onClick={submit}
                        disabled={processing}
                    >
                        <Undo2 className="h-4 w-4" />
                        取り消す
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
