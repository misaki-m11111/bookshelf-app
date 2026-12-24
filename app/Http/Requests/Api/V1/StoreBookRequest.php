<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\StoreBookRequest as WebStoreBookRequest;
use Closure;

class StoreBookRequest extends WebStoreBookRequest
{
    protected $redirectRoute = null;

    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function rules(): array
    {
        return parent::rules() + [
            'user_id' => [
                'bail',
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_int($value) && ! is_string($value)) {
                        $fail($this->messages()['user_id.integer']);
                    }
                },
                'integer',
                'exists:users,id',
            ],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'user_id.required' => '登録者IDを指定してください。',
            'user_id.integer' => '登録者IDは整数で指定してください。',
            'user_id.exists' => '存在する登録者IDを指定してください。',
        ];
    }
}
