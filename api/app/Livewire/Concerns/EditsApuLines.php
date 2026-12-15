<?php

namespace App\Livewire\Concerns;

/**
 * Edición de las líneas de un APU (partida de la base o partida de presupuesto). Cada pantalla decide de dónde
 * salen los insumos con lookupInputs(); el `id` de cada resultado identifica la línea (`input_id`).
 * Vista: partials.apu-lines-editor (necesita $found = $this->foundInputs()).
 */
trait EditsApuLines
{
    public array $lines = [];

    public bool $editing = false;

    public string $lkType = 'MATERIAL';

    public string $lkQ = '';

    /** @return list<array{id: string, input_type: string, code: string, description: string, unit_code: ?string, waste_pct: mixed, depreciation: mixed, hint?: string}> */
    abstract protected function lookupInputs(string $type, string $q): array;

    /** Líneas guardadas, para reiniciar el editor. */
    abstract protected function savedLines(): array;

    public function startEditing(): void
    {
        $this->lines = array_values(array_map(fn ($l) => [
            'input_id' => $l['input_id'], 'quantity' => $l['quantity'], 'waste_pct' => $l['waste_pct'], 'depreciation' => $l['depreciation'], 'input' => $l['input'],
        ], $this->savedLines()));
        $this->lkQ = '';
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function cancelEditing(): void
    {
        $this->editing = false;
        $this->lines = [];
        $this->resetErrorBag();
    }

    public function foundInputs(): array
    {
        return mb_strlen(trim($this->lkQ)) >= 2 ? $this->lookupInputs($this->lkType, trim($this->lkQ)) : [];
    }

    public function addLine(string $id): void
    {
        if (collect($this->lines)->contains('input_id', $id)) {
            return;
        }
        $i = collect($this->foundInputs())->firstWhere('id', $id);
        if ($i) {
            $this->lines[] = ['input_id' => $i['id'], 'quantity' => 1, 'waste_pct' => null, 'depreciation' => null, 'input' => $i];
            $this->lkQ = '';
        }
    }

    public function removeLine(int $idx): void
    {
        unset($this->lines[$idx]);
        $this->lines = array_values($this->lines);
    }

    /** Cuerpo para PUT .../lines. */
    protected function linesPayload(): array
    {
        $n = fn ($v) => $v === '' || $v === null ? null : $v;

        return ['lines' => array_map(fn ($l) => [
            'input_id' => $l['input_id'], 'quantity' => $l['quantity'], 'waste_pct' => $n($l['waste_pct']), 'depreciation' => $n($l['depreciation']),
        ], $this->lines)];
    }
}
