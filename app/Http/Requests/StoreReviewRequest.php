<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreReviewRequest extends FormRequest
{
    public const DUPLICATE_MESSAGE = 'この書籍には既にレビューを投稿しています。';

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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $alreadyReviewed = $this->user()->reviews()
                ->where('book_id', $this->route('book')->id)
                ->exists();

            if ($alreadyReviewed) {
                $validator->errors()->add('review', self::DUPLICATE_MESSAGE);
            }
        });
    }

    protected function getRedirectUrl(): string
    {
        return route('books.show', $this->route('book'));
    }
}
