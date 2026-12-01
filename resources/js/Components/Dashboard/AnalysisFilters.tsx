import { useEffect, useState } from 'react';

export interface FilterOption {
    value: string;
    label: string;
}

const SELECT_CLASS =
    'min-w-[160px] rounded-md border border-brand-border bg-white px-3 py-2 pr-9 text-sm text-brand-dark focus:outline-none focus:ring-2 focus:ring-brand-blue/40';
const MONTH_CLASS =
    'rounded-md border border-brand-border bg-white px-3 py-1.5 text-sm text-brand-dark focus:outline-none focus:ring-2 focus:ring-brand-blue/40';

interface FilterSelectProps {
    /** 条件の名前（選択肢の前に「集計期間：」の形で付ける） */
    label: string;
    value: string;
    options: FilterOption[];
    /** 先頭に置く「すべて」の選択肢の表示（値は空） */
    allLabel?: string;
    onChange: (value: string) => void;
}

export function FilterSelect({ label, value, options, allLabel, onChange }: FilterSelectProps) {
    return (
        <select
            aria-label={label}
            value={value}
            onChange={(event) => onChange(event.currentTarget.value)}
            className={SELECT_CLASS}
        >
            {allLabel !== undefined && (
                <option value="">
                    {label}：{allLabel}
                </option>
            )}
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {label}：{option.label}
                </option>
            ))}
        </select>
    );
}

export interface PeriodValue {
    period: string;
    from?: string;
    to?: string;
}

interface PeriodFilterProps {
    label: string;
    preset: string;
    /** 現在の集計期間の開始月と終了月（YYYY-MM。全期間の開始は null） */
    from: string | null;
    to: string;
    options: FilterOption[];
    /** 選べる最後の月（今月） */
    maxMonth: string;
    error?: string;
    onChange: (value: PeriodValue) => void;
}

const monthsBefore = (month: string, count: number): string => {
    const [year, mon] = month.split('-').map(Number);
    const date = new Date(year, mon - 1 - count, 1);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
};

/** 集計期間の選択。「期間指定」では、開始月と終了月を入力する */
export function PeriodFilter({ label, preset, from, to, options, maxMonth, error, onChange }: PeriodFilterProps) {
    const [customFrom, setCustomFrom] = useState(from ?? monthsBefore(to, 11));
    const [customTo, setCustomTo] = useState(to);

    useEffect(() => {
        setCustomFrom(from ?? monthsBefore(to, 11));
        setCustomTo(to);
    }, [from, to]);

    const applyCustom = (nextFrom: string, nextTo: string) => {
        if (!nextFrom || !nextTo || nextFrom > nextTo) return;
        onChange({ period: 'custom', from: nextFrom, to: nextTo });
    };

    return (
        <div className="flex flex-wrap items-center gap-2">
            <FilterSelect
                label={label}
                value={preset}
                options={options}
                onChange={(value) => (value === 'custom' ? applyCustom(customFrom, customTo) : onChange({ period: value }))}
            />
            {preset === 'custom' && (
                <span className="flex items-center gap-1.5">
                    <input
                        type="month"
                        aria-label="開始月"
                        value={customFrom}
                        max={maxMonth}
                        onChange={(event) => {
                            const value = event.currentTarget.value;
                            setCustomFrom(value);
                            applyCustom(value, customTo);
                        }}
                        className={MONTH_CLASS}
                    />
                    <span className="text-sm text-brand-muted">〜</span>
                    <input
                        type="month"
                        aria-label="終了月"
                        value={customTo}
                        max={maxMonth}
                        onChange={(event) => {
                            const value = event.currentTarget.value;
                            setCustomTo(value);
                            applyCustom(customFrom, value);
                        }}
                        className={MONTH_CLASS}
                    />
                </span>
            )}
            {error && <p className="w-full text-xs text-brand-red">{error}</p>}
        </div>
    );
}
