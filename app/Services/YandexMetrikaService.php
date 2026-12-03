<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class YandexMetrikaService
{
    public function request(string $path, array $query = []): array
    {
        $counter = $this->counterId();
        if ($counter === '') {
            throw new RuntimeException('Укажите ID счётчика Яндекс Метрики в настройках.');
        }
        $response = Http::withToken($this->token(), 'OAuth')
            ->acceptJson()->timeout(60)->connectTimeout(15)
            ->get('https://api-metrika.yandex.net/stat/v1/data', array_merge([
                'ids' => $counter,
                'accuracy' => 1,
            ], $query));
        if (! $response->successful()) {
            $detail = $response->json('message')
                ?? $response->json('errors.0.message')
                ?? $response->json('error')
                ?? 'API_ERROR';
            $hint = match ($response->status()) {
                404 => ' Проверьте ID счётчика и наличие у этого аккаунта доступа к нему.',
                403 => ' Токен без права metrika:read или доступ к счётчику запрещён.',
                default => '',
            };
            throw new RuntimeException('Яндекс Метрика: HTTP '.$response->status().' ('.$detail.').'.$hint);
        }
        $result = $response->json();
        if (! is_array($result)) {
            throw new RuntimeException('Яндекс Метрика вернула ответ неизвестного формата.');
        }

        return $result;
    }

    public function counterId(): string
    {
        return preg_replace('/\D/', '', (string) Setting::getValue('yandex_metrika_id', ''));
    }

    public function token(): string
    {
        $dedicated = Setting::getValue('yandex_metrika_token');
        if (is_string($dedicated) && $dedicated !== '') {
            try {
                return Crypt::decryptString($dedicated);
            } catch (\Throwable) {
                throw new RuntimeException('Не удалось расшифровать отдельный токен Яндекс Метрики.');
            }
        }
        $shared = Setting::getValue('yandex_seo_token');
        if (! $shared) {
            throw new RuntimeException('OAuth-токен Яндекс Метрики не настроен.');
        }

        return Crypt::decryptString($shared);
    }

    /**
     * Проверка доступности счётчика и прав токена. Бросает исключение с объяснением.
     */
    public function assertAvailable(): void
    {
        $counter = $this->counterId();
        if ($counter === '') {
            throw new RuntimeException('ID счётчика Метрики не настроен.');
        }
        $data = $this->request('', ['date1' => now()->subDays(2)->toDateString(), 'date2' => now()->subDay()->toDateString(), 'metrics' => 'ym:s:visits', 'id' => $counter]);
        if (! array_key_exists('totals', $data)) {
            throw new RuntimeException('Метрика вернула ответ без итогов — проверьте доступ токена к счётчику '.$counter.'.');
        }
    }
}
