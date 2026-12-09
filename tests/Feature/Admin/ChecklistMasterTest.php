<?php

use App\Models\ChecklistCategory;
use App\Models\ChecklistOption;
use App\Models\User;
use Database\Seeders\ChecklistCategorySeeder;
use Database\Seeders\ChecklistOptionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ChecklistCategorySeeder::class, ChecklistOptionSeeder::class]);
    $this->admin = User::factory()->admin()->create();
});

it('一般ユーザはチェックリスト管理にアクセスできない（403）', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('admin.checklist.index'))->assertForbidden();
});

it('管理者はチェックリスト管理画面を表示できる', function () {
    $this->actingAs($this->admin)->get(route('admin.checklist.index'))->assertOk();
});

it('管理者は選択肢を追加できる', function () {
    $category = ChecklistCategory::where('code', 'recovery_action')->first();

    $this->actingAs($this->admin)->post(route('admin.checklist.store'), [
        'category_id' => $category->id,
        'label' => '瞑想',
        'requires_text' => false,
        'is_none' => false,
    ])->assertRedirect(route('admin.checklist.index'));

    $this->assertDatabaseHas('checklist_options', ['label' => '瞑想', 'category_id' => $category->id]);
});

it('管理者は選択肢を更新できる（requires_text等）', function () {
    $option = ChecklistOption::whereRelation('category', 'code', 'recovery_action')
        ->where('label', '一人時間')->first();

    $this->actingAs($this->admin)->put(route('admin.checklist.update', $option), [
        'category_id' => $option->category_id,
        'label' => '静かな一人時間',
        'requires_text' => true,
        'is_none' => false,
        'is_active' => true,
    ]);

    $fresh = $option->fresh();
    expect($fresh->label)->toBe('静かな一人時間')
        ->and($fresh->requires_text)->toBeTrue();
});

it('管理者は選択肢を無効化できる', function () {
    $option = ChecklistOption::whereRelation('category', 'code', 'body_reaction')->first();

    $this->actingAs($this->admin)->delete(route('admin.checklist.destroy', $option));

    expect($option->fresh()->is_active)->toBeFalse();
});

it('ラベルは必須', function () {
    $category = ChecklistCategory::first();

    $this->actingAs($this->admin)->post(route('admin.checklist.store'), [
        'category_id' => $category->id,
        'label' => '',
    ])->assertSessionHasErrors('label');
});

describe('選択肢の並べ替え（ドラッグ＆ドロップ）', function () {
    beforeEach(function () {
        $this->category = ChecklistCategory::where('code', 'thought_habit')->first();
        $this->ids = ChecklistOption::where('category_id', $this->category->id)
            ->orderBy('sort_order')->pluck('id')->all();
    });

    it('管理者は並べ替えでき、送った順に sort_order が振り直される', function () {
        $reordered = array_reverse($this->ids);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.checklist.reorder'), [
                'category_id' => $this->category->id,
                'ids' => $reordered,
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        expect(ChecklistOption::where('category_id', $this->category->id)
            ->orderBy('sort_order')->pluck('id')->all())->toBe($reordered)
            ->and(ChecklistOption::find($reordered[0])->sort_order)->toBe(1);
    });

    it('無効化した選択肢も並べ替えに含められる', function () {
        ChecklistOption::find($this->ids[0])->update(['is_active' => false]);
        $reordered = array_reverse($this->ids);

        $this->actingAs($this->admin)
            ->patchJson(route('admin.checklist.reorder'), [
                'category_id' => $this->category->id,
                'ids' => $reordered,
            ])
            ->assertOk();

        expect(ChecklistOption::find($this->ids[0])->sort_order)->toBe(count($this->ids));
    });

    it('一般ユーザは並べ替えできない（403）', function () {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('admin.checklist.reorder'), [
                'category_id' => $this->category->id,
                'ids' => array_reverse($this->ids),
            ])
            ->assertForbidden();
    });

    it('他カテゴリの選択肢が混ざると 422', function () {
        $other = ChecklistOption::whereRelation('category', 'code', 'body_reaction')->first();
        $ids = $this->ids;
        $ids[0] = $other->id;

        $this->actingAs($this->admin)
            ->patchJson(route('admin.checklist.reorder'), [
                'category_id' => $this->category->id,
                'ids' => $ids,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids');
    });

    it('カテゴリの選択肢が欠けていると 422', function () {
        $this->actingAs($this->admin)
            ->patchJson(route('admin.checklist.reorder'), [
                'category_id' => $this->category->id,
                'ids' => array_slice($this->ids, 1),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids');
    });

    it('同じ ID の重複は 422', function () {
        $ids = $this->ids;
        $ids[1] = $ids[0];

        $this->actingAs($this->admin)
            ->patchJson(route('admin.checklist.reorder'), [
                'category_id' => $this->category->id,
                'ids' => $ids,
            ])
            ->assertUnprocessable();
    });

    it('並べ替え結果がログ入力フォームの表示順に反映される', function () {
        $labels = ChecklistOption::whereIn('id', $this->ids)->pluck('label', 'id');
        $reordered = array_reverse($this->ids);

        $this->actingAs($this->admin)->patchJson(route('admin.checklist.reorder'), [
            'category_id' => $this->category->id,
            'ids' => $reordered,
        ]);

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('logs.create'))
            ->assertSeeInOrder(array_map(fn ($id) => $labels[$id], $reordered));
    });

    it('管理画面にドラッグハンドルと並べ替え用の属性が出る', function () {
        $this->actingAs($this->admin)->get(route('admin.checklist.index'))
            ->assertSee('data-sortable="'.$this->category->id.'"', false)
            ->assertSee('data-id="'.$this->ids[0].'"', false)
            ->assertSee('data-drag-handle', false);
    });
});
