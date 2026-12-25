<?php

namespace App\Console\Commands;

use App\Models\BlockedIp;
use Illuminate\Console\Command;

class BlockIpCommand extends Command
{
    protected $signature = 'ip:block
        {ip : IP или CIDR-подсеть (1.2.3.4, 103.10.0.0/16, IPv4/IPv6)}
        {--note= : Комментарий — кто это и почему заблокирован}
        {--hours= : Разблокировать автоматически через N часов (иначе бессрочно)}';

    protected $description = 'Заблокировать IP или подсеть (страница «прекратите, пожалуйста» с кодом 403)';

    public function handle(): int
    {
        $cidr = BlockedIp::normalizeCidr((string) $this->argument('ip'));

        if ($cidr === null) {
            $this->error('Некорректный IP или CIDR. Примеры: 1.2.3.4, 103.10.0.0/16, 2001:db8::/32');

            return self::FAILURE;
        }

        $hours = $this->option('hours');
        $expiresAt = null;
        if ($hours !== null) {
            if (! ctype_digit((string) $hours) || (int) $hours < 1) {
                $this->error('--hours должен быть целым числом часов, больше нуля.');

                return self::FAILURE;
            }
            $expiresAt = now()->addHours((int) $hours);
        }

        $blocked = BlockedIp::query()->updateOrCreate(
            ['cidr' => $cidr],
            [
                'note' => (string) $this->option('note'),
                'expires_at' => $expiresAt,
                'is_active' => true,
            ]
        );

        if ($blocked->wasRecentlyCreated) {
            $this->info("Заблокировано: {$cidr}".($expiresAt ? " (до {$expiresAt->format('d.m.Y H:i')})" : ' (бессрочно)'));
        } else {
            $this->info("Запись обновлена: {$cidr}".($expiresAt ? " (до {$expiresAt->format('d.m.Y H:i')})" : ' (бессрочно)'));
        }

        $this->line('Кэш блокировок сброшен — действует сразу.');

        return self::SUCCESS;
    }
}
