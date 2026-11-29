<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">外部連携（API キー）</h2>

        <p class="mt-1 text-sm text-gray-600">
            外部サービスからあなたの記録状況（最終ログ対象日・記録率・直近の未記録日数）を取得するためのキーです。
            他人に知られないよう管理してください。漏れた場合は再発行すると古いキーは使えなくなります。
        </p>
    </header>

    <div class="mt-6 space-y-2" x-data="{ copied: false }">
        <x-input-label for="api_key" value="API キー" />
        <div class="flex items-center gap-2">
            <x-text-input id="api_key" type="text" class="block w-full font-mono text-sm" :value="$user->api_key" readonly x-ref="apiKey" x-on:focus="$event.target.select()" />
            <x-secondary-button type="button"
                x-on:click="navigator.clipboard.writeText($refs.apiKey.value).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                <span x-text="copied ? 'コピーしました' : 'コピー'">コピー</span>
            </x-secondary-button>
        </div>
    </div>

    <div class="mt-4 text-sm text-gray-600">
        <p>使い方：</p>
        <pre class="mt-1 p-3 bg-gray-50 border border-gray-200 rounded-md text-xs overflow-x-auto">GET {{ url('/api/v1/me/summary') }}
Authorization: Bearer &lt;API キー&gt;</pre>
    </div>

    <form method="post" action="{{ route('profile.api-key.regenerate') }}" class="mt-6 flex items-center gap-4"
          onsubmit="return confirm('API キーを再発行しますか？古いキーはすぐに使えなくなります。');">
        @csrf

        <x-danger-button>再発行</x-danger-button>

        @if (session('status') === 'api-key-regenerated')
            <p
                x-data="{ show: true }"
                x-show="show"
                x-transition
                x-init="setTimeout(() => show = false, 3000)"
                class="text-sm text-gray-600"
            >再発行しました。</p>
        @endif
    </form>
</section>
