/**
 * 分析ページ（部門別分析、月次分析）の配置。1画面に収める（設計 06-one-screen-layout.md の5章）。
 *
 * 上から、絞り込み、集計値、グラフと表（横並び）の順に置く。
 * 表示領域が十分に大きいとき（`fit:`）は、グラフと表の段を残りの高さいっぱいに広げ、
 * 表の行が収まらない場合は、表の枠の中だけを縦にスクロールする。
 */

/** ページの内容の全体 */
export const ANALYSIS_PAGE = 'flex flex-col gap-3 fit:min-h-0 fit:flex-1';

/** 絞り込みの行 */
export const ANALYSIS_FILTER_BAR =
    'flex flex-wrap items-start gap-2 rounded-lg border border-brand-border bg-white px-3 py-1.5 shadow-sm';

/** グラフと表を横に並べる段（幅の比は、ページごとに `lg:grid-cols-…` で指定する） */
export const ANALYSIS_BODY =
    'grid grid-cols-1 gap-3 fit:max-h-[640px] fit:min-h-0 fit:flex-1 fit:grid-rows-[minmax(0,1fr)]';

/** グラフのカード。中のグラフは `fill` を指定して、カードの残りの高さいっぱいに広げる */
export const ANALYSIS_CHART_CARD =
    'flex flex-col rounded-lg border border-brand-border bg-white p-4 shadow-sm lg:self-start fit:min-h-0 fit:self-stretch';

/** 表のカード */
export const ANALYSIS_TABLE_CARD =
    'flex flex-col rounded-lg border border-brand-border bg-white p-3 shadow-sm lg:self-start fit:min-h-0 fit:self-stretch';
