<?php

namespace App\Livewire\Settings;

use App\Livewire\Component;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Parámetros de cálculo, bonos y firmas. Las claves con punto se guardan con "__" (Livewire anida los puntos). */
class Parameters extends Component
{
    #[Url(except: 'params')]
    public string $tab = 'params';

    public array $vals = [];

    public function mount(): void
    {
        foreach ($this->params() as $p) {
            $this->vals[self::k($p['key'])] = $p['value'];
        }
    }

    private static function k(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    private function params(): array
    {
        return once(fn () => $this->api('GET', 'settings/parameters')['data'] ?? []);
    }

    public function save(): void
    {
        $this->authorizeModule('SET_PARAMETERS', 'edit');
        $values = [];
        foreach ($this->params() as $p) {
            $v = $this->vals[self::k($p['key'])] ?? null;
            $values[$p['key']] = $v === '' ? null : $v;
        }
        try {
            $this->api('PUT', 'settings/parameters', ['values' => $values]);
        } catch (ValidationException $e) {
            $out = [];
            foreach ($e->errors() as $k => $m) {
                $out['vals.'.self::k(preg_replace('/^values\./', '', $k))] = $m;
            }
            $this->toast('Revise los datos.', 'warning');
            throw ValidationException::withMessages($out);
        } catch (\App\Exceptions\ApiException $e) {
            $out = [];
            foreach ($e->details as $k => $m) {
                $out['vals.'.self::k((string) $k)] = $m;
            }
            $this->toast($e->getMessage(), 'warning');
            throw ValidationException::withMessages($out ?: ['vals' => [$e->getMessage()]]);
        }
        $this->toast('Parámetros guardados.');
    }

    public function render()
    {
        $groups = collect($this->params())->groupBy('group');

        return view('livewire.settings.parameters', [
            'groups' => $groups,
            'editable' => $this->can('SET_PARAMETERS', 'edit'),
            'k' => fn (string $key) => self::k($key),
        ])->title('Parámetros');
    }
}
