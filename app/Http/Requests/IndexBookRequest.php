<?php

namespace App\Http\Requests;

use App\Models\Genre;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\ViewErrorBag;

class IndexBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return [
            'keyword' => ['nullable', 'string'],
            'genre' => ['nullable', 'bail', 'integer', 'exists:genres,id'],
            'sort' => ['nullable', 'bail', 'string', 'in:latest,oldest,title,rating'],
            'page' => ['sometimes', 'bail', 'required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'keyword.string' => 'キーワードは文字列で入力してください。',
            'genre.integer' => 'ジャンルを選択してください。',
            'genre.exists' => '存在するジャンルを選択してください。',
            'sort.string' => '並び順を選択肢から選んでください。',
            'sort.in' => '並び順を選択肢から選んでください。',
            'page.required' => 'ページ番号を入力してください。',
            'page.integer' => 'ページ番号は整数で指定してください。',
            'page.min' => 'ページ番号は1以上で指定してください。',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $genres = Genre::query()->orderBy('created_at')->orderBy('id')->get();
        $errors = new ViewErrorBag;
        $errors->put('default', $validator->errors());

        throw new HttpResponseException(response()->view('books.index', [
            'books' => null,
            'genres' => $genres,
            'errors' => $errors,
        ], 422));
    }
}
