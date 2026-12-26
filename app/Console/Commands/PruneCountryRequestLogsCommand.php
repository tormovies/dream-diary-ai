<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PruneCountryRequestLogsCommand extends Command
{
    protected $signature = 'logs:prune-country-requests {--days=14 : Удалить записи журнала наблюдения старше указанного числа дней}';

    protected $description = 'Очистка журнала наблюдения country_request_logs';

    public function handle(): int
    {
        if (! Schema::hasTable('country_request_logs')) {
            $this->warn('Таблица country_request_logs не найдена — очистка пропущена.');

            return self::SUCCESS;
        }

        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = DB::table('country_request_logs')->where('created_at', '<', $cutoff)->delete();

        $this->info("Удалено записей country_request_logs: {$deleted} (старше {$days} дн.).");

        return self::SUCCESS;
    }
}
