<?php

namespace App\Livewire;

use App\Models\Module;
use Livewire\Attributes\Url;

/** Tablero: alertas, cartera de obras, tasas, conversor y cifras de la empresa. Sin acceso al tablero, lleva al primer módulo disponible. */
class Home extends Component
{
    public const LEVEL = ['critical' => ['Crítica', 'Críticas', 'red'], 'warning' => ['Advertencia', 'Advertencias', 'yellow'], 'info' => ['Informativa', 'Informativas', 'blue']];

    #[Url(except: 'active')]
    public string $filter = 'active';

    #[Url(except: '')]
    public string $q = '';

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
        $d = $this->api('GET', 'dashboard');
        $alerts = $this->api('GET', 'dashboard/alerts')['data'];
        $portfolio = $this->can('DSH_INDICATORS', 'view') ? $this->api('GET', 'dashboard/portfolio')['data'] : null;
        $rows = [];
        if ($portfolio) {
            $t = mb_strtolower(trim($this->q));
            $rows = array_values(array_filter($portfolio['projects'], fn ($r) => ($t === '' || str_contains(mb_strtolower("{$r['code']} {$r['name']} ".($r['client_name'] ?? '')), $t))
                && match ($this->filter) {
                    'active' => in_array($r['status'], ['IN_PROGRESS', 'SUSPENDED'], true),
                    'attention' => $r['behind'] || $r['overdue'] || $r['pending'] > 0,
                    default => true,
                }));
        }
        $perms = $this->ctx()->permissions;

        return view('livewire.dashboard.home', [
            'd' => $d, 'alerts' => $alerts, 'portfolio' => $portfolio, 'rows' => $rows,
            'user' => $this->ctx()->user, 'company' => $this->ctx()->company,
            'upcoming' => Module::where('is_active', true)->where('is_offline', true)->whereNull('parent_code')->orderBy('order_list')->get()
                ->filter(fn (Module $m) => isset($perms[$m->code]))->values(),
        ])->title('Inicio');
    }
}
