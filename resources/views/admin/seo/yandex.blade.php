<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200">SEO / Яндекс</h2>
            <a href="{{ route('admin.seo.index') }}">Управление SEO</a>
        </div>
    </x-slot>
    <script>
        const SEO_STOP_WORDS = new Set(@js(array_values(\App\Http\Controllers\Admin\YandexSeoController::STOP_WORDS)));
    </script>
    <div class="py-8 max-w-[1600px] mx-auto px-6 text-gray-900 dark:text-gray-100" x-data="{
        panel: null, fields: {}, original: {}, error: '', busy: false, confirmed: false, suggestions: [], usedFallback: false, copied: '', inserted: '',
        fmtNum(v) { return Number(v || 0).toLocaleString('ru-RU'); },
        fmtSec(v) { const s = Math.round(Number(v || 0)); return s >= 60 ? Math.floor(s / 60) + ' мин ' + (s % 60) + ' сек' : s + ' сек'; },
        async suggestSeo() {
            this.error = ''; this.busy = true; this.suggestions = [];
            try {
                const response = await fetch(this.panel.endpoint + '/suggestions', {
                    method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || 'ИИ недоступен');
                this.suggestions = data.suggestions; this.usedFallback = data.used_fallback;
            } catch (e) { this.error = e.message; } finally { this.busy = false; }
        },
        async openPage(url) {
            this.error = ''; this.busy = true;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || 'Не удалось открыть страницу');
                this.panel = data; this.panel.endpoint = url; this.suggestions = []; this.usedFallback = false; this.copied = ''; this.inserted = '';
                this.resetDraft(data);
            } catch (e) { this.error = e.message; } finally { this.busy = false; }
        },
        resetDraft(data) {
            const current = data.current || {};
            this.original = { ...data.fields };
            this.fields = {
                title: data.fields.title || current.title || '',
                description: data.fields.description || current.description || '',
                h1: data.fields.h1 || current.h1 || '',
            };
            this.confirmed = false;
        },
        draftChanged(field) {
            return (this.fields[field] || '') !== (this.original[field] || '');
        },
        async savePage() {
            this.error = ''; this.busy = true;
            try {
                const response = await fetch(this.panel.endpoint, {
                    method: 'PATCH', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify({ ...this.fields, confirmed: this.confirmed })
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || 'Не удалось сохранить SEO');
                const endpoint = this.panel.endpoint; this.panel = data; this.panel.endpoint = endpoint;
                this.resetDraft(data); this.copied = ''; this.inserted = '';
            } catch (e) { this.error = e.message; } finally { this.busy = false; }
        },
        async copyText(text, label) {
            try {
                await navigator.clipboard.writeText(text);
            } catch (e) {
                const area = document.createElement('textarea');
                area.value = text;
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.appendChild(area);
                area.select();
                try {
                    if (!document.execCommand('copy')) throw new Error('буфер обмена недоступен');
                } finally { area.remove(); }
            }
            this.copied = label;
        },
        applySuggestion(field, text, label) {
            this.fields[field] = text;
            this.inserted = label;
        },
        queryCovered(query) {
            const haystack = ['title', 'description', 'h1'].map(f => (this.panel?.current?.[f] || '') + ' ' + (this.fields[f] || '')).join(' ').toLowerCase();
            return query.toLowerCase().split(/\s+/).filter(Boolean).every(word => haystack.includes(word));
        },
        keywords() {
            const words = new Map();
            [['page_queries', 'visits'], ['queries', 'impressions']].forEach(([key, metric]) => {
                (this.panel?.[key] || []).forEach((row, i) => {
                    row.query.toLowerCase().split(/\s+/).filter(Boolean).forEach(word => {
                        if (word.length < 4 || SEO_STOP_WORDS.has(word)) return;
                        const weight = (words.get(word)?.weight || 0) + (Number(row[metric]) || 0) / (i + 1);
                        words.set(word, { word, weight });
                    });
                });
            });
            return [...words.values()].sort((a, b) => b.weight - a.weight);
        },
        wordStem(word) {
            return word.toLowerCase().slice(0, 3);
        },
        wordGroup() {
            const groups = new Map();
            this.keywords().forEach(k => {
                const key = this.wordStem(k.word);
                const entry = groups.get(key);
                if (!entry) groups.set(key, { word: k.word, weight: k.weight, forms: [k.word] });
                else {
                    if (k.word.length < entry.word.length) entry.word = k.word;
                    entry.weight += k.weight;
                    if (!entry.forms.includes(k.word)) entry.forms.push(k.word);
                }
            });
            return [...groups.values()].sort((a, b) => b.weight - a.weight);
        },
        wordMatches(word, text) {
            const lower = (text || '').toLowerCase();
            if (lower.includes(word)) return 'exact';
            const prefix = this.wordStem(word);
            return lower.split(/[^а-яёa-z0-9]+/).some(w => w.length >= prefix.length + 1 && w.startsWith(prefix) && word.length >= w.length - 2) ? 'partial' : false;
        },
        highlight(text) {
            const words = this.wordGroup().map(k => k.word);
            const source = String(text || '');
            if (!words.length || !source) return [{ text: source, mark: false }];
            const re = new RegExp('(' + words.map(w => this.wordStem(w).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|') + ')[а-яёa-z]*', 'gi');
            const parts = [];
            let last = 0;
            source.replace(re, (match, group, offset) => {
                if (offset > last) parts.push({ text: source.slice(last, offset), mark: false });
                const word = words.find(w => this.wordStem(w) === match.toLowerCase().slice(0, 3));
                parts.push({ text: match, mark: this.wordMatches(word, source) || 'partial' });
                last = offset + match.length;
                return match;
            });
            if (last < source.length) parts.push({ text: source.slice(last), mark: false });
            return parts;
        },
        missingWords(texts) {
            const covered = [];
            const missing = (this.wordGroup() || []).filter(k => {
                const hit = texts.some(t => this.wordMatches(k.word, t));
                if (hit) covered.push(k.word);
                return !hit;
            });
            return { missing: missing.map(k => k.word), covered, coveredCount: covered.length, total: (this.wordGroup() || []).length };
        },
        currentTexts() {
            return ['title', 'description', 'h1'].map(f => this.panel?.current?.[f] || this.panel?.fields?.[f] || '');
        },
        lengthInfo(field, text) {
            const target = { title: [55, 60], description: [150, 160], h1: null }[field] || null;
            const length = String(text || '').length;
            const inRange = !target || (length >= target[0] && length <= target[1]);
            return { length, target, inRange, label: this.lengthLabel(field, length, target) };
        },
        lengthLabel(field, length, target) {
            const plural = n => n % 10 === 1 && n % 100 !== 11 ? 'знак' : ([2, 3, 4].includes(n % 10) && ![12, 13, 14].includes(n % 100) ? 'знака' : 'знаков');
            if (!target) return field === 'h1' ? length + ' ' + plural(length) + ' · краткий' : length + ' ' + plural(length);
            return length + ' ' + plural(length) + ' · рекомендуется ' + target[0] + '–' + target[1];
        }
    }">
        <p x-show="error" x-text="error" role="alert" class="mb-4 text-red-600"></p>
        @if(session('success'))<div class="p-4 mb-4 bg-green-100 text-green-800 rounded">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="p-4 mb-4 bg-red-100 text-red-800 rounded">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <nav class="flex flex-wrap gap-4 mb-6">
            @foreach(['pages' => 'Страницы', 'queries' => 'Запросы', 'overview' => 'Обзор', 'loading' => 'Загрузка данных'] as $key => $label)
                <a href="{{ route('admin.seo.yandex.index', ['tab' => $key]) }}" class="px-4 py-2 rounded {{ $tab === $key ? 'bg-blue-600 text-white' : 'bg-gray-100 dark:bg-gray-700' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <p class="mb-4 text-sm">{{ $from }} — {{ $to }} · последние 30 дней. Свежие данные предварительные; статистика накапливается по мере загрузки.</p>
        @if(in_array($tab, ['pages', 'queries']))
            <form method="GET" class="flex flex-wrap gap-3 mb-4">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input name="search" value="{{ request('search') }}" placeholder="{{ $tab === 'pages' ? 'Поиск URL' : 'Поиск запроса' }}" class="rounded border-gray-300 dark:bg-gray-700">
                <select name="sort" class="rounded dark:bg-gray-700">@foreach(['impressions' => 'Показы', 'clicks' => 'Клики', 'ctr' => 'CTR', 'metrika_visits' => 'Визиты (Метрика)'] + ($tab === 'pages' ? ['metrika_users' => 'Посетители (Метрика)', 'seo_updated_at' => 'Дата правки', 'keywords' => 'Запросы'] : []) as $key => $label)<option value="{{ $key }}" @selected(request('sort', 'metrika_visits') === $key)>{{ $label }}</option>@endforeach</select>
                <select name="direction" class="rounded dark:bg-gray-700"><option value="desc">По убыванию</option><option value="asc" @selected(request('direction') === 'asc')>По возрастанию</option></select>
                <button class="bg-blue-600 text-white px-4 py-2 rounded">Показать</button>
            </form>
            <div class="overflow-x-auto bg-white dark:bg-gray-800 rounded shadow">
                <table class="w-full text-left"><thead><tr class="border-b"><th class="p-4">{{ $tab === 'pages' ? 'URL' : 'Запрос' }}</th><th class="p-4">Показы</th><th class="p-4">Клики</th><th class="p-4">CTR</th><th class="p-4">Визиты <span class="font-normal text-gray-500">(Метрика)</span></th>@if($tab === 'pages')<th class="p-4">Посетители</th><th class="p-4" title="Запросов страницы за 30 дней: поисковые фразы из Вебмастера (топ-50 по показам) + посадочные фразы Метрики (топ-50 по визитам)">Запросы</th>@endif</tr></thead>
                    <tbody>@forelse($rows as $row)<tr class="border-b"><td class="p-4 break-all">@if($tab === 'pages')<button type="button" class="text-blue-600 underline" @click="openPage(@js(route('admin.seo.yandex.detail', $row->id)))" :disabled="busy">{{ $row->path }}</button>@if($tab === 'pages' && !empty($row->seo_updated_at))<span class="ml-2 inline-flex items-center whitespace-nowrap rounded bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200" title="{{ 'Правки применены: '.$row->seo_updated_at }}">✎ применены</span>@endif @else{{ $row->query }}@endif</td><td class="p-4">{{ number_format($row->impressions, 0, ',', ' ') }}</td><td class="p-4">{{ number_format($row->clicks, 0, ',', ' ') }}</td><td class="p-4">{{ number_format($row->ctr, 2, ',', ' ') }}%</td><td class="p-4">{{ number_format($row->metrika_visits, 0, ',', ' ') }}</td>@if($tab === 'pages')<td class="p-4">{{ number_format($row->metrika_users, 0, ',', ' ') }}</td><td class="p-4">{{ number_format($keywords[$row->id] ?? 0, 0, ',', ' ') }}</td>@endif</tr>@empty<tr><td colspan="{{ $tab === 'pages' ? 7 : 5 }}" class="p-6">Данные пока не загружены. Настройте подключение в разделе «Загрузка данных».</td></tr>@endforelse</tbody>
                </table>
            </div>
            <div class="mt-4">{{ $rows->links() }}</div>
            <p class="mt-4 text-sm">Список страниц основан на примерах Яндекса (до 50 000), а не на полном индексе. Нулевые показы не означают отсутствие страницы в поиске.</p>
        @elseif($tab === 'overview')
            <div class="bg-white dark:bg-gray-800 p-6 rounded space-y-3">
                <p>Показы: {{ number_format($totals->impressions, 0, ',', ' ') }}</p>
                <p>Клики: {{ number_format($totals->clicks, 0, ',', ' ') }}</p>
                <p>CTR: {{ number_format($totals->impressions > 0 ? 100 * $totals->clicks / $totals->impressions : 0, 2, ',', ' ') }}%</p>
                <p>Загружено URL-дней за период: {{ $coverage }}</p>
                <p>Бесплатная квота: до 100 URL-дней в сутки. Чанки не обходят ограничение; платная квота отключена.</p>
            </div>
        @else
            <div class="bg-white dark:bg-gray-800 p-6 rounded mb-6 space-y-4">
                <p>Последний цикл: {{ $settings['last_tick'] ?: 'ещё не выполнялся' }}. Остаток бесплатной квоты, сообщённый Яндексом: {{ $settings['free_remaining'] === null ? 'неизвестен' : (int) $settings['free_remaining'] }}.</p>
                @if($settings['last_error'])<p class="text-red-600">{{ $settings['last_error'] }}</p>@endif
                <form method="POST" action="{{ route('admin.seo.yandex.connect') }}" class="flex flex-wrap gap-3">@csrf
                    <input type="password" name="token" autocomplete="new-password" placeholder="{{ $settings['token_set'] ? 'Новый OAuth-токен (необязательно)' : 'OAuth-токен' }}" class="rounded dark:bg-gray-700" maxlength="4096">
                    <button class="bg-blue-600 text-white px-4 py-2 rounded">Проверить подключение и получить сайты</button>
                </form>
                <form method="POST" action="{{ route('admin.seo.yandex.settings') }}" class="flex flex-wrap items-center gap-3">@csrf
                    <select name="host_id" required class="rounded dark:bg-gray-700"><option value="">Выберите сайт</option>@foreach(($settings['hosts'] ?: []) as $host)@if($host['verified'] ?? false)<option value="{{ $host['host_id'] }}" @selected($settings['host_id'] === $host['host_id'])>{{ $host['unicode_host_url'] ?? $host['ascii_host_url'] ?? $host['host_id'] }}</option>@endif
                    @endforeach</select>
                    <label><input type="checkbox" name="enabled" value="1" @checked($settings['enabled'])> Ежедневное накопление (проверка каждые 5 минут)</label>
                    <button class="bg-blue-600 text-white px-4 py-2 rounded">Сохранить</button>
                </form>
                <p class="text-sm">OAuth-токен хранится зашифрованным и не выводится обратно. Для загрузки нужен работающий планировщик Laravel. Готовая выгрузка обычно появляется через 20 минут–2 часа, иногда до суток.</p>
                <div class="border-t pt-4">
                    <p class="font-semibold">Яндекс Метрика (счётчик {{ $settings['metrika_counter'] ?: 'не настроен' }})</p>
                    <p>Последняя синхронизация: {{ $settings['metrika_last_tick'] ?: 'ещё не выполнялась' }}.</p>
                    @if($settings['metrika_last_error'])<p class="text-red-600">{{ $settings['metrika_last_error'] }}</p>@endif
                    <p class="text-sm">Визиты и поисковые фразы загружаются из Метрики независимо от выгрузок Вебмастера, раз в час.</p>
                </div>
            </div>
            <div class="overflow-x-auto bg-white dark:bg-gray-800 rounded"><table class="w-full text-left"><thead><tr><th class="p-3">Задача</th><th class="p-3">Статус</th><th class="p-3">URL-дней</th><th class="p-3">Ошибка / восстановление</th></tr></thead><tbody>
                @forelse($tasks as $task)<tr class="border-t"><td class="p-3">#{{ $task->id }}<br>{{ $task->created_at }}</td><td class="p-3">{{ $task->status }}</td><td class="p-3">{{ $task->quota_used }}</td><td class="p-3">{{ $task->error }}
                    @if(in_array($task->status, ['failed', 'format_error', 'unknown', 'queued', 'submitting']))
                        <form method="POST" action="{{ route('admin.seo.yandex.recover', $task->id) }}" class="mt-2 space-y-2">@csrf
                            @if($task->status !== 'format_error')<label class="block"><input type="checkbox" name="new_export" value="1" required> Подтверждаю новую выгрузку и возможное повторное расходование квоты</label>@endif
                            <button class="bg-gray-200 dark:bg-gray-700 px-3 py-2 rounded">{{ $task->status === 'format_error' ? 'Повторно скачать без новой выгрузки' : 'Разрешить повторную загрузку' }}</button>
                        </form>
                    @endif
                </td></tr>@empty<tr><td colspan="4" class="p-4">Задач пока нет.</td></tr>@endforelse
            </tbody></table></div><div class="mt-4">{{ $tasks->appends(['tab' => 'loading'])->links() }}</div>
        @endif
        <template x-if="panel">
            <div class="fixed inset-0 z-50 bg-black/50 backdrop-blur-sm" @click.self="panel = null" @keydown.escape.window="panel = null">
                <aside role="dialog" aria-modal="true" aria-label="SEO страницы" class="absolute right-0 top-0 h-full w-full max-w-2xl bg-white dark:bg-gray-800 shadow-2xl flex flex-col">
                    <header class="flex items-start justify-between gap-4 p-6 border-b border-gray-200 dark:border-gray-700">
                        <div class="min-w-0">
                            <h3 class="text-lg font-semibold">SEO страницы</h3>
                            <a :href="panel.page.path" target="_blank" rel="noopener noreferrer" title="Открыть страницу в новом окне" class="mt-1 inline-block max-w-full text-sm font-mono break-all text-blue-600 underline decoration-blue-300 hover:text-blue-800 dark:text-blue-400 dark:decoration-blue-600 dark:hover:text-blue-300" x-text="panel.page.path"></a>
                        </div>
                        <div class="shrink-0 text-right">
                            <div class="text-2xl font-bold" x-text="fmtNum(panel.metrika?.visits)"></div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">визитов · 30 дней</div>
                            <button type="button" class="mt-2 text-sm text-gray-500 hover:text-gray-800 dark:hover:text-gray-200 underline" @click="panel = null">Закрыть</button>
                        </div>
                    </header>
                    <div class="flex-1 overflow-y-auto p-6 space-y-6">
                        <section>
                            <h4 class="font-semibold mb-3">Метрики страницы (Метрика, 30 дней)</h4>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                                    <div class="text-xl font-bold" x-text="fmtNum(panel.metrika?.visits)"></div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">Визиты</div>
                                </div>
                                <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                                    <div class="text-xl font-bold" x-text="fmtNum(panel.metrika?.users)"></div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">Посетители</div>
                                </div>
                                <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                                    <div class="text-xl font-bold" x-text="fmtNum(panel.metrika?.pageviews)"></div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">Просмотры</div>
                                </div>
                                <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                                    <div class="text-xl font-bold" x-text="fmtSec(panel.metrika?.avg_duration)"></div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">Время на сайте</div>
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400" x-text="'Отказы: ' + (panel.metrika?.bounce_rate != null ? Number(panel.metrika.bounce_rate).toFixed(1) + '%' : '—')"></p>
                        </section>
                        <section>
                            <h4 class="font-semibold mb-3">Текущие SEO-поля</h4>
                            <div class="rounded-lg border border-gray-200 dark:border-gray-700 divide-y divide-gray-200 dark:divide-gray-700">
                                <template x-for="field in ['title', 'description', 'h1']" :key="field">
                                    <div class="p-3">
                                        <div class="flex items-center justify-between gap-2 mb-1">
                                            <span class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400" x-text="field"></span>
                                            <span class="text-xs px-2 py-0.5 rounded-full" :class="panel.fields[field] ? 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'" x-text="panel.fields[field] ? 'ручное SEO' : 'шаблон'"></span>
                                        </div>
                                        <p class="break-all text-sm"><template x-for="(part, pi) in highlight(panel.current?.[field] || panel.fields[field] || '')" :key="pi"><span :class="part.mark === 'exact' ? 'kw-mark' : (part.mark === 'partial' ? 'kw-mark partial' : '')" x-text="part.text"></span></template></p>
                                    </div>
                                </template>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                <span class="text-gray-600 dark:text-gray-300" x-text="'Ключевики: ' + missingWords(currentTexts()).coveredCount + ' из ' + missingWords(currentTexts()).total"></span>
                                <template x-for="word in missingWords(currentTexts()).covered" :key="'cw-' + word">
                                    <span class="px-2 py-0.5 rounded-full bg-gray-200 text-gray-400 line-through decoration-gray-300 dark:bg-gray-700 dark:text-gray-500 dark:decoration-gray-500" x-text="word"></span>
                                </template>
                            </div>
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Пустое поле возвращает стандартный шаблон. Заголовок в поиске Яндекса может отличаться от текущего title.</p>
                            <p class="mt-1 text-sm break-all" x-text="'Заголовок Яндекса: ' + (panel.page.search_title || 'не получен')"></p>
                        </section>
                        <section class="border border-gray-200 dark:border-gray-700 rounded-lg p-4">
                            <h4 class="font-semibold mb-3">Черновик правок</h4>
                            <form @submit.prevent="savePage()" class="space-y-3">
                                <template x-for="field in ['title', 'description', 'h1']" :key="field">
                                    <div>
                                        <div class="flex items-center justify-between gap-2">
                                            <label class="text-sm font-medium" :for="'draft-' + field" x-text="field"></label>
                                            <div class="flex items-center gap-3">
                                                <span class="text-xs" :class="draftChanged(field) ? 'text-amber-600 dark:text-amber-400' : 'text-gray-400 dark:text-gray-500'" x-text="draftChanged(field) ? 'изменено' : 'без изменений'"></span>
                                                <button type="button" class="text-xs underline" :class="copied === field ? 'text-green-600 dark:text-green-400' : 'text-blue-600 dark:text-blue-400'" x-text="copied === field ? 'Скопировано ✓' : 'Копировать'" @click="copyText(fields[field] || panel.current?.[field] || '', field)"></button>
                                            </div>
                                        </div>
                                        <textarea :id="'draft-' + field" x-model="fields[field]" :maxlength="field === 'description' ? 500 : 255" rows="2" class="seo-draft-input"></textarea>
                                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                            <span class="tabular-nums" :class="(fields[field] || '').length > (field === 'description' ? 500 : 255) - 30 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-400 dark:text-gray-500'" x-text="(fields[field] || '').length"></span>
                                            <span class="break-all text-gray-500 dark:text-gray-400" x-text="'Было: ' + (original[field] || panel.current?.[field] || 'Шаблон')"></span>
                                        </div>
                                    </div>
                                </template>
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="confirmed" required class="rounded border-gray-300"> Подтверждаю ручное применение изменений</label>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Очистите поле и сохраните, чтобы вернуть стандартный шаблон.</p>
                                <p x-show="error" x-text="error" class="text-red-600 text-sm"></p>
                                <div class="flex items-center gap-3">
                                    <button :disabled="busy || !confirmed" class="bg-blue-600 text-white px-4 py-2 rounded disabled:opacity-50">Применить SEO</button>
                                    <button type="button" :disabled="busy" @click="resetDraft(panel)" class="text-sm underline">Сбросить черновик</button>
                                </div>
                            </form>
                        </section>
                        <section>
                            <h4 class="font-semibold mb-3">ИИ-рекомендации</h4>
                            <p class="text-sm mb-3 text-gray-500 dark:text-gray-400">ИИ получает URL, заголовок Яндекса, ручные SEO-поля, текущие title/description/h1 и запросы (Вебмастер + Метрика). Полный текст страницы не передаётся. Варианты не применяются автоматически.</p>
                            <button type="button" @click="suggestSeo()" :disabled="busy" class="bg-purple-600 text-white px-4 py-2 rounded disabled:opacity-50">Получить варианты</button>
                            <p x-show="suggestions.length" x-text="usedFallback ? 'Использован резервный канал' : 'Использован основной канал'" class="my-3 text-sm"></p>
                            <template x-for="(suggestion, index) in suggestions" :key="index">
                                <div class="border border-purple-200 dark:border-purple-800 bg-purple-50 dark:bg-purple-900/30 rounded-lg p-4 my-3 space-y-2">
                                    <template x-for="field in ['title', 'description', 'h1']" :key="field">
                                        <p class="break-all text-sm">
                                            <span class="font-semibold uppercase text-xs mr-1" x-text="field"></span>
                                            <template x-for="(part, pi) in highlight(suggestion[field])" :key="pi"><span :class="part.mark === 'exact' ? 'kw-mark' : (part.mark === 'partial' ? 'kw-mark partial' : '')" x-text="part.text"></span></template>
                                            <button type="button" class="ml-1 underline text-xs" :class="inserted === 'вариант ' + (index + 1) + ', ' + field ? 'text-green-600 dark:text-green-400' : 'text-purple-700 dark:text-purple-300'" x-text="inserted === 'вариант ' + (index + 1) + ', ' + field ? 'Вставлено ✓ — в черновике' : 'вставить в черновик'" @click="applySuggestion(field, suggestion[field], 'вариант ' + (index + 1) + ', ' + field)"></button>
                                        </p>
                                    </template>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                        <template x-for="field in ['title', 'description', 'h1']" :key="'len-' + field">
                                            <span class="tabular-nums" :class="lengthInfo(field, suggestion[field]).inRange ? 'text-green-600 dark:text-green-400' : 'text-amber-600 dark:text-amber-400'" x-text="field + ': ' + lengthInfo(field, suggestion[field]).label"></span>
                                        </template>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1 text-xs">
                                        <span class="text-gray-600 dark:text-gray-300" x-text="'Ключевики: ' + missingWords(['title', 'description', 'h1'].map(f => suggestion[f])).coveredCount + ' из ' + missingWords(['title', 'description', 'h1'].map(f => suggestion[f])).total"></span>
                                        <template x-for="word in missingWords(['title', 'description', 'h1'].map(f => suggestion[f])).covered" :key="'kw-' + word">
                                            <span class="px-2 py-0.5 rounded-full bg-gray-200 text-gray-400 line-through decoration-gray-300 dark:bg-gray-700 dark:text-gray-500 dark:decoration-gray-500" x-text="word"></span>
                                        </template>
                                        <template x-for="word in missingWords(['title', 'description', 'h1'].map(f => suggestion[f])).missing" :key="word">
                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200" x-text="word"></span>
                                        </template>
                                    </div>
                                    <p class="text-sm text-gray-500 dark:text-gray-400" x-text="suggestion.reason"></p>
                                    <button type="button" @click="fields = { title: suggestion.title, description: suggestion.description, h1: suggestion.h1 }; confirmed = false" class="text-purple-700 dark:text-purple-300 underline text-sm">Перенести в черновик для проверки</button>
                                </div>
                            </template>
                        </section>
                        <section>
                            <h4 class="font-semibold mb-3">Запросы страницы (Метрика, посадочная)</h4>
                            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                                <table class="w-full text-left text-sm">
                                    <thead class="bg-gray-50 dark:bg-gray-900/50"><tr><th class="px-3 py-2">Запрос</th><th class="px-3 py-2 text-right">Визиты</th><th class="px-3 py-2 text-right">Посетители</th><th class="px-3 py-2">Покрытие</th></tr></thead>
                                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                        <template x-for="query in (panel.page_queries || [])" :key="query.query">
                                            <tr>
                                                <td class="px-3 py-2" x-text="query.query"></td>
                                                <td class="px-3 py-2 text-right tabular-nums" x-text="fmtNum(query.visits)"></td>
                                                <td class="px-3 py-2 text-right tabular-nums" x-text="fmtNum(query.users)"></td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <span :class="queryCovered(query.query) ? 'text-green-600 dark:text-green-400' : 'text-amber-600 dark:text-amber-400'" x-text="queryCovered(query.query) ? '✓ есть' : '+ добавить'"></span>
                                                </td>
                                            </tr>
                                        </template>
                                        <tr x-show="!(panel.page_queries || []).length"><td colspan="4" class="px-3 py-4 text-gray-500 dark:text-gray-400">Пока нет данных Метрики о поисковых визитах этой страницы.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Фразы, по которым посетители приходили с поиска именно на эту страницу (страница входа). За последние 30 дней.</p>
                        </section>
                        <section>
                            <h4 class="font-semibold mb-3">Запросы страницы (Вебмастер)</h4>
                            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                                <table class="w-full text-left text-sm">
                                    <thead class="bg-gray-50 dark:bg-gray-900/50"><tr><th class="px-3 py-2">Запрос</th><th class="px-3 py-2 text-right">Показы</th><th class="px-3 py-2 text-right">Клики</th><th class="px-3 py-2">Покрытие</th></tr></thead>
                                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                        <template x-for="query in (panel.queries || [])" :key="query.query">
                                            <tr>
                                                <td class="px-3 py-2" x-text="query.query"></td>
                                                <td class="px-3 py-2 text-right tabular-nums" x-text="fmtNum(query.impressions)"></td>
                                                <td class="px-3 py-2 text-right tabular-nums" x-text="fmtNum(query.clicks)"></td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <span :class="queryCovered(query.query) ? 'text-green-600 dark:text-green-400' : 'text-amber-600 dark:text-amber-400'" x-text="queryCovered(query.query) ? '✓ есть' : '+ добавить'"></span>
                                                </td>
                                            </tr>
                                        </template>
                                        <tr x-show="!(panel.queries || []).length"><td colspan="4" class="px-3 py-4 text-gray-500 dark:text-gray-400">Выгрузки Вебмастера пока недоступны.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </section>
                        <section>
                            <h4 class="font-semibold mb-3">История изменений</h4>
                            <template x-for="change in (panel.history || [])" :key="change.id">
                                <div class="border-l-2 border-gray-200 dark:border-gray-700 pl-4 py-2">
                                    <p class="text-xs text-gray-500 dark:text-gray-400" x-text="change.created_at"></p>
                                    <template x-for="field in ['title', 'description', 'h1']" :key="field"><p class="break-all text-sm" x-text="field + ': ' + (change.before[field] || 'Шаблон') + ' → ' + (change.after[field] || 'Шаблон')"></p></template>
                                </div>
                            </template>
                            <p x-show="!(panel.history || []).length" class="text-sm text-gray-500 dark:text-gray-400">Правок ещё не было.</p>
                        </section>
                    </div>
                </aside>
            </div>
        </template>
    </div>
</x-app-layout>
