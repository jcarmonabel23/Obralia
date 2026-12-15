<?php

namespace App\Livewire;

use App\Models\Module;

/** Inicio. Sin acceso al tablero, lleva al primer módulo disponible. */
class Home extends Component
{
    public function mount()
    {
        if (! $this->can('DASHBOARD')) {
            $perms = $this->ctx()->permissions;
            $first = Module::where('is_active', true)->where('is_offline', false)->whereNotNull('parent_code')
                ->orderBy('order_list')->get()->first(fn (Module $m) => isset($perms[$m->code]) && $m->route && $m->route !== '/');

            return $first ? $this->redirect($first->route, navigate: true) : null;
        }
    }

    public function render()
    {
        return view('livewire.notice', [
            'heading' => 'Bienvenido a Obralia',
            'text' => 'El tablero se está migrando a la nueva interfaz.',
            'icon' => 'layout-dashboard',
        ])->title('Inicio');
    }
}
