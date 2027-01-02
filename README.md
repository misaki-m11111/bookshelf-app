# BookShelf 書籍レビューアプリ

BookShelfは、書籍をジャンルで整理し、レビューや評価を共有できるWebアプリです。お気に入りやランキングから書籍を探せます。書籍情報は公開APIからも利用できます。

## 実装済みの基本機能

- 会員登録、ログイン、ログアウト
- 書籍の一覧・詳細表示、登録者本人による編集・削除、ログイン利用者による書籍登録
- ジャンルの一覧・詳細表示と登録・編集・削除
- レビューの投稿・編集・削除と、レビューへのいいね
- お気に入りの登録・解除・一覧表示
- レビュー平均評価による書籍ランキング
- 認証なしで利用できる書籍の公開API

## 実装済みの応用機能

- 書籍一覧のキーワード検索（タイトル・著者）
- ジャンルによる絞り込み
- 登録日の新しい順・古い順、タイトル順、評価順への並び替え
- 検索条件を保持したページ移動
- 書籍登録画面でISBN-13に一致する書籍情報をGoogle Books APIから取得し、フォームに自動入力

マイ読書レポート、読書計画、通知は未実装です。

## 使用技術

| 項目 | 技術 |
| --- | --- |
| バックエンド | PHP 8.5、Laravel 10.50.4、Laravel Fortify 1.36.2 |
| データベース | MySQL 8.4 |
| 開発環境 | Docker・Docker Compose、Laravel Sail 1.70.0、phpMyAdmin |
| フロントエンド | Blade、Vite 5.4.21、Tailwind CSS 3.4.19、@tailwindcss/forms 0.5.11、Alpine.js 3.17.5 |
| テスト・コード品質 | PHPUnit 10.5.67、Laravel Pint 1.30.4 |

## 環境構築

DockerとDocker Composeが利用できる環境を用意します。WindowsでWSL2を使用する場合は、以下のコマンドをUbuntuなどのWSL側のシェルで実行してください。

### 1. リポジトリを取得してPHP依存パッケージを導入する

```bash
git clone https://github.com/misaki-m11111/bookshelf-app.git
cd bookshelf-app

docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$(pwd):/var/www/html" \
  -w /var/www/html \
  -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
  laravelsail/php82-composer:latest composer install
```

このComposer用コンテナは、`composer.lock` に記録された依存を導入するために使います。アプリはSailのPHP 8.5コンテナで起動します。

### 2. ローカルの環境設定を作成する

初回はリポジトリ直下で `.env.example` をコピーします。既に `.env` がある場合は、そのファイルの該当項目を確認してください。

```bash
cp .env.example .env
```

ローカルの `.env` に、要件定義書のシート4「環境構築手順」のセル `D7` に沿って設定します。

| 項目 | 設定値 |
| --- | --- |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | `mysql`（ComposeのMySQLサービス名） |
| `DB_PORT` | `3306` |
| `DB_DATABASE` | `laravel`（開発用DB） |
| `DB_USERNAME` | `sail` |
| `DB_PASSWORD` | 要件定義書のシート4「環境構築手順」のセル `D7` に指定された開発用パスワード |

`DB_PASSWORD` はLaravelからMySQLへ接続するために使います。開発用DBは `laravel`、PHPUnit用のDBは `testing` です。

ISBN検索を利用するには、Google Books APIを利用できるAPIキーをローカルの `.env` の `GOOGLE_BOOKS_API_KEY` に設定してください。キーの実値はGitに含めず、ブラウザ側のコードやログに出さないよう管理します。

`BOOKSHELF_SEED_USER_PASSWORD` はBookShelfの初期ユーザーがログインするためのパスワードです。要件定義書のシート9「シーディング要件」のセル `E4` に指定された初期ユーザー共通パスワードを設定します。初期ユーザーのメールアドレスも同じセルで確認できます。設定が空、8文字未満、または72バイト超の場合、Seederは初期ユーザーの登録前に停止します。

### 3. Sailを起動し、アプリキーを生成する

```bash
./vendor/bin/sail up -d
./vendor/bin/sail ps
./vendor/bin/sail artisan key:generate
```

`sail ps` でコンテナの起動状態を確認できます。

ローカル設定の変更後も古い値が使われる場合は、初期データ投入の前に `./vendor/bin/sail artisan config:clear` でLaravelの設定キャッシュを解除してください。

### 4. フロントエンドをビルドする

```bash
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
```

フロントエンドの開発を続ける場合は、`./vendor/bin/sail npm run dev` でViteの開発サーバーを起動できます。

### 5. 空の開発DBにテーブルと初期データを作成する

MySQLの起動後、接続先が空の開発用DB `laravel` であることを確認してから、初回に実行します。

```bash
./vendor/bin/sail artisan migrate --seed
```

Migrationでテーブルを作成し、Seederで初期ユーザー5人、ジャンル10件、書籍11冊、レビュー32件と、お気に入り・いいねを投入します。完了後、書籍一覧を開き、手順2で確認した初期ユーザーのメールアドレスと設定したパスワードでログインできます。

## 開発環境URL

| 対象 | URL（既定値） |
| --- | --- |
| BookShelf | <http://localhost> |
| phpMyAdmin | <http://localhost:8080> |

## 公開API一覧

基本機能の書籍APIは認証不要です。

| ID | HTTPメソッド | パス | 概要 |
| --- | --- | --- | --- |
| AP01 | GET | `/api/v1/books` | 書籍一覧を取得。キーワード検索、ジャンル絞り込み、ページネーションに対応 |
| AP02 | GET | `/api/v1/books/{book}` | 書籍詳細を取得。ジャンルとレビューを含む |
| AP03 | POST | `/api/v1/books` | 既存ユーザーのIDを `user_id` に指定して書籍を登録。成功時は `201` |
| AP04 | PUT | `/api/v1/books/{book}` | 書籍を更新。必須の `user_id` に指定した既存ユーザーを登録者として保存 |
| AP05 | DELETE | `/api/v1/books/{book}` | 書籍と関連するレビュー・いいね・お気に入り・ジャンル紐付けを削除。成功時は `204` |

## ER図

```mermaid
erDiagram
    users ||..o{ books : creates
    users ||..o{ reviews : posts
    books ||..o{ reviews : receives
    books ||..o{ book_genre : classified
    genres ||..o{ book_genre : categorizes
    users ||..o{ favorites : saves
    books ||..o{ favorites : saved
    users ||..o{ review_likes : likes
    reviews ||..o{ review_likes : liked

    users {
        bigint id PK
        varchar(255) name
        varchar(255) email UK
        timestamp email_verified_at "NULL可"
        varchar(255) password "ハッシュ"
        varchar(100) remember_token "NULL可"
        timestamp created_at "NULL可"
        timestamp updated_at "NULL可"
    }
    books {
        bigint id PK
        bigint user_id FK
        varchar(255) title
        varchar(255) author
        varchar(13) isbn UK
        date published_date
        text description "NULL可"
        varchar(2048) image_url "NULL可"
        timestamp created_at "NULL可"
        timestamp updated_at "NULL可"
    }
    genres {
        bigint id PK
        varchar(255) name UK
        timestamp created_at "NULL可"
        timestamp updated_at "NULL可"
    }
    reviews {
        bigint id PK
        bigint user_id FK
        bigint book_id FK
        tinyint rating "UNSIGNED"
        text comment
        timestamp created_at "NULL可"
        timestamp updated_at "NULL可"
    }
    book_genre {
        bigint id PK
        bigint book_id FK
        bigint genre_id FK
        timestamp created_at "NULL可"
        timestamp updated_at "NULL可"
    }
    favorites {
        bigint id PK
        bigint user_id FK
        bigint book_id FK
        timestamp created_at "NULL可"
        timestamp updated_at "NULL可"
    }
    review_likes {
        bigint id PK
        bigint user_id FK
        bigint review_id FK
        timestamp created_at "NULL可"
        timestamp updated_at "NULL可"
    }
```

`PK` は主キー、`FK` は外部キー、`UK` は列単独の一意制約です。図中の `bigint` はすべて `BIGINT UNSIGNED` です。NULL可と注記した列には値の欠落を許容します。各外部キーは親1件を参照し、親は子を0件以上持てます。

| テーブル | 組み合わせで一意になる列 |
| --- | --- |
| `reviews` | `(user_id, book_id)` |
| `book_genre` | `(book_id, genre_id)` |
| `favorites` | `(user_id, book_id)` |
| `review_likes` | `(user_id, review_id)` |

| 親を削除するときの動作 | 対象の外部キー |
| --- | --- |
| `RESTRICT`（関連行がある場合は削除を拒否） | `books.user_id`、`reviews.user_id`、`book_genre.genre_id` |
| `CASCADE`（関連行も削除） | `reviews.book_id`、`book_genre.book_id`、`favorites.user_id`、`favorites.book_id`、`review_likes.user_id`、`review_likes.review_id` |

外部キーが参照している親キーの更新は `RESTRICT` です。レビューの評価範囲（整数1〜5）はアプリケーションの入力検証で保証します。DBの評価列は `TINYINT UNSIGNED` です。

### Laravelの管理用テーブル

| テーブル | 役割 |
| --- | --- |
| `migrations` | 実行済みMigrationを記録する |
| `password_reset_tokens` | パスワードリセット用のトークンを管理する |
| `personal_access_tokens` | Laravel Sanctumのパーソナルアクセストークンを管理する |
| `failed_jobs` | 失敗したキュージョブを記録する |

## テスト・コード品質

まずテストDBの接続先確認を実行し、PHPUnitの実接続先がMySQLの `testing` であることを確認します。失敗した場合はDBを使うテストを中止してください。

```bash
./vendor/bin/sail artisan test --filter=DatabaseConnectionSafetyTest
```

### 初回のみテストDBにテーブルを作成する

初回のMySQLコンテナ初期化時に、Sailが `testing` データベースを作成します。テストDBの接続先確認が通過し、テスト用テーブルをまだ作成していない場合に、以下を実行します。

上記の確認はPHPUnitの接続先を確認します。Migrationは別のPHPプロセスで実行されるため、以下のコマンドではそのプロセス自身がMySQLに `SELECT DATABASE()` を実行し、実接続先が `testing` と確認できた場合だけ、同じ接続でMigrationを実行します。

```bash
./vendor/bin/sail exec -T -e APP_ENV=testing -e DB_DATABASE=testing laravel.test php <<'PHP'
<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

if (! $app->environment('testing')) {
    file_put_contents('php://stderr', "testing環境を確認できないため中止します。\n");
    exit(1);
}

$connection = $app->make('db')->connection('mysql');
$row = $connection->selectOne('SELECT DATABASE() AS database_name', [], false);

if ($connection->getDriverName() !== 'mysql' || ($row->database_name ?? null) !== 'testing') {
    file_put_contents('php://stderr', "MySQLのtestingへの実接続を確認できないため中止します。\n");
    exit(1);
}

echo "MySQLのtestingへの実接続を確認しました。\n";
exit($kernel->call('migrate', ['--database' => 'mysql'], new Symfony\Component\Console\Output\ConsoleOutput));
PHP
```

実接続先の確認やMigrationでエラーが出た場合は、全件テストに進まず設定を確認してください。`testing` へのSeeder実行は不要です。

### 全件テストとPintを実行する

テストDBの接続先確認と初回のテストDB準備が完了した状態で実行します。

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail bin pint --test
```

PHP 8.5では、データベース接続に関する非推奨通知が表示される場合があります。テストの成功・失敗は、実行結果の件数を確認してください。

## 作成者

森下　美咲（GitHub [@misaki-m11111](https://github.com/misaki-m11111)）
