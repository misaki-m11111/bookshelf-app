<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('書籍の登録') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-indigo-50 border border-indigo-100 shadow-sm sm:rounded-lg mb-6 p-6">
                <label for="isbn-search" class="block font-semibold text-gray-800 mb-2">ISBNから書籍情報を自動入力</label>
                <p class="text-xs text-gray-600 mb-3">ハイフンなしの半角数字13桁を入力してください。</p>
                <div class="flex gap-2">
                    <input type="text" id="isbn-search" inputmode="numeric" class="w-full min-w-0 rounded-md border-gray-300" placeholder="例: 9784101010014">
                    <button type="button" id="isbn-search-button" class="shrink-0 rounded bg-blue-500 px-4 py-2 text-white disabled:opacity-50">検索</button>
                </div>
                <p id="isbn-search-message" role="status" aria-live="polite" class="mt-2 text-sm"></p>
                <a id="isbn-login-link" href="{{ route('login') }}" target="_blank" rel="noopener noreferrer" class="hidden text-sm text-blue-700 underline">別タブでログイン</a>
            </div>
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <form action="{{ route('books.store') }}" method="POST" novalidate>
                        @include('books._form')

                        <div class="flex items-center justify-end mt-6 pt-6 border-t border-gray-200">
                            <a href="{{ route('books.index') }}" class="text-gray-600 hover:text-gray-900 mr-4">
                                キャンセル
                            </a>
                            <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-6 rounded">
                                登録
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (() => {
            const searchInput = document.getElementById('isbn-search');
            const button = document.getElementById('isbn-search-button');
            const message = document.getElementById('isbn-search-message');
            const loginLink = document.getElementById('isbn-login-link');
            const isbnInput = document.getElementById('isbn');
            const limits = { title: 255, author: 255, description: 10000, image_url: 2048 };
            const endpoint = @json(route('books.isbn.search', ['isbn' => '__isbn__']));
            let isbnRevision = 0;

            searchInput.addEventListener('input', () => { isbnRevision++; });
            isbnInput.addEventListener('input', () => { isbnRevision++; });

            function showMessage(text, isError = true) {
                message.textContent = text;
                message.className = `mt-2 text-sm ${isError ? 'text-red-600' : 'text-green-700'}`;
            }

            function showLengthWarning(field, limit) {
                let warning = document.getElementById(`isbn-length-${field.id}`);
                if (!warning) {
                    warning = document.createElement('p');
                    warning.id = `isbn-length-${field.id}`;
                    warning.className = 'mt-1 text-sm text-red-600';
                    warning.setAttribute('role', 'status');
                    field.insertAdjacentElement('afterend', warning);
                    field.addEventListener('input', () => showLengthWarning(field, limit));
                }
                warning.textContent = Array.from(field.value).length > limit
                    ? `${limit.toLocaleString('ja-JP')}文字以内に修正してください。` : '';
            }

            button.addEventListener('click', async () => {
                const isbn = searchInput.value.trim();
                const revision = isbnRevision;
                loginLink.classList.add('hidden');
                showMessage('');
                if (!/^[0-9]{13}$/.test(isbn)) {
                    showMessage('ISBNはハイフンなしの半角数字13桁で入力してください。');
                    return;
                }

                button.disabled = true;
                button.textContent = '検索中...';
                try {
                    const response = await fetch(endpoint.replace('__isbn__', isbn), {
                        headers: { Accept: 'application/json' },
                    });
                    if (revision !== isbnRevision) {
                        showMessage('ISBNが変更されました。再検索してください。');
                        return;
                    }
                    if (response.status === 401) {
                        showMessage('ログインの有効期限が切れました。別タブでログイン後、この画面に戻って再検索できます。登録前には登録画面を開き直してください。開き直すと入力内容は失われるため、必要に応じて先に控えてください。');
                        loginLink.classList.remove('hidden');
                        return;
                    }
                    if (!response.ok) {
                        if (response.status === 404) {
                            showMessage('今回の検索結果に、一致するISBNの書籍が見つかりませんでした。');
                        } else if (response.status === 422) {
                            showMessage('ISBNはハイフンなしの半角数字13桁で入力してください。');
                        } else {
                            showMessage('書籍情報を取得できませんでした。時間をおいて再度お試しください。');
                        }
                        return;
                    }
                    const data = await response.json();
                    if (revision !== isbnRevision) {
                        showMessage('ISBNが変更されました。再検索してください。');
                        return;
                    }
                    for (const name of ['title', 'author', 'published_date', 'description', 'image_url']) {
                        if (typeof data[name] === 'string') {
                            const field = document.getElementById(name);
                            field.value = data[name];
                            if (limits[name]) showLengthWarning(field, limits[name]);
                        }
                    }
                    isbnInput.value = isbn;
                    showMessage('書籍情報を取得しました。内容を確認してください。', false);
                } catch (error) {
                    showMessage(revision !== isbnRevision
                        ? 'ISBNが変更されました。再検索してください。'
                        : '書籍情報を取得できませんでした。時間をおいて再度お試しください。');
                } finally {
                    button.disabled = false;
                    button.textContent = '検索';
                }
            });
        })();
    </script>
    @endpush
</x-app-layout>
