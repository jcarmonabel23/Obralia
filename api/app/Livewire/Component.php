<?php

namespace App\Livewire;

use App\Exceptions\ApiException;
use App\Support\Context\RequestContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Component as Base;

/**
 * Base de las pantallas web. Los errores de negocio (ApiException) de una acción se muestran como aviso y,
 * si traen detalle por campo, como errores de validación; no tumban la página.
 */
abstract class Component extends Base
{
    public function exception($e, $stopPropagation): void
    {
        if (! request()->hasHeader('X-Livewire')) {
            return; // en la carga inicial lo maneja la página de error
        }
        if ($e instanceof ApiException) {
            foreach ($e->details as $field => $messages) {
                if (is_string($field) && is_array($messages)) {
                    foreach ($messages as $m) {
                        if (is_string($m)) {
                            $this->addError($field, $m);
                        }
                    }
                }
            }
            $this->toast($e->getMessage(), $e->status >= 500 ? 'error' : ($e->status === 422 ? 'warning' : 'error'));
            $stopPropagation();
        } elseif ($e instanceof ModelNotFoundException) {
            $this->toast('Registro no encontrado.', 'error');
            $stopPropagation();
        }
    }

    protected function toast(string $message, string $type = 'success'): void
    {
        $this->dispatch('toast', message: $message, type: $type);
    }

    protected function ctx(): RequestContext
    {
        return app(RequestContext::class);
    }

    protected function can(string $module, string $perm = 'access'): bool
    {
        return $this->ctx()->can($module, $perm);
    }

    /** Exige el permiso en la acción (las acciones de Livewire no pasan por el middleware de la ruta). */
    protected function authorizeModule(string $module, string $perm): void
    {
        foreach (explode('|', $perm) as $p) {
            if ($this->can($module, $p)) {
                return;
            }
        }
        throw ApiException::forbidden();
    }
}
