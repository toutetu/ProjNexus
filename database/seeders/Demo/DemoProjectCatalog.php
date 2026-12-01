<?php

namespace Database\Seeders\Demo;

use App\Enums\ProjectStatus;

/**
 * デモ案件の定義（45件）。ProjectSeeder と DemoWorkloadSeeder の両方から参照する。
 *
 * 仕様: materials/Design/budget-actuals/03-demo-data.md
 * - 日付は DemoCalendar の記法（[n, dd] = M-n/dd、['D', n] = D-n）
 * - 既存の案件コード・案件名・シナリオ・金額は維持し、日付だけを過去12か月に分散している
 *
 * 各定義のキー
 * - code, scenario, title, purpose, description, applicant（DemoUsers の呼び名）
 * - route: normal（部門承認→本部承認）/ direct（本部直行。申請者が部門管理者）
 * - status, estimated_amount, estimated_days, budget, actual, revision, parent（再申請元の案件コード）
 * - created, submitted, dept_decision（部門の承認）, final_decision（本部の承認、または却下）, completed
 * - rejected_by: dept / hq（却下した段階）
 * - comments: ['dept' => 部門のコメント, 'final' => 本部の承認または却下のコメント]
 * - keyword, months, entry_day, delayed, extras: 承認済み案件のタスクと実績入力の作成に使う（5章・4章）
 */
final class DemoProjectCatalog
{
    private const DEFAULTS = [
        'route' => 'normal',
        'budget' => null,
        'actual' => 0,
        'revision' => 1,
        'parent' => null,
        'submitted' => null,
        'dept_decision' => null,
        'final_decision' => null,
        'completed' => null,
        'rejected_by' => null,
        'comments' => [],
        'keyword' => null,
        'months' => null,
        'entry_day' => null,
        'delayed' => false,
        'extras' => 0,
    ];

    /** 追加した完了案件・承認直後の案件の承認コメント */
    private const ADDED_COMMENTS = ['dept' => '部門承認。', 'final' => '本部承認。予算確定。'];

    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        return [...self::seedProjects(), ...self::demoProjects()];
    }

    /**
     * PRJ-SEED-*（ProjectSeeder が作成する）。再申請元は再申請の案件より前に並べる。
     *
     * @return list<array<string, mixed>>
     */
    public static function seedProjects(): array
    {
        return array_map(static fn (array $definition) => [...self::DEFAULTS, ...$definition], [
            // P-01: 下書き（一般申請者起票）
            ['code' => 'PRJ-SEED-0001', 'scenario' => 'P-01', 'title' => '設備点検モバイル入力 PoC', 'applicant' => 'kobayashi',
                'purpose' => '現場入力の転記作業を削減する', 'description' => '紙運用との差分を試作で検証する。',
                'status' => ProjectStatus::Draft, 'estimated_amount' => 1_200_000, 'estimated_days' => 35, 'created' => ['D', 7]],
            ['code' => 'PRJ-SEED-0002', 'scenario' => 'P-01', 'title' => '工程進捗の自動集計 PoC', 'applicant' => 'jiro',
                'purpose' => '現場入力の転記作業を削減する', 'description' => '紙運用との差分を試作で検証する。',
                'status' => ProjectStatus::Draft, 'estimated_amount' => 1_500_000, 'estimated_days' => 42, 'created' => ['D', 13]],

            // P-02: 下書き（部門管理者起票）
            ['code' => 'PRJ-SEED-0003', 'scenario' => 'P-02', 'title' => '開発1部 部門長起案：QA ダッシュボード', 'applicant' => 'natsume', 'route' => 'direct',
                'purpose' => '部門内の運用改善', 'description' => '部門管理者が直接起案した下書き。',
                'status' => ProjectStatus::Draft, 'estimated_amount' => 2_200_000, 'estimated_days' => 50, 'created' => ['D', 5]],
            ['code' => 'PRJ-SEED-0004', 'scenario' => 'P-02', 'title' => '開発3部 部門長起案：技術ナレッジ整備', 'applicant' => 'yumi', 'route' => 'direct',
                'purpose' => '部門内の運用改善', 'description' => '部門管理者が直接起案した下書き。',
                'status' => ProjectStatus::Draft, 'estimated_amount' => 1_800_000, 'estimated_days' => 38, 'created' => ['D', 11]],

            // P-03: 部門承認待ち（通常経路）
            ['code' => 'PRJ-SEED-0005', 'scenario' => 'P-03', 'title' => '配管図 OCR 自動分類ツール', 'applicant' => 'kobayashi',
                'purpose' => '部門承認待ちの代表的状態', 'description' => '部門承認の操作確認用シナリオ。',
                'status' => ProjectStatus::PendingDept, 'estimated_amount' => 2_800_000, 'estimated_days' => 60,
                'created' => ['D', 15], 'submitted' => ['D', 4]],
            ['code' => 'PRJ-SEED-0006', 'scenario' => 'P-03', 'title' => '営業データ連携 ETL 整備', 'applicant' => 'saburo',
                'purpose' => '部門承認待ちの代表的状態', 'description' => '部門承認の操作確認用シナリオ。',
                'status' => ProjectStatus::PendingDept, 'estimated_amount' => 3_400_000, 'estimated_days' => 65,
                'created' => ['D', 19], 'submitted' => ['D', 6]],

            // P-04: 本部承認待ち（部門承認済・通常経路）
            ['code' => 'PRJ-SEED-0007', 'scenario' => 'P-04', 'title' => '現場センサーデータ統合基盤', 'applicant' => 'sato',
                'purpose' => '部門横断のデータ可視化', 'description' => '部門承認済み・本部承認待ち。',
                'status' => ProjectStatus::PendingHq, 'estimated_amount' => 6_500_000, 'estimated_days' => 120,
                'created' => ['D', 27], 'submitted' => ['D', 14], 'dept_decision' => ['D', 11],
                'comments' => ['dept' => '部門として優先度高。推進してください。']],
            ['code' => 'PRJ-SEED-0008', 'scenario' => 'P-04', 'title' => '開発2部 BI 共通化', 'applicant' => 'jiro',
                'purpose' => '部門横断のデータ可視化', 'description' => '部門承認済み・本部承認待ち。',
                'status' => ProjectStatus::PendingHq, 'estimated_amount' => 5_400_000, 'estimated_days' => 100,
                'created' => ['D', 22], 'submitted' => ['D', 12], 'dept_decision' => ['D', 7],
                'comments' => ['dept' => '部門として優先度高。推進してください。']],

            // P-05: 本部承認待ち（本部直行）
            ['code' => 'PRJ-SEED-0009', 'scenario' => 'P-05', 'title' => '部門長起案：工数予実ダッシュボード', 'applicant' => 'natsume', 'route' => 'direct',
                'purpose' => '部門管理者起案・本部直行のシナリオ', 'description' => '部門承認をスキップして本部承認待ち。',
                'status' => ProjectStatus::PendingHq, 'estimated_amount' => 1_800_000, 'estimated_days' => 40,
                'created' => ['D', 14], 'submitted' => ['D', 5]],
            ['code' => 'PRJ-SEED-0010', 'scenario' => 'P-05', 'title' => '部門長起案：顧客フィードバック分析', 'applicant' => 'yumi', 'route' => 'direct',
                'purpose' => '部門管理者起案・本部直行のシナリオ', 'description' => '部門承認をスキップして本部承認待ち。',
                'status' => ProjectStatus::PendingHq, 'estimated_amount' => 2_400_000, 'estimated_days' => 55,
                'created' => ['D', 18], 'submitted' => ['D', 8]],

            // P-06: 承認済（通常経路・消費率約30%）
            ['code' => 'PRJ-SEED-0011', 'scenario' => 'P-06', 'title' => 'EAM 次世代ワークフロー改善', 'applicant' => 'kobayashi',
                'purpose' => '承認後の標準運用シナリオ', 'description' => '通常経路で承認完了・開発進行中。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 8_000_000, 'estimated_days' => 150, 'budget' => 7_800_000, 'actual' => 2_340_000,
                'created' => [4, 12], 'submitted' => [4, 21], 'dept_decision' => [4, 27], 'final_decision' => [3, 4],
                'comments' => ['dept' => '部門承認済み。', 'final' => '本部承認済み。予算確定。'],
                'keyword' => '承認ワークフロー', 'months' => 9, 'entry_day' => 24, 'extras' => 2],
            ['code' => 'PRJ-SEED-0012', 'scenario' => 'P-06', 'title' => '開発2部 CI 高速化基盤整備', 'applicant' => 'jiro',
                'purpose' => '承認後の標準運用シナリオ', 'description' => '通常経路で承認完了・開発進行中。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 3_200_000, 'estimated_days' => 70, 'budget' => 3_000_000, 'actual' => 900_000,
                'created' => [4, 24], 'submitted' => [3, 2], 'dept_decision' => [3, 7], 'final_decision' => [3, 11],
                'comments' => ['dept' => '部門承認済み。', 'final' => '本部承認済み。予算確定。'],
                'keyword' => 'CI パイプライン', 'months' => 4, 'entry_day' => 22, 'extras' => 1],

            // P-07: 承認済（本部直行経由・消費率約45%）
            ['code' => 'PRJ-SEED-0013', 'scenario' => 'P-07', 'title' => '開発1部 部門長承認済：開発生産性可視化', 'applicant' => 'natsume', 'route' => 'direct',
                'purpose' => '本部直行で承認された開発案件', 'description' => '部門管理者起案・本部直行承認。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 4_400_000, 'estimated_days' => 80, 'budget' => 4_200_000, 'actual' => 1_890_000,
                'created' => [5, 20], 'submitted' => [5, 30], 'final_decision' => [4, 7],
                'comments' => ['final' => '本部直行案件として承認。'],
                'keyword' => '生産性指標', 'months' => 7, 'entry_day' => 16, 'extras' => 1],
            ['code' => 'PRJ-SEED-0014', 'scenario' => 'P-07', 'title' => '開発3部 部門長承認済：QA 自動化', 'applicant' => 'yumi', 'route' => 'direct',
                'purpose' => '本部直行で承認された開発案件', 'description' => '部門管理者起案・本部直行承認。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 3_600_000, 'estimated_days' => 75, 'budget' => 3_500_000, 'actual' => 1_580_000,
                'created' => [4, 3], 'submitted' => [4, 12], 'final_decision' => [4, 21],
                'comments' => ['final' => '本部直行案件として承認。'],
                'keyword' => 'テスト自動化', 'months' => 7, 'entry_day' => 20, 'extras' => 1],

            // P-08: 承認済（消費率約78%・予算アラート相当）
            ['code' => 'PRJ-SEED-0015', 'scenario' => 'P-08', 'title' => '開発1部 高負荷バッチの再設計', 'applicant' => 'inoue',
                'purpose' => '消費率 70% 超のシナリオ（赤バッジ）', 'description' => '予算消費が進んだ案件。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 5_000_000, 'estimated_days' => 90, 'budget' => 4_800_000, 'actual' => 3_744_000,
                'created' => [7, 25], 'submitted' => [6, 5], 'dept_decision' => [6, 11], 'final_decision' => [6, 19],
                'comments' => ['dept' => '部門承認。', 'final' => '本部承認。'],
                'keyword' => '夜間バッチ', 'months' => 7, 'entry_day' => 18, 'extras' => 2],
            ['code' => 'PRJ-SEED-0016', 'scenario' => 'P-08', 'title' => '開発3部 障害分析ナレッジ蓄積', 'applicant' => 'saburo',
                'purpose' => '消費率 70% 超のシナリオ（赤バッジ）', 'description' => '予算消費が進んだ案件。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 2_500_000, 'estimated_days' => 55, 'budget' => 2_400_000, 'actual' => 1_872_000,
                'created' => [6, 10], 'submitted' => [6, 19], 'dept_decision' => [6, 25], 'final_decision' => [5, 3],
                'comments' => ['dept' => '部門承認。', 'final' => '本部承認。'],
                'keyword' => '障害ナレッジ', 'months' => 6, 'entry_day' => 23, 'extras' => 1],

            // P-09: 承認済（消費率約108%・予算超過。予定より遅れている）
            ['code' => 'PRJ-SEED-0017', 'scenario' => 'P-09', 'title' => '開発2部 旧基盤撤去フェーズ1', 'applicant' => 'jiro',
                'purpose' => '予算超過案件のシナリオ', 'description' => '実績額が確定予算を上回っている。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 4_500_000, 'estimated_days' => 90, 'budget' => 4_500_000, 'actual' => 4_860_000,
                'created' => [8, 20], 'submitted' => [7, 1], 'dept_decision' => [7, 8], 'final_decision' => [7, 15],
                'comments' => ['dept' => '部門承認。', 'final' => '本部承認。'],
                'keyword' => '旧基盤撤去', 'months' => 6, 'entry_day' => 19, 'delayed' => true, 'extras' => 1],
            ['code' => 'PRJ-SEED-0018', 'scenario' => 'P-09', 'title' => '開発1部 監視基盤刷新', 'applicant' => 'suzuki',
                'purpose' => '予算超過案件のシナリオ', 'description' => '実績額が確定予算を上回っている。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 3_800_000, 'estimated_days' => 80, 'budget' => 3_800_000, 'actual' => 4_104_000,
                'created' => [7, 14], 'submitted' => [7, 25], 'dept_decision' => [6, 1], 'final_decision' => [6, 5],
                'comments' => ['dept' => '部門承認。', 'final' => '本部承認。'],
                'keyword' => '監視基盤', 'months' => 5, 'entry_day' => 21, 'delayed' => true, 'extras' => 1],

            // P-10: 却下（部門却下）
            ['code' => 'PRJ-SEED-0019', 'scenario' => 'P-10', 'title' => '開発1部 大規模基盤刷新案', 'applicant' => 'sato',
                'purpose' => '見積根拠不足で却下', 'description' => '部門での却下シナリオ。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 9_500_000, 'estimated_days' => 160,
                'created' => [11, 26], 'submitted' => [10, 6], 'final_decision' => [10, 10], 'rejected_by' => 'dept',
                'comments' => ['final' => '見積根拠が不足。再申請してください。']],
            ['code' => 'PRJ-SEED-0020', 'scenario' => 'P-10', 'title' => '開発2部 旧システム全面置換', 'applicant' => 'jiro',
                'purpose' => '見積根拠不足で却下', 'description' => '部門での却下シナリオ。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 11_000_000, 'estimated_days' => 180,
                'created' => [9, 30], 'submitted' => [8, 8], 'final_decision' => [8, 13], 'rejected_by' => 'dept',
                'comments' => ['final' => '見積根拠が不足。再申請してください。']],

            // P-11: 却下（本部却下）
            ['code' => 'PRJ-SEED-0021', 'scenario' => 'P-11', 'title' => '開発1部 高額インフラ増強計画', 'applicant' => 'kobayashi',
                'purpose' => '費用対効果不足で本部却下', 'description' => '本部での却下シナリオ。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 15_000_000, 'estimated_days' => 200,
                'created' => [7, 18], 'submitted' => [6, 1], 'dept_decision' => [6, 3], 'final_decision' => [6, 10], 'rejected_by' => 'hq',
                'comments' => ['dept' => '部門承認。', 'final' => '費用対効果の再検討が必要。']],
            ['code' => 'PRJ-SEED-0022', 'scenario' => 'P-11', 'title' => '開発3部 外部 SaaS 全社導入', 'applicant' => 'saburo',
                'purpose' => '費用対効果不足で本部却下', 'description' => '本部での却下シナリオ。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 12_000_000, 'estimated_days' => 150,
                'created' => [3, 28], 'submitted' => [2, 7], 'dept_decision' => [2, 9], 'final_decision' => [2, 15], 'rejected_by' => 'hq',
                'comments' => ['dept' => '部門承認。', 'final' => '費用対効果の再検討が必要。']],

            // P-12: 再申請チェイン（却下 → 再申請 → 承認済）
            ['code' => 'PRJ-SEED-0023', 'scenario' => 'P-12', 'title' => '再申請元：設備保全データ連携', 'applicant' => 'jiro',
                'purpose' => '初回申請（要件不足で却下）', 'description' => '初回申請は部門で却下された。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 4_000_000, 'estimated_days' => 80,
                'created' => [5, 6], 'submitted' => [5, 15], 'final_decision' => [5, 21], 'rejected_by' => 'dept',
                'comments' => ['final' => '要件が不足。詳細化が必要。']],
            ['code' => 'PRJ-SEED-0024', 'scenario' => 'P-12', 'title' => '再申請：設備保全データ連携（要件補強版）', 'applicant' => 'jiro',
                'purpose' => '却下コメントを反映して再申請', 'description' => '要件と効果を補強して再申請、承認済み。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 4_200_000, 'estimated_days' => 85, 'budget' => 4_100_000, 'actual' => 1_435_000,
                'revision' => 2, 'parent' => 'PRJ-SEED-0023',
                'created' => [4, 11], 'submitted' => [4, 11], 'dept_decision' => [4, 17], 'final_decision' => [4, 28],
                'comments' => ['dept' => '要件補強を確認、承認。', 'final' => '再申請内容を承認。'],
                'keyword' => '保全データ連携', 'months' => 8, 'entry_day' => 27, 'extras' => 1],
            ['code' => 'PRJ-SEED-0025', 'scenario' => 'P-12', 'title' => '再申請元：顧客対応履歴の統合', 'applicant' => 'saburo',
                'purpose' => '初回申請（要件不足で却下）', 'description' => '初回申請は部門で却下された。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 3_500_000, 'estimated_days' => 70,
                'created' => [5, 27], 'submitted' => [4, 5], 'final_decision' => [4, 12], 'rejected_by' => 'dept',
                'comments' => ['final' => '要件が不足。詳細化が必要。']],
            ['code' => 'PRJ-SEED-0026', 'scenario' => 'P-12', 'title' => '再申請：顧客対応履歴の統合（要件補強版）', 'applicant' => 'saburo',
                'purpose' => '却下コメントを反映して再申請', 'description' => '要件と効果を補強して再申請、承認済み。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 3_700_000, 'estimated_days' => 75, 'budget' => 3_600_000, 'actual' => 1_260_000,
                'revision' => 2, 'parent' => 'PRJ-SEED-0025',
                'created' => [3, 3], 'submitted' => [3, 3], 'dept_decision' => [3, 9], 'final_decision' => [3, 18],
                'comments' => ['dept' => '要件補強を確認、承認。', 'final' => '再申請内容を承認。'],
                'keyword' => '対応履歴', 'months' => 6, 'entry_day' => 26, 'extras' => 1],

            // P-13: 再申請チェイン（却下 → 再申請 → 再却下）
            ['code' => 'PRJ-SEED-0027', 'scenario' => 'P-13', 'title' => '再申請元：画像認識による自動検出', 'applicant' => 'inoue',
                'purpose' => '初回却下（コスト過大）', 'description' => '初回はコスト過大で却下。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 6_000_000, 'estimated_days' => 110,
                'created' => [10, 16], 'submitted' => [9, 2], 'final_decision' => [9, 6], 'rejected_by' => 'dept',
                'comments' => ['final' => 'コスト過大。スコープを見直すこと。']],
            ['code' => 'PRJ-SEED-0028', 'scenario' => 'P-13', 'title' => '再申請：画像認識による自動検出（縮小版）', 'applicant' => 'inoue',
                'purpose' => '縮小スコープで再申請するも再却下', 'description' => 'スコープ縮小で再申請したが再度却下。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 4_200_000, 'estimated_days' => 77,
                'revision' => 2, 'parent' => 'PRJ-SEED-0027',
                'created' => [8, 20], 'submitted' => [8, 20], 'dept_decision' => [8, 23], 'final_decision' => [7, 1], 'rejected_by' => 'hq',
                'comments' => ['dept' => '縮小スコープでの再申請を部門承認。', 'final' => '依然として効果が不明確。']],
            ['code' => 'PRJ-SEED-0029', 'scenario' => 'P-13', 'title' => '再申請元：外注先評価システム', 'applicant' => 'jiro',
                'purpose' => '初回却下（コスト過大）', 'description' => '初回はコスト過大で却下。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 5_200_000, 'estimated_days' => 95,
                'created' => [3, 7], 'submitted' => [3, 16], 'final_decision' => [3, 22], 'rejected_by' => 'dept',
                'comments' => ['final' => 'コスト過大。スコープを見直すこと。']],
            ['code' => 'PRJ-SEED-0030', 'scenario' => 'P-13', 'title' => '再申請：外注先評価システム（縮小版）', 'applicant' => 'jiro',
                'purpose' => '縮小スコープで再申請するも再却下', 'description' => 'スコープ縮小で再申請したが再度却下。',
                'status' => ProjectStatus::Rejected, 'estimated_amount' => 3_640_000, 'estimated_days' => 67,
                'revision' => 2, 'parent' => 'PRJ-SEED-0029',
                'created' => [2, 26], 'submitted' => [2, 26], 'dept_decision' => [2, 29], 'final_decision' => [1, 5], 'rejected_by' => 'hq',
                'comments' => ['dept' => '縮小スコープでの再申請を部門承認。', 'final' => '依然として効果が不明確。']],

            // P-14: 承認済（完了）
            self::completed('PRJ-SEED-0031', '設備台帳データ移行', 'kobayashi', 'normal', 6_000_000, 5_820_000, 100,
                [12, 1], [12, 8], [12, 11], [12, 16], [7, 29], '設備台帳', 25,
                '設備台帳の二重管理をなくす', '表計算で管理していた設備台帳を、新しいシステムへ移行した。'),
            self::completed('PRJ-SEED-0032', '生産実績データ連携 API', 'jiro', 'normal', 5_500_000, 5_390_000, 95,
                [12, 15], [12, 22], [12, 24], [11, 9], [6, 19], '生産実績 API', 20,
                '生産実績の手入力をなくす', '生産管理システムの実績を API で取り込む仕組みを構築した。'),
            self::completed('PRJ-SEED-0033', '保全計画の帳票電子化', 'sato', 'normal', 3_200_000, 3_040_000, 60,
                [11, 5], [11, 14], [11, 19], [11, 23], [7, 22], '保全計画帳票', 22,
                '紙の保全計画の配布と回収をなくす', '保全計画の帳票を電子化し、承認と配布を画面で行えるようにした。'),
            self::completed('PRJ-SEED-0034', '問い合わせ管理システム改修', 'saburo', 'normal', 4_200_000, 4_030_000, 80,
                [11, 13], [11, 22], [11, 27], [10, 2], [5, 17], '問い合わせ管理', 17,
                '問い合わせ対応の状況を共有する', '対応状況の一覧と検索を改修した。'),
            self::completed('PRJ-SEED-0035', '社内ポータル検索改善', 'suzuki', 'normal', 2_400_000, 2_500_000, 45,
                [10, 2], [10, 10], [10, 16], [10, 20], [6, 26], 'ポータル検索', 26,
                '資料を探す時間を減らす', '社内ポータルの検索精度と表示速度を改善した。'),
            self::completed('PRJ-SEED-0036', 'テスト環境のコンテナ化', 'shinji', 'direct', 2_600_000, 2_520_000, 50,
                [10, 16], [10, 25], null, [9, 4], [5, 24], 'テスト環境', 24,
                'テスト環境の準備時間を短くする', 'テスト環境をコンテナで構築し直した。'),
            self::completed('PRJ-SEED-0037', '点検スケジュール自動通知', 'inoue', 'normal', 2_800_000, 2_690_000, 55,
                [9, 5], [9, 13], [9, 18], [9, 24], [4, 28], '点検通知', 28,
                '点検の実施漏れを防ぐ', '点検予定を担当者へ自動で通知する機能を追加した。'),
            self::completed('PRJ-SEED-0038', '品質指標レポート自動化', 'yumi', 'direct', 1_900_000, 1_850_000, 35,
                [9, 10], [9, 19], null, [9, 27], [5, 31], '品質レポート', 27,
                '月次の品質報告の作成時間を減らす', '品質指標の集計とレポート作成を自動化した。'),
            self::completed('PRJ-SEED-0039', 'ログ収集基盤の統合', 'jiro', 'normal', 3_600_000, 3_780_000, 70,
                [8, 6], [8, 15], [8, 20], [8, 24], [3, 25], 'ログ収集基盤', 25,
                '障害調査の時間を短くする', '部門ごとのログ収集を1つの基盤に統合した。'),
            self::completed('PRJ-SEED-0040', '顧客ポータル UI 刷新', 'saburo', 'normal', 3_400_000, 3_310_000, 65,
                [7, 11], [7, 19], [7, 25], [7, 29], [2, 30], '顧客ポータル', 28,
                '顧客からの問い合わせを減らす', '顧客向けポータルの画面を見直した。'),

            // P-15: 承認済（承認直後）
            ['code' => 'PRJ-SEED-0041', 'scenario' => 'P-15', 'title' => '社内 FAQ チャットボット試行', 'applicant' => 'saburo',
                'purpose' => 'よくある質問への回答時間を減らす', 'description' => '社内 FAQ に回答するチャットボットを試行する。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 2_200_000, 'estimated_days' => 40, 'budget' => 2_200_000, 'actual' => 330_000,
                'created' => [2, 13], 'submitted' => [2, 20], 'dept_decision' => [2, 26], 'final_decision' => [1, 6],
                'comments' => self::ADDED_COMMENTS,
                'keyword' => 'FAQ チャットボット', 'months' => 4, 'entry_day' => 25],
            ['code' => 'PRJ-SEED-0042', 'scenario' => 'P-15', 'title' => '部品発注ワークフロー改善', 'applicant' => 'shinji', 'route' => 'direct',
                'purpose' => '発注の承認待ち時間を短くする', 'description' => '部品発注の申請と承認の流れを見直す。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 3_800_000, 'estimated_days' => 70, 'budget' => 3_800_000, 'actual' => 380_000,
                'created' => [2, 19], 'submitted' => [1, 5], 'final_decision' => [1, 13],
                'comments' => ['final' => self::ADDED_COMMENTS['final']],
                'keyword' => '部品発注', 'months' => 5, 'entry_day' => 27],
        ]);
    }

    /**
     * PRJ-DEMO-*（DemoWorkloadSeeder が作成する）。
     *
     * @return list<array<string, mixed>>
     */
    public static function demoProjects(): array
    {
        $comments = ['dept' => 'デモデータ：部門承認', 'final' => 'デモデータ：本部承認'];

        return array_map(static fn (array $definition) => [...self::DEFAULTS, ...$definition], [
            ['code' => 'PRJ-DEMO-EAM', 'scenario' => 'DEMO', 'title' => '次世代 EAM システム開発', 'applicant' => 'kobayashi',
                'purpose' => '承認ワークフローと資産管理の統合', 'description' => 'モック PRJ-0042 相当の承認済み案件。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 12_000_000, 'estimated_days' => 120, 'budget' => 11_500_000, 'actual' => 4_200_000,
                'created' => [5, 27], 'submitted' => [4, 3], 'dept_decision' => [4, 7], 'final_decision' => [4, 14],
                'comments' => $comments, 'keyword' => 'EAM', 'months' => 9, 'entry_day' => 25, 'extras' => 2],
            ['code' => 'PRJ-DEMO-DASH', 'scenario' => 'DEMO', 'title' => '保全ダッシュボード PoC', 'applicant' => 'sato',
                'purpose' => '保全指標の可視化', 'description' => 'モック PRJ-0045 相当。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 4_500_000, 'estimated_days' => 45, 'budget' => 4_000_000, 'actual' => 1_100_000,
                'created' => [3, 10], 'submitted' => [3, 21], 'dept_decision' => [3, 28], 'final_decision' => [2, 2],
                'comments' => $comments, 'keyword' => '保全ダッシュボード', 'months' => 4, 'entry_day' => 17, 'extras' => 1],
            ['code' => 'PRJ-DEMO-AUTH', 'scenario' => 'DEMO', 'title' => '認証基盤刷新', 'applicant' => 'inoue',
                'purpose' => 'RoPo の統一と監査性向上', 'description' => 'モック PRJ-0048 相当。',
                'status' => ProjectStatus::Approved, 'estimated_amount' => 8_800_000, 'estimated_days' => 90, 'budget' => 8_500_000, 'actual' => 2_000_000,
                'created' => [3, 24], 'submitted' => [2, 5], 'dept_decision' => [2, 9], 'final_decision' => [2, 16],
                'comments' => $comments, 'keyword' => '認証基盤', 'months' => 6, 'entry_day' => 27, 'extras' => 2],
        ]);
    }

    /**
     * 状態を確認するためのタスク（5.5）。投入日からの日数で開始日と期限を指定する。
     *
     * @return array<string, list<array{title: string, task_type: string, priority: string, status: string, progress: int, start: int, due: int, peer_review: bool, description: string}>>
     */
    public static function scenarioTasks(): array
    {
        return [
            'PRJ-DEMO-EAM' => [['title' => '詳細設計レビューの指摘反映', 'task_type' => 'feature', 'priority' => 'high', 'status' => 'in_progress', 'progress' => 80, 'start' => -10, 'due' => 2, 'peer_review' => false,
                'description' => '詳細設計レビューで受けた指摘を設計書に反映する。']],
            'PRJ-SEED-0011' => [['title' => '業務フロー確認会の準備', 'task_type' => 'task', 'priority' => 'medium', 'status' => 'open', 'progress' => 0, 'start' => -3, 'due' => 1, 'peer_review' => false,
                'description' => '利用部門との業務フロー確認会の資料と日程を準備する。']],
            'PRJ-SEED-0012' => [['title' => 'CI 実行時間の計測結果の共有', 'task_type' => 'task', 'priority' => 'high', 'status' => 'open', 'progress' => 0, 'start' => -12, 'due' => -3, 'peer_review' => false,
                'description' => '改善前後の CI 実行時間を計測し、結果を部門内に共有する。']],
            'PRJ-DEMO-DASH' => [['title' => 'ダッシュボード画面の試作レビュー', 'task_type' => 'feature', 'priority' => 'medium', 'status' => 'resolved', 'progress' => 100, 'start' => -14, 'due' => -1, 'peer_review' => false,
                'description' => '試作した画面を利用部門に確認してもらい、意見をまとめる。']],
            'PRJ-SEED-0015' => [['title' => '性能測定結果のレビュー', 'task_type' => 'task', 'priority' => 'medium', 'status' => 'resolved', 'progress' => 100, 'start' => -9, 'due' => 3, 'peer_review' => true,
                'description' => '再設計後のバッチ処理の性能測定結果を確認する。']],
            'PRJ-DEMO-AUTH' => [['title' => 'ログイン失敗時の不具合調査', 'task_type' => 'bug', 'priority' => 'high', 'status' => 'in_progress', 'progress' => 35, 'start' => -4, 'due' => 3, 'peer_review' => false,
                'description' => '特定の条件でログインに失敗する不具合の原因を調査する。']],
        ];
    }

    /**
     * 完了した案件（P-14）の定義。予算額は見積額と同じ。
     *
     * @param  array{0: int, 1: int}  $created
     * @param  array{0: int, 1: int}  $submitted
     * @param  array{0: int, 1: int}|null  $deptDecision
     * @param  array{0: int, 1: int}  $finalDecision
     * @param  array{0: int, 1: int}  $completed
     * @return array<string, mixed>
     */
    private static function completed(
        string $code,
        string $title,
        string $applicant,
        string $route,
        int $amount,
        int $actual,
        int $days,
        array $created,
        array $submitted,
        ?array $deptDecision,
        array $finalDecision,
        array $completed,
        string $keyword,
        int $entryDay,
        string $purpose,
        string $description,
    ): array {
        return [
            'code' => $code,
            'scenario' => 'P-14',
            'title' => $title,
            'applicant' => $applicant,
            'route' => $route,
            'purpose' => $purpose,
            'description' => $description,
            'status' => ProjectStatus::Approved,
            'estimated_amount' => $amount,
            'estimated_days' => $days,
            'budget' => $amount,
            'actual' => $actual,
            'created' => $created,
            'submitted' => $submitted,
            'dept_decision' => $deptDecision,
            'final_decision' => $finalDecision,
            'completed' => $completed,
            'comments' => $route === 'direct' ? ['final' => self::ADDED_COMMENTS['final']] : self::ADDED_COMMENTS,
            'keyword' => $keyword,
            'entry_day' => $entryDay,
        ];
    }
}
