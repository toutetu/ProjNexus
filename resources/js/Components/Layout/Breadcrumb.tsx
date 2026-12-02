import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Fragment, useLayoutEffect, useRef, useState } from 'react';

import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

interface BreadcrumbProps {
    items: BreadcrumbItem[];
    /** 最後の項目を、ページ名（見出し）として強調する */
    titleLast?: boolean;
    /**
     * ページ名が長いときに、ページ名（最後の項目）を優先して表示する（`titleLast` とあわせて指定する）。
     * 入りきらない場合は、途中の項目を先頭から1項目ずつ非表示にし、それでも入りきらない場合に、ページ名を省略記号で省略する。
     * 途中の項目は、項目の途中では切らない。
     */
    truncateLast?: boolean;
    /**
     * 測り直しの合図（`truncateLast` のときだけ使う）。値が変わったら、すべての項目を表示した状態から調べ直す。
     * 表示領域や周りの要素の大きさが変わったときに、親が値を変える。
     */
    remeasureKey?: number;
}

/**
 * ページ名が省略されているか（入りきらない分が隠れているか）を調べる。
 * `scrollWidth` と `clientWidth` は整数に丸められ、1px 未満のはみ出しを見落とすため、
 * 文字列の幅（`Range` で測る。省略中でも全文の幅が返る）と、枠の幅を小数のまま比べる。
 * 丸めの誤差で省略と判定しないように、差が 0.5px 以下なら省略とみなさない。
 */
function isHeadingTruncated(heading: HTMLElement): boolean {
    const range = document.createRange();
    range.selectNodeContents(heading);
    const textWidth = range.getBoundingClientRect().width;
    range.detach();
    return textWidth - heading.getBoundingClientRect().width > 0.5;
}

export default function Breadcrumb({
    items,
    titleLast = false,
    truncateLast = false,
    remeasureKey = 0,
}: BreadcrumbProps) {
    const truncating = titleLast && truncateLast;
    // 先頭から非表示にする途中の項目の数（ページ名を優先して表示するときだけ使う）
    const [hiddenCount, setHiddenCount] = useState(0);
    const headingRef = useRef<HTMLHeadingElement>(null);
    // 前回測ったときの項目と合図。変わっていたら、すべての項目を表示した状態から調べ直す
    const measuredKeyRef = useRef<string | null>(null);
    const labelsKey = JSON.stringify(items.map((item) => item.label));
    const middleCount = Math.max(items.length - 1, 0);
    const hidden = truncating ? hiddenCount : 0;

    // 描画の直後に、ページ名が省略されていれば、途中の項目を1つ増やして非表示にし、描画し直す。
    // useLayoutEffect の中の更新は同期で処理されるため、画面に表示される前に収束する。
    // 測り直しの初期化と判定を1つの effect にまとめるのは、別々の effect にすると、
    // 初期化した結果が描画される前に、同じコミットの中で古い DOM をもとに判定してしまうため。
    useLayoutEffect(() => {
        if (!truncating) return;

        const measureKey = JSON.stringify([labelsKey, remeasureKey]);
        if (measuredKeyRef.current !== measureKey) {
            measuredKeyRef.current = measureKey;
            if (hiddenCount !== 0) {
                // 次の描画で、この effect がもう一度動き、すべての項目を表示した状態から調べ直す
                setHiddenCount(0);
                return;
            }
        }

        const heading = headingRef.current;
        if (heading && hiddenCount < middleCount && isHeadingTruncated(heading)) {
            setHiddenCount(hiddenCount + 1);
        }
    }, [truncating, labelsKey, remeasureKey, hiddenCount, middleCount]);

    if (items.length === 0) return null;

    return (
        <nav
            aria-label="パンくずリスト"
            className={cn(
                'flex items-center gap-2 text-sm text-brand-muted',
                titleLast && (truncating ? 'min-w-0' : 'shrink-0'),
            )}
        >
            {items.map((item, index) => {
                const isLast = index === items.length - 1;
                // 非表示にした途中の項目は、区切りの記号とあわせて描画しない（読み上げ、キーボード操作の対象にもしない）
                if (!isLast && index < hidden) return null;
                const Icon = item.icon;
                const content = (
                    <span
                        className={cn(
                            'flex items-center gap-1',
                            truncating && (isLast ? 'min-w-0' : 'shrink-0 whitespace-nowrap'),
                        )}
                    >
                        {Icon && <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />}
                        {isLast && titleLast ? (
                            <h1
                                ref={headingRef}
                                className={cn('text-base font-bold text-brand-dark', truncating && 'truncate')}
                                title={truncating ? item.label : undefined}
                            >
                                {item.label}
                            </h1>
                        ) : (
                            <span
                                className={
                                    isLast
                                        ? 'font-medium text-brand-dark'
                                        : 'text-brand-muted'
                                }
                            >
                                {item.label}
                            </span>
                        )}
                    </span>
                );

                return (
                    <Fragment key={`${item.label}-${index}`}>
                        {item.href && !isLast ? (
                            <Link
                                href={item.href}
                                className={cn('transition-colors hover:text-brand-dark', truncating && 'shrink-0')}
                            >
                                {content}
                            </Link>
                        ) : (
                            content
                        )}
                        {!isLast && (
                            <ChevronRight
                                className="h-3.5 w-3.5 shrink-0 text-brand-muted"
                                aria-hidden="true"
                            />
                        )}
                    </Fragment>
                );
            })}
        </nav>
    );
}
