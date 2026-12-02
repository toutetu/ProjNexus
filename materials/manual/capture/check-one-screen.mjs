// ダッシュボード、部門別分析、月次分析が、目標の表示領域で縦にスクロールしないことを確かめる。
// 案件一覧（1ページ5件）も確かめる。
// 案件詳細、新規申請、案件編集は、見出しが上部のバーに1つだけあることと、長い案件名でも表示が重ならないことを確かめる。
// 設計：materials/Design/budget-actuals/06-one-screen-layout.md の7章（T-L1〜T-L5）、10章（T-L8）、11章（T-L9、T-L10）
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

/** 案件一覧（申請・承認のタブ）から、指定したステータスの案件のIDを1つ得る。editable を指定すると、編集できる案件に限る */
async function findProjectId(page, status, { editable = false } = {}) {
    await page.goto(`${BASE}/projects?tab=approval&status=${status}&per_page=5`, { waitUntil: 'domcontentloaded' });
    const props = JSON.parse(await page.locator('#app').getAttribute('data-page')).props;
    const found = props.projects.data.find((project) => !editable || project.canEdit);
    if (!found) throw new Error(`ステータスが ${status} の案件が、一覧の先頭のページにありません`);
    return found.id;
}

/** ページを開き、見出し（h1）が上部のバーと内容に、それぞれいくつあるかを数える */
async function countHeadings(page, url) {
    await page.goto(`${BASE}${url}`, { waitUntil: 'networkidle' });
    return page.evaluate(() => ({
        inBar: document.querySelectorAll('main > header h1').length,
        inContent: document.querySelectorAll('main [data-scroll-container] h1').length,
        total: document.querySelectorAll('h1').length,
    }));
}

/** 上部のバーのページ名を長い案件名に書き換えて、左側と右側の重なり、補足の隠れ、横のはみ出しを測る */
async function measureLongTitle(page, url, title) {
    await page.goto(`${BASE}${url}`, { waitUntil: 'networkidle' });
    return page.evaluate((longTitle) => {
        const header = document.querySelector('main > header');
        const [left, right] = header.children;
        const heading = header.querySelector('h1');
        heading.textContent = longTitle;
        const subtitle = left.lastElementChild;
        const scroller = document.querySelector('main [data-scroll-container]');
        const box = (element) => element.getBoundingClientRect();
        return {
            // 左側と右側の間隔（0 以上なら重なっていない）
            gap: Math.round(box(right).left - box(left).right),
            // 右側が上部のバーからはみ出した幅
            asideOverflow: Math.round(box(right).right - box(header).right),
            // 補足が左側の枠からはみ出して隠れた幅（補足がないときは判定できないため、大きな値にする）
            subtitleHidden: subtitle.tagName === 'NAV' ? 9999 : Math.round(box(subtitle).right - box(left).right),
            // ページ名が省略されている（入りきらない分が隠れている）か
            truncated: heading.scrollWidth > heading.clientWidth,
            pageWidthOverflow: Math.max(
                scroller.scrollWidth - scroller.clientWidth,
                document.documentElement.scrollWidth - window.innerWidth,
            ),
        };
    }, title);
}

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

    // T-L9：案件詳細、新規申請、案件編集は、見出し（h1）が上部のバーに1つだけあり、内容の中にない
    await page.setViewportSize(TARGET);
    await login(context, page, 'dept@example.com');
    const approvedId = await findProjectId(page, 'approved');
    const pendingId = await findProjectId(page, 'pending_dept');
    const headingPages = [
        ['dept@example.com', '案件詳細（承認済み）', `/projects/${approvedId}`],
        ['dept@example.com', '案件詳細（承認待ち）', `/projects/${pendingId}`],
    ];
    await login(context, page, 'applicant@example.com');
    const draftId = await findProjectId(page, 'draft', { editable: true });
    const takeBackId = await findProjectId(page, 'pending_dept');
    headingPages.push(
        ['applicant@example.com', '新規申請', '/projects/create'],
        ['applicant@example.com', '案件編集', `/projects/${draftId}/edit`],
    );
    let currentEmail = 'applicant@example.com';
    for (const [email, label, url] of headingPages) {
        if (email !== currentEmail) {
            await login(context, page, email);
            currentEmail = email;
        }
        const h = await countHeadings(page, url);
        record('T-L9', `${email} ${label} ${url}`, h.inBar === 1 && h.inContent === 0 && h.total === 1, `見出し バー${h.inBar} 内容${h.inContent} 全体${h.total}`);
    }

    // T-L10：案件名が 80 文字でも、上部のバーの左側と右側が重ならず、補足が隠れず、横にはみ出さない
    // 案件名は表示中のページ名を書き換える（データは変更しない）。右側にボタンが出る案件（申請者の下書き、承認待ち）も確かめる
    const longTitle = `案件詳細：${'長い案件名の表示を確かめる'.repeat(7).slice(0, 80)}`;
    const longTitlePages = [
        ['dept@example.com', '承認済み', `/projects/${approvedId}`],
        ['applicant@example.com', '下書き（編集ボタン）', `/projects/${draftId}`],
        ['applicant@example.com', '承認待ち（取り戻しボタン）', `/projects/${takeBackId}`],
    ];
    for (const viewport of [TARGET, SMALL]) {
        await page.setViewportSize(viewport);
        for (const [email, label, url] of longTitlePages) {
            if (email !== currentEmail) {
                await login(context, page, email);
                currentEmail = email;
            }
            const m = await measureLongTitle(page, url, longTitle);
            const ok = m.gap >= 0 && m.asideOverflow <= 0 && m.subtitleHidden <= 0 && m.truncated && m.pageWidthOverflow <= 0;
            record(
                'T-L10',
                `${viewport.width}x${viewport.height} ${label} ${url}`,
                ok,
                `間隔 ${m.gap} 補足の隠れ ${m.subtitleHidden} 右側のはみ出し ${m.asideOverflow} 省略 ${m.truncated ? 'あり' : 'なし'} 横 ${m.pageWidthOverflow}`,
            );
        }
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
