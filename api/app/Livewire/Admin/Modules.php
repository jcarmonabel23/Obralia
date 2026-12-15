<?php

namespace App\Livewire\Admin;

use App\Livewire\Component;

class Modules extends Component
{
    public function patch(string $id, string $field, mixed $value): void
    {
        $this->authorizeModule('ADM_MODULES', 'edit');
        abort_unless(in_array($field, ['name', 'is_offline', 'offline_message'], true), 422);
        if ($field === 'offline_message' && $value === '') {
            $value = null;
        }
        $this->api('PUT', 'admin/modules/'.$id, [$field => $value]);
        $this->toast('Módulo actualizado.');
    }

    public function render()
    {
        return view('livewire.admin.modules', [
            'rows' => $this->api('GET', 'admin/modules')['data'] ?? [],
            'edit' => $this->can('ADM_MODULES', 'edit'),
        ])->title('Módulos');
    }
}
