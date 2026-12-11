<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('book'));
    }

    protected function getRedirectUrl(): string
    {
        return route('books.edit', $this->route('book'));
    }

    public function rules(): array
    {
        return [
            'title' => ['bail', 'required', 'string', 'max:255'],
            'author' => ['bail', 'required', 'string', 'max:255'],
            'isbn' => ['bail', 'required', 'string', 'regex:/\A[0-9]{13}\z/', Rule::unique('books', 'isbn')->ignore($this->route('book'))],
            'published_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
            'description' => ['bail', 'nullable', 'string', 'max:10000'],
            'image_url' => ['bail', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'genres' => ['bail', 'required', 'array', 'min:1'],
            'genres.*' => [
                'bail',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_int($value) && ! is_string($value)) {
                        $fail($this->messages()['genres.*.integer']);
                    }
                },
                'integer',
                'distinct',
                'exists:genres,id',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'タイトルを入力してください。',
            'title.string' => 'タイトルは文字列で入力してください。',
            'title.max' => 'タイトルは255文字以内で入力してください。',
            'author.required' => '著者名を入力してください。',
            'author.string' => '著者名は文字列で入力してください。',
            'author.max' => '著者名は255文字以内で入力してください。',
            'isbn.required' => 'ISBNを入力してください。',
            'isbn.string' => 'ISBNはハイフンなしの半角数字13桁で入力してください。',
            'isbn.regex' => 'ISBNはハイフンなしの半角数字13桁で入力してください。',
            'isbn.unique' => 'このISBNは既に登録されています。',
            'published_date.required' => '出版日を入力してください。',
            'published_date.date_format' => '出版日はYYYY-MM-DD形式の有効な日付を入力してください。',
            'published_date.after_or_equal' => '出版日は1000-01-01から9999-12-31の範囲で入力してください。',
            'published_date.before_or_equal' => '出版日は1000-01-01から9999-12-31の範囲で入力してください。',
            'description.string' => '説明は文字列で入力してください。',
            'description.max' => '説明は10,000文字以内で入力してください。',
            'image_url.string' => '画像URLは文字列で入力してください。',
            'image_url.max' => '画像URLは2,048文字以内で入力してください。',
            'image_url.url' => '画像URLはHTTPまたはHTTPSの有効なURLを入力してください。',
            'genres.required' => 'ジャンルを1つ以上選択してください。',
            'genres.array' => 'ジャンルは配列で指定してください。',
            'genres.min' => 'ジャンルを1つ以上選択してください。',
            'genres.*.integer' => 'ジャンルIDは整数で指定してください。',
            'genres.*.distinct' => '同じジャンルを重複して選択できません。',
            'genres.*.exists' => '存在するジャンルを選択してください。',
        ];
    }
}
