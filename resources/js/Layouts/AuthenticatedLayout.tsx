import { PropsWithChildren, ReactNode, useEffect, useState } from 'react';
import { PanelLeftOpen } from 'lucide-react';

import Header from '@/Components/Layout/Header';
import Sidebar, { type ActiveKey } from '@/Components/Layout/Sidebar';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

interface AuthenticatedLayoutProps {
    breadcrumb?: BreadcrumbItem[];
    activeKey?: ActiveKey;
    /** メインコンテンツの横幅クラス（既定は max-w-7xl） */
    contentMaxWidthClass?: string;
    /**
     * 1画面に収めるページ（ダッシュボードと分析ページ）。
     * 見出しを上部のバーに表示し、余白を詰め、内容を表示領域の高さいっぱいに広げる。
     * 高さを合わせるのは、表示領域が十分に大きいとき（`fit:`）だけ。
     * ページの内容は、先頭の要素に `fit:min-h-0 fit:flex-1` を付けて高さを受け取る。
     */
    fitScreen?: boolean;
    /**
     * 見出しを上部のバーに表示し、余白を詰めるページ（一覧画面など）。
     * 高さは合わせず、従来どおりページを縦にスクロールする。`fitScreen` のページは、この指定を含む。
     */
    compactHeader?: boolean;
    /** 上部のバーに表示するページ名（パンくずがないページ。パンくずがあるページは、最後の項目がページ名になる） */
    pageTitle?: string;
    /** 上部のバーで、ページ名に続けて表示する補足（対象、件数、集計期間など） */
    pageSubtitle?: ReactNode;
    /** 上部のバーの右側（アイコンの左）に表示する内容（最終更新、ページの主な操作など） */
    headerAside?: ReactNode;
    /**
     * ページ名が長くなるページ（案件詳細）。上部のバーに入りきらないときに、ページ名を省略記号で省略し、
     * 補足（ステータス、案件ID など）は省略しない。`compactHeader` か `fitScreen` とあわせて指定する。
     */
    truncateTitle?: boolean;
}

export default function AuthenticatedLayout({
    breadcrumb = [],
    activeKey = null,
    contentMaxWidthClass,
    fitScreen = false,
    compactHeader = false,
    pageTitle,
    pageSubtitle,
    headerAside,
    truncateTitle = false,
    children,
}: PropsWithChildren<AuthenticatedLayoutProps>) {
    const [sidebarOpen, setSidebarOpen] = useState(true);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const saved = window.localStorage.getItem('projnexus.sidebar.open');
        if (saved === null) return;
        setSidebarOpen(saved === '1');
    }, []);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        window.localStorage.setItem('projnexus.sidebar.open', sidebarOpen ? '1' : '0');
    }, [sidebarOpen]);

    return (
        <div className="flex h-screen overflow-hidden bg-brand-bg text-brand-dark">
            {sidebarOpen && (
                <Sidebar
                    activeKey={activeKey}
                    onToggleSidebar={() => setSidebarOpen(false)}
                />
            )}

            <main className="flex min-w-0 flex-1 flex-col overflow-hidden">
                <Header
                    breadcrumb={breadcrumb}
                    leftInset={!sidebarOpen}
                    title={pageTitle}
                    subtitle={pageSubtitle}
                    aside={headerAside}
                    titleMode={fitScreen || compactHeader}
                    truncateTitle={truncateTitle}
                />
                {!sidebarOpen && (
                    <div className="group absolute left-3 top-3 z-20">
                        <button
                            type="button"
                            onClick={() => setSidebarOpen(true)}
                            className="rounded-md border border-brand-border bg-white p-2 text-brand-dark shadow-sm transition-colors hover:bg-brand-bg focus:outline-none focus:ring-2 focus:ring-brand-blue/40"
                            aria-label="レフトナビを開く"
                        >
                            <PanelLeftOpen className="h-5 w-5" />
                        </button>
                        <span className="pointer-events-none absolute left-full top-1/2 ml-1 -translate-y-1/2 whitespace-nowrap rounded bg-black/80 px-2 py-1 text-[10px] text-white opacity-0 transition-opacity group-hover:opacity-100">
                            開く
                        </span>
                    </div>
                )}

                <div
                    data-scroll-container
                    className={cn(
                        'flex-1',
                        fitScreen ? 'overflow-y-auto px-6 py-4' : compactHeader ? 'overflow-y-scroll px-6 py-4' : 'overflow-y-scroll p-6',
                    )}
                >
                    <div
                        className={cn(
                            'mx-auto w-full',
                            contentMaxWidthClass ?? 'max-w-7xl',
                            fitScreen && 'fit:flex fit:h-full fit:flex-col',
                        )}
                    >
                        {children}
                    </div>
                </div>
            </main>
        </div>
    );
}
