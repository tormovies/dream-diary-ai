<?php

namespace App\Console\Commands;

use App\Models\BlockedIp;
use Illuminate\Console\Command;

class UnblockIpCommand extends Command
{
    protected $signature = 'ip:unblock {ip : IP или CIDR-подсеть, как указывали в ip:block}';

    protected $description = 'Снять блокировку IP или подсети';

    public function handle(): int
    {
        $cidr = BlockedIp::normalizeCidr((string) $this->argument('ip'));

        if ($cidr === null) {
            $this->error('Некорректный IP или CIDR.');

            return self::FAILURE;
        }

        $deleted = BlockedIp::query()->where('cidr', $cidr)->delete();

        if ($deleted === 0) {
            $this->warn("Активных записей для {$cidr} не найдено (возможно, уже разблокировано).");

            return self::SUCCESS;
        }

        $this->info("Разблокировано: {$cidr}. Кэш сброшен — действует сразу.");

        return self::SUCCESS;
    }
}
