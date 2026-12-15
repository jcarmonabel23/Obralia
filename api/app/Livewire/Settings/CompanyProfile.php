<?php

namespace App\Livewire\Settings;

use App\Livewire\Component;
use App\Support\Export\Branding;
use App\Support\Web\CompanyFields;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Datos de la empresa y lo que la identifica en los reportes: logo y firmas de elaborado, revisado y aprobado por. */
class CompanyProfile extends Component
{
    use WithFileUploads;

    public array $form = [];

    public bool $showLogo = false;

    public array $signatures = [];

    public ?string $logoPreview = null;

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    public function mount(): void
    {
        $data = $this->api('GET', 'settings/company')['data'] ?? [];
        $this->form = array_intersect_key($data, array_flip(CompanyFields::keys()));
        $this->syncReports($this->api('GET', 'settings/company/reports')['data']);
    }

    private function syncReports(array $r): void
    {
        $this->showLogo = $r['showLogo'];
        $this->logoPreview = $r['logo'];
        $this->signatures = $r['signatures'];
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

    public function saveReports(): void
    {
        $this->resetValidation();
        $this->syncReports($this->api('PUT', 'settings/company/reports', ['showLogo' => $this->showLogo, 'signatures' => $this->signatures])['data']);
        $this->toast('Firmas y logo guardados.');
    }

    /** Al elegir el archivo se sube de una vez (se re-codifica como PNG en el servidor). */
    public function updatedLogo(): void
    {
        $this->resetValidation('logo');
        if (! $this->logo) {
            return;
        }
        try {
            $this->syncReports($this->api('POST', 'settings/company/logo', [], null, ['logo' => $this->logo])['data']);
            $this->toast('Logo cargado. Se mostrará en los reportes.');
        } finally {
            $this->logo?->delete();
            $this->logo = null;
        }
    }

    public function removeLogo(): void
    {
        $this->syncReports($this->api('DELETE', 'settings/company/logo')['data']);
        $this->toast('Logo eliminado.');
    }

    public function render()
    {
        return view('livewire.settings.company-profile', [
            'fields' => CompanyFields::all(),
            'editable' => $this->can('SET_COMPANY', 'edit'),
            'maxKb' => Branding::MAX_BYTES / 1024,
        ])->title('Datos de la empresa');
    }
}
