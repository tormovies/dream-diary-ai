<?php

namespace App\Services;

interface HasCountryLookup
{
    public function countryForIp(string $ip): ?string;

    public function dbPath(): string;

    public function dbExists(): bool;
}
