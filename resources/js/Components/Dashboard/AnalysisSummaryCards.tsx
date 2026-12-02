import { cn } from '@/lib/utils';

export interface SummaryItem {
    label: string;
    value: string;
    unit?: string;
    /** 予算超過などを赤で示す */
    danger?: boolean;
}

/** 分析ページの集計値（横1列に並べる。高さを抑えるため、項目名と値を1行に表示する） */
export default function AnalysisSummaryCards({ items }: { items: SummaryItem[] }) {
    return (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            {items.map((item) => (
                <div
                    key={item.label}
                    className="flex flex-wrap items-baseline justify-between gap-x-2 rounded-lg border border-brand-border bg-white px-4 py-2 shadow-sm"
                >
                    <p className="text-xs font-medium text-brand-muted">{item.label}</p>
                    <p
                        className={cn(
                            'font-mono text-xl font-bold tracking-tight',
                            item.danger ? 'text-brand-red' : 'text-brand-dark',
                        )}
                    >
                        {item.value}
                        {item.unit && <span className="ml-1 font-sans text-xs font-normal text-brand-muted">{item.unit}</span>}
                    </p>
                </div>
            ))}
        </div>
    );
}
