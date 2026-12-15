<?php

namespace App\Livewire;

use App\Models\Module;

/** Módulo fuera de línea (en mantenimiento o aún no disponible). */
class Offline extends Component
{
    public string $code = '';

    public function mount(string $code): void
    {
        $this->code = $code;
    }

    public function render()
    {
        $m = Module::where('code', $this->code)->first();

        return view('livewire.notice', [
            'heading' => $m?->name ?? 'Módulo',
            'text' => $m?->offline_message ?: 'Este módulo todavía no está disponible.',
            'icon' => 'clock-hour-4',
        ])->title($m?->name);
    }
}
