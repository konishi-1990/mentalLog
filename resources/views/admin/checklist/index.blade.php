<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">チェックリスト管理</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
            @foreach ($categories as $category)
                <section class="bg-white rounded-lg border border-gray-200 p-6 space-y-4">
                    <div class="flex items-baseline justify-between gap-3">
                        <h3 class="font-semibold text-gray-800">{{ $category->name }}</h3>
                        <p class="text-xs text-gray-600">⋮⋮ をドラッグして並べ替え（自動保存）</p>
                    </div>
                    <p class="hidden text-xs" data-sort-status aria-live="polite"></p>

                    {{-- 既存選択肢（ドラッグ＆ドロップで並べ替え。ハンドルをつかんだときだけ動かす） --}}
                    <div class="divide-y divide-gray-100" data-sortable="{{ $category->id }}">
                        @foreach ($category->options as $option)
                            <form method="POST" action="{{ route('admin.checklist.update', $option) }}"
                                  data-id="{{ $option->id }}"
                                  class="py-3 flex flex-wrap items-center gap-3 bg-white {{ $option->is_active ? '' : 'opacity-50' }}">
                                @csrf @method('PUT')
                                <button type="button" data-drag-handle
                                        class="cursor-grab active:cursor-grabbing touch-none select-none px-1 text-lg leading-none text-gray-500 hover:text-gray-700"
                                        title="ドラッグして並べ替え" aria-label="「{{ $option->label }}」をドラッグして並べ替え">⋮⋮</button>
                                <input type="hidden" name="category_id" value="{{ $category->id }}">
                                <input type="text" name="label" value="{{ $option->label }}"
                                       class="flex-1 min-w-48 rounded-md border-gray-300 text-sm">
                                <label class="inline-flex items-center gap-1 text-xs text-gray-600">
                                    <input type="checkbox" name="requires_text" value="1" {{ $option->requires_text ? 'checked' : '' }}
                                           class="rounded border-gray-300"> テキスト要
                                </label>
                                <label class="inline-flex items-center gap-1 text-xs text-gray-600">
                                    <input type="checkbox" name="is_none" value="1" {{ $option->is_none ? 'checked' : '' }}
                                           class="rounded border-gray-300"> 特になし
                                </label>
                                <label class="inline-flex items-center gap-1 text-xs text-gray-600">
                                    <input type="checkbox" name="is_active" value="1" {{ $option->is_active ? 'checked' : '' }}
                                           class="rounded border-gray-300"> 有効
                                </label>
                                <button class="px-3 py-1.5 text-xs bg-indigo-600 text-white rounded-md hover:bg-indigo-700">保存</button>
                        </form>
                        @endforeach
                    </div>

                    {{-- 追加 --}}
                    <form method="POST" action="{{ route('admin.checklist.store') }}"
                          class="flex flex-wrap items-center gap-3 border-t border-gray-100 pt-4">
                        @csrf
                        <input type="hidden" name="category_id" value="{{ $category->id }}">
                        <input type="text" name="label" placeholder="新しい選択肢"
                               class="flex-1 min-w-48 rounded-md border-gray-300 text-sm">
                        <label class="inline-flex items-center gap-1 text-xs text-gray-600">
                            <input type="checkbox" name="requires_text" value="1" class="rounded border-gray-300"> テキスト要
                        </label>
                        <label class="inline-flex items-center gap-1 text-xs text-gray-600">
                            <input type="checkbox" name="is_none" value="1" class="rounded border-gray-300"> 特になし
                        </label>
                        <button class="px-3 py-1.5 text-xs bg-gray-800 text-white rounded-md hover:bg-gray-700">追加</button>
                    </form>
                </section>
            @endforeach
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const token = document.querySelector('meta[name="csrf-token"]').content;

        document.querySelectorAll('[data-sortable]').forEach((list) => {
            const status = list.closest('section').querySelector('[data-sort-status]');
            const show = (message, ok) => {
                status.textContent = message;
                status.className = 'text-xs ' + (ok ? 'text-green-700' : 'text-red-600');
                clearTimeout(status._timer);
                if (ok) status._timer = setTimeout(() => status.classList.add('hidden'), 2000);
            };

            const sortable = window.Sortable.create(list, {
                handle: '[data-drag-handle]',
                draggable: '[data-id]',
                animation: 150,
                ghostClass: 'bg-indigo-50',
                onEnd: async (evt) => {
                    if (evt.oldIndex === evt.newIndex) return;
                    try {
                        const res = await fetch(@json(route('admin.checklist.reorder')), {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                            },
                            body: JSON.stringify({
                                category_id: Number(list.dataset.sortable),
                                ids: sortable.toArray().map(Number),
                            }),
                        });
                        if (!res.ok) throw new Error(String(res.status));
                        show('並び順を保存しました。', true);
                    } catch (e) {
                        // 失敗したら元の位置へ戻す（画面と DB の順番を食い違わせない）
                        const others = [...list.children].filter((el) => el !== evt.item);
                        list.insertBefore(evt.item, others[evt.oldIndex] ?? null);
                        show('並び順を保存できませんでした。画面を再読み込みしてやり直してください。', false);
                    }
                },
            });
        });
    });
    </script>
</x-app-layout>
