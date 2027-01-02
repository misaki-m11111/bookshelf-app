<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class IsbnSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        return ['isbn' => $this->route('isbn')];
    }

    public function rules(): array
    {
        return [
            'isbn' => ['bail', 'required', 'string', 'regex:/\A[0-9]{13}\z/'],
        ];
    }

    public function messages(): array
    {
        return [
            'isbn.required' => 'ISBNはハイフンなしの半角数字13桁で入力してください。',
            'isbn.string' => 'ISBNはハイフンなしの半角数字13桁で入力してください。',
            'isbn.regex' => 'ISBNはハイフンなしの半角数字13桁で入力してください。',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first('isbn'),
            'errors' => $validator->errors(),
        ], 422));
    }
}
