import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import fs from 'node:fs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(__dirname, '../../..');
const outDir = path.join(root, 'materials', 'manual', 'images');
const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8000';

// ダッシュボードと分析ページを撮る表示領域（1画面に収める目標の大きさ。設計 06-one-screen-layout.md）
const ONE_SCREEN_VIEWPORT = { width: 1536, height: 695 };

// 一部の画像だけを撮り直す場合は、保存する画像のファイル名をカンマ区切りで指定する。
//   例：CAPTURE_ONLY=07_projects_show_budget.png,23_budget_modal.png
// 撮影の手順はすべて実行し、指定した画像だけを保存する（データの状態を、すべて撮るときと同じにするため）。
const CAPTURE_ONLY = new Set(
    (process.env.CAPTURE_ONLY ?? '')
        .split(',')
        .map((name) => name.trim())
        .filter(Boolean),
);
const isSelected = (name) => CAPTURE_ONLY.size === 0 || CAPTURE_ONLY.has(name);

function loadIds(args = []) {
    const bootstrap = path.join(root, 'materials', 'manual', 'capture', 'manual-screenshot-bootstrap.php');
    const raw = execFileSync('php', [bootstrap, ...args], {
        encoding: 'utf8',
        cwd: root,
    });
    return JSON.parse(raw.trim());
}

async function login(context, page, email) {
    await context.clearCookies();
    await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
    await page.locator('#email').fill(email);
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'ログイン' }).click();
    await page.waitForURL(/^(?!.*\/login)/, { timeout: 30_000 });
}

async function shot(page, name, opts = {}) {
    if (!isSelected(name)) {
        console.log('skipped', name);
        return;
    }
    const file = path.join(outDir, name);
    await page.screenshot({
        path: file,
        fullPage: opts.fullPage ?? false,
        animations: 'disabled',
    });
    console.log('saved', name);
}

async function waitInertia(page) {
    await page.waitForTimeout(500);
}

async function closeRadixDialog(page) {
    await page.keyboard.press('Escape');
    await page.waitForTimeout(250);
}

async function main() {
    if (!fs.existsSync(outDir)) {
        fs.mkdirSync(outDir, { recursive: true });
    }

    // #01〜#14 は DB 調整（通知の追加など）の前に撮るため、まず ID だけ取得する
    const baseIds = loadIds(['--ids-only']);
    const required = [
        'draftApplicant',
        'pendingDept',
        'pendingHq',
        'pendingHqSecond',
        'hqDirect',
        'approved',
        'rejected',
        'resubmit',
        'prDemoEam',
    ];
    for (const k of required) {
        if (!baseIds[k]) {
            throw new Error(`missing id: ${k}`);
        }
    }

    // PLAYWRIGHT_CHANNEL=msedge などで、インストール済みのブラウザを使える
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL });

    // --- 01–14（1440×1024・等倍。初期のマニュアル画像と同じサイズ） ---
    const baseContext = await browser.newContext({
        viewport: { width: 1440, height: 1024 },
        deviceScaleFactor: 1,
        locale: 'ja-JP',
    });
    const basePage = await baseContext.newPage();

    await basePage.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
    await waitInertia(basePage);
    await shot(basePage, '01_login.png');

    await login(baseContext, basePage, 'applicant@example.com');
    const baseShots = [
        ['02_projects_approval_applicant.png', '/projects?tab=approval'],
        ['03_projects_create.png', '/projects/create'],
        ['04_projects_show_approved_apply.png', `/projects/${baseIds.approved}`],
        ['05_projects_show_history.png', `/projects/${baseIds.approved}?detailTab=history`],
        ['06_projects_show_tasks.png', `/projects/${baseIds.approved}?detailTab=tasks`],
        ['07_projects_show_budget.png', `/projects/${baseIds.approved}?detailTab=budget`],
        ['08_projects_show_rejected.png', `/projects/${baseIds.rejected}`],
        ['09_projects_dev.png', '/projects?tab=dev'],
        ['10_projects_budget.png', '/projects?tab=budget'],
        ['11_notifications.png', '/notifications'],
    ];
    for (const [file, url] of baseShots) {
        await basePage.goto(`${BASE}${url}`, { waitUntil: 'domcontentloaded' });
        await waitInertia(basePage);
        await shot(basePage, file);
    }

    await login(baseContext, basePage, 'dept@example.com');
    await basePage.goto(`${BASE}/projects/${baseIds.pendingDept}`, { waitUntil: 'domcontentloaded' });
    await waitInertia(basePage);
    await shot(basePage, '12_dept_manager_approve_screen.png');

    await login(baseContext, basePage, 'hq@example.com');
    await basePage.goto(`${BASE}/projects?tab=approval`, { waitUntil: 'domcontentloaded' });
    await waitInertia(basePage);
    await shot(basePage, '13_hq_manager_projects_index.png');
    await basePage.goto(`${BASE}/projects?tab=budget`, { waitUntil: 'domcontentloaded' });
    await waitInertia(basePage);
    await shot(basePage, '14_hq_manager_budget_overview.png');
    await baseContext.close();

    // --- 15–44（1280×900・2倍） ---
    const ids = loadIds();
    const context = await browser.newContext({
        viewport: { width: 1280, height: 900 },
        deviceScaleFactor: 2,
        locale: 'ja-JP',
    });

    const page = await context.newPage();

    // --- 15 applicant sidebar ---
    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}/projects?tab=approval`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '15_sidebar_applicant.png', { fullPage: true });

    // --- 16 hq sidebar ---
    await login(context, page, 'hq@example.com');
    await page.goto(`${BASE}/projects?tab=approval`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '16_sidebar_hq_manager.png', { fullPage: true });

    // --- 17 profile ---
    await page.goto(`${BASE}/profile`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '17_profile.png', { fullPage: true });

    // --- 18 create confirm modal (applicant) ---
    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}/projects/create`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await page.locator('#title').fill('マニュアル撮影用（未申請）');
    await page.locator('#department_id').selectOption({ label: '開発1部' });
    await page.locator('#purpose').fill('撮影用の目的説明です。');
    await page.locator('#estimated_amount').fill('1,000,000');
    await page.locator('#estimated_days').fill('30');
    await page.getByRole('button', { name: '申請する' }).first().click();
    await page.getByRole('heading', { name: '申請しますか？' }).waitFor({ state: 'visible', timeout: 10_000 });
    await waitInertia(page);
    await shot(page, '18_projects_create_confirm_modal.png');
    await page.getByRole('button', { name: 'キャンセル' }).filter({ hasText: 'キャンセル' }).last().click();

    // --- 19 draft edit ---
    await page.goto(`${BASE}/projects/${ids.draftApplicant}/edit`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '19_projects_edit.png', { fullPage: true });

    // --- 20–21 approval / rejection dialogs (dept on pending dept) ---
    await login(context, page, 'dept@example.com');
    await page.goto(`${BASE}/projects/${ids.pendingDept}`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await page.getByRole('button', { name: '承認' }).click();
    await page.getByRole('button', { name: '承認する' }).waitFor({ state: 'visible', timeout: 10_000 });
    await shot(page, '20_approval_dialog.png');
    await page.getByRole('dialog').getByRole('button', { name: 'キャンセル' }).click();
    await page.waitForTimeout(300);
    await page.getByRole('button', { name: '却下' }).click();
    await page.getByRole('button', { name: '却下する' }).waitFor({ state: 'visible', timeout: 10_000 });
    await shot(page, '21_rejection_dialog.png');
    await page.getByRole('dialog').getByRole('button', { name: 'キャンセル' }).click();

    // --- 22 task modal ---
    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}/projects/${ids.approved}?detailTab=tasks`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await page.getByText('タスク一覧').first().waitFor({ state: 'visible', timeout: 20_000 });
    await page.getByRole('button', { name: 'タスク追加' }).last().click();
    await page
        .getByPlaceholder('例：IoTゲートウェイ設計書作成')
        .waitFor({ state: 'visible', timeout: 20_000 });
    await waitInertia(page);
    await shot(page, '22_task_modal.png');
    await closeRadixDialog(page);

    // --- 23 実績の登録のダイアログ（入力例を入れた状態。登録はしない） ---
    await page.goto(`${BASE}/projects/${ids.approved}?detailTab=budget`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await page.getByRole('button', { name: '実績を登録' }).click();
    await page.getByRole('heading', { name: '実績の登録' }).waitFor({ state: 'visible', timeout: 15_000 });
    await page.locator('#budget-actual-amount').fill('350000');
    await page.getByRole('radio', { name: '外注費' }).click();
    await page.locator('#budget-actual-description').fill('承認画面の改修（追加要望分）');
    await waitInertia(page);
    await shot(page, '23_budget_modal.png');
    await closeRadixDialog(page);

    // --- 23a 実績の取消の確認（一覧の先頭の明細。取り消さずに閉じる） ---
    await page.getByRole('button', { name: '取消', exact: true }).first().click();
    await page.getByRole('heading', { name: '実績の取消' }).waitFor({ state: 'visible', timeout: 15_000 });
    await waitInertia(page);
    await shot(page, '23a_budget_reverse_dialog.png');
    await page.getByRole('dialog').getByRole('button', { name: 'キャンセル' }).click();
    await page.waitForTimeout(300);

    // --- 24–26 member tasks ---
    await page.goto(`${BASE}/member-tasks?view=board`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '24_member_tasks_board.png', { fullPage: true });

    await login(context, page, 'dept@example.com');
    await page.goto(`${BASE}/member-tasks?view=members`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '25_member_tasks_members.png', { fullPage: true });

    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}/member-tasks?view=list`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '26_member_tasks_list.png', { fullPage: true });

    // --- 27 task comments ---
    await page.goto(`${BASE}/projects/${ids.prDemoEam}?detailTab=tasks`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await page.locator('table tbody tr').first().click();
    await page.getByPlaceholder('コメントを追加...').waitFor({ state: 'visible', timeout: 15_000 });
    await page.getByPlaceholder('コメントを追加...').fill('マニュアル用のコメントです。');
    await page.getByRole('button', { name: '投稿' }).click();
    await page.waitForTimeout(1000);
    await shot(page, '27_task_comments.png');
    await closeRadixDialog(page);

    // --- 28 dept sidebar ---
    await login(context, page, 'dept@example.com');
    await page.goto(`${BASE}/projects?tab=approval`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '28_sidebar_dept_manager.png', { fullPage: true });

    // --- 29 pending dept filter ---
    await page.goto(`${BASE}/projects?tab=approval&filter=pending`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '29_projects_approval_pending_dept.png', { fullPage: true });

    // --- 30 take back ---
    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}/projects/${ids.pendingDept}`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await page.getByRole('button', { name: '取り戻して下書きに戻す' }).scrollIntoViewIfNeeded();
    await shot(page, '30_take_back_button.png', { fullPage: true });

    // --- 31 hq direct badge（一覧では行が見えない場合があるため案件詳細で撮影） ---
    await login(context, page, 'dept@example.com');
    await page.goto(`${BASE}/projects/${ids.hqDirect}`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await page.getByText('本部直行').first().waitFor({ state: 'visible', timeout: 20_000 });
    await shot(page, '31_hq_direct_badge.png', { fullPage: true });

    // --- 32 resubmission chain (applicant2) ---
    await login(context, page, 'applicant2@example.com');
    await page.goto(`${BASE}/projects/${ids.resubmit}`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '32_resubmission_chain.png', { fullPage: true });

    // --- 33 pending dept stepper ---
    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}/projects/${ids.pendingDept}`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '33_projects_show_pending_dept.png', { fullPage: true });

    // --- 34 pending hq stepper（申請者が見られるのは自分の案件だけなので、案件の申請者で開く） ---
    await login(context, page, 'applicant-dev1-02@example.com');
    await page.goto(`${BASE}/projects/${ids.pendingHq}`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '34_projects_show_pending_hq.png', { fullPage: true });

    // --- 35 initial task after HQ approve (second pending-hq project) ---
    await login(context, page, 'hq@example.com');
    await page.goto(`${BASE}/projects/${ids.pendingHqSecond}`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await page.getByRole('button', { name: '承認' }).click();
    await page.getByRole('button', { name: '承認する' }).click();
    await page.waitForURL(/\/projects/, { timeout: 30_000 });
    await waitInertia(page);
    // 計画表どおり「hq」で本部承認直後のタスクタブを撮影
    await page.goto(`${BASE}/projects/${ids.pendingHqSecond}?detailTab=tasks`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await page.getByText('実装計画作成').first().waitFor({ state: 'visible', timeout: 20_000 });
    await shot(page, '35_initial_task_auto_created.png', { fullPage: true });

    // --- 36 dev tab deadline colors (hq) ---
    await login(context, page, 'hq@example.com');
    await page.goto(`${BASE}/projects?tab=dev`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '36_dev_tab_deadline_warning.png', { fullPage: true });

    // --- 37 budget over 100% ---
    await page.goto(`${BASE}/projects?tab=budget`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    const consumptionSelect = page.locator('select').filter({
        has: page.locator('option[value="over"]'),
    });
    await consumptionSelect.selectOption('over');
    await waitInertia(page);
    await page.waitForTimeout(600);
    await shot(page, '37_budget_alert_red.png', { fullPage: true });

    // --- 38 / 38a / 38b ダッシュボードと分析ページ（部門別分析、月次分析） ---
    // 1画面に収めるレイアウトのため、目標の表示領域で、表示領域だけを撮る。マウスはグラフの外に置く
    await login(context, page, 'hq@example.com');
    await page.setViewportSize(ONE_SCREEN_VIEWPORT);
    for (const [url, name] of [
        ['/dashboard', '38_dashboard.png'],
        ['/dashboard/departments', '38a_dashboard_departments.png'],
        ['/dashboard/trend', '38b_dashboard_trend.png'],
    ]) {
        await page.goto(`${BASE}${url}`, { waitUntil: 'domcontentloaded' });
        await waitInertia(page);
        await page.mouse.move(900, 30);
        await page.waitForTimeout(2500);
        await shot(page, name);
    }
    await page.setViewportSize({ width: 1280, height: 900 });

    // --- 39 hq member tasks no dept ---
    await login(context, page, 'hq@example.com');
    await page.goto(`${BASE}/member-tasks`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '39_member_tasks_hq_select_dept.png', { fullPage: true });

    // --- 40 task history in modal ---
    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}/projects/${ids.approved}?detailTab=tasks`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    // シードの PRJ-SEED-0011 にある、変更履歴が複数件あるタスク（database/seeders/Demo/DemoTaskBuilder.php）
    await page.getByText('基本設計：承認ワークフローの画面・データ設計').first().click();
    await page.getByRole('button', { name: /変更履歴/ }).click();
    // 展開した履歴がモーダルの下に隠れないように、最後の履歴まで送る
    await page.getByRole('dialog').locator('div.bg-gray-50').last().scrollIntoViewIfNeeded();
    await page.waitForTimeout(500);
    await shot(page, '40_task_history_expand.png');
    await closeRadixDialog(page);

    // --- 41 dept create (hq direct flow indicator) ---
    await login(context, page, 'dept@example.com');
    await page.goto(`${BASE}/projects/create`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '41_projects_create_dept_manager.png', { fullPage: true });

    // --- 42 notifications types（計画表どおり applicant） ---
    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}/notifications`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '42_notifications_types.png', { fullPage: true });

    // --- 43 header bell unread ---
    await login(context, page, 'applicant@example.com');
    await page.goto(`${BASE}/projects?tab=approval`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    const bell = page.getByRole('link', { name: /通知（未読/ });
    await bell.scrollIntoViewIfNeeded();
    // 未読の件数のバッジはリンクの枠の外（右上）にはみ出して表示されるため、ベルの周りを広めに切り出す
    const bellIcon = await bell.locator('svg').boundingBox();
    if (isSelected('43_header_bell_unread.png')) {
        await page.screenshot({
            path: path.join(outDir, '43_header_bell_unread.png'),
            clip: { x: bellIcon.x - 16, y: bellIcon.y - 16, width: bellIcon.width + 40, height: bellIcon.height + 30 },
        });
        console.log('saved 43_header_bell_unread.png');
    } else {
        console.log('skipped 43_header_bell_unread.png');
    }

    // --- 44 dev progress bars ---
    await page.goto(`${BASE}/projects?tab=dev`, { waitUntil: 'domcontentloaded' });
    await waitInertia(page);
    await shot(page, '44_projects_dev_progress_bar.png', { fullPage: true });

    await browser.close();
    console.log('done');
}

main().catch((e) => {
    console.error(e);
    process.exit(1);
});
