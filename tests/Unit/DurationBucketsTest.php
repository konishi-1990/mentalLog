<?php

use App\Support\DurationBuckets;

it('かけた時間は 〜15分 から 3時間以上 までの6択（表示順）', function () {
    expect(DurationBuckets::options())->toBe([
        15 => '〜15分',
        30 => '〜30分',
        60 => '〜1時間',
        120 => '〜2時間',
        180 => '〜3時間',
        240 => '3時間以上',
    ]);
});

it('旧「1時間以上」で保存された 120 は「〜2時間」と表示される', function () {
    expect(DurationBuckets::describe(120))->toBe('〜2時間');
});

it('選択肢に無い旧値は「N分」にフォールバックする', function () {
    expect(DurationBuckets::describe(90))->toBe('90分')
        ->and(DurationBuckets::describe(null))->toBeNull();
});
