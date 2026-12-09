<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LogFilterRequest extends FormRequest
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
        $score = ['nullable', 'integer', 'between:0,10'];

        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'stress_min' => $score,
            'stress_max' => $score,
            'stamina_min' => $score,
            'stamina_max' => $score,
            'fatigue_min' => $score,
            'fatigue_max' => $score,
            'mental_min' => $score,
            'mental_max' => $score,
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            // 回復行動（複数選択・OR）。回復行動カテゴリの選択肢だけ受け付ける
            'recovery' => ['nullable', 'array'],
            'recovery.*' => [
                'integer',
                Rule::exists('checklist_options', 'id')->where(fn ($q) => $q->whereIn(
                    'category_id',
                    fn ($sub) => $sub->select('id')->from('checklist_categories')->where('code', 'recovery_action'),
                )),
            ],
        ];
    }
}
