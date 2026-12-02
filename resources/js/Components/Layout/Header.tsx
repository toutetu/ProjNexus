import { Link, usePage } from '@inertiajs/react';
import { Bell, BookOpen, LogOut } from 'lucide-react';
import type { ReactNode } from 'react';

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

    return (
        <header className="sticky top-0 z-10 flex h-14 items-center justify-between gap-4 border-b border-brand-border bg-white px-6">
            {/* 見出しを表示するページでは、幅が狭いときに右側の操作と重ならないように、はみ出した分を隠す */}
            <div className={cn('flex min-w-0 items-baseline gap-4', titleMode && 'overflow-hidden', leftInset && 'pl-12')}>
                <Breadcrumb items={breadcrumb} titleLast={titleMode} truncateLast={truncateTitle} />
                {title && breadcrumb.length === 0 && (
                    <h1 className="shrink-0 text-base font-bold text-brand-dark">{title}</h1>
                )}
                {typeof subtitle === 'string' ? (
                    <p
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

            <div className="flex shrink-0 items-center gap-3">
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
