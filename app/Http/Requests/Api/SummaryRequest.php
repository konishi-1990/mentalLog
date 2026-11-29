<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class SummaryRequest extends FormRequest
{
    /** 記録率の既定の対象日数（今日を含む） */
    public const DEFAULT_DAYS = 30;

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
            'days' => ['nullable', 'integer', 'between:7,365'],
        ];
    }

    public function days(): int
    {
        return (int) ($this->validated('days') ?? self::DEFAULT_DAYS);
    }
}
