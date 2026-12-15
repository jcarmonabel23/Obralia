<?php

namespace App\Livewire\Concerns;

/** Catálogos cortos de precios (unidades, familias, bases) y selección de base de precios. */
trait UsesCatalogs
{
    protected function catalogs(): array
    {
        return once(fn () => $this->api('GET', 'prices/lookups/catalogs'));
    }

    /** Base por omisión: la primera que no es la predeterminada (suele ser la de datos), o la predeterminada. */
    protected function defaultBook(): ?string
    {
        $books = collect($this->catalogs()['priceBooks'] ?? []);
        $pick = $books->firstWhere('is_default', false) ?? $books->firstWhere('is_default', true) ?? $books->first();

        return $pick['id'] ?? null;
    }

    protected function bookOptions(): array
    {
        return collect($this->catalogs()['priceBooks'] ?? [])->mapWithKeys(fn ($b) => [$b['id'] => $b['code'].' · '.$b['name']])->all();
    }

    protected function bookCurrency(?string $id): string
    {
        return collect($this->catalogs()['priceBooks'] ?? [])->firstWhere('id', $id)['currency_code'] ?? 'USD';
    }

    protected function unitOptions(bool $withName = false): array
    {
        return collect($this->catalogs()['units'] ?? [])->mapWithKeys(fn ($u) => [$u['code'] => ($withName && $u['code'] !== $u['name']) ? $u['code'].' – '.$u['name'] : $u['code']])->all();
    }

    protected function familyOptions(string $type): array
    {
        return collect($this->catalogs()['families'] ?? [])->where('input_type', $type)->mapWithKeys(fn ($f) => [$f['id'] => $f['code'].' · '.$f['name']])->all();
    }
}
