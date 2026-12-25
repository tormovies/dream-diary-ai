<?php

namespace App\Console\Commands;

use App\Models\BlockedIp;
use Illuminate\Console\Command;

class ListBlockedIpsCommand extends Command
{
    protected $signature = 'ip:list';

    protected $description = 'Показать все блокировки IP (активные и истёкшие) со счётчиками попыток';

    public function handle(): int
    {
        $rows = BlockedIp::query()
            ->orderByDesc('is_active')
            ->orderByDesc('last_hit_at')
            ->orderByDesc('id')
            ->get(['id', 'cidr', 'note', 'expires_at', 'is_active', 'hit_count', 'last_hit_at']);

        if ($rows->isEmpty()) {
            $this->info('Блокировок нет.');

            return self::SUCCESS;
        }

        $now = now();

        $this->table(
            ['ID', 'CIDR', 'Статус', 'Попыток', 'Последняя', 'До', 'Комментарий'],
            $rows->map(fn ($row) => [
                $row->id,
                $row->cidr,
                ! $row->is_active ? 'выключена'
                    : ($row->expires_at && $row->expires_at->lte($now) ? 'истекла' : 'активна'),
                $row->hit_count,
                $row->last_hit_at?->format('d.m H:i'),
                $row->expires_at?->format('d.m.Y H:i'),
                $row->note,
            ])->all()
        );

        return self::SUCCESS;
    }
}
