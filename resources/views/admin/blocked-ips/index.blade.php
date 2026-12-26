<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center flex-wrap gap-2">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                {{ __('Блокировка IP-адресов') }}
            </h2>
            <div class="flex gap-2 flex-wrap">
                <a href="{{ route('admin.blocked-emails.index') }}" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                    Чёрный список email
                </a>
                <a href="{{ route('admin.dashboard') }}" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                    В админку
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-6 p-4 rounded-lg bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-sm text-green-900 dark:text-green-100">
                    {{ session('success') }}
                </div>
            @endif

            <div class="mb-6 p-4 rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 text-sm text-amber-900 dark:text-amber-100">
                <p class="font-medium mb-1">Как это работает</p>
                <ul class="list-disc list-inside space-y-1 text-amber-800 dark:text-amber-200">
                    <li>Заблокированный посетитель видит страницу «Доступ с вашего адреса ограничен» (403) с просьбой прекратить автоматические запросы.</li>
                    <li>Можно блокировать одиночный IP или целую подсеть (CIDR): <code>1.2.3.4</code>, <code>103.10.0.0/16</code>, IPv6 тоже поддерживается.</li>
                    <li>Изменения действуют сразу, перезапуск и деплой не нужны. Каждая попытка заблокированного фиксируется в журнале внизу страницы.</li>
                </ul>
            </div>

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6">
                    <h3 class="font-semibold text-gray-800 dark:text-gray-200 mb-4">Добавить блокировку</h3>
                    <form method="POST" action="{{ route('admin.blocked-ips.store') }}" class="flex gap-4 flex-wrap items-end">
                        @csrf
                        <div class="flex-1 min-w-[200px]">
                            <label for="cidr" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">IP или подсеть (CIDR)</label>
                            <input type="text"
                                   id="cidr"
                                   name="cidr"
                                   value="{{ old('cidr') }}"
                                   placeholder="103.10.0.0/16"
                                   required
                                   class="w-full block border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm font-mono">
                            @error('cidr')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="flex-1 min-w-[200px]">
                            <label for="note" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Комментарий</label>
                            <input type="text"
                                   id="note"
                                   name="note"
                                   value="{{ old('note') }}"
                                   placeholder="нагрузка с сингапурских прокси"
                                   maxlength="255"
                                   class="w-full block border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        </div>
                        <div class="min-w-[160px]">
                            <label for="hours" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Срок, часов</label>
                            <input type="number"
                                   id="hours"
                                   name="hours"
                                   value="{{ old('hours') }}"
                                   min="1"
                                   max="8760"
                                   placeholder="бессрочно"
                                   class="w-full block border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            @error('hours')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit" class="bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded">
                            Заблокировать
                        </button>
                    </form>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="font-semibold text-gray-800 dark:text-gray-200">Гео-контроль стран</h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                        <strong>Наблюдение</strong> — заходы логируются (IP, страница, заголовки), посетитель видит сайт как обычно.
                        <strong>Блокировка</strong> — страница «Доступ ограничен» (403).
                        Поисковые роботы не блокируются. <a href="{{ route('admin.blocked-ips.monitor') }}" class="text-indigo-600 dark:text-indigo-400 hover:underline">Журнал наблюдения →</a>
                    </p>
                    @if (! $geoipReady)
                        <div class="mt-3 p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-sm text-red-900 dark:text-red-100">
                            GeoIP-база не найдена: <code>{{ $geoipPath }}</code>.
                            Скачайте GeoLite2-Country.mmdb с maxmind.com (бесплатно, нужна регистрация) и положите по этому пути на сервере — до этого гео-контроль не работает (все пропускаются).
                        </div>
                    @endif
                </div>
                <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                    <form method="POST" action="{{ route('admin.blocked-ips.countries.store') }}" class="flex gap-4 flex-wrap items-end">
                        @csrf
                        <div class="min-w-[140px]">
                            <label for="country_code" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Код страны</label>
                            <input type="text"
                                   id="country_code"
                                   name="code"
                                   value="{{ old('code') }}"
                                   placeholder="SG"
                                   maxlength="5"
                                   required
                                   class="w-full block border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm font-mono uppercase">
                            @error('country_code')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="min-w-[160px]">
                            <label for="country_mode" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Режим</label>
                            <select id="country_mode" name="mode" class="border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm min-w-[10rem]">
                                <option value="monitor" {{ old('mode', 'monitor') === 'monitor' ? 'selected' : '' }}>Наблюдение</option>
                                <option value="block" {{ old('mode') === 'block' ? 'selected' : '' }}>Блокировка</option>
                            </select>
                        </div>
                        <div class="flex-1 min-w-[200px]">
                            <label for="country_note" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Комментарий</label>
                            <input type="text"
                                   id="country_note"
                                   name="note"
                                   value="{{ old('note') }}"
                                   placeholder="~1000 визитов/день по Метрике"
                                   maxlength="255"
                                   class="w-full block border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        </div>
                        <button type="submit" class="bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded">
                            Добавить
                        </button>
                    </form>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Код</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Режим</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Попыток</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Последняя</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Комментарий</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Действия</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse($blockedCountries as $country)
                                @php
                                    $isMonitor = $country->mode === 'monitor';
                                @endphp
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100 font-mono">{{ $country->code }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        @if (! $country->is_active)
                                            <span class="px-2 py-1 text-xs rounded bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">Выключена</span>
                                        @elseif ($isMonitor)
                                            <span class="px-2 py-1 text-xs rounded bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200">Наблюдение</span>
                                        @else
                                            <span class="px-2 py-1 text-xs rounded bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200">Блокировка</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">{{ $country->hit_count }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $country->last_hit_at?->format('d.m H:i') }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-700 dark:text-gray-300 break-all">{{ $country->note }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-right">
                                        <div class="flex gap-2 justify-end">
                                            <form method="POST" action="{{ route('admin.blocked-ips.countries.mode', $country) }}">
                                                @csrf
                                                <button type="submit" class="text-indigo-600 dark:text-indigo-400 hover:underline">
                                                    {{ $isMonitor ? 'Заблокировать' : 'Только наблюдать' }}
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.blocked-ips.countries.destroy', $country) }}"
                                                  onsubmit="return confirm('Удалить запись {{$country->code}}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-red-600 dark:text-red-400 hover:underline">Удалить</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-8 text-center text-gray-500 dark:text-gray-400">
                                        Страны не добавлены.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                    <form method="GET" action="{{ route('admin.blocked-ips.index') }}" class="flex gap-4 flex-wrap items-end">
                        <div class="flex-1 min-w-[200px]">
                            <label for="search" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Поиск</label>
                            <input type="text"
                                   id="search"
                                   name="search"
                                   value="{{ request('search') }}"
                                   placeholder="IP или комментарий..."
                                   class="w-full block border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        </div>
                        <div>
                            <label for="status" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Статус</label>
                            <select id="status" name="status" class="border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm min-w-[11rem]">
                                <option value="">Все</option>
                                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Активные</option>
                                <option value="expired" {{ request('status') === 'expired' ? 'selected' : '' }}>Истёкшие</option>
                                <option value="disabled" {{ request('status') === 'disabled' ? 'selected' : '' }}>Выключенные</option>
                            </select>
                        </div>
                        <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">
                            Найти
                        </button>
                        @if(request()->hasAny(['search', 'status']))
                            <a href="{{ route('admin.blocked-ips.index') }}" class="text-sm text-gray-600 dark:text-gray-400 hover:underline py-2">Сбросить</a>
                        @endif
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">ID</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">IP / подсеть</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Статус</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Попыток</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Последняя</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">До</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Комментарий</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Действия</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse($blockedIps as $row)
                                @php
                                    $isExpired = $row->expires_at && $row->expires_at->lte(now());
                                    $isActive = $row->is_active && ! $isExpired;
                                @endphp
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">{{ $row->id }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-900 dark:text-gray-100 break-all font-mono">{{ $row->cidr }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        @if (! $row->is_active)
                                            <span class="px-2 py-1 text-xs rounded bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">Выключена</span>
                                        @elseif ($isExpired)
                                            <span class="px-2 py-1 text-xs rounded bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">Истекла</span>
                                        @else
                                            <span class="px-2 py-1 text-xs rounded bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200">Активна</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100">{{ $row->hit_count }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $row->last_hit_at?->format('d.m H:i') }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $row->expires_at?->format('d.m.Y H:i') }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-700 dark:text-gray-300 break-all">{{ $row->note }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-right">
                                        <div class="flex gap-2 justify-end">
                                            <form method="POST" action="{{ route('admin.blocked-ips.toggle', $row) }}"
                                                  onsubmit="return confirm('{{$isActive ? 'Выключить' : 'Включить'}} блокировку {{$row->cidr}}?')">
                                                @csrf
                                                <button type="submit" class="text-indigo-600 dark:text-indigo-400 hover:underline">
                                                    {{ $isActive ? 'Выключить' : 'Включить' }}
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.blocked-ips.destroy', $row) }}"
                                                  onsubmit="return confirm('Удалить блокировку {{$row->cidr}}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-red-600 dark:text-red-400 hover:underline">Удалить</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-6 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Блокировок нет.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($blockedIps->hasPages())
                    <div class="px-6 py-3 border-t border-gray-200 dark:border-gray-700">
                        {{ $blockedIps->links() }}
                    </div>
                @endif
            </div>

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="font-semibold text-gray-800 dark:text-gray-200">Последние заблокированные попытки (20)</h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Видно, жив ли ещё бот: растёт ли счётчик попыток и появляются ли новые записи.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Время</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Подсеть</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Путь</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">User-Agent</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse($recentHits as $hit)
                                <tr>
                                    <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $hit->created_at?->format('d.m.Y H:i:s') }}</td>
                                    <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100 font-mono">{{ $hit->blockedIp?->cidr ?? '—' }}</td>
                                    <td class="px-6 py-3 text-sm text-gray-700 dark:text-gray-300 break-all">{{ $hit->path }}</td>
                                    <td class="px-6 py-3 text-sm text-gray-500 dark:text-gray-400 break-all">{{ $hit->user_agent }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-6 py-10 text-center text-gray-500 dark:text-gray-400">
                                        Заблокированные пока не пытались зайти.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
