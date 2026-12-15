<?php

namespace App\Livewire\Prices;

use App\Exceptions\ApiException;
use App\Livewire\Component;
use App\Livewire\Concerns\EditsApuLines;
use App\Livewire\Concerns\UsesCatalogs;
use App\Support\Web\Ui;

/** Ficha de una partida de la base: APU calculado, edición de insumos, datos y duplicado. */
class ItemDetail extends Component
{
    use EditsApuLines, UsesCatalogs;

    public string $itemId;

    public string $currency = 'USD';

    public string $rateType = 'BCV'; // única tasa: la oficial

    /** Porcentajes de prueba (vacío = parámetro de la empresa). */
    public array $over = ['social_benefits_pct' => '', 'admin_pct' => '', 'utility_pct' => ''];

    public bool $headerOpen = false;

    public array $form = [];

    public bool $dupOpen = false;

    public string $dupCode = '';

    public function mount(string $id): void
    {
        $this->itemId = $id;
        $p = Ui::prefs();
        $this->currency = $p['currency'];
        $this->rateType = $p['rateType'];
        $this->item();
    }

    private ?array $loaded = null;

    protected function item(): array
    {
        return $this->loaded ??= $this->api('GET', "prices/items/{$this->itemId}")['data'];
    }

    protected function savedLines(): array
    {
        return $this->item()['lines'] ?? [];
    }

    protected function lookupInputs(string $type, string $q): array
    {
        return $this->api('GET', 'prices/lookups/inputs', ['price_book_id' => $this->item()['price_book_id'], 'input_type' => $type, 'q' => $q])['data'] ?? [];
    }

    public function saveLines(): void
    {
        $this->api('PUT', "prices/items/{$this->itemId}/lines", $this->linesPayload(), 'lines');
        $this->editing = false;
        $this->toast('Insumos de la partida guardados.');
    }

    public function resetOver(): void
    {
        $this->over = ['social_benefits_pct' => '', 'admin_pct' => '', 'utility_pct' => ''];
    }

    public function openHeader(): void
    {
        $this->authorizeModule('PRC_ITEMS', 'edit');
        $this->form = array_intersect_key($this->item(), array_flip(Items::ITEM_KEYS));
        $this->resetErrorBag();
        $this->headerOpen = true;
    }

    public function saveHeader(): void
    {
        foreach (['code', 'covenin_code'] as $k) {
            $this->form[$k] = isset($this->form[$k]) ? mb_strtoupper(trim((string) $this->form[$k])) : null;
        }
        $this->api('PUT', "prices/items/{$this->itemId}", array_intersect_key($this->form, array_flip(Items::ITEM_KEYS)), 'form');
        $this->headerOpen = false;
        $this->toast('Partida actualizada.');
    }

    public function openDuplicate(): void
    {
        $this->dupCode = mb_substr($this->item()['code'].'-C', 0, 30);
        $this->resetErrorBag();
        $this->dupOpen = true;
    }

    public function duplicate(): void
    {
        $r = $this->api('POST', "prices/items/{$this->itemId}/duplicate", ['code' => mb_strtoupper(trim($this->dupCode))], 'dup');
        $this->toast('Partida duplicada.');
        $this->redirectRoute('prices.item', $r['data']['id'], navigate: true);
    }

    public function render()
    {
        $this->loaded = null;
        $t = $this->item();
        $a = null;
        $apuError = null;
        $params = ['currency' => $this->currency, 'rateType' => $this->rateType] + array_filter($this->over, fn ($v) => $v !== '' && $v !== null);
        foreach (array_keys($this->over) as $k) {
            $this->resetErrorBag('over.'.$k);
        }
        try {
            $a = $this->api('GET', "prices/items/{$this->itemId}/apu", $params, 'over')['data'];
        } catch (ApiException $e) {
            $apuError = $e->getMessage();
        } catch (\Illuminate\Validation\ValidationException $e) {
            foreach ($e->errors() as $k => $m) {
                $this->addError($k, $m[0]);
            }
        }

        return view('livewire.prices.item-detail', [
            't' => $t, 'a' => $a, 'apuError' => $apuError,
            'book' => collect($this->catalogs()['priceBooks'] ?? [])->firstWhere('id', $t['price_book_id']),
            'found' => $this->editing ? $this->foundInputs() : [],
            'itemFields' => Items::itemFields($this->unitOptions()),
        ])->title($t['code'].' · Partida');
    }
}
