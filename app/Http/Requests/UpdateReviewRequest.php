<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('review'));
    }

    protected function getRedirectUrl(): string
    {
        return route('reviews.edit', $this->route('review'));
    }

    public function rules(): array
    {
        return [
            'rating' => [
                'bail',
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_int($value) && ! is_string($value)) {
                        $fail($this->messages()['rating.integer']);
                    }
                },
                'integer',
                'between:1,5',
            ],
            'comment' => ['bail', 'required', 'string', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rating.required' => '評価を選択してください。',
            'rating.integer' => '評価は整数で入力してください。',
            'rating.between' => '評価は1から5の範囲で選択してください。',
            'comment.required' => 'コメントを入力してください。',
            'comment.string' => 'コメントは文字列で入力してください。',
            'comment.max' => 'コメントは10,000文字以内で入力してください。',
        ];
    }
}
