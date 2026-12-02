// ダッシュボード、部門別分析、月次分析が、目標の表示領域で縦にスクロールしないことを確かめる。
// 案件一覧（1ページ5件）と、案件詳細の予算タブ、実績の登録のダイアログも確かめる。
// 設計：materials/Design/budget-actuals/06-one-screen-layout.md の7章（T-L1〜T-L5）と10章（T-L8）、
//       07-actual-entries.md の 9.3（T-L9、T-L10）
//
// 使い方：デモデータを投入した確認用のサーバーを起動してから実行する。
//   BASE_URL=http://127.0.0.1:8000 npm run check:one-screen
// 確認に失敗した項目があると、終了コード 1 で終わる。
import { chromium } from 'playwright';

const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8000';

/** 目標の表示領域（1920×1080、拡大率 125%、Chrome 100%） */
const TARGET = { width: 1536, height: 695 };
const SMALL = { width: 1366, height: 625 };
const LARGE = { width: 1920, height: 940 };
/** 大きい表示領域での、グラフの高さの上限 */
const MAX_PLOT_HEIGHT = 560;

const ROLES = ['hq@example.com', 'dept@example.com', 'applicant@example.com'];
const PAGES = ['/dashboard', '/dashboard/departments', '/dashboard/trend'];
/** 案件一覧の各タブ。表示件数は既定の5件（per_page=5 を付けて、覚えている件数に左右されないようにする） */
const LIST_PAGES = ['/projects?tab=approval&per_page=5', '/projects?tab=dev&per_page=5', '/projects?tab=budget&per_page=5'];
/**
 * 予算タブを確かめる案件。取消の例がある案件と、3つのロールが閲覧できる中で明細の最も多い案件。
 * デモデータの案件の id は、案件 ID（PRJ-SEED-0011 など）の番号と同じ。
 */
const BUDGET_PROJECTS = ['PRJ-SEED-0011', 'PRJ-SEED-0018'];
const budgetTabUrl = (code, query = '') => `/projects/${Number(code.slice(-4))}?detailTab=budget${query}`;

const results = [];
const record = (id, label, ok, detail) => {
    results.push({ id, label, ok, detail });
    console.log(`${ok ? 'OK  ' : 'NG  '} ${id} ${label} ${detail}`);
};

async function login(context, page, email) {
    await context.clearCookies();
    await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
    await page.locator('#email').fill(email);
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'ログイン' }).click();
    await page.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 30_000 });
}

/** ページを開き、縦と横のはみ出し、表の枠の中のはみ出し、グラフの高さを測る */
async function measure(page, url) {
    await page.goto(`${BASE}${url}`, { waitUntil: 'networkidle' });
    await page.waitForTimeout(800);
    return page.evaluate(() => {
        const scroller = document.querySelector('main [data-scroll-container]');
        const tableWrap = scroller.querySelector('table')?.parentElement ?? null;
        return {
            pageOverflow: scroller.scrollHeight - scroller.clientHeight,
            pageWidthOverflow: scroller.scrollWidth - scroller.clientWidth,
            tableOverflow: tableWrap ? tableWrap.scrollHeight - tableWrap.clientHeight : 0,
            tableWidthOverflow: tableWrap ? tableWrap.scrollWidth - tableWrap.clientWidth : 0,
            plotHeights: Array.from(scroller.querySelectorAll('.recharts-responsive-container')).map((plot) =>
                Math.round(plot.getBoundingClientRect().height),
            ),
        };
    });
}

const monthsBefore = (count) => {
    const now = new Date();
    const date = new Date(now.getFullYear(), now.getMonth() - count, 1);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
};

async function main() {
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL });
    const context = await browser.newContext({ viewport: TARGET, deviceScaleFactor: 1.25, locale: 'ja-JP' });
    const page = await context.newPage();

    // T-L1：目標の表示領域で、3つのロールの3ページが縦にスクロールしない
    for (const email of ROLES) {
        await login(context, page, email);
        for (const url of PAGES) {
            const m = await measure(page, url);
            record('T-L1', `${email} ${url}`, m.pageOverflow === 0 && m.pageWidthOverflow === 0, `はみ出し 縦${m.pageOverflow} 横${m.pageWidthOverflow}`);
        }
    }

    // T-L8：案件一覧（1ページ5件）は、3つのロールのどのタブでも縦にスクロールしない
    for (const email of ROLES) {
        await login(context, page, email);
        for (const url of LIST_PAGES) {
            const m = await measure(page, url);
            record('T-L8', `${email} ${url}`, m.pageOverflow === 0 && m.pageWidthOverflow === 0, `はみ出し 縦${m.pageOverflow} 横${m.pageWidthOverflow}`);
        }
    }

    // T-L9：案件詳細の予算タブは、3つのロールで縦にスクロールしない
    for (const email of ROLES) {
        await login(context, page, email);
        for (const code of BUDGET_PROJECTS) {
            const m = await measure(page, budgetTabUrl(code));
            record('T-L9', `${email} ${code}`, m.pageOverflow === 0 && m.pageWidthOverflow === 0, `はみ出し 縦${m.pageOverflow} 横${m.pageWidthOverflow}`);
        }
    }

    // T-L10：実績の登録のダイアログは、画面に収まり、中がスクロールしない（主担当の申請者）
    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}${budgetTabUrl(BUDGET_PROJECTS[0], '&budgetInput=1')}`, { waitUntil: 'networkidle' });
    await page.waitForSelector('[data-slot="dialog-content"]', { timeout: 10_000 });
    await page.waitForTimeout(500);
    const dialog = await page.evaluate(() => {
        const content = document.querySelector('[data-slot="dialog-content"]');
        const rect = content.getBoundingClientRect();
        return { inner: content.scrollHeight - content.clientHeight, top: Math.round(rect.top), bottom: Math.round(rect.bottom), viewport: window.innerHeight };
    });
    record('T-L10', BUDGET_PROJECTS[0], dialog.inner === 0 && dialog.top >= 0 && dialog.bottom <= dialog.viewport, `中のはみ出し ${dialog.inner} 位置 ${dialog.top}〜${dialog.bottom}／${dialog.viewport}`);

    // T-L2：行の多い条件でも、表の枠の中がスクロールしない（本部管理者）
    await login(context, page, 'hq@example.com');
    await page.goto(`${BASE}/dashboard/departments`, { waitUntil: 'networkidle' });
    const departmentId = await page.locator('select[aria-label="部門"] option').nth(1).getAttribute('value');
    for (const url of [`/dashboard/departments?department=${departmentId}`, '/dashboard/trend?period=last12']) {
        const m = await measure(page, url);
        const ok = m.pageOverflow === 0 && m.tableOverflow === 0 && m.tableWidthOverflow === 0;
        record('T-L2', url, ok, `ページ ${m.pageOverflow} 表 縦${m.tableOverflow} 横${m.tableWidthOverflow}`);
    }

    // T-L3：行が多い場合は、表の枠の中だけがスクロールする
    const longPeriod = `/dashboard/trend?period=custom&from=${monthsBefore(35)}&to=${monthsBefore(0)}`;
    const long = await measure(page, longPeriod);
    record('T-L3', longPeriod, long.pageOverflow === 0 && long.tableOverflow > 0, `ページ ${long.pageOverflow} 表 縦${long.tableOverflow}`);

    // T-L4：小さい表示領域では、ページを縦にスクロールして全体を表示できる（横にははみ出さない）
    await page.setViewportSize(SMALL);
    for (const url of PAGES) {
        const m = await measure(page, url);
        record('T-L4', `${SMALL.width}x${SMALL.height} ${url}`, m.pageWidthOverflow === 0, `はみ出し 縦${m.pageOverflow}（スクロール可） 横${m.pageWidthOverflow}`);
    }

    // T-L5：大きい表示領域では、グラフが大きくなりすぎない
    await page.setViewportSize(LARGE);
    for (const url of PAGES) {
        const m = await measure(page, url);
        const tallest = Math.max(0, ...m.plotHeights);
        record('T-L5', `${LARGE.width}x${LARGE.height} ${url}`, m.pageOverflow === 0 && tallest <= MAX_PLOT_HEIGHT, `グラフの高さ ${m.plotHeights.join('/')}`);
    }

    await browser.close();

    const failed = results.filter((result) => !result.ok);
    console.log(`\n${results.length - failed.length} / ${results.length} 件 成功`);
    if (failed.length > 0) process.exit(1);
}

main().catch((error) => {
    console.error(error);
    process.exit(1);
});
