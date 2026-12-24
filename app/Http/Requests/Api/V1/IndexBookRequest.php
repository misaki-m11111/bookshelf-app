<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class IndexBookRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return [
            'keyword' => ['nullable', 'string', 'max:255'],
            'genre' => ['bail', 'integer', 'exists:genres,id'],
            'page' => ['bail', 'integer', 'min:1'],
            'per_page' => ['bail', 'integer', 'between:1,100'],
        ];
    }

    public function messages(): array
    {
        return [
            'keyword.string' => 'キーワードは文字列で指定してください。',
            'keyword.max' => 'キーワードは255文字以内で指定してください。',
            'genre.integer' => 'ジャンルIDは整数で指定してください。',
            'genre.exists' => '存在するジャンルを指定してください。',
            'page.integer' => 'ページ番号は整数で指定してください。',
            'page.min' => 'ページ番号は1以上で指定してください。',
            'per_page.integer' => '1ページあたりの件数は整数で指定してください。',
            'per_page.between' => '1ページあたりの件数は1〜100で指定してください。',
        ];
    }
}
