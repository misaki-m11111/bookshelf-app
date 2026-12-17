<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ToggleFavoriteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'bail', 'required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'page.required' => 'ページ番号を入力してください。',
            'page.integer' => 'ページ番号は整数で指定してください。',
            'page.min' => 'ページ番号は1以上で指定してください。',
        ];
    }
}
