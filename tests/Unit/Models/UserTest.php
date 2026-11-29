<?php

use App\Models\CheckItem;
use App\Models\Log;
use App\Models\Role;
use App\Models\User;

it('admin ロールのユーザは isAdmin() が true', function () {
    $user = User::factory()->admin()->create();

    expect($user->isAdmin())->toBeTrue();
});

it('一般ユーザは isAdmin() が false', function () {
    $user = User::factory()->create();

    expect($user->isAdmin())->toBeFalse();
});

it('user は role に属する', function () {
    $user = User::factory()->create();

    expect($user->role)->toBeInstanceOf(Role::class);
});

it('user は logs を持つ', function () {
    $user = User::factory()->create();
    Log::factory()->for($user)->create();

    expect($user->logs)->toHaveCount(1)
        ->and($user->logs->first())->toBeInstanceOf(Log::class);
});

it('user は checkItems を持つ', function () {
    $user = User::factory()->create();

    expect($user->checkItems->first())->toBeInstanceOf(CheckItem::class);
});

// ---- 外部連携 API キー ----

it('ユーザ作成時に API キーが自動生成される', function () {
    $user = User::factory()->create();

    expect($user->api_key)->toStartWith('ml_')
        ->and(strlen($user->api_key))->toBe(51);
});

it('API キーはユーザ毎に異なる', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();

    expect($a->api_key)->not->toBe($b->api_key);
});

it('regenerateApiKey() で API キーが変わり保存される', function () {
    $user = User::factory()->create();
    $old = $user->api_key;

    $new = $user->regenerateApiKey();

    expect($new)->not->toBe($old)
        ->and($user->fresh()->api_key)->toBe($new);
});

it('API キーは配列化・JSON化に含まれない', function () {
    $user = User::factory()->create();

    expect($user->toArray())->not->toHaveKey('api_key');
});

it('API キーは一括代入できない', function () {
    $user = User::factory()->create();
    $old = $user->api_key;

    $user->fill(['api_key' => 'ml_injected'])->save();

    expect($user->fresh()->api_key)->toBe($old);
});
