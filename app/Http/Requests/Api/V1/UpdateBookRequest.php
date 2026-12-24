<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;

class UpdateBookRequest extends StoreBookRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['isbn'] = [
            'bail',
            'required',
            'string',
            'regex:/\A[0-9]{13}\z/',
            Rule::unique('books', 'isbn')->ignore($this->route('book')),
        ];

        return $rules;
    }
}
