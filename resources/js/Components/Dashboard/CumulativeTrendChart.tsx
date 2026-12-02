import type { ReactElement } from 'react';
import {
    CartesianGrid,
    ComposedChart,
    Line,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import BudgetTooltipContent from './BudgetTooltipContent';
import ChartArea from './ChartArea';
import { BUDGET_COLORS, formatMonthShort, monthTickStep } from './budgetChartStyle';

export interface CumulativeTrendPoint {
    month: string;
    budget: number;
    actual: number;
}

interface CumulativeTrendChartProps {
    /** 各月末時点の累計予算と累計実績（円） */
    data: CumulativeTrendPoint[];
    /** 最後の月が今月（集計中）のとき true。最後の区間を点線にする */
    lastIsCurrent?: boolean;
    /** 横軸の月の表示（既定は「4月」） */
    formatMonth?: (month: string | undefined) => string;
    heightClass?: string;
    /** 親の残りの高さいっぱいに広げる（1画面に収めるページ） */
    fill?: boolean;
}

interface ChartRow {
    x: number;
    point: CumulativeTrendPoint;
    budgetSolid: number | null;
    budgetDashed: number | null;
    actualSolid: number | null;
    actualDashed: number | null;
}

const toMan = (yen: number): number => yen / 10000;

// 最後の1か月（集計中）だけ点線にするため、実線と点線を別の系列に分ける
function buildRows(data: CumulativeTrendPoint[], lastIsCurrent: boolean): ChartRow[] {
    const dashedFrom = lastIsCurrent ? data.length - 2 : data.length;
    return data.map((point, x) => {
        const budget = toMan(point.budget);
        const actual = toMan(point.actual);
        return {
            x,
            point,
            budgetSolid: x <= dashedFrom ? budget : null,
            budgetDashed: x >= dashedFrom ? budget : null,
            actualSolid: x <= dashedFrom ? actual : null,
            actualDashed: x >= dashedFrom ? actual : null,
        };
    });
}

export function CumulativeTrendLegend() {
    return (
        <div className="mb-2 flex flex-wrap gap-3 text-xs text-brand-muted">
            <span className="flex items-center gap-1">
                <svg width="22" height="10" aria-hidden="true">
                    <line x1="0" y1="5" x2="22" y2="5" stroke={BUDGET_COLORS.budget} strokeWidth="2.5" />
                </svg>
                予算
            </span>
            <span className="flex items-center gap-1">
                <svg width="22" height="10" aria-hidden="true">
                    <line x1="0" y1="5" x2="22" y2="5" stroke={BUDGET_COLORS.actual} strokeWidth="2.5" />
                    <circle cx="11" cy="5" r="3.5" fill="#FFFFFF" stroke={BUDGET_COLORS.actualDot} strokeWidth="1.5" />
                </svg>
                実績
            </span>
            <span className="flex items-center gap-1">
                <svg width="10" height="10" aria-hidden="true">
                    <circle cx="5" cy="5" r="4" fill={BUDGET_COLORS.actualDot} />
                </svg>
                予算超過
            </span>
        </div>
    );
}

/** 累計予算と累計実績の折れ線グラフ（凡例を含む）。累計実績が累計予算を上回る月は、実績の点を赤く塗る */
export default function CumulativeTrendChart({
    data,
    lastIsCurrent = true,
    formatMonth = formatMonthShort,
    heightClass = 'h-[236px]',
    fill = false,
}: CumulativeTrendChartProps) {
    const rows = buildRows(data, lastIsCurrent);
    const lastIndex = data.length - 1;
    // 月の数が多いときは、横軸の目盛りを間引く。最後の月（今月）は必ず表示する
    const tickStep = monthTickStep(data.length);
    const ticks = data.map((_, index) => index).filter((index) => (lastIndex - index) % tickStep === 0);

    const renderActualDot =
        (dashed: boolean) =>
        (props: { cx?: number; cy?: number; payload?: ChartRow }): ReactElement => {
            const { cx, cy, payload } = props;
            const key = `${dashed ? 'dashed' : 'solid'}-${payload?.x}`;
            const visible =
                payload && (dashed ? payload.x === lastIndex : !lastIsCurrent || payload.x < lastIndex);
            if (!visible || !payload || cx == null || cy == null) return <g key={key} />;
            return (
                <circle
                    key={key}
                    cx={cx}
                    cy={cy}
                    r={4}
                    fill={payload.point.actual > payload.point.budget ? BUDGET_COLORS.actualDot : '#FFFFFF'}
                    stroke={BUDGET_COLORS.actualDot}
                    strokeWidth={1.5}
                />
            );
        };

    return (
        <>
            <CumulativeTrendLegend />
            <ChartArea fill={fill} heightClass={heightClass}>
                <ResponsiveContainer width="100%" height="100%">
                    <ComposedChart data={rows}>
                        <CartesianGrid stroke="#DEE2E6" vertical={false} />
                        <XAxis
                            dataKey="x"
                            type="number"
                            domain={[0, lastIndex]}
                            ticks={ticks}
                            tickFormatter={(value: number) => formatMonth(data[value]?.month)}
                            interval={0}
                            padding={{ left: 12, right: 12 }}
                            tick={{ fill: '#6C757D', fontSize: 11 }}
                        />
                        <YAxis
                            width={48}
                            domain={[0, 'auto']}
                            allowDecimals={false}
                            tickFormatter={(value: number) => value.toLocaleString('ja-JP')}
                            tick={{ fill: '#6C757D', fontSize: 12 }}
                        />
                        <Tooltip
                            content={({ active, payload }) => {
                                if (!active || !payload || payload.length === 0) return null;
                                const point = (payload[0]?.payload as ChartRow | undefined)?.point;
                                if (!point) return null;
                                return <BudgetTooltipContent title={point.month} budget={point.budget} actual={point.actual} />;
                            }}
                        />
                        <Line dataKey="budgetSolid" stroke={BUDGET_COLORS.budget} strokeWidth={2.5} dot={false} activeDot={false} isAnimationActive={false} />
                        <Line dataKey="budgetDashed" stroke={BUDGET_COLORS.budget} strokeWidth={2.5} strokeDasharray="5 4" dot={false} activeDot={false} isAnimationActive={false} />
                        <Line dataKey="actualSolid" stroke={BUDGET_COLORS.actual} strokeWidth={2.5} dot={renderActualDot(false)} activeDot={false} isAnimationActive={false} />
                        <Line dataKey="actualDashed" stroke={BUDGET_COLORS.actual} strokeWidth={2.5} strokeDasharray="5 4" dot={renderActualDot(true)} activeDot={false} isAnimationActive={false} />
                    </ComposedChart>
                </ResponsiveContainer>
            </ChartArea>
        </>
    );
}
