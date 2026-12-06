<?php

namespace App\Actions\Fortify;

use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use ValueError;

class CreateNewUser implements CreatesNewUsers
{
    public function create(array $input): User
    {
        $request = app(RegisterRequest::class);
        $attributes = $request->safe()->only(['name', 'email', 'password']);

        // フォームの入力は、ハッシュに見える文字列でも平文として扱う。
        try {
            $attributes['password'] = Hash::make($attributes['password']);
        } catch (ValueError) {
            throw ValidationException::withMessages(['password' => 'このパスワードは使用できません。']);
        }

        try {
            return User::create($attributes);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => $request->messages()['email.unique']]);
        }
    }
}
