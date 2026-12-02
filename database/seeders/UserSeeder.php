<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UserSeeder extends Seeder
{
    public const USERS = [
        'yamada@example.com' => '山田太郎',
        'suzuki@example.com' => '鈴木花子',
        'tanaka@example.com' => '田中一郎',
        'sato@example.com' => '佐藤美咲',
        'takahashi@example.com' => '高橋健太',
    ];

    public function run(): void
    {
        $password = config('bookshelf.seed_user_password');

        if (! is_string($password) || mb_strlen($password) < 8 || strlen($password) > 72) {
            throw new RuntimeException('BOOKSHELF_SEED_USER_PASSWORD に原本指定の初期パスワードを設定してください（8文字以上、72バイト以下）。');
        }

        foreach (self::USERS as $email => $name) {
            User::firstOrCreate(['email' => $email], [
                'name' => $name,
                'password' => Hash::make($password),
            ]);
        }
    }
}
