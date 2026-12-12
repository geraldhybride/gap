<?php

namespace Tests\Support;

use App\Services\Security\GeoIp;

/** Base des pays de test : adresse => code pays, sans fichier. */
class FakeGeoIp extends GeoIp
{
    /** @param  array<string, string>  $countries */
    public function __construct(private array $countries = [], private bool $present = true) {}

    public function available(): bool
    {
        return $this->present;
    }

    public function country(?string $ip): ?string
    {
        return $this->countries[$ip] ?? null;
    }
}
