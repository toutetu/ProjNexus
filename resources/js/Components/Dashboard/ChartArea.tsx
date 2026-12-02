import type { CSSProperties, PropsWithChildren } from 'react';

import { cn } from '@/lib/utils';

interface ChartAreaProps {
    /** 親（縦に並べる flex）の残りの高さいっぱいに広げる。false のときは heightClass の固定の高さにする */
    fill?: boolean;
    /** 固定の高さ（fill でないとき） */
    heightClass?: string;
    className?: string;
    style?: CSSProperties;
}

/**
 * グラフを描く領域。
 *
 * fill のときは、中身を絶対配置にする。グラフの部品は領域の大きさに合わせて描き直すため、
 * 領域の高さがグラフの大きさで押し広げられないようにしておく。高さの下限は 236px（className で変えられる）。
 */
export default function ChartArea({
    fill = false,
    heightClass = 'h-[236px]',
    className,
    style,
    children,
}: PropsWithChildren<ChartAreaProps>) {
    if (!fill) {
        return (
            <div className={cn(heightClass, className)} style={style}>
                {children}
            </div>
        );
    }

    return (
        <div className={cn('relative min-h-[236px] flex-1', className)} style={style}>
            <div className="absolute inset-0">{children}</div>
        </div>
    );
}
