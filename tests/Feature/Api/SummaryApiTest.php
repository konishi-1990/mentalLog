<?php

use App\Models\Log;
use App\Models\User;

/*
 * 外部連携 API：GET /api/v1/me/summary
 * 今日は 2026-11-29 に固定する。
 */

beforeEach(function () {
    $this->travelTo('2026-11-29 12:00:00');
});

function summaryAs(User $user, array $query = [])
{
    $url = '/api/v1/me/summary'.($query ? '?'.http_build_query($query) : '');

    return test()->getJson($url, ['Authorization' => 'Bearer '.$user->api_key]);
}

function logOn(User $user, string ...$dates): void
{
    foreach ($dates as $date) {
        Log::factory()->for($user)->create(['logged_on' => $date]);
    }
}

// ---- 認証 ----

it('API キーがないと 401', function () {
    $this->getJson('/api/v1/me/summary')
        ->assertUnauthorized()
        ->assertJson(['message' => 'Unauthenticated.']);
});

it('間違った API キーだと 401', function () {
    User::factory()->create();

    $this->getJson('/api/v1/me/summary', ['Authorization' => 'Bearer ml_wrong'])
        ->assertUnauthorized();
});

it('無効ユーザの API キーだと 401', function () {
    $user = User::factory()->create(['is_active' => false]);

    summaryAs($user)->assertUnauthorized();
});

it('Authorization: Bearer で認証できる', function () {
    $user = User::factory()->create();

    summaryAs($user)->assertOk();
});

it('X-API-Key ヘッダでも認証できる', function () {
    $user = User::factory()->create();

    $this->getJson('/api/v1/me/summary', ['X-API-Key' => $user->api_key])
        ->assertOk();
});

it('セッションでログインしていても API キーがなければ 401', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/me/summary')->assertUnauthorized();
});

// ---- 返却内容 ----

it('レスポンスの形', function () {
    $user = User::factory()->create();

    summaryAs($user)->assertOk()->assertJsonStructure([
        'last_logged_on',
        'record_rate' => ['rate', 'logged_days', 'total_days', 'from', 'to'],
        'current_missing_days',
    ]);
});

it('本人のデータだけが返る', function () {
    $me = User::factory()->create(['created_at' => '2026-11-01']);
    $other = User::factory()->create();
    logOn($me, '2026-11-20');
    logOn($other, '2026-11-28', '2026-11-27', '2026-11-26');

    summaryAs($me)->assertOk()->assertJson([
        'last_logged_on' => '2026-11-20',
        'record_rate' => ['logged_days' => 1],
        'current_missing_days' => 8,
    ]);
});

it('ログ0件：last_logged_on は null、記録率 0、未記録日数はユーザ作成日から昨日まで', function () {
    $user = User::factory()->create(['created_at' => '2026-11-25 09:00:00']);

    $response = summaryAs($user)->assertOk();

    expect($response->json('last_logged_on'))->toBeNull()
        ->and($response->json('record_rate.rate'))->toEqual(0)
        ->and($response->json('record_rate.logged_days'))->toBe(0)
        // 11/25〜11/28 の 4日
        ->and($response->json('current_missing_days'))->toBe(4);
});

it('ログ0件・今日作成したユーザは未記録日数 0', function () {
    $user = User::factory()->create(['created_at' => '2026-11-29 08:00:00']);

    summaryAs($user)->assertOk()->assertJson(['current_missing_days' => 0]);
});

it('last_logged_on は最新の対象日', function () {
    $user = User::factory()->create();
    logOn($user, '2026-11-10', '2026-11-29', '2026-11-15');

    summaryAs($user)->assertOk()->assertJson(['last_logged_on' => '2026-11-29']);
});

it('記録率は既定で今日を含む直近30日', function () {
    $user = User::factory()->create();
    // 期間内 3日 + 期間外 1日（10/30 は 31日前）
    logOn($user, '2026-11-29', '2026-11-15', '2026-10-31', '2026-10-30');

    summaryAs($user)->assertOk()->assertJson([
        'record_rate' => [
            'rate' => 0.1,
            'logged_days' => 3,
            'total_days' => 30,
            'from' => '2026-10-31',
            'to' => '2026-11-29',
        ],
    ]);
});

it('days パラメータで記録率の期間を変えられる', function () {
    $user = User::factory()->create();
    logOn($user, '2026-11-29', '2026-11-28', '2026-11-20');

    summaryAs($user, ['days' => 7])->assertOk()->assertJson([
        'record_rate' => [
            'rate' => 0.29,
            'logged_days' => 2,
            'total_days' => 7,
            'from' => '2026-11-23',
            'to' => '2026-11-29',
        ],
    ]);
});

it('days が範囲外・整数でないと 422', function (mixed $days) {
    $user = User::factory()->create();

    summaryAs($user, ['days' => $days])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('days');
})->with([6, 366, 'abc', 7.5]);

it('days の境界値 7 と 365 は受け付ける', function (int $days) {
    $user = User::factory()->create();

    summaryAs($user, ['days' => $days])
        ->assertOk()
        ->assertJson(['record_rate' => ['total_days' => $days]]);
})->with([7, 365]);

// ---- 直近の未記録日数（今日を含めない） ----

it('昨日に記録があれば未記録日数 0', function () {
    $user = User::factory()->create();
    logOn($user, '2026-11-28');

    summaryAs($user)->assertOk()->assertJson(['current_missing_days' => 0]);
});

it('今日だけ記録がなくても未記録日数 0（今日は数えない）', function () {
    $user = User::factory()->create();
    logOn($user, '2026-11-27', '2026-11-28');

    summaryAs($user)->assertOk()->assertJson(['current_missing_days' => 0]);
});

it('今日記録があっても昨日・一昨日が未記録なら 2', function () {
    $user = User::factory()->create();
    logOn($user, '2026-11-26', '2026-11-29');

    summaryAs($user)->assertOk()->assertJson(['current_missing_days' => 2]);
});

it('今日だけ記録があり過去の記録がなければユーザ作成日から数える', function () {
    $user = User::factory()->create(['created_at' => '2026-11-26 10:00:00']);
    logOn($user, '2026-11-29');

    // 11/26〜11/28 の 3日
    summaryAs($user)->assertOk()->assertJson(['current_missing_days' => 3]);
});

it('記録率の期間より長く途切れていても実際の日数を返す', function () {
    $user = User::factory()->create();
    logOn($user, '2026-09-30');

    // 10/1〜11/28 の 59日。days=7 でも切られない
    summaryAs($user, ['days' => 7])->assertOk()->assertJson(['current_missing_days' => 59]);
});
