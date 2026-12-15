<?php

namespace App\Livewire\Valuations;

use App\Livewire\Component;

/** Retenciones de la obra: se copian a cada valuación nueva. */
class Deductions extends Component
{
    public const BASES = ['GROSS' => 'Monto valuado', 'NET' => 'Neto (después de amortizar)', 'VAT' => 'IVA'];

    /** Retenciones frecuentes en contratos de obra, para agregarlas con un clic. */
    public const PRESETS = [
        ['name' => 'Retención de fiel cumplimiento', 'base' => 'GROSS', 'pct' => '5'],
        ['name' => 'Retención laboral', 'base' => 'GROSS', 'pct' => '5'],
        ['name' => 'Retención de ISLR', 'base' => 'NET', 'pct' => '2'],
        ['name' => 'Retención de IVA', 'base' => 'VAT', 'pct' => '75'],
        ['name' => 'Timbre fiscal (1 × 1000)', 'base' => 'NET', 'pct' => '0.1'],
    ];

    public string $projectId;

    public array $rows = [];

    public bool $dirty = false;

    public function mount(string $id): void
    {
        $this->projectId = $id;
        $this->reload();
    }

    private function reload(): array
    {
        $r = $this->api('GET', "valuations/{$this->projectId}/deductions");
        $this->rows = self::normalize($r['data']['rows']);
        $this->dirty = false;

        return $r;
    }

    public static function normalize(array $rows): array
    {
        return array_map(fn ($x) => ['name' => $x['name'], 'base' => $x['base'], 'pct' => (string) (float) $x['pct']], array_values($rows));
    }

    /** Lista para guardar: sin filas vacías y con % numérico. */
    public static function payload(array $rows): array
    {
        return array_values(array_map(fn ($x) => ['name' => trim((string) $x['name']), 'base' => $x['base'], 'pct' => (float) ($x['pct'] ?: 0)],
            array_filter($rows, fn ($x) => trim((string) ($x['name'] ?? '')) !== '')));
    }

    public function updatedRows(): void
    {
        $this->dirty = true;
    }

    public function addRow(?int $preset = null): void
    {
        $this->authorizeModule('VAL_DEDUCTIONS', 'edit');
        $this->rows[] = $preset !== null && isset(self::PRESETS[$preset]) ? self::PRESETS[$preset] : ['name' => '', 'base' => 'GROSS', 'pct' => '0'];
        $this->dirty = true;
    }

    public function removeRow(int $i): void
    {
        $this->authorizeModule('VAL_DEDUCTIONS', 'edit');
        unset($this->rows[$i]);
        $this->rows = array_values($this->rows);
        $this->dirty = true;
    }

    public function discard(): void
    {
        $this->resetValidation();
        $this->reload();
    }

    public function save(): void
    {
        $this->authorizeModule('VAL_DEDUCTIONS', 'edit');
        $this->api('PUT', "valuations/{$this->projectId}/deductions", ['rows' => self::payload($this->rows)]);
        $this->resetValidation();
        $this->reload();
        $this->toast('Retenciones guardadas.');
    }

    public function render()
    {
        $p = $this->api('GET', "valuations/{$this->projectId}/deductions")['project'];

        return view('livewire.valuations.deductions', ['p' => $p, 'edit' => $this->can('VAL_DEDUCTIONS', 'edit')])->title($p['code'].' · Retenciones');
    }
}
