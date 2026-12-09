<?php

namespace App\Http\Requests\Admin;

use App\Models\ChecklistOption;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Validator;

/**
 * チェックリスト選択肢の並べ替え（管理画面のドラッグ＆ドロップ）。
 *
 * ids はカテゴリ内の全選択肢（無効化済みも含む）を並べ替え後の順に並べたもの。
 * 欠け・重複・他カテゴリの混入があると、一部だけ sort_order が振り直されて順番が壊れるため拒否する。
 */
class ReorderChecklistOptionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:checklist_categories,id'],
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $expected = ChecklistOption::where('category_id', $this->integer('category_id'))
                    ->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $given = collect($this->input('ids'))->map(fn ($id) => (int) $id)->sort()->values()->all();

                if ($expected !== $given) {
                    $validator->errors()->add('ids', '並べ替え対象がカテゴリの選択肢と一致しません。画面を再読み込みしてください。');
                }
            },
        ];
    }

    /**
     * 画面の fetch から呼ぶため、失敗時はリダイレクトではなく JSON（422）で返す。
     * （bootstrap/app.php の shouldRenderJsonWhen は api/* だけを JSON にしている）
     */
    protected function failedValidation(ValidatorContract $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
