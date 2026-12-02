<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class BookSeeder extends Seeder
{
    // ISBN、タイトル、著者、出版日、ジャンル、紹介文の順。
    public const BOOKS = [
        ['9784101010014', '吾輩は猫である', '夏目漱石', '1905-01-01', ['小説'], '名前のない猫の視点から、飼い主とその周囲の人々をユーモラスに描く。'],
        ['9784422100524', '人を動かす', 'D・カーネギー', '1936-10-01', ['ビジネス', '自己啓発'], '相手の立場を理解し、信頼関係を築くための考え方を具体例で紹介する。'],
        ['9784873115658', 'リーダブルコード', 'Dustin Boswell', '2012-06-23', ['技術書'], '名前の付け方や制御フローを工夫し、他の人が読みやすいコードを書く方法を学ぶ。'],
        ['9784863940246', '7つの習慣', 'スティーブン・R・コヴィー', '2013-08-30', ['ビジネス', '自己啓発'], '日々の選択や人との協力を見直すための七つの習慣を解説する。'],
        ['9784101010021', '坊っちゃん', '夏目漱石', '1906-04-01', ['小説'], '新任教師の坊っちゃんが、赴任先で出会う同僚たちと騒動を繰り広げる。'],
        ['9784309226712', 'サピエンス全史', 'ユヴァル・ノア・ハラリ', '2016-09-08', ['歴史', '科学'], '認知・農業・科学などの転換点から、人類社会が形作られてきた過程をたどる。'],
        ['9784048930598', 'Clean Code', 'Robert C. Martin', '2017-12-18', ['技術書'], '関数、命名、テストなどの観点から、保守しやすいコードの実践を紹介する。'],
        ['9784478025819', '嫌われる勇気', '岸見一郎・古賀史健', '2013-12-13', ['自己啓発'], '青年と哲人の対話を通じて、アドラー心理学の考え方や対人関係を考える。'],
        ['9784163902302', '火花', '又吉直樹', '2015-03-11', ['小説'], '若手芸人が先輩との交流を通して、笑いと自分の生き方を見つめ直す。'],
        ['9784822289607', 'FACTFULNESS', 'ハンス・ロスリング', '2019-01-11', ['ビジネス', '科学'], '世界を思い込みで捉える癖を、データと具体例を用いて見直す。'],
        ['9784822251468', 'コンテナ物語', 'マルク・レビンソン', '2007-01-18', ['ビジネス', '歴史'], '輸送用コンテナが普及し、港湾や世界貿易を変えた歴史を描く。'],
    ];

    public function run(): void
    {
        $owner = User::first();

        if ($owner?->email !== array_key_first(UserSeeder::USERS)) {
            throw new RuntimeException('書籍Seederには、最初の利用者が原本指定の利用者であるDBが必要です。');
        }

        foreach (self::BOOKS as $index => [$isbn, $title, $author, $publishedDate, $genreNames, $description]) {
            $number = $index + 1;
            $book = Book::firstOrCreate(['isbn' => $isbn], [
                'user_id' => $owner->id,
                'title' => $title,
                'author' => $author,
                'published_date' => $publishedDate,
                'description' => $description,
                'image_url' => "https://placehold.co/200x300/e2e8f0/475569?text={$number}",
            ]);

            $genreIds = [];
            foreach ($genreNames as $name) {
                $genreIds[] = Genre::where('name', $name)->firstOrFail()->id;
            }

            $book->genres()->sync($genreIds);
        }
    }
}
