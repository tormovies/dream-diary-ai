<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedCountry;
use App\Models\BlockedIp;
use App\Models\BlockedIpHit;
use App\Models\CountryRequestLog;
use App\Services\GeoIpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminBlockedIpController extends Controller
{
    public function __construct(private GeoIpService $geoIp) {}

    public function index(Request $request): View
    {
        $query = BlockedIp::query()->orderByDesc('is_active')->orderByDesc('last_hit_at')->orderByDesc('id');

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(fn ($q) => $q
                ->where('cidr', 'like', '%'.$search.'%')
                ->orWhere('note', 'like', '%'.$search.'%'));
        }

        $status = $request->filled('status') ? (string) $request->status : '';
        if ($status === 'active') {
            $query->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        } elseif ($status === 'expired') {
            $query->where('is_active', true)->whereNotNull('expires_at')->where('expires_at', '<=', now());
        } elseif ($status === 'disabled') {
            $query->where('is_active', false);
        }

        $blockedIps = $query->paginate(30)->withQueryString();

        $recentHits = BlockedIpHit::query()
            ->with('blockedIp:id,cidr,note')
            ->latest('id')
            ->limit(20)
            ->get();

        $blockedCountries = BlockedCountry::query()->orderByDesc('is_active')->orderByDesc('last_hit_at')->orderByDesc('id')->get();

        return view('admin.blocked-ips.index', array_merge(
            compact('blockedIps', 'recentHits', 'blockedCountries'),
            ['geoipReady' => $this->geoIp->dbExists(), 'geoipPath' => $this->geoIp->dbPath()]
        ));
    }

    /** Страница наблюдения: журнал заходов из стран в режиме monitor + агрегаты. */
    public function monitor(Request $request): View
    {
        $days = min(30, max(1, (int) $request->query('days', 7)));
        $since = now()->subDays($days);
        $filterCode = BlockedCountry::normalizeCode((string) $request->query('country', '')) ?? '';
        $filterIp = trim((string) $request->query('ip', ''));

        $base = CountryRequestLog::query()->where('created_at', '>=', $since);

        $byPage = (clone $base)
            ->when($filterCode !== '', fn ($q) => $q->where('country_code', $filterCode))
            ->selectRaw('path, COUNT(*) c, COUNT(DISTINCT ip_address) ips')
            ->groupBy('path')->orderByDesc('c')->limit(20)->get();

        $byIp = (clone $base)
            ->when($filterCode !== '', fn ($q) => $q->where('country_code', $filterCode))
            ->selectRaw('ip_address, COUNT(*) c, COUNT(DISTINCT path) pages, MIN(created_at) first_seen, MAX(created_at) last_seen')
            ->groupBy('ip_address')->orderByDesc('c')->limit(20)->get();

        $byAgent = (clone $base)
            ->when($filterCode !== '', fn ($q) => $q->where('country_code', $filterCode))
            ->selectRaw('user_agent, COUNT(*) c')
            ->groupBy('user_agent')->orderByDesc('c')->limit(10)->get();

        $total = (clone $base)
            ->when($filterCode !== '', fn ($q) => $q->where('country_code', $filterCode))
            ->count();
        $totalIps = (clone $base)
            ->when($filterCode !== '', fn ($q) => $q->where('country_code', $filterCode))
            ->distinct('ip_address')->count('ip_address');

        $logs = CountryRequestLog::query()
            ->when($filterCode !== '', fn ($q) => $q->where('country_code', $filterCode))
            ->when($filterIp !== '', fn ($q) => $q->where('ip_address', 'like', '%'.$filterIp.'%'))
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return view('admin.blocked-ips.monitor', array_merge(
            compact('byPage', 'byIp', 'byAgent', 'total', 'totalIps', 'logs', 'days', 'filterCode', 'filterIp'),
            ['geoipReady' => $this->geoIp->dbExists(), 'geoipPath' => $this->geoIp->dbPath()]
        ));
    }

    /** Переключение режима страны block ↔ monitor. */
    public function toggleCountryMode(BlockedCountry $blockedCountry): RedirectResponse
    {
        $blockedCountry->update([
            'mode' => $blockedCountry->mode === BlockedCountry::MODE_BLOCK ? BlockedCountry::MODE_MONITOR : BlockedCountry::MODE_BLOCK,
        ]);

        return redirect()
            ->back()
            ->with('success', 'Режим '.$blockedCountry->code.': '.$blockedCountry->mode);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cidr' => 'required|string',
            'note' => 'nullable|string|max:255',
            'hours' => 'nullable|integer|min:1|max:8760',
        ], [
            'hours.max' => 'Максимальный срок блокировки — 1 год (8760 часов).',
        ]);

        $cidr = BlockedIp::normalizeCidr($validated['cidr']);

        if ($cidr === null) {
            return back()
                ->withInput()
                ->withErrors(['cidr' => 'Некорректный IP или CIDR-подсеть. Примеры: 1.2.3.4, 103.10.0.0/16']);
        }

        $blocked = BlockedIp::query()->updateOrCreate(
            ['cidr' => $cidr],
            [
                'note' => trim((string) ($validated['note'] ?? '')),
                'expires_at' => isset($validated['hours']) ? now()->addHours((int) $validated['hours']) : null,
                'is_active' => true,
            ]
        );

        return redirect()
            ->route('admin.blocked-ips.index')
            ->with('success', ($blocked->wasRecentlyCreated ? 'Заблокировано: ' : 'Запись обновлена: ').$cidr);
    }

    public function toggle(BlockedIp $blockedIp): RedirectResponse
    {
        $blockedIp->update(['is_active' => ! $blockedIp->is_active]);

        return redirect()
            ->route('admin.blocked-ips.index')
            ->with('success', $blockedIp->is_active ? 'Блокировка включена: ' : 'Блокировка выключена: '.$blockedIp->cidr);
    }

    public function destroy(BlockedIp $blockedIp): RedirectResponse
    {
        $cidr = $blockedIp->cidr;
        $blockedIp->delete();

        return redirect()
            ->route('admin.blocked-ips.index')
            ->with('success', 'Разблокировано (запись удалена): '.$cidr);
    }

    public function storeCountry(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:5',
            'note' => 'nullable|string|max:255',
            'mode' => 'nullable|in:block,monitor',
        ]);

        $code = BlockedCountry::normalizeCode($validated['code']);

        if ($code === null) {
            return back()->withErrors(['country_code' => 'Нужен код страны из двух букв: SG, CN, IN...']);
        }

        $mode = ($validated['mode'] ?? BlockedCountry::MODE_MONITOR) === BlockedCountry::MODE_BLOCK
            ? BlockedCountry::MODE_BLOCK
            : BlockedCountry::MODE_MONITOR;

        $blocked = BlockedCountry::query()->updateOrCreate(
            ['code' => $code],
            [
                'note' => trim((string) ($validated['note'] ?? '')),
                'mode' => $mode,
                'is_active' => true,
            ]
        );

        $label = $mode === BlockedCountry::MODE_BLOCK ? 'Страна заблокирована' : 'Страна под наблюдением';

        return redirect()
            ->route('admin.blocked-ips.index')
            ->with('success', ($blocked->wasRecentlyCreated ? $label : 'Запись обновлена').': '.$code);
    }

    public function toggleCountry(BlockedCountry $blockedCountry): RedirectResponse
    {
        $blockedCountry->update(['is_active' => ! $blockedCountry->is_active]);

        return redirect()
            ->route('admin.blocked-ips.index')
            ->with('success', ($blockedCountry->is_active ? 'Гео-блок включён: ' : 'Гео-блок выключен: ').$blockedCountry->code);
    }

    public function destroyCountry(BlockedCountry $blockedCountry): RedirectResponse
    {
        $code = $blockedCountry->code;
        $blockedCountry->delete();

        return redirect()
            ->route('admin.blocked-ips.index')
            ->with('success', 'Гео-блок удалён: '.$code);
    }
}
