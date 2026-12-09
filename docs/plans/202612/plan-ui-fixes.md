# MentalLog UI 改修プラン（2026-12）

利用者からの修正要望4点を、実装可能な単位に落とした計画。

作成日: 2026-12-10 / 対象ブランチ: `feat/ui-fixes-202612`

| # | 要望 | 対応方針（要約） |
|---|------|------------------|
| 1 | 回復行動で検索したい | ログ一覧の絞り込みに回復行動（複数選択・OR）を追加 |
| 2 | 薄い字が見づらい | 全画面でグレー文字を一段濃くする |
| 3 | 回復行動の「かけた時間」 | 選択肢に「〜2時間」「〜3時間」「3時間以上」を追加 |
| 4 | 頭の中のクセの順番 | チェックリスト管理で選択肢をドラッグ＆ドロップで並べ替え可能にする |

---

## 1. 回復行動で検索

### 現状
- ログ一覧の絞り込みは 期間 / スコア（min〜max）/ ユーザ（管理者のみ）だけ。
- `app/Http/Requests/LogFilterRequest.php`、`LogController::index()` で処理。

### 仕様
- 絞り込みフォームに「回復行動」のチェックボックス群を追加（有効な選択肢・`sort_order` 順）。
- 複数選択時は **OR**（いずれかを含むログを表示）。
- 未選択なら条件なし（従来どおり）。
- ページ送り時も条件を保持（既存の `withQueryString()` で対応済み）。

### 変更ファイル
| ファイル | 変更 |
|---|---|
| `app/Http/Requests/LogFilterRequest.php` | `recovery` => `nullable|array`、`recovery.*` => `integer` + `exists:checklist_options,id` |
| `app/Http/Controllers/LogController.php` | `whereHas('checklistSelections', fn ($q) => $q->whereIn('checklist_option_id', $ids))` を追加。ビューに回復行動の選択肢を渡す |
| `resources/views/logs/index.blade.php` | 絞り込みフォームにチェックボックス行を追加 |

### テスト（`tests/Feature/LogFilterTest.php`）
- 回復行動1つで絞り込める
- 複数指定で OR になる（どちらか一方を含むログがすべて出る）
- 未指定なら全件
- 他ユーザのログは引き続き見えない（一般ユーザ）
- 不正な ID はバリデーションエラー

---

## 2. 薄い字が見づらい

### 現状
補足・注記・ラベルに `text-gray-400` / `text-gray-500` が多用されている（15ファイル・137箇所）。

### 方針
全画面で一段ずつ濃くする。

| 変更前 | 変更後 |
|---|---|
| `text-gray-400` | `text-gray-500` |
| `text-gray-500` | `text-gray-600` |

- 置換は `400→500` を先にすると `500→600` と二重適用になるため、**`500→600` を先に実行してから `400→500`** を行う。
- `hover:text-gray-*`・`placeholder-gray-*` など、状態付きクラスも同じルールで揃える。
- アイコン（SVG）の `text-gray-400` も対象（UI 全体のトーンを揃えるため）。
- Chart.js など JS 内の色指定は対象外（必要なら別途）。

### 確認
- 主要画面（ダッシュボード / ログ入力 / ログ一覧・詳細 / 分析 / 管理画面）を目視確認。

---

## 3. 回復行動の「かけた時間」に選択肢を追加

### 現状
`app/Support/DurationBuckets.php` の4択（保存値は分）。

| 保存値 | ラベル |
|---|---|
| 15 | 〜15分 |
| 30 | 〜30分 |
| 60 | 〜1時間 |
| 120 | 1時間以上 |

### 変更後

| 保存値 | ラベル |
|---|---|
| 15 | 〜15分 |
| 30 | 〜30分 |
| 60 | 〜1時間 |
| 120 | 〜2時間 |
| 180 | 〜3時間 |
| 240 | 3時間以上 |

### 注意点（Q2・Q3 で決定済み）
- **既存データの 120 の意味が変わる。** これまで 120 は「1時間以上」だったため、
  既存ログの 120 は「〜2時間」と表示されるようになる（実際は 2時間超だった可能性がある）。
  - 案A（推奨）: そのまま 120 =「〜2時間」とする。過去データの件数は少なく、分析は平均値（分）で扱っているため影響は小さい。
  - 案B: 旧「1時間以上」を別値に退避するマイグレーションを書く（過去の真値は分からないため実益は薄い）。
- **2〜3時間の区間が空く。** 「〜2時間」の次が「3時間以上」だと 2時間半などが選べない。
  - 「〜3時間」も追加するか、「3時間以上」を「2時間以上」にするか、要望どおり2つだけ足すかを確認したい。
- 分析画面の平均時間（`AnalyticsService` の `avg(duration_min)`）は分のまま計算されるので変更不要。

### 変更ファイル
| ファイル | 変更 |
|---|---|
| `app/Support/DurationBuckets.php` | 定数・選択肢を追加、`OVER_HOUR` を改名（`TWO_HOURS` / `OVER_THREE_HOURS` など） |
| `tests/Feature/LogValidationTest.php` / `LogCrudTest.php` | 既存テストは `DurationBuckets::minutes()` / `options()` 経由なので基本そのまま。新しい値で保存・表示できることを確認 |

バリデーション（`StoreLogRequest`）とフォームは `DurationBuckets` を参照しているため変更不要。

---

## 4. チェックリスト管理でドラッグ＆ドロップ並べ替え

### 現状
- 選択肢の並び順は `checklist_options.sort_order`。管理画面に並べ替え UI は無く、追加すると末尾に入る。
- そのため「頭の中のクセ」では「特になし」の後ろに後から追加した3項目が並んでいる。
- `ChecklistOptionSeeder` は実行のたびに配列順で `sort_order` を上書きする。

### 仕様
- `/admin/checklist` の各カテゴリ内で、選択肢をドラッグ＆ドロップで並べ替えられる。
  - カテゴリをまたいだ移動は不可。
  - 各行の左端にドラッグハンドル（⋮⋮）を置き、ハンドルをつかんだときだけドラッグ（入力欄の操作と干渉させない）。
- ドロップした時点で自動保存（非同期）。成功・失敗をトーストまたは行の上部メッセージで表示。失敗時は元の順に戻す。
- 無効化した選択肢も並べ替え対象（再度有効化したときの位置を保てるように）。
- スマホ（タッチ操作）でも並べ替えられること。

### 実装方式
- **SortableJS** を採用（タッチ対応・軽量・依存なし）。`npm i sortablejs` し、`resources/js/app.js` で `window.Sortable` に公開。
  - ネイティブの HTML5 Drag and Drop はタッチ端末で動かないため不採用。
- 新規エンドポイント:
  - `PATCH /admin/checklist/reorder`（`admin.checklist.reorder`）
  - リクエスト: `{ category_id: int, ids: int[] }`（並べ替え後の全選択肢 ID）
  - 処理: トランザクション内で `ids` の順に `sort_order = 1..n` を更新。
  - 検証: `ids` がすべて `category_id` に属し、かつそのカテゴリの全選択肢と一致すること（欠け・他カテゴリ混入は 422）。
  - レスポンス: JSON（`{ ok: true }`）。

### Seeder の扱い
現状の seeder は実行のたびに `sort_order` を配列順で上書きするため、管理画面での並べ替えが seeder 実行で失われる。
- `ChecklistOptionSeeder` を「**新規作成時のみ `sort_order` を設定し、既存行の `sort_order` は変更しない**」に変更する。
- 末尾追加分の「位置を変えると本番の並び順が崩れる」コメントは不要になるため整理する。

### 変更ファイル
| ファイル | 変更 |
|---|---|
| `routes/web.php` | `admin.checklist.reorder` ルートを追加（`resource` より前に定義） |
| `app/Http/Controllers/Admin/ChecklistOptionController.php` | `reorder()` を追加 |
| `app/Http/Requests/Admin/ReorderChecklistOptionsRequest.php` | **新規**。上記の検証 |
| `resources/views/admin/checklist/index.blade.php` | ハンドル・`data-id`・Sortable 初期化スクリプト |
| `resources/js/app.js` / `package.json` | SortableJS 追加 |
| `database/seeders/ChecklistOptionSeeder.php` | 既存行の `sort_order` を上書きしない |

### テスト
- `tests/Feature/Admin/ChecklistMasterTest.php`
  - 管理者は並べ替えでき、`sort_order` が送った順になる
  - 一般ユーザは 403
  - 他カテゴリの ID が混ざると 422
  - カテゴリの選択肢が欠けていると 422
  - 並べ替え結果がログ入力フォームの表示順に反映される
- seeder の再実行で並べ替え結果が保持される

### 本番での作業
リリース後、管理画面で「頭の中のクセ」の順番をドラッグで調整する（希望の順に並べる）。

---

## 5. 進め方

1. ブランチ `feat/ui-fixes-202612` で、4項目を別コミットにする（1 → 3 → 4 → 2 の順。2 は差分が大きいので最後）。
2. 1・3・4 はテストを先に書く（tdd）。
3. `make test` で全テスト通過を確認。
4. 主要画面を目視確認（文字の濃さ・D&D はスマホ幅でも確認）。
5. PR 作成 → レビュー → マージ・デプロイ（`npm` 依存追加があるのでビルドが通ることを確認）。

## 6. 確認事項（2026-12-10 すべて推奨どおりで決定）

| # | 内容 | 決定 |
|---|------|------|
| Q1 | 検索対象は回復行動のみでよいか（頭の中のクセ・体の反応も検索したいか） | 回復行動のみ |
| Q2 | 「かけた時間」の 2〜3時間の扱い（「〜3時間」を足す / 「2時間以上」にする / 要望どおり） | 「〜3時間」を足して 〜2時間 / 〜3時間 / 3時間以上 |
| Q3 | 既存データの 120（旧「1時間以上」）をそのまま「〜2時間」として扱ってよいか | そのまま（案A） |

---

## 7. 実装記録（2026-12-10）

| # | コミット | 備考 |
|---|---|---|
| 1 | ログ一覧に回復行動での絞り込み | クエリパラメータは `recovery[]`。回復行動カテゴリ以外の ID はバリデーションで弾く |
| 3 | かけた時間に 〜2時間・〜3時間・3時間以上 | 120 / 180 / 240 分。`OVER_HOUR` 定数は `TWO_HOURS` に改名 |
| 4 | ドラッグ＆ドロップ並べ替え | `PATCH admin/checklist/reorder`。web ルートの検証エラーは通常リダイレクトになる（`shouldRenderJsonWhen` は `api/*` のみ）ため、`ReorderChecklistOptionsRequest::failedValidation()` で JSON 422 を返す |
| 2 | グレー文字を一段濃く | 18 ファイル・136 箇所。暗い背景上のグレー文字は無かった |

- テスト: 399 件成功。`tests/Feature/ExampleTest.php`（`/` が 200 を期待）は変更前から失敗している既存の問題で、今回の変更とは無関係（`/` はログイン画面へリダイレクトする）。
- `npm audit` の指摘（browserslist / nanoid など）は既存の開発依存のもので、SortableJS 追加とは無関係。

### リリース後の作業
- 管理画面 `/admin/checklist` で「頭の中のクセ」の順番をドラッグで調整する。
