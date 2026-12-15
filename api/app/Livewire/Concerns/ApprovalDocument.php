<?php

namespace App\Livewire\Concerns;

use App\Exceptions\ApiException;

/**
 * Documentos con flujo borrador → por aprobar → aprobado (actas, reconsideraciones, cierre): aviso con la
 * lista de lo que impide la acción, devolución con motivo y relectura tras cada cambio.
 */
trait ApprovalDocument
{
    public ?array $problem = null;

    public bool $returnOpen = false;

    public string $reason = '';

    /** Hubo un cambio después de leer el documento: se vuelve a leer al dibujar. */
    protected bool $stale = false;

    /** Ejecuta una acción; si falla con una lista (items o checks), la muestra como aviso con detalle. */
    protected function attempt(callable $fn, string $ok): bool
    {
        $this->problem = null;
        $this->stale = true;
        try {
            $fn();
        } catch (ApiException $e) {
            $items = $e->details['items'] ?? (isset($e->details['checks']) ? collect($e->details['checks'])->pluck('items')->flatten()->all() : null);
            if (is_array($items)) {
                $this->problem = ['message' => $e->getMessage(), 'items' => array_slice(array_map('strval', $items), 0, 12)];

                return false;
            }
            throw $e;
        }
        $this->toast($ok);

        return true;
    }

    public function openReturn(): void
    {
        $this->reason = '';
        $this->resetValidation();
        $this->returnOpen = true;
    }

    /** Devuelve a borrador por $path (la API valida quién puede y si hace falta motivo). */
    protected function sendBack(string $path, string $ok): void
    {
        $this->resetValidation();
        $this->stale = true;
        $this->api('POST', $path, ['reason' => $this->reason], 'return');
        $this->returnOpen = false;
        $this->toast($ok);
    }

    /** «Elaborada por … · enviada por … el … · aprobada por … el …». */
    public static function people(array $d, string $g = 'a'): string
    {
        return implode(' · ', array_filter([
            $d['people']['createdBy'] ? "Elaborad{$g} por {$d['people']['createdBy']}" : null,
            $d['people']['submittedBy'] ? "enviad{$g} por {$d['people']['submittedBy']} el ".\App\Support\Web\Ui::dateTime($d['submitted_at']) : null,
            $d['people']['approvedBy'] ? "aprobad{$g} por {$d['people']['approvedBy']} el ".\App\Support\Web\Ui::dateTime($d['approved_at']) : null,
        ]));
    }
}
