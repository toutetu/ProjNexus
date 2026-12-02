import { cn } from '@/lib/utils';

export interface SummaryItem {
    label: string;
    value: string;
    unit?: string;
    /** 予算超過などを赤で示す */
    danger?: boolean;
}

/** 分析ページの集計カード（4つ並べる） */
export default function AnalysisSummaryCards({ items }: { items: SummaryItem[] }) {
    return (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            {items.map((item) => (
                <div key={item.label} className="rounded-lg border border-brand-border bg-white p-4 shadow-sm">
                    <p className="text-xs font-medium text-brand-muted">{item.label}</p>
                    <p
                        className={cn(
                            'mt-1 font-mono text-2xl font-bold tracking-tight',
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
