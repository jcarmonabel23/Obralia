<?php

namespace App\Livewire;

use App\Models\Module;

/** Pantalla aún no migrada a la interfaz Laravel. */
class Pending extends Component
{
    public string $module = '';

    public function mount(string $module): void
    {
        $this->module = $module;
    }

    public function render()
    {
        $m = Module::where('code', $this->module)->first();

        return view('livewire.notice', [
            'heading' => $m?->name ?? 'Módulo',
            'text' => 'Esta pantalla se está migrando a la nueva interfaz.',
            'icon' => 'clock-hour-4',
        ])->title($m?->name);
    }
}
