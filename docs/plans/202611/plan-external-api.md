# ユーザ毎の外部連携基盤（APIキー認証） 実装プラン

作成日：2026-11-29

## 0. 目的・要件

ユーザ毎に外部サービスから自分の記録状況を取得できる API 基盤を作る。

- ユーザに API キーカラムを追加する
- API キーはユーザ毎に異なり、自動生成する
- API の認証は API キーで行い、API キーによりユーザを特定する
- 特定されたユーザの下記情報を返却する API を作成する
  - 最終ログ対象日
  - 記録率
  - 直近の未記録日数

## 1. 決定事項

| # | 論点 | 決定 | 補足 |
|---|---|---|---|
| 1 | API キーの保存方式 | **平文保存** | 個人用途のためプロフィール画面で再表示できることを優先。漏洩時は再発行で無効化する |
| 2 | 記録率の対象期間 | **直近30日（今日を含む）を既定、`?days=` で 7〜365 日に変更可** | 範囲外はバリデーションエラー（422） |
| 3 | 直近の未記録日数に今日を含めるか | **含めない（昨日までで数える）** | 今日まだ書いていないだけで「1日未記録」にならないようにする |
| 4 | 「最終ログ対象日時」の定義 | **ログの対象日 `logs.logged_on`（日付）** | 記録時刻（`updated_at`）は返さない |

認証には Sanctum を導入しない。要件が「ユーザに1カラム」なので、トークンテーブルを持つ Sanctum より独自ミドルウェアの方が単純になる。

## 2. DB・モデル

### マイグレーション

`database/migrations/2026_11_29_100001_add_api_key_to_users_table.php`

- `users.api_key`：`string(64)`、`unique`（unique 制約でインデックスも作られる）
- 手順
  1. nullable でカラムを追加
  2. 既存ユーザ全員に1人ずつキーを生成して入れる
  3. NOT NULL に変更
- down：カラムを削除

### User モデル（`app/Models/User.php`）

- `#[Hidden]` に `api_key` を追加し、配列や JSON にしたときに出ないようにする
- `generateApiKey(): string`（static）：キーを1つ生成する
  - 形式：`'ml_' . Str::random(48)`（先頭の `ml_` はこのアプリのキーだと見分けるための目印）
- `regenerateApiKey(): string`：キーを作り直して保存し、新しいキーを返す
- `api_key` は `#[Fillable]` に**入れない**（一括代入で外から設定させない）

### 自動生成（`app/Observers/UserObserver.php`）

- `creating` で `api_key` が空なら `User::generateApiKey()` を入れる
- 管理画面・新規登録・Factory・`MakeAdmin` コマンドのどこで作られても必ず付く

## 3. 認証（API キー → ユーザ特定）

### ミドルウェア `app/Http/Middleware/AuthenticateApiKey.php`

- キーを次の順で読む
  1. `Authorization: Bearer <key>`（`$request->bearerToken()`）
  2. `X-API-Key: <key>`
- `api_key` が一致するユーザを検索する
- 以下の場合は **401** を JSON で返す：`{"message": "Unauthenticated."}`
  - キーがない
  - 一致するユーザがいない
  - `is_active = false`
- 一致したら `Auth::setUser($user)` で、以降は `$request->user()` でそのユーザを取れるようにする
- `bootstrap/app.php` で `auth.apikey` という名前で登録する

### レート制限

- `throttle:60,1`（1分あたり60回）。総当たりと使いすぎを防ぐ
- `auth.apikey` より**前**に置く。認証前なので IP 単位で数えられ、間違ったキーの総当たりも制限できる

## 4. API ルート

- `routes/api.php` を新設し、`bootstrap/app.php` の `withRouting` に `api: __DIR__.'/../routes/api.php'` を追加する
  - API のエラーを JSON で返す設定（`shouldRenderJsonWhen('api/*')`）は既にある
- ルート定義

```php
Route::prefix('v1')->middleware(['throttle:60,1', 'auth.apikey'])->group(function () {
    Route::get('me/summary', [Api\SummaryController::class, 'show'])->name('api.v1.me.summary');
});
```

### `GET /api/v1/me/summary`

コントローラ：`app/Http/Controllers/Api/SummaryController.php`（入出力の調整だけを行い、計算は Service に任せる）
バリデーション：`app/Http/Requests/Api/SummaryRequest.php`（`days`：nullable / integer / 7〜365）

#### リクエスト例

```
GET /api/v1/me/summary?days=30
Authorization: Bearer ml_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

#### レスポンス例（200）

```json
{
  "last_logged_on": "2026-11-28",
  "record_rate": {
    "rate": 0.83,
    "logged_days": 25,
    "total_days": 30,
    "from": "2026-10-31",
    "to": "2026-11-29"
  },
  "current_missing_days": 0
}
```

| フィールド | 型 | 定義 |
|---|---|---|
| `last_logged_on` | string(Y-m-d) \| null | そのユーザのログの `max(logged_on)`。ログが0件なら `null` |
| `record_rate.rate` | float（0〜1、小数2桁） | `logged_days / total_days` |
| `record_rate.logged_days` | int | 期間内で記録のある日数 |
| `record_rate.total_days` | int | 期間の暦日数（= `days`） |
| `record_rate.from` / `to` | string(Y-m-d) | 対象期間。`to` は今日、`from` は `今日 - (days - 1)` |
| `current_missing_days` | int | **昨日から遡って**、記録のない日が何日続いているか。昨日に記録があれば 0 |

#### エラー

| ステータス | 条件 |
|---|---|
| 401 | キーがない／一致するユーザがいない／無効ユーザ |
| 422 | `days` が範囲外・整数でない |
| 429 | レート制限を超えた |

## 5. 集計ロジック

`app/Services/AnalyticsService.php` に `apiSummary(User $user, int $days = 30): array` を追加する。

- **最終ログ対象日**：`$user->logs()->max('logged_on')`
- **記録率**：既存の `coverage($user, $from, $today)` の `rate`・`logged_days`・`total_days` を使う
- **直近の未記録日数**：昨日から1日ずつ遡り、記録のある日に当たるまで数える
  - `coverage()` の `current_gap` は期間内しか数えないため、記録率の期間（`days`）より長く途切れていると少なく出てしまう。そのため別の計算にする
  - 計算式：最終ログ対象日が昨日以前なら `昨日 - 最終ログ対象日` の日数。最終ログ対象日が今日なら、今日を除いた最新のログで同じ計算をする（今日を含めないため）
  - ログが0件の場合：最初の記録がないので遡る起点がない。**ユーザ作成日（`users.created_at` の日付）から昨日までの日数**とする（作成日が今日なら 0）
- 日付の基準は `config('app.timezone')` の「今日」（既存のダッシュボードと同じ）

## 6. キーの表示・再発行画面

- プロフィール画面（`resources/views/profile/edit.blade.php`）に「外部連携（API キー）」の欄を追加する
  - partial：`resources/views/profile/partials/api-key-form.blade.php`
  - キーの表示（読み取り専用の入力欄＋コピーボタン）
  - API の使い方を短く案内（エンドポイントとヘッダの例）
  - 「再発行」ボタン（確認ダイアログあり）
- ルート：`POST /profile/api-key` → `ProfileController@regenerateApiKey`（`auth` ミドルウェア）
  - 再発行すると古いキーはすぐ使えなくなる
  - 完了後はプロフィール画面にリダイレクトし、ステータスメッセージを表示する

## 7. テスト（Pest、TDD）

テストを先に書き、失敗を確認してから実装する。

### `tests/Unit/Models/UserTest.php`（追記）

- ユーザ作成時に `api_key` が自動で付く（`ml_` で始まる、長さ51）
- 2人作るとキーが異なる
- `regenerateApiKey()` でキーが変わる
- `toArray()` に `api_key` が含まれない

### `tests/Feature/Api/SummaryApiTest.php`（新規）

- 認証
  - キーなしで 401
  - 間違ったキーで 401
  - 無効ユーザ（`is_active=false`）のキーで 401
  - `Authorization: Bearer` でも `X-API-Key` でも 200
- 返却内容
  - 本人のデータだけが返る（他のユーザのログが混ざらない）
  - ログ0件：`last_logged_on = null`、`rate = 0`、`current_missing_days` はユーザ作成日から昨日までの日数
  - `last_logged_on` が最新の `logged_on` になる
  - 記録率：既定30日、`?days=7` で期間が変わる
  - `days` が範囲外（6、366、文字列）で 422
- 直近の未記録日数（`travelTo` で今日を固定）
  - 昨日に記録あり → 0
  - 今日だけ記録なし・昨日記録あり → 0（今日を含めない）
  - 今日に記録あり・昨日と一昨日は記録なし → 2
  - 記録率の期間より長く途切れている → 期間で切られず実際の日数になる

### `tests/Feature/ProfileTest.php`（追記）

- プロフィール画面にキーが表示される
- `POST /profile/api-key` でキーが変わり、古いキーでの API 呼び出しが 401 になる
- 未ログインでは再発行できない

### マイグレーション

- `tests/Feature/Database/ConstraintsTest.php`：`api_key` の unique 制約

## 8. ドキュメント

- `docs/model.md`：users テーブルに `api_key` を追記
- `docs/architecture.md`：API のレイヤ（routes/api.php → auth.apikey → Api コントローラ → AnalyticsService）を追記
- `docs/api.md`（新規）：認証方法、エンドポイント、パラメータ、レスポンス例、エラー、キーの再発行方法

## 9. 作業手順

1. ブランチ `feat/external-api` を作成
2. マイグレーション・モデル・Observer（テスト先行）
3. ミドルウェア・ルート・コントローラ・Service（テスト先行）
4. プロフィール画面の表示・再発行（テスト先行）
5. ドキュメント更新
6. 全テスト実行 → PR 作成

## 10. 影響・リスク

- **既存ユーザ**：マイグレーションでキーが入るため、デプロイ後すぐに全員が使える
- **キー漏洩**：平文保存のため DB が漏れるとキーも漏れる。返す情報は記録状況の集計値だけで、ログ本文は返さないため影響は限定的。漏洩時は再発行で無効化する
- **Factory**：Observer で自動生成するため、既存テストへの影響はない見込み
- **本番の nginx**：`/api/*` も `public/index.php` に流れる設定か、デプロイ前に `docker/nginx/default.prod.conf` を確認する
