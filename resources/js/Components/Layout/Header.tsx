import { Link, usePage } from '@inertiajs/react';
import { Bell, BookOpen, LogOut } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { flushSync } from 'react-dom';

import Breadcrumb from '@/Components/Layout/Breadcrumb';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem, PageProps } from '@/types';

interface HeaderProps {
    breadcrumb: BreadcrumbItem[];
    leftInset?: boolean;
    /** ページ名（パンくずがないページで表示する） */
    title?: string;
    /** ページ名に続けて表示する補足（対象、件数、集計期間など） */
    subtitle?: ReactNode;
    /** 右側のアイコンの左に表示する内容（最終更新、ページの主な操作など） */
    aside?: ReactNode;
    /** 見出しをこのバーに表示するページ。パンくずの最後の項目を、ページ名として強調する */
    titleMode?: boolean;
    /** ページ名が長いときに、ページ名を省略して、補足は省略しない（既定は、ページ名を省略せず、補足を省略する） */
    truncateTitle?: boolean;
}

export default function Header({
    breadcrumb,
    leftInset = false,
    title,
    subtitle,
    aside,
    titleMode = false,
    truncateTitle = false,
}: HeaderProps) {
    const unread = usePage<PageProps>().props.unreadNotificationCount ?? 0;
    const headerRef = useRef<HTMLElement>(null);
    // 補足は、文字列のとき p、要素のとき div で描画する。どちらにも付けられるように、両方の型を合わせて持つ
    const subtitleRef = useRef<HTMLParagraphElement & HTMLDivElement>(null);
    const asideGroupRef = useRef<HTMLDivElement>(null);
    // パンくずに、ページ名の幅を測り直させる合図（ページ名を省略するページだけで使う）
    const [remeasureKey, setRemeasureKey] = useState(0);
    // 補足の描き方（文字列は p、要素は div）が変わると、監視する要素も入れ替わるため、effect の依存に加える
    const subtitleKind = typeof subtitle === 'string' ? 'text' : subtitle ? 'element' : 'none';

    // ページ名に使える幅は、バーの幅と、補足・右側の大きさで決まる。これらの大きさが変わったときと、
    // Web フォントの読み込みが完了したとき（文字の幅が変わる）に、パンくずに測り直させる。
    // 監視する3つの要素は、パンくずの項目を表示・非表示にしても大きさが変わらない
    // （補足と右側は shrink-0 で縮まず、バーの幅は内容に依存しない）ため、監視と測り直しのループにはならない。
    useEffect(() => {
        if (!truncateTitle) return;

        let active = true;
        // React 18 では、ResizeObserver のコールバックの中の更新は、表示の後に回ることがある。
        // flushSync で同期して描画し、大きさが変わった直後の表示から、パンくずの表示をそろえる
        const remeasure = () => {
            if (!active) return;
            flushSync(() => setRemeasureKey((key) => key + 1));
        };

        const observer = new ResizeObserver(remeasure);
        for (const element of [headerRef.current, subtitleRef.current, asideGroupRef.current]) {
            if (element) observer.observe(element);
        }
        document.fonts?.ready.then(remeasure);

        return () => {
            active = false;
            observer.disconnect();
        };
    }, [truncateTitle, subtitleKind]);

    return (
        <header ref={headerRef} className="sticky top-0 z-10 flex h-14 items-center justify-between gap-4 border-b border-brand-border bg-white px-6">
            {/* 見出しを表示するページでは、幅が狭いときに右側の操作と重ならないように、はみ出した分を隠す */}
            <div className={cn('flex min-w-0 items-baseline gap-4', titleMode && 'overflow-hidden', leftInset && 'pl-12')}>
                <Breadcrumb
                    items={breadcrumb}
                    titleLast={titleMode}
                    truncateLast={truncateTitle}
                    remeasureKey={remeasureKey}
                />
                {title && breadcrumb.length === 0 && (
                    <h1 className="shrink-0 text-base font-bold text-brand-dark">{title}</h1>
                )}
                {typeof subtitle === 'string' ? (
                    <p
                        ref={subtitleRef}
                        className={cn(
                            'text-[13px] text-brand-muted',
                            truncateTitle ? 'shrink-0 whitespace-nowrap' : 'truncate',
                        )}
                    >
                        {subtitle}
                    </p>
                ) : (
                    subtitle && (
                        <div
                            ref={subtitleRef}
                            className={cn(
                                'flex items-center gap-2 text-[13px] text-brand-muted',
                                truncateTitle ? 'shrink-0 whitespace-nowrap' : 'min-w-0',
                            )}
                        >
                            {subtitle}
                        </div>
                    )
                )}
            </div>

            <div ref={asideGroupRef} className="flex shrink-0 items-center gap-3">
                {aside && <div className="whitespace-nowrap text-xs text-brand-muted">{aside}</div>}
                <div className="group relative">
                    <a
                        href={route('manual.show')}
                        target="_blank"
                        rel="noopener"
                        aria-label="利用マニュアルを別タブで開く"
                        className="inline-flex rounded-md p-2 text-brand-dark transition-colors hover:bg-[#FFF9E6] hover:text-[#7A5400] focus:outline-none focus:ring-2 focus:ring-[#EDB100]/40"
                    >
                        <BookOpen className="h-5 w-5" />
                    </a>
                    <span className="pointer-events-none absolute right-0 top-full mt-1 whitespace-nowrap rounded bg-black/80 px-2 py-1 text-[10px] text-white opacity-0 transition-opacity group-hover:opacity-100">
                        マニュアル
                    </span>
                </div>
                {/* アイコンのリンクは inline-flex にする。インラインのままだと枠が縦に伸び、未読の件数のバッジが画面の外に出る */}
                <div className="group relative">
                    <Link
                        href={route('notifications.index')}
                        className="relative inline-flex rounded-md p-2 transition-colors hover:bg-brand-bg focus:outline-none focus:ring-2 focus:ring-brand-blue/40"
                        aria-label={
                            unread > 0 ? `通知（未読 ${unread} 件）` : '通知（未読なし）'
                        }
                    >
                        <Bell className="h-5 w-5 text-brand-dark" />
                        {unread > 0 && (
                            <span className="absolute -right-1 -top-1 flex min-h-[18px] min-w-[18px] items-center justify-center rounded-full bg-brand-red px-1 text-[10px] font-bold leading-none text-white">
                                {unread > 99 ? '99+' : unread}
                            </span>
                        )}
                    </Link>
                    <span className="pointer-events-none absolute right-0 top-full mt-1 whitespace-nowrap rounded bg-black/80 px-2 py-1 text-[10px] text-white opacity-0 transition-opacity group-hover:opacity-100">
                        通知
                    </span>
                </div>
                <div className="group relative">
                    <Link
                        href={route('logout')}
                        method="post"
                        as="button"
                        className="inline-flex rounded-md p-2 text-brand-dark transition-colors hover:bg-brand-bg focus:outline-none focus:ring-2 focus:ring-brand-blue/40"
                        aria-label="ログアウト"
                    >
                        <LogOut className="h-5 w-5" />
                    </Link>
                    <span className="pointer-events-none absolute right-0 top-full mt-1 whitespace-nowrap rounded bg-black/80 px-2 py-1 text-[10px] text-white opacity-0 transition-opacity group-hover:opacity-100">
                        ログアウト
                    </span>
                </div>
            </div>
        </header>
    );
}
