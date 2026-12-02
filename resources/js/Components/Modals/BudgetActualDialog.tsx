import { useForm } from '@inertiajs/react';
import { ArrowRight, Check, Coins } from 'lucide-react';
import { useEffect } from 'react';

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
    CATEGORY_STYLE,
    DESCRIPTION_MAX,
    TOTAL_LIMIT_MULTIPLIER,
    consumptionRate,
    consumptionTone,
    formatDate,
    formatYen,
    todayString,
    type BudgetActualCategory,
    type BudgetCategoryOption,
    type BudgetProjectSummary,
} from '@/lib/budgetActuals';
import { cn } from '@/lib/utils';

/**
 * 実績の登録（設計 07-actual-entries.md の 7.2）。支出1件を、支出額・計上日・費目・摘要で登録する。
 */
interface BudgetActualDialogProps {
    open: boolean;
    onClose: () => void;
    project: BudgetProjectSummary;
    categoryOptions: BudgetCategoryOption[];
}

interface EntryForm {
    /** 3桁ごとに区切った表示用の文字列 */
    amount: string;
    applied_on: string;
    category: BudgetActualCategory | '';
    description: string;
}

const parseAmount = (value: string): number => Number(value.replace(/[^\d]/g, '') || 0);

const formatAmountInput = (value: string): string => {
    const digits = value.replace(/[^\d]/g, '').replace(/^0+(?=\d)/, '');
    return digits === '' ? '' : Number(digits).toLocaleString('ja-JP');
};

export default function BudgetActualDialog({ open, onClose, project, categoryOptions }: BudgetActualDialogProps) {
    const form = useForm<EntryForm>({
        amount: '',
        applied_on: todayString(),
        category: '',
        description: '',
    });

    useEffect(() => {
        if (open) {
            form.setData({ amount: '', applied_on: todayString(), category: '', description: '' });
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const budget = project.budgetAmount ?? 0;
    const currentActual = project.actualAmount ?? 0;
    const amount = parseAmount(form.data.amount);
    const nextActual = currentActual + amount;
    const limit = Math.trunc(budget * TOTAL_LIMIT_MULTIPLIER);
    const overLimit = nextActual > limit;
    const currentRate = consumptionRate(currentActual, budget);
    const nextRate = consumptionRate(nextActual, budget);
    const today = todayString();

    const ready =
        amount >= 1 &&
        form.data.applied_on !== '' &&
        form.data.category !== '' &&
        form.data.description.trim() !== '' &&
        !overLimit;

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        if (!ready || form.processing) return;
        form.transform((data) => ({ ...data, amount: parseAmount(data.amount) }));
        form.post(route('projects.budget-actuals.store', project.id), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <Dialog open={open} onOpenChange={(nextOpen) => !nextOpen && onClose()}>
            <DialogContent className="max-h-[94vh] gap-3 overflow-y-auto p-5 sm:max-w-2xl">
                <DialogHeader className="gap-1">
                    <DialogDescription className="text-xs">
                        {project.projectCode ?? `PRJ-${String(project.id).padStart(4, '0')}`} / {project.title}
                    </DialogDescription>
                    <DialogTitle className="flex items-center gap-2 text-base">
                        <Coins className="h-5 w-5 text-brand-blue" />
                        実績の登録
                    </DialogTitle>
                </DialogHeader>

                <form id="budget-actual-form" onSubmit={submit} className="space-y-3" noValidate>
                    <div className="grid grid-cols-4 gap-2">
                        <StatCard label="確定予算" value={formatYen(budget)} />
                        <StatCard label="実績合計" value={formatYen(currentActual)} className="text-brand-blue" />
                        <StatCard
                            label="残額"
                            value={formatYen(budget - currentActual)}
                            className={budget - currentActual < 0 ? 'text-brand-red' : undefined}
                        />
                        <StatCard
                            label="消費率"
                            value={`${currentRate.toFixed(1)}%`}
                            className={consumptionTone(currentRate).text}
                        />
                    </div>

                    <div className="grid gap-3 border-t border-brand-border pt-3 sm:grid-cols-2">
                        <Field label="支出額（円）" htmlFor="budget-actual-amount" error={form.errors.amount}>
                            <input
                                id="budget-actual-amount"
                                value={form.data.amount}
                                onChange={(event) => form.setData('amount', formatAmountInput(event.target.value))}
                                className={inputClass(!!form.errors.amount, 'text-right font-mono font-semibold')}
                                inputMode="numeric"
                                autoComplete="off"
                                placeholder="0"
                                autoFocus
                            />
                        </Field>
                        <Field
                            label="計上日"
                            htmlFor="budget-actual-applied-on"
                            error={form.errors.applied_on}
                            hint={
                                project.approvedOn
                                    ? `${formatDate(project.approvedOn)}（承認日）から本日まで`
                                    : undefined
                            }
                        >
                            <input
                                id="budget-actual-applied-on"
                                type="date"
                                value={form.data.applied_on}
                                min={project.approvedOn ?? undefined}
                                max={today}
                                onChange={(event) => form.setData('applied_on', event.target.value)}
                                className={inputClass(!!form.errors.applied_on, 'font-mono')}
                            />
                        </Field>
                    </div>

                    <Field label="費目" error={form.errors.category}>
                        <div role="radiogroup" aria-label="費目" className="grid grid-cols-4 gap-2">
                            {categoryOptions.map((option) => {
                                const selected = form.data.category === option.value;
                                return (
                                    <button
                                        key={option.value}
                                        type="button"
                                        role="radio"
                                        aria-checked={selected}
                                        onClick={() => form.setData('category', option.value)}
                                        className={cn(
                                            'flex h-9 items-center justify-center gap-1.5 rounded-md border text-sm transition-colors focus:outline-none focus:ring-2 focus:ring-brand-blue/40',
                                            selected
                                                ? cn(CATEGORY_STYLE[option.value].chip, 'font-semibold ring-1 ring-current')
                                                : 'border-brand-border bg-white text-brand-dark hover:bg-gray-50',
                                        )}
                                    >
                                        {selected && <Check className="h-3.5 w-3.5" />}
                                        {option.label}
                                    </button>
                                );
                            })}
                        </div>
                    </Field>

                    <Field
                        label="摘要"
                        htmlFor="budget-actual-description"
                        error={form.errors.description}
                        hint={`${form.data.description.length} / ${DESCRIPTION_MAX} 文字`}
                    >
                        <input
                            id="budget-actual-description"
                            value={form.data.description}
                            maxLength={DESCRIPTION_MAX}
                            onChange={(event) => form.setData('description', event.target.value)}
                            className={inputClass(!!form.errors.description)}
                            placeholder="例：開発委託（11月分）"
                            autoComplete="off"
                        />
                    </Field>

                    <div className="rounded-lg border border-blue-200 bg-gradient-to-br from-blue-50 to-sky-50 px-4 py-3">
                        <p className="mb-2 text-xs font-semibold text-brand-muted">登録後の状態</p>
                        <div className="grid grid-cols-3 gap-3 text-sm">
                            <Change label="実績合計" before={formatYen(currentActual)} after={formatYen(nextActual)} />
                            <Change
                                label="残額"
                                before={formatYen(budget - currentActual)}
                                after={formatYen(budget - nextActual)}
                                afterClassName={budget - nextActual < 0 ? 'text-brand-red' : undefined}
                            />
                            <Change
                                label="消費率"
                                before={`${currentRate.toFixed(1)}%`}
                                after={`${nextRate.toFixed(1)}%`}
                                afterClassName={consumptionTone(nextRate).text}
                            />
                        </div>
                        <div className="mt-2 space-y-1">
                            <RateBar label="変更前" rate={currentRate} />
                            <RateBar label="変更後" rate={nextRate} strong />
                        </div>
                        {overLimit && (
                            <p className="mt-2 text-xs font-semibold text-brand-red">
                                登録後の実績合計が、確定予算の2倍（{formatYen(limit)}）を超えます。金額を確認してください。
                            </p>
                        )}
                    </div>
                </form>

                <DialogFooter>
                    <Button type="button" variant="secondary" onClick={onClose}>
                        キャンセル
                    </Button>
                    <Button
                        type="submit"
                        form="budget-actual-form"
                        className="gap-1.5"
                        disabled={!ready || form.processing}
                    >
                        <Check className="h-4 w-4" />
                        登録
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

const inputClass = (hasError: boolean, extra?: string): string =>
    cn(
        'h-9 w-full rounded-md border px-3 text-sm text-brand-dark focus:outline-none focus:ring-2 focus:ring-brand-blue/40',
        hasError ? 'border-brand-red' : 'border-brand-border',
        extra,
    );

function Field({
    label,
    htmlFor,
    error,
    hint,
    children,
}: {
    label: string;
    htmlFor?: string;
    error?: string;
    hint?: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <div className="mb-1 flex items-baseline justify-between gap-2">
                <label htmlFor={htmlFor} className="text-xs font-semibold text-brand-dark">
                    {label} <span className="text-brand-red">*</span>
                </label>
                {hint && <span className="text-[11px] text-brand-muted">{hint}</span>}
            </div>
            {children}
            {error && <p className="mt-1 text-xs text-brand-red">{error}</p>}
        </div>
    );
}

function StatCard({ label, value, className }: { label: string; value: string; className?: string }) {
    return (
        <div className="rounded-lg border border-brand-border bg-white px-3 py-2">
            <p className="text-[11px] font-semibold text-brand-muted">{label}</p>
            <p className={cn('mt-0.5 font-mono text-sm font-bold text-brand-dark', className)}>{value}</p>
        </div>
    );
}

function Change({
    label,
    before,
    after,
    afterClassName,
}: {
    label: string;
    before: string;
    after: string;
    afterClassName?: string;
}) {
    return (
        <div>
            <p className="text-[11px] text-brand-muted">{label}</p>
            <p className="mt-0.5 flex flex-wrap items-center gap-1 font-mono">
                <span className="text-brand-muted">{before}</span>
                <ArrowRight className="h-3 w-3 text-brand-muted" />
                <span className={cn('font-bold text-brand-dark', afterClassName)}>{after}</span>
            </p>
        </div>
    );
}

function RateBar({ label, rate, strong = false }: { label: string; rate: number; strong?: boolean }) {
    return (
        <div className="flex items-center gap-2 text-[11px]">
            <span className={cn('w-10 shrink-0 text-brand-muted', strong && 'font-semibold text-brand-dark')}>
                {label}
            </span>
            <div className="h-2 flex-1 overflow-hidden rounded-full bg-white/80">
                <div
                    className={cn('h-full rounded-full', consumptionTone(rate).bar)}
                    style={{ width: `${Math.min(rate, 100)}%` }}
                />
            </div>
            <span className="w-12 shrink-0 text-right font-mono text-brand-muted">{rate.toFixed(1)}%</span>
        </div>
    );
}
