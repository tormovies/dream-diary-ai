<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedCountry;
use App\Models\BlockedIp;
use App\Models\BlockedIpHit;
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
        ]);

        $code = BlockedCountry::normalizeCode($validated['code']);

        if ($code === null) {
            return back()->withErrors(['country_code' => 'Нужен код страны из двух букв: SG, CN, IN...']);
        }

        $blocked = BlockedCountry::query()->updateOrCreate(
            ['code' => $code],
            ['note' => trim((string) ($validated['note'] ?? '')), 'is_active' => true]
        );

        return redirect()
            ->route('admin.blocked-ips.index')
            ->with('success', ($blocked->wasRecentlyCreated ? 'Страна заблокирована: ' : 'Запись обновлена: ').$code);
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
