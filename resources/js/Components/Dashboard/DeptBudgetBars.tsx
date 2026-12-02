import type { MouseEvent } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Rectangle,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import BudgetTooltipContent from './BudgetTooltipContent';
import ChartArea from './ChartArea';
import { BUDGET_COLORS, formatManYen } from './budgetChartStyle';

export interface DeptBudgetBarItem {
    id?: number;
    name: string;
    budget: number;
    actual: number;
    /** 部門管理者の自部門（名称に「（自部門）」を付ける） */
    isOwn?: boolean;
    /** 案件別の内訳を表示できる部門（棒をクリックできる） */
    drillable?: boolean;
}

interface DeptBudgetBarsProps {
    data: DeptBudgetBarItem[];
    /** 案件別の内訳を表示できる部門の棒をクリックしたとき */
    onSelect?: (item: DeptBudgetBarItem) => void;
    heightClass?: string;
    /** 親の残りの高さいっぱいに広げる（1画面に収めるページ） */
    fill?: boolean;
}

interface ChartItem extends DeptBudgetBarItem {
    label: string;
}

interface BarShapeProps {
    x?: number;
    y?: number;
    width?: number;
    height?: number;
    fill?: string;
    payload?: ChartItem;
}

const BAR_GAP = 4;

// 棒の幅を固定して、予算と実績の棒を隣り合わせに並べる（横線の位置は、棒が隣り合う前提で計算している）
const BAR_SIZE = 24;

// 予算の棒の頂点から実績の棒の上まで横線を引き、同じ部門の予算と実績の高さを比べやすくする。
// 実績の棒より前面に出すため、実績の棒の描画で線も描く（縦軸は 0 始まりなので高さの比で予算の位置を出す）
function ActualBarWithCap({ x = 0, y = 0, width = 0, height = 0, fill, payload }: BarShapeProps) {
    const baseline = y + height;
    const budgetY =
        payload && payload.actual > 0 ? baseline - (height * payload.budget) / payload.actual : null;
    return (
        <g>
            <Rectangle x={x} y={y} width={width} height={height} radius={[4, 4, 0, 0]} fill={fill} />
            {budgetY !== null && (
                <line
                    x1={x - BAR_GAP - width}
                    y1={budgetY}
                    x2={x + width + 4}
                    y2={budgetY}
                    stroke={BUDGET_COLORS.capLine}
                    strokeWidth={1.5}
                    strokeDasharray="4 3"
                />
            )}
        </g>
    );
}

export function DeptBudgetLegend() {
    return (
        <div className="mb-2 flex flex-wrap gap-3 text-xs text-brand-muted">
            <span className="flex items-center gap-1">
                <span className="h-2.5 w-2.5 rounded-sm" style={{ background: BUDGET_COLORS.budget }} />
                予算
            </span>
            <span className="flex items-center gap-1">
                <span className="h-2.5 w-2.5 rounded-sm" style={{ background: BUDGET_COLORS.actual }} />
                実績
            </span>
            <span className="flex items-center gap-1">
                <span className="h-2.5 w-2.5 rounded-sm" style={{ background: BUDGET_COLORS.over }} />
                予算超過
            </span>
        </div>
    );
}

/** 部門別の予算と実績の縦棒グラフ（凡例を含む） */
export default function DeptBudgetBars({ data, onSelect, heightClass = 'h-[236px]', fill = false }: DeptBudgetBarsProps) {
    const items: ChartItem[] = data.map((item) => ({
        ...item,
        label: item.isOwn ? `${item.name}（自部門）` : item.name,
    }));

    const isClickable = (item?: ChartItem): boolean => Boolean(onSelect && item?.drillable);
    const clickProps = (item?: ChartItem) =>
        isClickable(item)
            ? {
                  onClick: (event: MouseEvent<SVGGElement>) => {
                      event.stopPropagation();
                      if (item) onSelect?.(item);
                  },
                  style: { cursor: 'pointer' },
                  'data-card-ignore': true,
              }
            : {};

    return (
        <>
            <DeptBudgetLegend />
            <ChartArea fill={fill} heightClass={heightClass}>
                <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={items} barGap={BAR_GAP}>
                        <CartesianGrid stroke="#DEE2E6" strokeDasharray="3 3" vertical={false} />
                        <XAxis dataKey="label" interval={0} tick={{ fill: '#6C757D', fontSize: 11 }} />
                        <YAxis
                            width={40}
                            tickFormatter={(value: number) => formatManYen(value)}
                            tick={{ fill: '#6C757D', fontSize: 12 }}
                        />
                        <Tooltip
                            cursor={{ fill: '#F8F9FA' }}
                            content={({ active, payload }) => {
                                if (!active || !payload || payload.length === 0) return null;
                                const item = payload[0]?.payload as ChartItem | undefined;
                                if (!item) return null;
                                return <BudgetTooltipContent title={item.label} budget={item.budget} actual={item.actual} />;
                            }}
                        />
                        <Bar
                            dataKey="budget"
                            fill={BUDGET_COLORS.budget}
                            barSize={BAR_SIZE}
                            shape={(props: BarShapeProps) => (
                                <g {...clickProps(props.payload)}>
                                    <Rectangle
                                        x={props.x}
                                        y={props.y}
                                        width={props.width}
                                        height={props.height}
                                        radius={[4, 4, 0, 0]}
                                        fill={props.fill}
                                    />
                                </g>
                            )}
                        />
                        <Bar
                            dataKey="actual"
                            barSize={BAR_SIZE}
                            shape={(props: BarShapeProps) => (
                                <g {...clickProps(props.payload)}>
                                    <ActualBarWithCap {...props} />
                                </g>
                            )}
                        >
                            {items.map((item) => (
                                <Cell
                                    key={item.label}
                                    fill={item.actual > item.budget ? BUDGET_COLORS.over : BUDGET_COLORS.actual}
                                />
                            ))}
                        </Bar>
                    </BarChart>
                </ResponsiveContainer>
            </ChartArea>
        </>
    );
}
