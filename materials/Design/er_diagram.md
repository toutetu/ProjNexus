# ER図（v7） - 開発管理統合アプリケーション

> **正本の役割**: 画面・URL・権限フローは **`system_spec.md`**、Cursor 向け入口は **`AI.md`**。本ファイルは **業務テーブルの列・型・区分値・Mermaid ER** を詳細に記す。実装変更後はマイグレーションと突き合わせて本ファイルを更新する。

提出は、ER図をPDF形式で作成して提出すること

## テーブル一覧（業務11テーブル）

`system_spec.md` §5 の **業務コア9**（`project_attachments` を除く）に、**案件申請のファイル添付**用の `project_attachments` と、**実績明細**の `budget_actuals`（2026-12 追加）を加えた **計11** を業務スコープとする。

| # | テーブル名 | 説明 |
|---|--------|------|
| 1 | departments | 部門 |
| 2 | users | ユーザー（`birthdate` / `gender` はプロフィール任意項目） |
| 3 | projects | 案件（予算・主担当・承認ステータス含む） |
| 4 | approvals | 承認履歴 |
| 5 | tasks | タスク（Backlog風・Eloquent は `ProjectWorkItem`） |
| 6 | task_comments | タスクコメント |
| 7 | task_histories | タスク変更履歴 |
| 8 | project_budget_histories | 予算実績（`actual_amount`）更新の監査 |
| 9 | notifications | アプリ内通知 |
| 10 | project_attachments | 案件申請のファイル添付（`storage/app/project_attachments/`） |
| 11 | budget_actuals | 実績明細（計上日・費目・摘要・発生元・外部ID・取消元）。`projects.actual_amount` は明細の合計 |

### 補足（図に含めないテーブル）

| 区分 | テーブル例 | 備考 |
|------|------------|------|
| フレームワーク | `cache` / `cache_locks` / `jobs` / `job_batches` / `failed_jobs` / `sessions` / `password_reset_tokens` | Laravel 標準 |
| 権限（Spatie） | `roles` / `permissions` / `model_has_roles` / `model_has_permissions` / `role_has_permissions` | **ロール・権限の運用上の正**。シーダーは `syncRoles`。`users.role` 列は互換用 ENUM が残存するが、表示・認可は Spatie を正とする |

## 将来拡張用の nullable FK カラム（既存テーブルに配置済み）

| カラム | テーブル | 将来追加するテーブル | 用途 |
|--------|---------|-----------------|------|
| tasks.parent_id | tasks | — (自己参照) | 親子タスク管理 |
| tasks.milestone_id | tasks | milestones | ガントチャート対応 |

## 将来追加するテーブル（機能実装時に作成）

| テーブル | 用途 | 既存テーブルへの影響 |
|---------|------|-----------------|
| milestones | マイルストーン管理・ガントチャート | tasks.milestone_id で参照 |
| project_members | 案件へのメンバーアサイン | project_id + user_id の中間テーブル |
| budget_items | 費目別予算管理（`budget_actuals` と組み合わせて費目ごとの予算・実績管理） | project_id で参照 |
| task_attachments | タスクへのファイル添付 | task_id で参照 |
| project_comments | 案件レベルのコメント | project_id で参照 |

> **実績の持ち方（2026-12 変更）**：課題2 で計画していた `budget_actuals` を実装し、実績を明細で積み上げる **追加方式** に移行した。`projects.actual_amount` は明細の合計を保存する列として残す。2026-12-02 から、実績は明細を1件ずつ登録する（支出額・計上日・費目・摘要）。累計額の入力は廃止した。訂正は取消（反対の金額の明細を追加し、`reverses_id` で元の明細を指す）で行い、明細は編集・削除しない。詳細は `materials/Design/budget-actuals/01-database-design.md` と `07-actual-entries.md`。メモの列は、摘要で足りるため追加しない。


## ER図

```mermaid
erDiagram
  departments {
    bigint id PK
    string name "部門名"
    string type "department / headquarters(default department)"
    timestamp created_at
    timestamp updated_at
  }
  users {
    bigint id PK
    string name "氏名"
    string email "メールアドレス(unique)"
    date birthdate "生年月日(nullable・プロフィール)"
    string gender "性別(nullable・プロフィール)"
    string password "パスワード(ハッシュ)"
    enum role "互換用ENUM・権限はSpatieを正"
    bigint department_id FK "所属部門(nullable)"
    timestamp email_verified_at "nullable"
    string remember_token "nullable"
    timestamp created_at
    timestamp updated_at
  }
  projects {
    bigint id PK
    bigint parent_project_id FK "元案件(nullable・再申請元)"
    unsigned_int revision "申請回数(初回=1)"
    string project_code "案件コード(nullable, unique)"
    string title "案件名"
    text purpose "目的・概要(nullable)"
    text description "詳細説明(nullable)"
    decimal estimated_amount "概算予算(申請時)"
    unsigned_int estimated_days "概算工数・人日(nullable)"
    decimal budget_amount "確定予算額(nullable)"
    decimal actual_amount "実績額(課題1=上書き/課題2=SUM集計)"
    bigint department_id FK "担当部門"
    bigint applicant_id FK "申請者"
    bigint primary_assignee_id FK "主担当(nullable・承認後に決定)"
    string status "ProjectStatusの値・indexed"
    timestamp submitted_at "申請日時(nullable)"
    timestamp approved_at "最終承認日時(nullable)"
    timestamp rejected_at "却下日時(nullable)"
    timestamp created_at
    timestamp updated_at
  }
  approvals {
    bigint id PK
    bigint project_id FK "対象案件"
    bigint approver_id FK "承認者"
    enum level "dept(部門承認) / hq(本部承認)"
    enum action "ApprovalAction"
    enum status "approved / rejected(nullable)"
    text comment "承認・却下コメント(nullable)"
    timestamp acted_at "操作日時(nullable)"
    timestamp created_at
    timestamp updated_at
  }
  tasks {
    bigint id PK
    bigint project_id FK "所属案件"
    bigint parent_id FK "親タスク(nullable)"
    bigint assignee_id FK "担当者(nullable)"
    bigint reviewer_id FK "確認者(nullable・4値運用)"
    bigint created_by FK "作成者"
    bigint milestone_id FK "マイルストーン(nullable・未接続FK)"
    string title "タスク名"
    text description "詳細説明(nullable)"
    enum task_type "bug / feature / improvement / task"
    enum priority "high / medium / low"
    enum category "design / implementation / test 等(nullable)"
    enum status "open / in_progress / resolved / closed"
    tinyint progress_rate "進捗率(0-100)"
    decimal estimated_days "見積工数(nullable)"
    decimal actual_days "実績工数"
    date start_date "開始日(nullable)"
    date due_date "期限(nullable)"
    timestamp created_at
    timestamp updated_at
  }
  task_comments {
    bigint id PK
    bigint task_id FK "対象タスク"
    bigint user_id FK "投稿者"
    text body "コメント本文"
    timestamp created_at
    timestamp updated_at
  }
  task_histories {
    bigint id PK
    bigint task_id FK "対象タスク"
    bigint user_id FK "変更者"
    string field_name "変更されたフィールド名"
    text old_value "変更前(nullable)"
    text new_value "変更後(nullable)"
    timestamp created_at
  }
  project_budget_histories {
    bigint id PK
    bigint project_id FK "対象案件"
    bigint user_id FK "更新者(nullable)"
    unsigned_bigint old_actual_amount "更新前実績(nullable・実装は整数型)"
    unsigned_bigint new_actual_amount "更新後実績(実装は整数型)"
    timestamp created_at
    timestamp updated_at
  }
  budget_actuals {
    bigint id PK
    bigint project_id FK "対象案件"
    decimal amount "計上額(負の値は訂正・取消)"
    date applied_on "計上日(月次集計の基準)"
    string category "費目(nullable・NULLは未分類)"
    string source "発生元 manual / accounting"
    string external_id "発生元での識別子(nullable)"
    bigint reverses_id FK "取消元の明細(nullable・unique)"
    string description "摘要(nullable)"
    bigint created_by FK "登録者(nullable)"
    timestamp created_at
    timestamp updated_at
  }
  project_attachments {
    bigint id PK
    bigint project_id FK "対象案件"
    string original_filename "元ファイル名"
    string stored_path "保存パス"
    string mime_type "MIME(nullable)"
    unsigned_bigint size_bytes "バイト数"
    bigint uploaded_by FK "アップロードユーザー(nullable)"
    timestamp created_at
    timestamp updated_at
  }
  notifications {
    bigint id PK
    bigint user_id FK "通知先ユーザー"
    bigint project_id FK "関連案件(nullable)"
    string type "通知種別(MySQLはVARCHAR64・SQLiteはENUM)"
    string title "通知タイトル"
    text body "通知本文(nullable)"
    text message "互換メッセージ(nullable)"
    json meta "追加情報(nullable)"
    timestamp read_at "既読日時(nullable)"
    boolean is_read "既読フラグ"
    timestamp created_at
    timestamp updated_at
  }

  departments ||--o{ users : "所属"
  departments ||--o{ projects : "担当"
  users ||--o{ projects : "申請"
  users ||--o{ projects : "主担当"
  users ||--o{ approvals : "承認"
  users ||--o{ tasks : "担当"
  users ||--o{ tasks : "確認"
  users ||--o{ tasks : "作成"
  users ||--o{ task_comments : "投稿"
  users ||--o{ task_histories : "変更"
  users ||--o{ project_budget_histories : "予算更新"
  users ||--o{ budget_actuals : "実績登録"
  users ||--o{ project_attachments : "添付アップロード"
  users ||--o{ notifications : "受信"
  projects ||--o{ approvals : "承認履歴"
  projects ||--o{ tasks : "タスク"
  projects ||--o{ project_budget_histories : "予算実績履歴"
  projects ||--o{ budget_actuals : "実績明細"
  budget_actuals |o--o| budget_actuals : "取消"
  projects ||--o{ project_attachments : "ファイル添付"
  projects ||--o{ notifications : "通知"
  projects o|--o{ projects : "再申請"
  tasks ||--o{ tasks : "親子"
  tasks ||--o{ task_comments : "コメント"
  tasks ||--o{ task_histories : "変更履歴"
```

### users.role と Spatie

| 項目 | 内容 |
|------|------|
| DB | `users.role` は `enum('applicant','dept_manager','hq_manager')` で残存 |
| 運用の正 | **Spatie**（`model_has_roles` ↔ `roles`）。複数ロールもあり得る。プロフィール表示は Enum ラベル化して ` / ` 連結（`system_spec.md` §6） |
| シーダー | `UserSeeder` で `syncRoles` を使用 |

### notifications.type（DB型の差）

| ドライバ | 定義 | 備考 |
|----------|------|------|
| SQLite（PHPUnit 等） | 作成 migration 由来の CHECK 付き相当の **ENUM** | `App\Enums\NotificationType::values()` と一致必須 |
| MySQL（本番想定） | `2026_05_08_120000_notifications_type_to_varchar_mysql` で **VARCHAR(64)** | PHP Enum と列定義のずれによる INSERT 失敗を防ぐ（`Information.md` §4.1 参照） |

### task_histories（実装対応）

| 項目 | 内容 |
|------|------|
| Eloquent | `App\Models\ProjectTaskHistory`（テーブル名 `task_histories`） |
| サービス | `App\Services\TaskHistoryService` |
| 記録タイミング | タスクの作成・更新（`ProjectTaskController`）、本部承認直後の初期タスク作成（`ApprovalService`） |
| 追跡フィールド | `status`, `progress_rate`, `assignee_id`, `due_date`, `priority`（`title` / `description` / `task_type` は対象外） |
| `old_value` / `new_value` | 画面表示と揃えた文字列（例: 未着手、担当者氏名、`Y-m-d` 形式の期日、`45%`）。作成時は項目ごとに `old_value` を null、`new_value` に現在値 |
| マイグレーション | `updated_at` 列なし（`created_at` のみ） |

### project_budget_histories（実装対応）

| 項目 | 内容 |
|------|------|
| Eloquent | `App\Models\ProjectBudgetHistory`（テーブル名 `project_budget_histories`） |
| 記録タイミング | 実績明細の登録（`BudgetController@store` → `BudgetActualService::recordEntry`）と取消（`BudgetController@reverse` → `BudgetActualService::reverseEntry`）のたびに1件。明細と同じトランザクションで記録する（2026-12-02 の変更前は、累計額の入力 `BudgetController@update` で記録していた） |
| 記録内容 | `old_actual_amount` / `new_actual_amount` / `user_id` / `created_at` |
| 表示先 | `Projects/Show` の履歴タブ（「予算実績を更新」イベントとして時系列表示） |
| 型 | `old_actual_amount` / `new_actual_amount` は migration 上 **unsignedBigInteger**（`projects.actual_amount` の decimal(15,2) とは型が異なる。円の整数表現として運用） |

### budget_actuals（実装対応）

| 項目 | 内容 |
|------|------|
| Eloquent | `App\Models\BudgetActual`。発生元は `App\Enums\BudgetActualSource`（`manual` / `accounting`）、費目は `App\Enums\BudgetActualCategory`（下の区分値）。計上日は `App\Casts\DateOnly` で `Y-m-d` のまま保存。取消元 `reverses()`、取消の明細 `reversal()` |
| 書き込み | `App\Services\BudgetActualService` だけが行う（シーダーと移行処理を除く）。登録（`recordEntry`）と取消（`reverseEntry`）と同じトランザクションで `projects.actual_amount` を明細の合計に更新する。明細は編集・削除しない |
| 取消 | 反対の金額で、計上日と費目が元の明細と同じ明細を追加し、`reverses_id` で元の明細を指す。摘要は「取消：（元の摘要）」。取り消せるのは、手入力で金額が正の、取消ではない明細だけで、1回限り |
| 制約 | (`project_id`, `applied_on`) にインデックス、(`source`, `external_id`) に一意制約。`reverses_id` は自身の `id` への外部キー（元の明細の削除時は NULL）と一意制約。案件の削除で明細も削除 |
| 集計 | ダッシュボードの月次グラフは `applied_on` で月を判定する（`DashboardController`） |
| 移行 | migration `2026_12_01_100000_create_budget_actuals_table` が、既存の実績額を更新履歴と残額から明細に移す。`2026_12_03_100000_add_category_and_reversal_to_budget_actuals_table` が `category` と `reverses_id` を追加する（既存の行は NULL のまま） |
| 設計 | `materials/Design/budget-actuals/01-database-design.md`、`07-actual-entries.md` |

---

## ステータス・区分値一覧

### projects.status（DBは string・値は `App\Enums\ProjectStatus` に準拠）

| 値 | 説明 |
|---|------|
| draft | 下書き |
| pending_dept | 部門承認待ち |
| pending_hq | 本部承認待ち |
| approved | 承認済み・開発中 |
| rejected | 却下 |

### departments.type
| 値 | 説明 |
|---|---|
| department | 一般部門 |
| headquarters | 本部 |

### users.role（列・デフォルト申請者。表示・認可は Spatie を正）
| 値 | 説明 |
|---|---|
| applicant | 申請者 |
| dept_manager | 部門管理者 |
| hq_manager | 本部管理者 |

### tasks.task_type
| 値 | 説明 |
|---|---|
| task | タスク（デフォルト） |
| bug | バグ |
| feature | 機能追加 |
| improvement | 改善 |

### tasks.priority
| 値 | 説明 |
|---|---|
| high | 高 |
| medium | 中（デフォルト） |
| low | 低 |

### tasks.status（Backlog 風・4値）

| 値 | 説明 | 課題1 | 課題2 |
|---|---|:---:|:---:|
| open | 未着手（未対応） | ✅ 使用 | ✅ 使用 |
| in_progress | 進行中（処理中） | ✅ 使用 | ✅ 使用 |
| resolved | 確認待ち（実装者の完了報告後・確認者の確認前） | ✅ 使用 | ✅ 使用 |
| closed | 完了（確認者OK後） | ✅ 使用 | ✅ 使用 |

**運用（4値・課題1 で完全実装）**：
- 実装者（`assignee_id`）が作業完了したら **`in_progress → resolved`**（「完了報告」）
- 確認者（`reviewer_id`）が内容確認して **`resolved → closed`**（「確認OK」）
- UI のチップは「未着手 / 進行中 / 確認待ち / 完了」の 4 つ
- `reviewer_id` カラムは **課題1 で追加**（migration で nullable FK→users）。本部承認時の自動タスクでは申請者の所属部門の管理者を初期値、ユーザー作成タスクでは S-10 モーダルで明示選択
- 4値運用に伴い通知タイプ `task_resolved` / `task_reviewed` を追加（`NotificationType` enum）

**Policy（権限分岐）**：
- `in_progress → resolved`: 担当者（`assignee_id = self`）のみ
- `resolved → closed`: 確認者（`reviewer_id = self`）のみ
- 逆遷移（`closed → open` 等）: **部門管理者のみ**（本部管理者はタスク閲覧のみの方針のため再オープンは行わない。実装は `implementation_schedule.md` §3 必須項）

### tasks.category（課題1 では未使用・将来拡張用）

| 値 | 説明 |
|---|---|
| design | 設計 |
| implementation | 実装 |
| test | テスト |
| documentation | ドキュメント |
| other | その他 |

> **課題1**：DB カラムは nullable で残すが、UI には表示しない（S-10 のフォームに入力欄なし）。  
> **課題2**：Backlog のカテゴリ機能として UI に追加し、フィルタ・集計軸に活用。

### budget_actuals.source（`App\Enums\BudgetActualSource`・DBは varchar）

| 値 | 説明 |
|---|------|
| manual | 手入力（画面からの登録・取消） |
| accounting | 会計連携（将来。`external_id` 必須） |

### budget_actuals.category（`App\Enums\BudgetActualCategory`・DBは varchar(20)・2026-12-02 追加）

| 値 | 説明 |
|---|------|
| outsourcing | 外注費 |
| license | ライセンス費 |
| equipment | 機材費 |
| other | その他 |
| NULL | 未分類（費目の追加より前に登録された明細） |

### approvals.level
| 値 | 説明 |
|---|---|
| dept | 部門承認（一次承認） |
| hq | 本部承認（最終承認） |

### notifications.type（`App\Enums\NotificationType`・DBは上記「notifications.type」参照）

| 値 | 説明 |
|---|---|
| project_submitted | 申請提出 |
| project_approved | 承認完了 |
| project_rejected | 却下 |
| project_returned | 申請取り戻し |
| task_assigned | タスク担当アサイン |
| task_due_soon | タスク期限間近 |
| task_resolved | タスク完了報告（確認者宛・4値運用） |
| task_reviewed | タスク確認OK（実装者・申請者宛・4値運用） |
| task_completed | タスク完了（互換維持） |

**課題2（未実装・ER上の予定）**

| 値 | 説明 |
|---|---|
| budget_alert | 予算アラート（閾値超過通知） |

> **budget_alert** は **設計上の追加予定**。現行 `NotificationType` enum / 通知生成には未含む。実装時は NTF-01 に従い enum・マイグレ・発火ロジックを追加する。

## 実装差分の対応スケジュール（ER図準拠）

| ID | 変更内容 | 対象 | 優先度 | 予定時期 |
|---|---|---|---|---|
| NTF-01 | `notifications.type` に `budget_alert` を追加 | `app/Enums/NotificationType.php` / enum更新migration / 通知生成ロジック | 中 | 課題2着手時（`budget_actuals` 実装と同スプリント） |
| NTF-02 | 予算閾値到達時に `budget_alert` を発火 | Budgetサービス層・通知配信処理 | 中 | NTF-01 完了直後 |

---

## ロールとデータアクセス範囲

| ロール | 説明 | データアクセス範囲 |
|--------|------|----------------|
| applicant | 申請者 | 自身の案件・タスクのみ（一覧・閲覧の例外は `ProjectPolicy` / `scopeVisibleTo`・`role_feature_matrix_.md` 参照） |
| dept_manager | 部門管理者 | 自部門の全案件・タスク |
| hq_manager | 本部管理者 | 全部門の全案件・**タスクは閲覧のみ**（作成・更新・削除・ステータス変更・コメント投稿は不可・方針。実装は `materials/daily_reports/implementation_schedule.md` §3 必須項） |

## 承認フロー

```
申請者(draft) → 部門管理者(pending_dept) → 本部管理者(pending_hq) → 承認(approved)
                     ↓ 却下                        ↓ 却下
                  rejected                       rejected
                  (申請者が revision+1 で再申請)
```

## 開発管理フェーズへの移行

projects.status が approved になった時点で以下が解禁される：

| 操作 | 承認前（draft〜pending） | 承認後（approved） |
|------|:---:|:---:|
| 案件情報の編集 | ○（申請者のみ） | ✕（確定済み） |
| タスクの作成・編集 | ✕ | ○（本部管理者は **閲覧のみ**・方針。実装は `implementation_schedule.md` §3 マスト #9） |
| 予算額（budget_amount）の確定 | ✕ | ○（承認時に自動設定） |
| 実績明細の登録・取消（actual_amount は明細の合計） | ✕ | ○（主担当、または同じ部門の部門管理者。予算額の確定が条件。本部管理者は閲覧のみ。`ProjectPolicy::updateBudget`） |
| 進捗率の更新 | ✕ | ○（本部管理者はタスク閲覧のみのため対象外） |

## 予算管理

### 共通（課題1・2 とも）
- `estimated_amount`: 申請時の概算予算
- `budget_amount`: 承認後の確定予算額（承認時に estimated_amount から転記）
- `actual_amount`: 実績額
- 消費率: `actual_amount / budget_amount × 100` で算出

### 現在の実装 - 実績明細の追加方式（2026-12 から）
- 実績は `budget_actuals` に明細として積み上げる。`projects.actual_amount` は明細の合計を保存する列
- 2026-12-02 から、S-11 の登録のダイアログ（題「実績の登録」）で、支出額・計上日・費目・摘要を入力し、明細を1件登録する（`BudgetActualService::recordEntry`）。計上日は承認日から当日まで。登録後の合計は確定予算の2倍以下
- 明細は編集・削除しない。訂正は、案件詳細の予算タブの「取消」で行う（反対の金額の明細を追加。`BudgetActualService::reverseEntry`）
- 更新監査のため、`project_budget_histories` にも累計額の変更を記録する（登録・取消ごとに1件）
- ダッシュボードの月次グラフは、明細の計上日で月別に集計する（累計予算と累計実績）
- 2026-12-02 の変更前は、S-11 で累計額を入力し、現在の合計との差額を明細1件として登録していた（`recordManualTotal`。廃止）

### 以前の実装 - 上書き方式（課題1）
- `projects.actual_amount` をユーザーが直接更新（累計額を入力）し、`project_budget_histories` に更新履歴を保存していた
- 既存の実績額は、migration で明細に移行した

### 今後の拡張
- 費目別予算管理 → `budget_items` テーブル追加
- ダッシュボードと分析ページでの費目別の集計
- 会計システムとの連携 → `budget_actuals.source = accounting` の明細として取り込む（`materials/Design/budget-actuals/04-accounting-integration.md`）
