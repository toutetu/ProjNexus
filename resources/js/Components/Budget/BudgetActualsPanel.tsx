import { usePage } from '@inertiajs/react';
import { CheckCircle2, Plus, Undo2 } from 'lucide-react';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';

import BudgetActualReverseDialog from '@/Components/Modals/BudgetActualReverseDialog';
import { Button } from '@/Components/ui/button';
import {
    CATEGORY_STYLE,
    categoryLabel,
    consumptionRate,
    consumptionTone,
    formatDate,
    formatSignedAmount,
    formatYen,
    type BudgetActualCategory,
    type BudgetActualEntry,
    type BudgetCategoryOption,
    type BudgetProjectSummary,
} from '@/lib/budgetActuals';
import { cn } from '@/lib/utils';
import type { PageProps } from '@/types';

/**
 * 案件詳細の予算タブ。予算情報、費目別の内訳、実績明細の表（設計 07-actual-entries.md の 7.1）。
 */
interface BudgetActualsPanelProps {
    project: BudgetProjectSummary;
    entries: BudgetActualEntry[];
    categoryOptions: BudgetCategoryOption[];
    canUpdateBudget: boolean;
    onRegister: () => void;
}

type CategoryFilter = BudgetActualCategory | 'none' | 'all';

/** 表を画面の高さに合わせる条件（tailwind.config.js の `fit` と同じ） */
const FIT_MEDIA = '(min-width: 1024px) and (min-height: 660px)';

/** 表の枠より下にある余白（カードの余白と枠線、タブの内側の余白、タブの枠線） */
const TABLE_BOTTOM_GAP = 12 + 1 + 16 + 1;

/** 表の枠の高さの下限 */
const TABLE_MIN_HEIGHT = 160;

export default function BudgetActualsPanel({
    project,
    entries,
    categoryOptions,
    canUpdateBudget,
    onRegister,
}: BudgetActualsPanelProps) {
    const { flash } = usePage<PageProps>().props;
    const [filter, setFilter] = useState<CategoryFilter>('all');
    const [reversing, setReversing] = useState<BudgetActualEntry | null>(null);

    // 登録・取消の結果だけを表示する。タブを開く前に別の操作で出たメッセージは表示しない。
    const initialFlash = useRef(flash);
    const [notice, setNotice] = useState<string | null>(null);
    useEffect(() => {
        if (flash === initialFlash.current) return;
        setNotice(flash?.success ?? null);
    }, [flash]);

    const budget = project.budgetAmount ?? 0;
    const actual = project.actualAmount ?? 0;
    const rate = consumptionRate(actual, budget);
    const tone = consumptionTone(rate);

    const breakdown = useMemo(() => {
        const totals = new Map<BudgetActualCategory | 'none', number>();
        for (const entry of entries) {
            const key = entry.category ?? 'none';
            totals.set(key, (totals.get(key) ?? 0) + entry.amount);
        }
        const rows: Array<{ key: BudgetActualCategory | 'none'; label: string; amount: number }> =
            categoryOptions.map((option) => ({
                key: option.value,
                label: option.label,
                amount: totals.get(option.value) ?? 0,
            }));
        const uncategorized = totals.get('none') ?? 0;
        if (Math.abs(uncategorized) >= 1) {
            rows.push({ key: 'none', label: categoryLabel(null, categoryOptions), amount: uncategorized });
        }
        return rows;
    }, [entries, categoryOptions]);

    const hasUncategorized = breakdown.some((row) => row.key === 'none');
    const visibleEntries = useMemo(
        () =>
            filter === 'all'
                ? entries
                : entries.filter((entry) => (entry.category ?? 'none') === filter),
        [entries, filter],
    );
    const visibleTotal = visibleEntries.reduce((sum, entry) => sum + entry.amount, 0);

    const tableWrapRef = useRef<HTMLDivElement>(null);
    const tableMaxHeight = useFitHeight(tableWrapRef, [entries.length]);

    return (
        <div className="p-4">
            <div className="grid gap-3 lg:grid-cols-[264px_minmax(0,1fr)] lg:items-start">
                <div className="space-y-3">
                    <section className="rounded-lg border border-brand-border bg-white p-3">
                        <h2 className="text-xs font-semibold text-brand-muted">予算情報</h2>
                        <dl className="mt-2 space-y-1 text-sm">
                            <SummaryRow label="確定予算" value={formatYen(project.budgetAmount)} />
                            <SummaryRow label="実績合計" value={formatYen(actual)} strong />
                            <SummaryRow
                                label="残額"
                                value={formatYen(budget - actual)}
                                valueClassName={budget - actual < 0 ? 'text-brand-red' : undefined}
                            />
                        </dl>
                        <div className="mt-3">
                            <div className="mb-1 flex items-center justify-between text-xs">
                                <span className="text-brand-muted">消費率</span>
                                <span className={cn('font-mono font-semibold', tone.text)}>{rate.toFixed(1)}%</span>
                            </div>
                            <div className="h-2 overflow-hidden rounded-full bg-[#E9ECEF]">
                                <div className={cn('h-full', tone.bar)} style={{ width: `${Math.min(rate, 100)}%` }} />
                            </div>
                        </div>
                        {canUpdateBudget && (
                            <Button type="button" size="sm" className="mt-3 w-full gap-1.5" onClick={onRegister}>
                                <Plus className="h-4 w-4" />
                                実績を登録
                            </Button>
                        )}
                    </section>

                    <section className="rounded-lg border border-brand-border bg-white p-3">
                        <h2 className="text-xs font-semibold text-brand-muted">費目別の内訳</h2>
                        <ul className="mt-2 space-y-1.5">
                            {breakdown.map((row) => {
                                const share = actual > 0 ? Math.max(0, (row.amount / actual) * 100) : 0;
                                return (
                                    <li key={row.key} className="text-xs">
                                        <div className="flex items-center justify-between gap-2">
                                            <CategoryChip category={row.key} label={row.label} />
                                            <span className="font-mono tabular-nums text-brand-dark">
                                                {formatYen(row.amount)}
                                                <span className="ml-1.5 inline-block w-11 text-right text-brand-muted">
                                                    {share.toFixed(1)}%
                                                </span>
                                            </span>
                                        </div>
                                        <div className="mt-0.5 h-1 overflow-hidden rounded-full bg-[#E9ECEF]">
                                            <div
                                                className={cn('h-full', CATEGORY_STYLE[row.key].bar)}
                                                style={{ width: `${Math.min(share, 100)}%` }}
                                            />
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                </div>

                <section className="flex min-w-0 flex-col rounded-lg border border-brand-border bg-white p-3">
                    <div className="mb-2 flex flex-wrap items-center gap-2 px-1">
                        <h2 className="text-sm font-semibold text-brand-dark">
                            実績明細
                            <span className="ml-2 text-xs font-normal text-brand-muted">
                                {visibleEntries.length}件・合計{' '}
                                <span className="font-mono tabular-nums">{formatYen(visibleTotal)}</span>
                            </span>
                        </h2>
                        {notice && (
                            <span
                                role="status"
                                className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-900"
                            >
                                <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" />
                                {notice}
                            </span>
                        )}
                        <select
                            aria-label="費目で絞り込み"
                            value={filter}
                            onChange={(event) => setFilter(event.target.value as CategoryFilter)}
                            className="ml-auto h-8 rounded-md border border-brand-border bg-white py-0 pl-2 pr-8 text-xs text-brand-dark focus:outline-none focus:ring-2 focus:ring-brand-blue/40"
                        >
                            <option value="all">費目：すべて</option>
                            {categoryOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                            {hasUncategorized && <option value="none">{categoryLabel(null, categoryOptions)}</option>}
                        </select>
                    </div>

                    <div
                        ref={tableWrapRef}
                        className="overflow-auto"
                        style={tableMaxHeight !== null ? { maxHeight: tableMaxHeight } : undefined}
                    >
                        <table className="w-full table-fixed border-collapse text-xs">
                            <colgroup>
                                <col className="w-[88px]" />
                                <col className="w-[96px]" />
                                <col />
                                <col className="w-[104px]" />
                                <col className="w-[64px]" />
                                <col className="w-[84px]" />
                                <col className="w-[76px]" />
                            </colgroup>
                            <thead className="sticky top-0 z-[1] bg-white">
                                <tr className="border-b border-brand-border text-left text-[11px] font-semibold text-brand-muted">
                                    <th className="px-2 py-1.5">計上日</th>
                                    <th className="px-2 py-1.5">費目</th>
                                    <th className="px-2 py-1.5">摘要</th>
                                    <th className="px-2 py-1.5 text-right">金額</th>
                                    <th className="px-2 py-1.5">発生元</th>
                                    <th className="px-2 py-1.5">登録者</th>
                                    <th className="px-2 py-1.5 text-center">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                {visibleEntries.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="px-2 py-8 text-center text-sm text-brand-muted">
                                            {entries.length === 0
                                                ? '実績はまだ登録されていません'
                                                : 'この費目の明細はありません'}
                                        </td>
                                    </tr>
                                )}
                                {visibleEntries.map((entry) => (
                                    <EntryRow
                                        key={entry.id}
                                        entry={entry}
                                        categoryOptions={categoryOptions}
                                        onReverse={() => setReversing(entry)}
                                    />
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <BudgetActualReverseDialog
                projectId={project.id}
                entry={reversing}
                categoryOptions={categoryOptions}
                onClose={() => setReversing(null)}
            />
        </div>
    );
}

function EntryRow({
    entry,
    categoryOptions,
    onReverse,
}: {
    entry: BudgetActualEntry;
    categoryOptions: BudgetCategoryOption[];
    onReverse: () => void;
}) {
    const isReversal = entry.reversesId !== null;

    return (
        <tr
            className={cn(
                'border-b border-brand-border/70 last:border-b-0',
                entry.isReversed && 'text-brand-muted',
            )}
        >
            <td className="px-2 py-1.5 font-mono tabular-nums">{formatDate(entry.appliedOn)}</td>
            <td className="px-2 py-1.5">
                <CategoryChip
                    category={entry.category ?? 'none'}
                    label={categoryLabel(entry.category, categoryOptions)}
                    muted={entry.isReversed}
                />
            </td>
            <td className="truncate px-2 py-1.5" title={entry.description ?? undefined}>
                {entry.description ?? '—'}
            </td>
            <td
                className={cn(
                    'px-2 py-1.5 text-right font-mono tabular-nums',
                    isReversal ? 'text-brand-red' : !entry.isReversed && 'text-brand-dark',
                    entry.isReversed && 'line-through decoration-gray-400',
                )}
            >
                {formatSignedAmount(entry.amount)}
            </td>
            <td className="px-2 py-1.5 text-brand-muted">{entry.source === 'accounting' ? '会計連携' : '手入力'}</td>
            <td className="truncate px-2 py-1.5" title={entry.createdBy ?? undefined}>
                {entry.createdBy ?? '—'}
            </td>
            <td className="px-2 py-1 text-center">
                {entry.isReversed ? (
                    <span className="text-[11px] text-brand-muted">取消済み</span>
                ) : entry.canReverse ? (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-6 gap-1 px-2 text-[11px]"
                        onClick={onReverse}
                    >
                        <Undo2 className="h-3 w-3" />
                        取消
                    </Button>
                ) : null}
            </td>
        </tr>
    );
}

function CategoryChip({
    category,
    label,
    muted = false,
}: {
    category: BudgetActualCategory | 'none';
    label: string;
    muted?: boolean;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center whitespace-nowrap rounded-full border px-2 py-px text-[11px] font-medium',
                CATEGORY_STYLE[category].chip,
                muted && 'opacity-60',
            )}
        >
            {label}
        </span>
    );
}

function SummaryRow({
    label,
    value,
    strong = false,
    valueClassName,
}: {
    label: string;
    value: string;
    strong?: boolean;
    valueClassName?: string;
}) {
    return (
        <div className="flex items-baseline justify-between gap-2">
            <dt className="text-brand-muted">{label}</dt>
            <dd
                className={cn(
                    'font-mono tabular-nums text-brand-dark',
                    strong && 'font-semibold text-brand-blue',
                    valueClassName,
                )}
            >
                {value}
            </dd>
        </div>
    );
}

/**
 * 表示領域が十分に大きいとき、要素の上端から画面の下端までを、要素の高さの上限にする。
 * ページが縦にスクロールしないようにし、行が収まらない場合は要素の中だけをスクロールさせる。
 */
function useFitHeight(ref: React.RefObject<HTMLElement | null>, deps: unknown[]): number | null {
    const [height, setHeight] = useState<number | null>(null);

    useLayoutEffect(() => {
        const measure = () => {
            const element = ref.current;
            if (!element || !window.matchMedia(FIT_MEDIA).matches) {
                setHeight(null);
                return;
            }
            const container = element.closest<HTMLElement>('[data-scroll-container]');
            const bottom = container
                ? container.getBoundingClientRect().bottom - parseFloat(getComputedStyle(container).paddingBottom || '0')
                : window.innerHeight;
            const top = element.getBoundingClientRect().top + (container?.scrollTop ?? 0);
            const next = Math.max(TABLE_MIN_HEIGHT, Math.floor(bottom - top - TABLE_BOTTOM_GAP));
            setHeight((previous) => (previous !== null && Math.abs(previous - next) < 1 ? previous : next));
        };

        measure();
        window.addEventListener('resize', measure);
        return () => window.removeEventListener('resize', measure);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, deps);

    return height;
}
