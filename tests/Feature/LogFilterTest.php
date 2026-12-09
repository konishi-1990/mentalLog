<?php

use App\Models\ChecklistOption;
use App\Models\Log;
use App\Models\User;
use Database\Seeders\ChecklistCategorySeeder;
use Database\Seeders\ChecklistOptionSeeder;

/** 指定日・スコアのログを作る補助 */
function makeLog(User $user, string $date, array $scores = []): Log
{
    return Log::factory()->for($user)->create(array_merge([
        'logged_on' => $date,
        'stress' => 5,
        'stamina' => 5,
        'mental_capacity' => 5,
    ], $scores));
}

it('日付 from/to で絞り込める', function () {
    $user = User::factory()->create();
    makeLog($user, '2026-07-01');
    makeLog($user, '2026-07-05');
    makeLog($user, '2026-07-10');

    $this->actingAs($user)
        ->get(route('logs.index', ['from' => '2026-07-03', 'to' => '2026-07-08']))
        ->assertOk()
        ->assertViewHas('logs', fn ($logs) => $logs->count() === 1);
});

it('ストレスの min/max で絞り込める（境界値を含む）', function () {
    $user = User::factory()->create();
    makeLog($user, '2026-07-01', ['stress' => 2]);
    makeLog($user, '2026-07-02', ['stress' => 6]);
    makeLog($user, '2026-07-03', ['stress' => 8]);
    makeLog($user, '2026-07-04', ['stress' => 9]);

    $this->actingAs($user)
        ->get(route('logs.index', ['stress_min' => 6, 'stress_max' => 8]))
        ->assertViewHas('logs', fn ($logs) => $logs->count() === 2);
});

it('体力・メンタル余裕の min/max で絞り込める', function () {
    $user = User::factory()->create();
    makeLog($user, '2026-07-01', ['stamina' => 3, 'mental_capacity' => 8]);
    makeLog($user, '2026-07-02', ['stamina' => 7, 'mental_capacity' => 2]);

    $this->actingAs($user)
        ->get(route('logs.index', ['stamina_min' => 5]))
        ->assertViewHas('logs', fn ($logs) => $logs->count() === 1);

    $this->actingAs($user)
        ->get(route('logs.index', ['mental_max' => 5]))
        ->assertViewHas('logs', fn ($logs) => $logs->count() === 1);
});

it('一般ユーザは自分のログしか見えない', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    makeLog($me, '2026-07-01');
    makeLog($other, '2026-07-01');

    $this->actingAs($me)
        ->get(route('logs.index'))
        ->assertViewHas('logs', fn ($logs) => $logs->count() === 1
            && $logs->every(fn ($l) => $l->user_id === $me->id));
});

it('管理者は全ユーザのログを見られる', function () {
    $admin = User::factory()->admin()->create();
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();
    makeLog($u1, '2026-07-01');
    makeLog($u2, '2026-07-01');

    $this->actingAs($admin)
        ->get(route('logs.index'))
        ->assertViewHas('logs', fn ($logs) => $logs->count() === 2);
});

it('管理者はユーザ指定で絞り込める', function () {
    $admin = User::factory()->admin()->create();
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();
    makeLog($u1, '2026-07-01');
    makeLog($u1, '2026-07-02');
    makeLog($u2, '2026-07-01');

    $this->actingAs($admin)
        ->get(route('logs.index', ['user_id' => $u1->id]))
        ->assertViewHas('logs', fn ($logs) => $logs->count() === 2);
});

it('範囲外の絞り込み値はバリデーションエラー', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('logs.index', ['stress_min' => 99]))
        ->assertSessionHasErrors('stress_min');
});

it('疲労度の min/max で絞り込める', function () {
    $user = User::factory()->create();
    Log::factory()->for($user)->create(['logged_on' => '2026-07-01', 'fatigue' => 2, 'summary_text' => '軽い日']);
    Log::factory()->for($user)->create(['logged_on' => '2026-07-02', 'fatigue' => 9, 'summary_text' => '重い日']);

    $this->actingAs($user)
        ->get(route('logs.index', ['fatigue_min' => 5]))
        ->assertOk()
        ->assertSee('重い日')
        ->assertDontSee('軽い日');
});

describe('回復行動での絞り込み', function () {
    beforeEach(function () {
        $this->seed([
            ChecklistCategorySeeder::class,
            ChecklistOptionSeeder::class,
        ]);
        $this->recovery = fn (string $label) => ChecklistOption::whereRelation('category', 'code', 'recovery_action')
            ->where('label', $label)->firstOrFail();
        $this->user = User::factory()->create();

        $this->sauna = ($this->recovery)('温泉・サウナ');
        $this->walk = ($this->recovery)('軽い運動・散歩');
        $this->alone = ($this->recovery)('一人時間');

        makeLog($this->user, '2026-07-01', ['summary_text' => 'サウナの日'])
            ->checklistSelections()->create(['checklist_option_id' => $this->sauna->id]);
        makeLog($this->user, '2026-07-02', ['summary_text' => '散歩の日'])
            ->checklistSelections()->create(['checklist_option_id' => $this->walk->id]);
        makeLog($this->user, '2026-07-03', ['summary_text' => '一人の日'])
            ->checklistSelections()->create(['checklist_option_id' => $this->alone->id]);
        makeLog($this->user, '2026-07-04', ['summary_text' => '何も選んでない日']);
    });

    it('回復行動1つで絞り込める', function () {
        $this->actingAs($this->user)
            ->get(route('logs.index', ['recovery' => [$this->sauna->id]]))
            ->assertOk()
            ->assertSee('サウナの日')
            ->assertDontSee('散歩の日')
            ->assertDontSee('一人の日')
            ->assertDontSee('何も選んでない日');
    });

    it('複数指定は OR（どれかを含むログが出る）', function () {
        $this->actingAs($this->user)
            ->get(route('logs.index', ['recovery' => [$this->sauna->id, $this->walk->id]]))
            ->assertViewHas('logs', fn ($logs) => $logs->count() === 2)
            ->assertSee('サウナの日')
            ->assertSee('散歩の日')
            ->assertDontSee('一人の日');
    });

    it('同じログが複数条件に当たっても1件として数える', function () {
        Log::where('summary_text', 'サウナの日')->first()
            ->checklistSelections()->create(['checklist_option_id' => $this->walk->id]);

        $this->actingAs($this->user)
            ->get(route('logs.index', ['recovery' => [$this->sauna->id, $this->walk->id]]))
            ->assertViewHas('logs', fn ($logs) => $logs->count() === 2);
    });

    it('未指定なら全件', function () {
        $this->actingAs($this->user)
            ->get(route('logs.index'))
            ->assertViewHas('logs', fn ($logs) => $logs->count() === 4);
    });

    it('一般ユーザは他人の該当ログを見られない', function () {
        $other = User::factory()->create();
        makeLog($other, '2026-07-01', ['summary_text' => '他人のサウナ'])
            ->checklistSelections()->create(['checklist_option_id' => $this->sauna->id]);

        $this->actingAs($this->user)
            ->get(route('logs.index', ['recovery' => [$this->sauna->id]]))
            ->assertViewHas('logs', fn ($logs) => $logs->count() === 1)
            ->assertDontSee('他人のサウナ');
    });

    it('回復行動以外の選択肢 ID はバリデーションエラー', function () {
        $thought = ChecklistOption::whereRelation('category', 'code', 'thought_habit')->first();

        $this->actingAs($this->user)
            ->get(route('logs.index', ['recovery' => [$thought->id]]))
            ->assertSessionHasErrors('recovery.0');
    });

    it('存在しない ID はバリデーションエラー', function () {
        $this->actingAs($this->user)
            ->get(route('logs.index', ['recovery' => [999999]]))
            ->assertSessionHasErrors('recovery.0');
    });

    it('絞り込みフォームに回復行動のチェックボックスが出て、選択状態が保たれる', function () {
        $this->actingAs($this->user)
            ->get(route('logs.index', ['recovery' => [$this->sauna->id]]))
            ->assertSee('name="recovery[]"', false)
            ->assertSee('value="'.$this->sauna->id.'" checked', false);
    });
});
