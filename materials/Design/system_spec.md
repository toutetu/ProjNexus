# システム仕様書（設計の事実・正本）

> 本ドキュメントは **スコープ・データモデル・URL・権限・承認・通知など、実装と照合できる事実** を1か所に集約したものです。  
> **設計判断の背景** は `materials/Design/design-philosophy.md` を参照
（内容は重複させないため、思想側はストーリー中心のまま残す）。  
> **テーブル列・Enum の網羅** は `materials/Design/er_diagram.md` を参照。

実装や仕様を変更したときは **本ファイルを更新** し、`AI.md` は入口としての参照関係のみを保つ。

---

## 1. スコープ（実装の範囲）

### 実装する（課題1・必須）

- 申請・承認フロー（申請 → 部門承認 → 本部承認）
- 承認済案件のタスク管理（**Backlog 風・4値運用**：未着手 / 進行中 / 確認待ち / 完了）
- 案件単位の予算・実績管理（実績は明細 `budget_actuals` に1件ずつ登録し、`projects.actual_amount` は合計）
- ロール別データアクセス制御
- アプリ内通知
- 承認ステッパー UI（課題2 扱いだが低コストのため実装）
- **本部管理者のタスク閲覧のみ**（`hq_manager` のタスク書き込み禁止。`ProjectWorkItemPolicy` と `HqManagerTaskReadOnlyTest` で実装・検証）

### 実装する（課題2・+α として実装決定）

- タスク完了の確認工程（実装者が `resolved` で完了報告 → 確認者が `closed` で承認・`reviewer_id`）
- **S-14 タスク一覧**（カンバン / メンバー別 / 一覧の3ビュー・ロール別初期表示）
- **S-02 ダッシュボード**（`/dashboard`。Recharts で KPI / 部門別の予算と実績 / 月次の予算と実績（累計）/ 予算70%超案件。上段のグラフと KPI から詳細の画面に移る）
- **S-02a 部門別分析**（`/dashboard/departments`）と **S-02b 月次分析**（`/dashboard/trend`）。集計期間・部署・状況などの条件を変えて予算と実績を検討する（設計は `materials/Design/budget-actuals/05-analysis-pages.md`）
- タスク詳細画面（S-09、編集は S-10 モーダルで代替）
- **支出明細の管理**（2026-12-02）。案件詳細の予算タブで、支出額・計上日・費目・摘要を1件ずつ登録し、明細の一覧と費目別の内訳を表示する。訂正は取消（反対の金額の明細の追加）で行う。累計額の入力は廃止した（設計は `materials/Design/budget-actuals/07-actual-entries.md`）

### 実装しない（課題2・後回し）


- 予算アラート通知（86% / 100% 閾値超過で通知）
- 外部ツール連携
- 本部ロールへアカウント追加機能

> 実装要望が出たら「課題1 / 課題2」のどちらかを確認する。課題2 で後回しの項目ならスコープ外を提案する。

---

## 2. 技術スタック

| 層 | 採用技術 | 備考 |
|---|---|---|
| PHP | 8.2+ | |
| フレームワーク | Laravel 12 | `composer.json` の指定は `^12.0` |
| 認証 | Laravel Breeze (Inertia + React) | |
| 権限 | spatie/laravel-permission | 1ユーザー複数ロール |
| フロント | React 18 + TypeScript + Inertia | |
| スタイル | Tailwind CSS | Breeze 標準 |
| UI | shadcn/ui + lucide-react | 個別導入 |
| グラフ | Recharts | 主にダッシュボード |
| DB | MySQL 8 | XAMPP |
| デプロイ | Laravel Cloud | |

---

## 3. リポジトリ構成・ディレクトリ方針

> リポジトリ直下 = Laravel プロジェクトルート（`quest_1/` 階層はない）。

- **`app/Http/Controllers/`**: 薄く保ち、ロジックは Service へ
- **`app/Services/`**: `ApprovalService`、`TaskHistoryService`、`NotificationService` 等
- **`app/Policies/`**: 可視範囲・編集可否。Controller のクエリ分岐と二重防御
- **`app/Enums/`**: PHP Native Enum（status / role / notification 等）
- **`app/Models/`**: `User` は `HasRoles`。主要: Department / User / Project / Approval / `ProjectWorkItem`（`tasks`）/ `ProjectTaskComment` / `ProjectTaskHistory`（`task_histories`）/ Notification
- **`database/seeders/`**: `DepartmentSeeder`、`RolePermissionSeeder`、`UserSeeder`
- **`resources/js/Pages/`**: Inertia ページ（URL と 1:1）
- **`resources/js/Components/ui/`**: shadcn/ui
- **`resources/js/Components/{Approval,Projects,Form,Modals,Layout}/`**: ドメイン別部品（**Pages 前に `components_spec.md` を読む**）
- **`routes/web.php`**: Inertia ルート
- **`materials/Design/`**: 設計資料（編集の正本）
- **`materials/daily_reports/`**: 日報・進捗（編集の正本）
- **`doc/`**: 提出指定ファイルのみ（レビュー対象。それ以外は置かない方針）
- **`mockups/`**: HTML モック・画面ポリシー

---

## 4. URL 設計

| 用途 | URL・クエリ |
|------|-------------|
| 案件一覧（タブ） | `/projects?tab=` に `approval` / `dev` / `budget`。1ページの件数: `per_page`（`5` / `10` / `20` / `50`。既定 `5`、選んだ件数はセッションに保持してほかのタブにも適用）。ページ: `page` |
| 承認待ち（独立画面なし） | `/projects?tab=approval&filter=pending` |
| タスク一覧 S-14 | `/member-tasks?view=` に `board` / `members` / `list`（初期 view: applicant=`board`、dept_manager・hq_manager=`members`）。共通フィルタ: `keyword`, `task_type`, `status`, `assignee_id`（`__unassigned` 可）, `reviewer_id`, `project_id`, `priority`, `due`（`overdue` / `week` / `month` / `unset` / `date`）, `due_date`（`due=date` 時） |
| 案件詳細タブ | `/projects/{id}?detailTab=` に `apply` / `tasks` / `budget` / `history`（互換: `overview` ≒ `apply`） |
| ダッシュボード | `/dashboard`（月次グラフの部署: `trend_department` に `all` または部門の ID。本部管理者と部門管理者だけ） |
| 部門別分析 S-02a | `/dashboard/departments`。条件: `period`（`last6` / `last12` / `fiscal` / `all` / `custom`）, `from`・`to`（`YYYY-MM`。`custom` 時）, `state`（`active` / `completed`）, `department`（案件別の内訳を表示できる部門の ID） |
| 月次分析 S-02b | `/dashboard/trend`。条件: `department`（`all` または部門の ID）, `period`（`last6` / `last12` / `fiscal` / `custom`）, `from`・`to`, `mode`（`cumulative` / `monthly`）, `state` |
| 案件一覧（運用上のよく使う起点） | `/projects?tab=approval`（ナビ「申請・承認」等。Breeze ログイン直後の既定は `/dashboard`） |
| 下書き案件の削除 | `DELETE /projects/{id}`（Inertia）。**下書き**かつ**申請者本人**かつ**子案件なし**のみ可（`ProjectPolicy::delete`・編集画面の確認ダイアログ） |
| 実績の登録（S-11） | `/projects/{id}?detailTab=budget&budgetInput=1` で登録のダイアログを開く。`/projects/{id}/budget-input`（`projects.budget-input`）は同じ画面へリダイレクトする |
| 実績明細の登録・取消 | `POST /projects/{id}/budget-actuals`（`projects.budget-actuals.store`）、`POST /projects/{id}/budget-actuals/{budgetActual}/reverse`（`projects.budget-actuals.reverse`。別の案件の明細は 404）。どちらも `ProjectPolicy::updateBudget` で判定し、予算タブへ戻る。累計額の入力（`PUT /projects/{id}/budget`）は 2026-12-02 に廃止 |

### 4.1 タイムゾーン（表示）

- 履歴・更新時刻の表示は **日本時間（JST）** を基準とする
- `config/app.php` の `timezone` は `env('APP_TIMEZONE', 'Asia/Tokyo')`
- 変更後は `php artisan config:clear` で設定キャッシュをクリアする

### 4.2 ルート `/` の挙動

- Welcome は使わず、`routes/web.php` で次のとおりリダイレクトする
  - 未ログイン: `manual.show`（`/manual?view=about`、「このアプリについて」を表示）
  - ログイン済み: `dashboard`（`/dashboard`、S-02 ダッシュボードを表示）

### 4.2.1 公開紹介ページ

- `/manual?view=about` は未ログインでも閲覧できる「このアプリについて」。`Manual/Index` から `AboutPage` を表示する。
- 紹介内容は、アプリ概要・設計で考えたこと・ロール別のデモ案内・技術構成を縦に読める構成とする。
- 未ログイン時の操作ボタンは「デモにログイン」→ `/login`、ログイン済みは「アプリを開く」→ `/dashboard`。
- 操作マニュアルは従来の `/manual` で表示する。紹介ページとの切替とブラウザの戻る・進むに対応する。
- 従来の10ページ資料は `/portfolio/index.html` に保持し、紹介ページの補助リンクから別画面で閲覧・印刷できる。

### 4.3 案件詳細タブ（`detailTab`）

- URL 形: `/projects/{id}?detailTab={apply|tasks|budget|history}`
- 案件一覧から遷移したときの初期タブ（実装）: 申請タブ流入 → `apply`、開発タブ → `tasks`、予算タブ → `budget`（`resources/js/Pages/Projects/Index.tsx` の `showDetailHref` 等を正とする）
- 互換: `?detailTab=overview` は **`apply` と同義**（`resources/js/Pages/Projects/Show.tsx` の `parseDetailTab`）

---

## 5. データモデル（PoC）

詳細列定義は **`er_diagram.md`**。PoC コアは **9 テーブル**。

| テーブル | 役割 |
|---|---|
| departments | 部門 |
| users | ユーザー（Spatie でロール） |
| projects | 案件（予算カラム・`primary_assignee_id` = 主担当） |
| approvals | 承認履歴（監査証跡） |
| tasks | タスク（4値 Enum：`open` / `in_progress` / `resolved` / `closed`） |
| task_comments | タスクコメント |
| task_histories | 変更履歴（`TaskHistoryService` が自動記録） |
| project_budget_histories | `actual_amount` 更新の before/after・更新者・日時 |
| budget_actuals | 実績明細（計上日・費目・摘要・発生元・外部ID・取消元）。`projects.actual_amount` は明細の合計 |
| notifications | アプリ内通知 |

### 将来追加テーブル（計画）

| テーブル | 用途 |
|---|---|
| milestones / project_members / budget_items / 各種 attachments | 機能拡張時に追加 |

### マイグレーション運用（事実ルール）

- **開発初期（ローカル単独）**: ER 確定優先、`create_*` 統合可、`migrate:fresh` 前提でよい
- **共有開始後**: 既存 `create_*` は固定、以降は **`add_*` のみ** で変更
- **切替目安**: レビュー依頼時または本番/検証への初回デプロイ時
- **禁止**: add-only 移行後に過去の `create_*` を書き換えて環境差分を作らない

### 重要な設計判断（データ・フロー）

- **却下 → 再申請**: 新規 `projects` 行。`parent_project_id` で連鎖、`revision` で回数
- **部門管理者が申請者**: 部門承認スキップ → `pending_hq` 直行
- **予算**: 申請時 `estimated_amount` → 本部承認で `budget_amount` 確定（転記）→ 実績は `budget_actuals` に明細で積み上げ、`actual_amount` は明細の合計（`BudgetActualService`）
- **実績明細の登録と取消**: 明細は1件ずつ登録する（支出額は 1 円以上の整数、計上日は承認日から当日まで、費目は外注費・ライセンス費・機材費・その他、摘要は 100 文字以内）。明細は編集・削除しない。訂正は取消で行い、反対の金額で計上日と費目が同じ明細を追加して `reverses_id` で元の明細を指す。取り消せるのは手入力で金額が正の明細だけで、1回限り。登録と取消の後の合計は 0 円以上、確定予算の2倍以下（`BudgetActualService::recordEntry` / `reverseEntry`。定義は `07-actual-entries.md`）
- **予算履歴**: 累計額の変更を `project_budget_histories` に記録し案件詳細の履歴タブへ（明細の登録・取消ごとに1件）
- **月次集計**: ダッシュボードの月次グラフは、明細の計上日（`applied_on`）で月を判定する。定義は `materials/Design/budget-actuals/02-aggregation.md`
- **分析の集計**: 部門別の集計は、承認日が集計期間内の案件を対象にし、実績は集計期間の終了日までの計上を合計する。他の部門の集計値は本部管理者と部門管理者に表示し、案件別の内訳は閲覧範囲（`visibleTo`）だけにする（`App\Services\BudgetAnalysisService`、`App\Support\AnalysisPeriod`。定義は `05-analysis-pages.md`）
- **消費率**: DB カラムではなく `actual_amount / budget_amount * 100` で算出。しきい値との比較は割り算を使わない（`Project::scopeConsumptionAtLeast`。SQLite の整数の割り算による切り捨てを避ける）
- **タスク 4 値・遷移**:
  - `open`（未着手）/ `in_progress` / `resolved`（確認待ち）/ `closed`（完了）
  - 担当者（`assignee_id`）: `in_progress → resolved`
  - 確認者（`reviewer_id`）: `resolved → closed`
- **`reviewer_id`**: nullable FK → users。自動投入タスクの初期確認者は運用ルールに従う（詳細はコード・`design-philosophy.md` 参照可）
- **nullable FK（将来用）**: `tasks.parent_id`、`tasks.milestone_id` 等
- **承認直後**: 初期タスク「実装計画作成」、見積 3 人日、担当 = 申請者（`ApprovalService`）

---

## 6. ナビゲーション・画面構成

### 3 セクション（サイドバー）

| セクション | 内容 |
|------------|------|
| 申請・承認 | 新規申請 / 承認待ち（一覧内）/ 案件一覧・申請タブ |
| 開発管理 | 案件一覧・開発タブ / 案件詳細 / **S-14 タスク一覧** / タスクはモーダル |
| 予算管理 | 案件一覧・予算タブ / 案件詳細の予算タブ（予算情報・費目別の内訳・実績明細）/ 実績の登録・取消のダイアログ |
| 共通 | 通知 / プロフィール |

**サイドバー・ユーザーカードのロール説明文**（2026-05-12）: サイドバー下部のユーザーカードで、ログイン中ユーザーに次の補足文を表示する（表示位置は氏名および `ロール名 / 部門名` の下段）。

- 申請者: 「案件の申請・進捗/予算入力を担当」
- 部門管理者: 「自部門案件の承認と運用を担当」
- 本部管理者: 「全社案件の最終承認と全体閲覧を担当」

**プロフィール（`/profile`）**: 氏名・部署・メール・**ロール**（複数ロールは Spatie のロールを日本語ラベル化し、**` / `（スペース・スラッシュ・スペース）** で連結。例: `申請者 / 部門管理者`）を「アカウント情報（表示のみ）」ブロックに読み取り専用で表示。本人入力（生年月日・性別）は任意編集可。**パスワード変更の UI は本画面に含めない**（簡素化方針）。アカウント削除導線は非表示。

**本部管理者**: タスクは **閲覧のみ**（書き込み不可・未実装含む。正本 `role_feature_matrix_.md` + `implementation_schedule.md`）。

### 案件一覧の列セット（タブ）

| タブ | 主な列 |
|------|--------|
| approval | タイトル / ステータス / 承認ステップ / 申請日 / 部門 / 最終更新 |
| dev | タイトル / 部門 / 主担当 / タスク進捗 / 期限 / 最終更新 |
| budget | タイトル / 部門 / 予算額 / 実績額 / 消費率 / 更新日 |

同一 React コンポーネント + `tab` props で列切替。

---

## 7. ロール別データアクセス

Controller のクエリ分岐 + Spatie + Policy の多層防御。

| 画面 | applicant | dept_manager | hq_manager |
|------|-----------|----------------|------------|
| 案件一覧（申請） | `applicant_id=self` **または** `primary_assignee_id=self`（下書き行は `applicant_id=self` のみ） | `department_id = self.dept` | 全件 |
| 案件一覧（開発） | 自案件（主担当） | 自部門 | 全件 |
| 案件一覧（予算） | 自案件 | 自部門 | 全件 |
| 案件詳細 | 起票・主担当／または同部門の承認済（`ProjectPolicy::view`） | 自部門 | 全件 |
| 新規申請 | ○ | ○（部門承認スキップ） | × |
| 下書き削除（`DELETE /projects/{id}`） | ○（本人・下書き・子案件なし） | × | × |
| 承認待ち一覧 | × | `approvals.level=dept` | `approvals.level=hq` |
| タスク CRUD | 自案件（主担当）※ | 自部門（承認済）※ | 全部門・**閲覧のみ** ※2 |
| 実績明細の登録・取消 | 自案件の主担当（承認済み・予算額の確定が条件） | 自部門の承認済み案件（予算額の確定が条件。`ProjectPolicy::updateBudget`） | ×（閲覧のみ） |

※ 編集権は担当・確認者・主担当にも及ぶ（`ProjectWorkItemPolicy::canEditTaskContent`）。一覧は `Project::scopeVisibleTo` 参照。  
※2 **本部のタスク書き込み禁止**（方針 2026-05-12）。実装状況は `implementation_schedule.md` §3 マスト #9 とコードを照合。  
※3 **S-14（`MemberTaskController`）**: 純粋な `applicant`（部門管理者・本部ロールなし）の **`view=board` / `view=list`** でも、選択部門の **承認済み案件** に属するタスクを **部門単位で一覧**する。閲覧可否は `ProjectWorkItemPolicy::view`、更新・DnD は同 Policy の `update` と `assertStatusTransition` に従う（主担当外は閲覧のみのケースあり）。

---

## 8. 承認フロー

### ステータス遷移（案件）

```
draft → pending_dept → pending_hq → approved
  ↓           ↓             ↓
            rejected     rejected
```

### ApprovalService の責務（概要）

1. `submit`: draft → pending_dept（申請者が部門管理者なら pending_hq）
2. `approveDept`: pending_dept → pending_hq + `approvals`
3. `approveHq`: pending_hq → approved + `budget_amount` 確定 + 初期タスク投入 + 通知
4. `reject`: rejected + `approvals` + 通知

### 承認済み（`approved`）時のシステム挙動

- 案件情報編集ロック（方針どおりコードで担保）
- タスク・進捗入力・実績明細の登録の解禁
- `budget_amount` ← `estimated_amount` 転記

---

## 9. 通知

### 通知タイプ（`App\Enums\NotificationType`）

| 値 | 用途（概要） |
|----|----------------|
| `project_submitted` | 申請・再提出など |
| `project_approved` | 承認完了 |
| `project_rejected` | 却下 |
| `project_returned` | 取り戻し等（Enum に定義。未使用なら将来用） |
| `task_assigned` | 担当割当・変更 |
| `task_completed` | タスク完了（`closed` 等・実装参照） |
| `task_due_soon` | 期限 3 日前 / 当日（`php artisan tasks:notify-due-soon`） |
| `task_resolved` | 確認依頼（`resolved`） |
| `task_reviewed` | 確認 OK（`closed`） |

案件・タスクの発火タイミングの詳細は **`NotificationService`** / **`ApprovalService`** を正とする。

### S-12 通知一覧の導線（実装）

- `NotificationController@index` は **`NotificationActionUrl::resolveActions`** で `projectActionHref` / `taskActionHref` を解決する（`ProjectPolicy` / `ProjectWorkItemPolicy` で閲覧不可なら `null`）。
- **案件系**（`project_*`）: 「案件を開く」のみ → `/projects/{id}?detailTab=apply`。
- **タスク系**（`task_*`）: 「案件を開く」（承認済みは `detailTab=tasks`＝開発タブ）と「タスクを開く」（`meta.task_id` があり閲覧可のとき `detailTab=tasks&taskId={id}`）を横並び表示。
- `Projects/Show.tsx` は `taskId` クエリでタスクタブ表示＋`ProjectTaskDialog` を自動オープンする。

---

## 10. 関連ドキュメント

| 資料 | パス |
|------|------|
| AI 入口（作業ルール・モック一覧） | `materials/Design/AI.md` |
| 要件原文 | `materials/quest/requirements.md` |
| 設計の背景（プレゼン） | `materials/Design/design-philosophy.md` |
| 画面遷移 | `materials/Design/screen_flow.md` |
| ER・区分値 | `materials/Design/er_diagram.md` |
| デザイントークン | `materials/Design/design_system.md` |
| コンポーネント Props | `materials/Design/components_spec.md` |
| ロール×機能 | `materials/Design/role_feature_matrix_.md` |
| デプロイ・検証手順（提出・レビュー用） | `doc/Information.md` |
| 次回作業・マスト改修 | `materials/daily_reports/implementation_schedule.md` |
