<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center flex-wrap gap-2">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                {{ __('Наблюдение за странами') }}
            </h2>
            <div class="flex gap-2 flex-wrap">
                <a href="{{ route('admin.blocked-ips.index') }}" class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                    К блокировкам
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

            @if (! $geoipReady)
                <div class="mb-6 p-4 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-sm text-red-900 dark:text-red-100">
                    GeoIP-база не найдена: <code>{{ $geoipPath }}</code> — страны не определяются, журнал пуст.
                </div>
            @endif

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6">
                    <form method="GET" action="{{ route('admin.blocked-ips.monitor') }}" class="flex gap-4 flex-wrap items-end">
                        <div class="min-w-[140px]">
                            <label for="country" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Страна</label>
                            <select id="country" name="country" class="border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm min-w-[10rem]">
                                <option value="">Все</option>
                                @foreach(\App\Models\BlockedCountry::query()->where('mode', 'monitor')->orderBy('code')->pluck('code') as $code)
                                    <option value="{{ $code }}" {{ $filterCode === $code ? 'selected' : '' }}>{{ $code }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="min-w-[180px]">
                            <label for="ip" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Фрагмент IP</label>
                            <input type="text" id="ip" name="ip" value="{{ $filterIp }}" placeholder="103.10." class="w-full block border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm font-mono">
                        </div>
                        <div class="min-w-[120px]">
                            <label for="days" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Период, дней</label>
                            <select id="days" name="days" class="border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                @foreach([1, 3, 7, 14, 30] as $d)
                                    <option value="{{ $d }}" {{ $days === $d ? 'selected' : '' }}>{{ $d }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Показать</button>
                    </form>
                    <div class="mt-4 flex gap-8 flex-wrap text-sm text-gray-700 dark:text-gray-300">
                        <div>Записей за {{ $days }} дн.: <strong>{{ $total }}</strong></div>
                        <div>Уникальных IP: <strong>{{ $totalIps }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="grid gap-6 mb-6" style="grid-template-columns: repeat(auto-fit, minmax(420px, 1fr));">
                <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-4 border-b border-gray-200 dark:border-gray-700 font-semibold text-gray-800 dark:text-gray-200">Топ страниц ({{ $days }} дн.)</div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-700">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Страница</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Запросов</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">IP</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse($byPage as $row)
                                    <tr>
                                        <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-100 break-all font-mono">{{ $row->path ?: '/' }}</td>
                                        <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $row->c }}</td>
                                        <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $row->ips }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="px-4 py-6 text-center text-gray-500 dark:text-gray-400">Данных нет.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-4 border-b border-gray-200 dark:border-gray-700 font-semibold text-gray-800 dark:text-gray-200">Топ IP ({{ $days }} дн.)</div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-700">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">IP</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Запросов</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Страниц</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Период</th>
                                    <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"></th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse($byIp as $row)
                                    <tr>
                                        <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-100 font-mono">{{ $row->ip_address }}</td>
                                        <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $row->c }}</td>
                                        <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $row->pages }}</td>
                                        <td class="px-4 py-2 text-sm text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                            {{ \Carbon\Carbon::parse($row->first_seen)->format('d.m H:i') }} → {{ \Carbon\Carbon::parse($row->last_seen)->format('d.m H:i') }}
                                        </td>
                                        <td class="px-4 py-2 text-right">
                                            @php($ipRow = $row->ip_address)
                                            <form method="POST" action="{{ route('admin.blocked-ips.store') }}">
                                                @csrf
                                                <input type="hidden" name="cidr" value="{{ $ipRow }}">
                                                <input type="hidden" name="note" value="из наблюдения{{ $filterCode ? ' '.$filterCode : '' }}">
                                                <button type="submit" class="text-red-600 dark:text-red-400 hover:underline" onclick="return confirm('Заблокировать {{ $ipRow }}?')">Блок</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-500 dark:text-gray-400">Данных нет.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-4 border-b border-gray-200 dark:border-gray-700 font-semibold text-gray-800 dark:text-gray-200">User-Agent'ы (топ-10)</div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse($byAgent as $row)
                                <tr>
                                    <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-100 break-all">{{ $row->user_agent ?: '—' }}</td>
                                    <td class="px-4 py-2 whitespace-nowrap text-sm text-gray-700 dark:text-gray-300 w-24">{{ $row->c }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="px-4 py-6 text-center text-gray-500 dark:text-gray-400">Данных нет.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-4 border-b border-gray-200 dark:border-gray-700 font-semibold text-gray-800 dark:text-gray-200">Последние записи (до 200)</div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Время</th>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Страна</th>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">IP</th>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Метод</th>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Страница</th>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Referer</th>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">User-Agent</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse($logs as $log)
                                <tr>
                                    <td class="px-4 py-2 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $log->created_at?->format('d.m H:i:s') }}</td>
                                    <td class="px-4 py-2 whitespace-nowrap text-sm font-mono text-gray-900 dark:text-gray-100">{{ $log->country_code }}</td>
                                    <td class="px-4 py-2 whitespace-nowrap text-sm font-mono text-gray-900 dark:text-gray-100">{{ $log->ip_address }}</td>
                                    <td class="px-4 py-2 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $log->method }}</td>
                                    <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 break-all font-mono">{{ $log->path ?: '/' }}</td>
                                    <td class="px-4 py-2 text-sm text-gray-500 dark:text-gray-400 break-all">{{ $log->referer }}</td>
                                    <td class="px-4 py-2 text-sm text-gray-500 dark:text-gray-400 break-all">{{ $log->user_agent }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-6 text-center text-gray-500 dark:text-gray-400">Журнал пуст.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
