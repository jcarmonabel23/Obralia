<?php

namespace App\Livewire\Settings;

use App\Livewire\Component;
use App\Support\Web\CompanyFields;

class CompanyProfile extends Component
{
    public array $form = [];

    public function mount(): void
    {
        $data = $this->api('GET', 'settings/company')['data'] ?? [];
        $this->form = array_intersect_key($data, array_flip(CompanyFields::keys()));
    }

    public function save(): void
    {
        $this->authorizeModule('SET_COMPANY', 'edit');
        if (isset($this->form['rif'])) {
            $this->form['rif'] = mb_strtoupper(trim((string) $this->form['rif']));
        }
        $body = [];
        foreach (CompanyFields::keys() as $k) {
            $body[$k] = ($this->form[$k] ?? '') === '' ? null : $this->form[$k];
        }
        $this->api('PUT', 'settings/company', $body, 'form');
        $this->toast('Datos de la empresa guardados.');
    }

    public function render()
    {
        return view('livewire.settings.company-profile', [
            'fields' => CompanyFields::all(),
            'editable' => $this->can('SET_COMPANY', 'edit'),
        ])->title('Datos de la empresa');
    }
}
