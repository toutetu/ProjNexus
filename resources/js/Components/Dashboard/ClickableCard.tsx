import { router } from '@inertiajs/react';
import type { MouseEvent, PropsWithChildren } from 'react';

import { cn } from '@/lib/utils';

interface ClickableCardProps {
    /** カードをクリックしたときの移動先 */
    href: string;
    className?: string;
}

// カードの中のリンク、ボタン、プルダウン、グラフの棒の操作は、カードの移動より優先する
const INTERACTIVE_SELECTOR = 'a, button, select, input, label, textarea, [data-card-ignore]';

/**
 * どこをクリックしても移動するカード。マウス操作のためのもので、
 * キーボード操作と読み上げでは、カードの中に置く「詳細 →」のリンクで移動する。
 */
export default function ClickableCard({ href, className, children }: PropsWithChildren<ClickableCardProps>) {
    const handleClick = (event: MouseEvent<HTMLDivElement>) => {
        if (event.defaultPrevented || event.button !== 0) return;
        const target = event.target as Element | null;
        if (target?.closest(INTERACTIVE_SELECTOR)) return;
        if (window.getSelection()?.toString()) return;
        router.visit(href);
    };

    return (
        <div
            onClick={handleClick}
            className={cn(
                'relative cursor-pointer rounded-lg border border-brand-border bg-white p-5 shadow-sm transition-all duration-150 hover:-translate-y-0.5 hover:shadow-md',
                className,
            )}
        >
            {children}
        </div>
    );
}
