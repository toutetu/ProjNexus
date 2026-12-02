import { BarChart3 } from 'lucide-react';

import EmptyState from '@/Components/EmptyState';

// 集計対象の承認済み案件がないとき、グラフの代わりに表示する（グラフと同じ高さにそろえる）
export default function ChartEmptyState() {
    return (
        <div className="flex h-[264px] items-center">
            <div className="w-full">
                <EmptyState icon={BarChart3} title="集計対象の承認済み案件がありません" />
            </div>
        </div>
    );
}
