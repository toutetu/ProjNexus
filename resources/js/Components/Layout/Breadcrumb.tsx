import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Fragment } from 'react';

import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

interface BreadcrumbProps {
    items: BreadcrumbItem[];
    /** 最後の項目を、ページ名（見出し）として強調する */
    titleLast?: boolean;
    /**
     * ページ名が長いときに、最後の項目を省略記号で省略する（`titleLast` とあわせて指定する）。
     * 途中の項目は省略しない。
     */
    truncateLast?: boolean;
}

export default function Breadcrumb({ items, titleLast = false, truncateLast = false }: BreadcrumbProps) {
    const truncating = titleLast && truncateLast;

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
