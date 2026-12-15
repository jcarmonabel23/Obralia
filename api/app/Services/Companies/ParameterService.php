<?php

namespace App\Services\Companies;

use App\Models\Parameter;
use App\Support\ParameterCatalog;

/** Lee parámetros de la empresa activa (RLS) con caída al valor de fábrica. */
final class ParameterService
{
    private ?array $cache = null;

    public function all(): array
    {
        if ($this->cache === null) {
            $stored = Parameter::query()->pluck('value', 'key')->all();
            $this->cache = [];
            foreach (ParameterCatalog::all() as $def) {
                $this->cache[$def['key']] = array_key_exists($def['key'], $stored) ? $stored[$def['key']] : $def['default'];
            }
        }

        return $this->cache;
    }

    public function get(string $key, mixed $fallback = null): mixed
    {
        return $this->all()[$key] ?? $fallback;
    }

    public function forget(): void
    {
        $this->cache = null;
    }
}
