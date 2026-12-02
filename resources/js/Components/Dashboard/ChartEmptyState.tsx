import { BarChart3 } from 'lucide-react';

import EmptyState from '@/Components/EmptyState';
import { cn } from '@/lib/utils';

// 集計対象の承認済み案件がないとき、グラフの代わりに表示する（グラフと同じ高さにそろえる）。
// fill のときは、親の残りの高さいっぱいに広げる
export default function ChartEmptyState({ fill = false }: { fill?: boolean }) {
    return (
        <div className={cn('flex items-center', fill ? 'min-h-[264px] flex-1' : 'h-[264px]')}>
            <div className="w-full">
                <EmptyState icon={BarChart3} title="集計対象の承認済み案件がありません" />
            </div>
        </div>
    );
}
