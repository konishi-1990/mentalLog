# MentalLog 外部連携 API

ユーザ毎の API キーで認証し、そのユーザの記録状況を返す API。

## 1. 認証

- API キーはユーザ作成時に自動生成される（`ml_` + 乱数48文字）
- キーは **プロフィール画面 → 外部連携（API キー）** で確認・コピー・再発行できる
- 再発行すると古いキーはすぐに使えなくなる
- リクエストには次のどちらかのヘッダでキーを付ける（両方ある場合は `Authorization` が優先）

```
Authorization: Bearer <API キー>
X-API-Key: <API キー>
```

- 無効化されたユーザ（`is_active = false`）のキーは使えない
- レート制限：1分あたり60回（IP 単位）

## 2. エンドポイント

### GET /api/v1/me/summary

API キーで特定したユーザの記録状況を返す。

#### パラメータ

| 名前 | 場所 | 型 | 必須 | 説明 |
|---|---|---|---|---|
| `days` | query | integer（7〜365） | 任意 | 記録率の対象日数（今日を含む）。既定 30 |

#### リクエスト例

```bash
curl -H "Authorization: Bearer ml_xxxxxxxx..." \
  "https://<ホスト>/api/v1/me/summary?days=30"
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

| フィールド | 型 | 説明 |
|---|---|---|
| `last_logged_on` | string（Y-m-d）\| null | 最新のログ対象日（`logs.logged_on`）。ログ0件なら `null` |
| `record_rate.rate` | number（0〜1、小数2桁） | `logged_days / total_days` |
| `record_rate.logged_days` | integer | 期間内で記録のある日数 |
| `record_rate.total_days` | integer | 期間の暦日数（= `days`） |
| `record_rate.from` / `to` | string（Y-m-d） | 対象期間。`to` は今日 |
| `current_missing_days` | integer | **昨日から遡って**記録のない日が何日続いているか（今日は数えない）。昨日に記録があれば 0。記録率の期間に関係なく実際の日数を返す。過去に記録が無い場合はユーザ作成日から昨日までの日数 |

日付の基準はアプリのタイムゾーン（`config('app.timezone')`）。

#### エラー

| ステータス | 条件 | ボディ例 |
|---|---|---|
| 401 | キーがない／一致するユーザがいない／無効ユーザ | `{"message": "Unauthenticated."}` |
| 422 | `days` が範囲外・整数でない | `{"message": "...", "errors": {"days": ["..."]}}` |
| 429 | レート制限を超えた | `{"message": "Too Many Attempts."}` |

## 3. 実装の場所

| 役割 | ファイル |
|---|---|
| ルート | `routes/api.php` |
| 認証 | `app/Http/Middleware/AuthenticateApiKey.php`（エイリアス `auth.apikey`） |
| パラメータ | `app/Http/Requests/Api/SummaryRequest.php` |
| コントローラ | `app/Http/Controllers/Api/SummaryController.php` |
| 集計 | `AnalyticsService::apiSummary()` |
| キー生成・再発行 | `User::generateApiKey()` / `User::regenerateApiKey()`、自動生成は `UserObserver::creating` |
| テスト | `tests/Feature/Api/SummaryApiTest.php` |
