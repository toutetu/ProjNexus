# 01. データ設計 — 実績明細（`budget_actuals`）

作成日: 2026-12-01 / 版: 0.2 / 状態: 実装済み（2026-12-01）

2026-12-02 に、[07 追補：支出明細の管理](07-actual-entries.md) で、費目と取消元の列の追加と、累計額の入力の廃止（明細を1件ずつ登録する形への変更）を行った。この資料の本文は 2026-12-01 時点の設計のまま残し、変更した箇所に注記を付けた。

## 1. 設計の目的

- 実績を「いつ・いくら・どこから」の単位で記録し、月別に集計できるようにする。
- 現在の実績入力（累計額の手入力）と、将来の会計システムからの取り込みを、同じ構造で受け止める。
- 既存の画面とクエリが使っている `projects.actual_amount` は残し、変更の範囲を小さくする。

## 2. 現状

| 項目 | 現在の実装 |
|---|---|
| 実績の保存先 | `projects.actual_amount`（案件ごとの累計額）|
| 書き込む処理 | `BudgetController::update` の1か所。入力された累計額で上書きする |
| 変更の記録 | `project_budget_histories` に、変更前と変更後の累計額、更新者、日時を保存する |
| 予算額 | `projects.budget_amount`。本部承認のときに `estimated_amount` から転記する（`ApprovalService`）|

累計額の上書きだけでは、次のことができない。

- 月別の実績を出すこと。履歴の登録日時から逆算はできるが、費用が発生した日と入力した日が一致するとは限らない。
- 会計システムの明細を取り込むこと。会計データは1件ごとの明細で届き、後から訂正されることがある。

`er_diagram.md` と `mockups/s11_policy.md` には、支出を1件ずつ積み上げる方式（`budget_actuals`）が将来の拡張として記載されている。この設計は、その中核を実装する。

## 3. 変更後の構成

```mermaid
erDiagram
  projects ||--o{ budget_actuals : "実績明細"
  projects ||--o{ project_budget_histories : "累計額の変更履歴"
  users ||--o{ budget_actuals : "登録"
  projects {
    bigint id PK
    decimal budget_amount "確定予算"
    decimal actual_amount "実績の合計（明細から再計算）"
    timestamp approved_at
  }
  budget_actuals {
    bigint id PK
    bigint project_id FK
    decimal amount "計上額（負の値は訂正）"
    date applied_on "計上日"
    string source "manual / accounting"
    string external_id "発生元での識別子"
    string description "摘要"
    bigint created_by FK
    timestamp created_at
    timestamp updated_at
  }
  project_budget_histories {
    bigint id PK
    bigint project_id FK
    bigint user_id FK
    bigint old_actual_amount
    bigint new_actual_amount
    timestamp created_at
  }
```

```mermaid
flowchart TD
  A[実績入力画面<br>累計額を入力] --> S[BudgetActualService]
  B[会計システム連携<br>将来] -.-> S
  S --> E[(budget_actuals<br>明細)]
  S --> H[(project_budget_histories<br>変更履歴)]
  E --> T[projects.actual_amount<br>明細の合計]
  E --> D[ダッシュボード<br>計上日で月別に集計]
  T --> L[予算一覧・案件詳細]
```

> 注記（2026-12-02）：実績入力画面は、累計額の入力から、明細を1件ずつ登録する画面（支出額、計上日、費目、摘要）に改めた。取消も同じサービスを通る（[07](07-actual-entries.md) の6章、7章）。

## 4. `budget_actuals`

| カラム | 型 | NULL | 既定値 | 説明 |
|---|---|---|---|---|
| `id` | bigint unsigned | 不可 | | 主キー |
| `project_id` | bigint unsigned | 不可 | | 対象の案件。`projects.id` を参照 |
| `amount` | decimal(15,2) | 不可 | | 計上額（円）。負の値は訂正・取消を表す。0 は登録しない |
| `applied_on` | date | 不可 | | 計上日。月次集計はこの日付で月を判定する |
| `source` | varchar(20) | 不可 | `manual` | 発生元。5章の区分値 |
| `external_id` | varchar(100) | 可 | NULL | 発生元のシステムでの明細の識別子。手入力は NULL |
| `description` | varchar(255) | 可 | NULL | 摘要（用途）|
| `created_by` | bigint unsigned | 可 | NULL | 登録した利用者。`users.id` を参照。会計連携は NULL |
| `created_at` | timestamp | 可 | | 登録日時 |
| `updated_at` | timestamp | 可 | | 更新日時 |

> 注記（2026-12-02）：[07](07-actual-entries.md) の5.1 で、次の2列を追加した（migration `2026_12_03_100000_add_category_and_reversal_to_budget_actuals_table`。既存の行は2列とも NULL）。
>
> | カラム | 型 | NULL | 既定値 | 説明 |
> |---|---|---|---|---|
> | `category` | varchar(20) | 可 | NULL | 費目（`outsourcing`、`license`、`equipment`、`other`）。NULL は未分類 |
> | `reverses_id` | bigint unsigned | 可 | NULL | 取消の明細の場合に、取り消した元の明細の `id` |
>
> `reverses_id` は `budget_actuals.id` を参照する外部キー（元の明細の削除時は NULL）で、一意制約を持つ。画面から登録する摘要（`description`）は 100 文字以内とした。

### 4.1 インデックスと制約

| 種類 | 対象 | 目的 |
|---|---|---|
| 外部キー | `project_id` → `projects.id`（案件の削除時に明細も削除）| 案件と明細の整合 |
| 外部キー | `created_by` → `users.id`（利用者の削除時は NULL）| 登録者の記録 |
| インデックス | (`project_id`, `applied_on`) | 案件ごとの合計、計上日での集計 |
| 一意制約 | (`source`, `external_id`) | 同じ明細の二重登録を防ぐ。`external_id` が NULL の行は制約の対象にならない（MySQL、SQLite とも）|

### 4.2 既存の設計資料との対応

| 既存資料の項目（`er_diagram.md`、`s11_policy.md`）| この設計 |
|---|---|
| `amount` | 同じ。負の値を認める点を追加 |
| `applied_on`／`applied_at`（適用日）| `applied_on`。呼び方は「計上日」とする（README の C4）|
| `purpose`（用途）| `description`。会計システムの摘要も入れるため名称を変える |
| `category`（外注費などの費目）、`memo` | 今回は追加しない。支出明細の入力画面を作るときに追加する |
| `created_by` | 同じ。NULL を認める点を追加 |
| （記載なし）| `source`、`external_id` を追加。会計連携のため |

> 注記（2026-12-02）：`category` は [07](07-actual-entries.md) で追加した。区分は外注費、ライセンス費、機材費、その他の4つ（`App\Enums\BudgetActualCategory`）。`memo` は、摘要で足りるため追加しない。

## 5. 区分値 `source`

DB の型は varchar とし、値は PHP の enum（`App\Enums\BudgetActualSource`）で管理する。`notifications.type` で DB の enum 型を varchar に変更した経緯があるため、同じ方針にする。

| 値 | 表示名 | `external_id` | `created_by` |
|---|---|---|---|
| `manual` | 手入力 | NULL | 入力した利用者 |
| `accounting` | 会計連携 | 必須 | NULL |

## 6. 不変条件

実装とテストで常に保つ条件。

| # | 条件 |
|---|---|
| I1 | 各案件で、`projects.actual_amount` は `budget_actuals.amount` の合計と一致する |
| I2 | `external_id` が NULL でない行は、(`source`, `external_id`) が一意である |
| I3 | 明細を持てるのは、承認済みで予算額が確定している案件だけである |
| I4 | 手入力の明細の `applied_on` は、登録した日以前である |
| I5 | `budget_actuals` への登録・更新・削除は、`BudgetActualService` だけが行う（シーダーと移行処理を除く）|

> 注記（2026-12-02）：[07](07-actual-entries.md) の5.3 で、I6〜I11 を加えた。画面から登録する明細の条件（I6）、取消の条件（I7〜I9）、登録と取消の後の合計の範囲（0 円以上、確定予算の2倍以下。I10）、計上日の範囲（承認日以降、登録した日以前。I11）である。I1〜I5 は維持している。

## 7. `projects.actual_amount` の位置づけ

- 明細の合計を保存する列とする。値の正は明細であり、この列はいつでも明細から再計算できる。
- 列を残す理由は、既存の処理がこの列を直接使っているためである。予算一覧の絞り込み（消費率の帯）、合計、並べ替え、案件詳細の表示、ダッシュボードの KPI が該当する。
- 更新は、明細を登録した同じトランザクションの中で行う。差額を足すのではなく、明細の合計を計算し直して書き込む。

## 8. `project_budget_histories` との役割分担

| テーブル | 役割 | 書き込む契機 |
|---|---|---|
| `budget_actuals` | 金額の明細。集計の元になる | 手入力、会計連携（将来）|
| `project_budget_histories` | 累計額を誰がいつ変更したかの記録。案件詳細の「履歴」タブに表示する | 手入力で累計額が変わったとき（現行どおり）|

履歴テーブルの構造は変更しない。会計連携による変更を履歴に残すかどうかは、連携の設計で決める。

> 注記（2026-12-02）：累計額の入力の廃止後は、明細の登録と取消のたびに、変更前と変更後の累計額を1件記録する（[07](07-actual-entries.md) の6.1）。履歴タブの表示（「予算実績を更新」）は変えていない。

## 9. `BudgetActualService`

### 9.1 入口

| メソッド | 用途 | 今回 |
|---|---|---|
| `recordManualTotal(Project $project, int $newTotal, User $actor): ?BudgetActual` | 累計額の手入力を、差額の明細として登録する。差額が 0 のときは何もせず NULL を返す | 実装する |
| `recalculate(Project $project): void` | 明細の合計を `projects.actual_amount` に書き込む | 実装する |
| `upsertExternal(...)` | 発生元の識別子で明細を追加・更新する | 将来（[04](04-accounting-integration.md)）|

> 注記（2026-12-02）：`recordManualTotal` は削除し、`recordEntry`（明細を1件登録する）と `reverseEntry`（反対の金額の明細を登録して取り消す）を追加した。どちらも案件の行をロックし、合計の書き込みと変更履歴の記録を同じトランザクションで行う（[07](07-actual-entries.md) の6.1）。9.2 は、削除前の処理の記録として残す。

### 9.2 `recordManualTotal` の処理

1. トランザクションを開始する。
2. 案件の行を更新ロック付きで取得する（`lockForUpdate`）。
3. 承認済みで予算額が確定していることを確認する（I3）。満たさない場合は例外とする。
4. 明細の合計を計算し、`差額 = 入力された累計額 − 現在の合計` を求める。
5. 差額が 0 の場合は、何も登録せずに終了する。
6. 明細を1件登録する。

   | 項目 | 値 |
   |---|---|
   | `amount` | 差額（負の値もある）|
   | `applied_on` | 当日（アプリのタイムゾーン）|
   | `source` | `manual` |
   | `description` | 「実績額の更新（累計入力）」|
   | `created_by` | 入力した利用者 |

7. `projects.actual_amount` に、明細の合計を書き込む（I1）。
8. `project_budget_histories` に、変更前と変更後の累計額、利用者を記録する（現行と同じ内容）。
9. トランザクションを確定する。

### 9.3 同時実行

- 同じ案件への登録は、2 の行ロックで直列化する。将来の連携処理と手入力が重なっても、合計は明細と一致する。
- SQLite は行ロックを持たないが、書き込みトランザクションが直列に実行されるため、同じ結果になる。

### 9.4 入力値の検査

- 累計額の範囲（0 以上、予算額の2倍以下、整数）は、現行どおり `BudgetController` のバリデーションで検査する。
- サービスは、案件の状態（I3）と差額の有無だけを検査する。

> 注記（2026-12-02）：入力の検査は `StoreBudgetActualRequest` に移した（支出額、計上日、費目、摘要。[07](07-actual-entries.md) の6.3）。サービスは、案件の状態（I3）に加え、合計の範囲（I10）、計上日の範囲（I11）、取消の条件（I8、I9）を検査し、規則に反する場合は `App\Exceptions\BudgetActualRuleException` を送出する。

## 10. 実績入力（`BudgetController`）の変更

| 項目 | 現行 | 変更後 |
|---|---|---|
| 入力 | 累計額（`actual_amount`）| 変更なし |
| 権限（`canUpdateBudget`）| 主担当、または同じ部門の部門管理者。承認済みで予算額あり | 変更なし |
| 保存 | `projects.actual_amount` を上書きし、履歴を登録 | `BudgetActualService::recordManualTotal` を呼ぶ |
| 画面の遷移とメッセージ | 「予算実績を更新しました。」 | 変更なし |

画面（`BudgetActualDialog.tsx`）は変更しない。

> 注記（2026-12-02）：累計額の入力（`PUT /projects/{project}/budget`、`projects.budget.update`、`BudgetController::update`）は廃止した。代わりに、明細の登録（`POST /projects/{project}/budget-actuals`）と取消（`POST /projects/{project}/budget-actuals/{budgetActual}/reverse`）を追加した。権限の判定は `ProjectPolicy::updateBudget` に移した（条件は変えていない）。画面（`BudgetActualDialog.tsx`）は作り直し、完了のメッセージは「実績を登録しました。」「実績を取り消しました。」とした（[07](07-actual-entries.md) の6章、7章）。

## 11. 既存データの移行

テーブルを作成する migration の中で、既存の実績額を明細に移す。対象は `actual_amount` が 0 でない案件。

1. その案件の `project_budget_histories` を、登録日時の順に読む。
2. 履歴ごとに、`変更後 − 変更前`（変更前が NULL の場合は 0 とする）を差額として、明細を1件作る。計上日は履歴の登録日、登録者は履歴の利用者とする。差額が 0 の履歴は対象にしない。
3. `actual_amount − 2 で作った明細の合計` を残額とする。残額が 0 でない場合は、明細を1件追加する。計上日は承認日（`approved_at`。NULL の場合は `created_at`）、登録者は NULL とする。
4. 作成する明細は、`source` を `manual`、`external_id` を NULL とする。摘要は「移行：更新履歴から作成」（2）、「移行：履歴のない実績額」（3）とする。

| 例 | 実績額 | 履歴 | 作成される明細 |
|---|---:|---|---|
| 履歴なし | 2,340,000 | なし | 2,340,000（承認日）|
| 履歴が最初からある | 1,500,000 | 0 → 1,000,000（10/05）、1,000,000 → 1,500,000（11/20）| 1,000,000（10/05）、500,000（11/20）|
| 途中から履歴がある | 1,500,000 | 800,000 → 1,500,000（11/20）| 700,000（11/20）、800,000（承認日）|

- 移行後は、すべての案件で I1 が成り立つ。
- 取り消し（`down`）は、テーブルの削除だけを行う。`actual_amount` は変更しないため、累計額は失われない。
- デモデータは [03](03-demo-data.md) のシーダーで作り直すため、移行の対象になるのは、利用者が画面から登録した実績と、再投入前の既存データである。

## 12. モデルとリレーション

| クラス | 内容 |
|---|---|
| `App\Models\BudgetActual` | テーブル `budget_actuals`。`amount` は decimal、`applied_on` は date、`source` は enum に変換する。`project()`、`creator()` |
| `App\Enums\BudgetActualSource` | `Manual`、`Accounting`。表示名を返す `label()` |
| `App\Models\Project` | `budgetActuals()` を追加する |

> 注記（2026-12-02）：`BudgetActual` は、`category` を `App\Enums\BudgetActualCategory`（`label()` で表示名を返す）に変換し、取消元の明細 `reverses()` と、取消の明細 `reversal()` のリレーションを持つ（[07](07-actual-entries.md) の5章）。

## 13. 削除時の動作

| 操作 | 明細 |
|---|---|
| 案件の削除（下書きの削除、シーダーの再投入）| 外部キーにより削除される |
| 利用者の削除 | 明細は残り、`created_by` が NULL になる |
| 明細だけの削除 | 画面からは行えない。訂正は負の明細で行う |

> 注記（2026-12-02）：画面からの訂正は、明細の取消（反対の金額の明細を追加し、`reverses_id` で元の明細を指す）で行う。取消の組を含む案件を削除した場合も、明細はすべて削除される（[07](07-actual-entries.md) の T-E10）。

## 14. テスト観点

| # | 観点 |
|---|---|
| T-D1 | 累計額を入力すると、差額の明細が1件でき、`actual_amount` と明細の合計が一致する |
| T-D2 | 同じ累計額を再び入力しても、明細と履歴は増えない |
| T-D3 | 累計額を下げると、負の明細ができ、合計が一致する |
| T-D4 | 履歴に、変更前と変更後の累計額、利用者が現行どおり記録される |
| T-D5 | 承認済みでない案件、予算額のない案件には登録できない |
| T-D6 | (`source`, `external_id`) が重複する明細は登録できない |
| T-D7 | 案件を削除すると明細も削除される |
| T-D8 | 移行：11章の3つの例で、作成される明細と合計が表のとおりになる |
| T-D9 | 既存の実績入力のテスト（権限、バリデーション、遷移）が変更後も成功する |

> 注記（2026-12-02）：累計額の入力の廃止に伴い、T-D1〜T-D4 と T-D9 は、[07](07-actual-entries.md) の T-E1〜T-E7 に置き換えた。T-D5〜T-D8 は維持している。

## 15. 実装時の確認事項

- `amount` は符号付きの decimal とする。`project_budget_histories` の金額列は符号なしの整数だが、累計額は負にならないため変更しない。
- 金額を整数で保存した場合、SQLite は列を整数として扱う。割り算を含む式は [02](02-aggregation.md) の5章の書き方にする。
- 計上日の「当日」は、アプリのタイムゾーン（`Asia/Tokyo`）で求める。
- 移行処理は、モデルではなくクエリビルダーで書く。将来モデルが変わっても、過去の migration が動くようにするため。
