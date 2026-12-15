<?php

namespace App\Livewire\Schedule;

use App\Exceptions\ApiException;
use App\Livewire\Component;
use App\Support\Web\Charts;
use App\Support\Web\Ui;

/** Programa de obra: Gantt con ruta crítica, precedencias, calendario y líneas base. */
class Gantt extends Component
{
    public const PX = ['DAY' => 26, 'WEEK' => 6, 'MONTH' => 1.6];

    public const ROW = 30;

    public const LEFT = [[52, 'Nº', false], [280, 'Partida', false], [52, 'Días', true], [84, 'Inicio', false], [84, 'Fin', false], [52, 'Holg.', true], [92, 'Predec.', false]];

    public string $projectId;

    public string $zoom = 'WEEK';

    public bool $arrows = true;

    public bool $onlyCritical = false;

    // Partida abierta.
    public ?string $taskId = null;

    public bool $taskOpen = false;

    public array $task = [];

    public ?string $taskError = null;

    // Calendario.
    public bool $calendarOpen = false;

    public array $cal = [];

    public string $newHoliday = '';

    // Encadenar.
    public bool $sequenceOpen = false;

    public string $scope = 'ALL';

    public $seqPct = 100;

    // Líneas base.
    public bool $baselinesOpen = false;

    public string $baselineName = '';

    private ?array $loaded = null;

    public function mount(string $id): void
    {
        $this->projectId = $id;
    }

    protected function gantt(): array
    {
        return $this->loaded ??= $this->api('GET', "schedule/{$this->projectId}/gantt");
    }

    protected function base(): string
    {
        return "schedule/{$this->projectId}";
    }

    // --- Partida -------------------------------------------------------------------------------------

    public function openTask(string $id): void
    {
        $r = collect($this->gantt()['data']['rows'])->firstWhere('id', $id);
        abort_unless($r && $r['row_type'] === 'ITEM', 404);
        $this->taskId = $id;
        $this->task = [
            'crews' => (float) $r['crews'], 'duration_days' => $r['duration_days'], 'min_start' => $r['min_start'] ? substr($r['min_start'], 0, 10) : '',
            'preds' => array_map(fn ($d) => ['id' => $d['id'], 'type' => $d['type'], 'pct' => (float) $d['pct'], 'lag' => (int) $d['lag']], $r['predecessors'] ?? []),
        ];
        $this->taskError = null;
        $this->taskOpen = true;
    }

    public function addPred(): void
    {
        $this->task['preds'][] = ['id' => '', 'type' => 'FS', 'pct' => 100, 'lag' => 0];
    }

    public function removePred(int $i): void
    {
        unset($this->task['preds'][$i]);
        $this->task['preds'] = array_values($this->task['preds']);
    }

    public function saveTask(): void
    {
        $t = $this->task;
        $this->taskError = null;
        try {
            $this->api('PUT', $this->base()."/tasks/{$this->taskId}", [
                'crews' => (float) $t['crews'] ?: 1,
                'duration_days' => ($t['duration_days'] ?? '') === '' || $t['duration_days'] === null ? null : (int) $t['duration_days'],
                'min_start' => $t['min_start'] ?: null,
                'predecessors' => array_values(array_map(fn ($d) => ['id' => $d['id'], 'type' => $d['type'], 'pct' => $d['type'] === 'FS' ? ((float) $d['pct'] ?: 100) : null, 'lag' => (int) $d['lag']],
                    array_filter($t['preds'], fn ($d) => ! empty($d['id'])))),
            ]);
        } catch (ApiException $e) {
            $this->taskError = $e->getMessage();

            return;
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->taskError = collect($e->errors())->flatten()->first();

            return;
        }
        $this->taskOpen = false;
        $this->toast('Programa actualizado.');
    }

    // --- Calendario, encadenar y líneas base ---------------------------------------------------------

    public function openCalendar(): void
    {
        ['project' => $p, 'data' => $g] = $this->gantt();
        $this->cal = [
            'start_date' => substr($p['start_date'] ?? $g['summary']['start'], 0, 10), 'duration_days' => $p['duration_days'],
            'work_week' => array_map('strval', $g['summary']['workWeek']), 'holidays' => $g['summary']['holidays'],
        ];
        $this->newHoliday = '';
        $this->resetErrorBag();
        $this->calendarOpen = true;
    }

    public function addHoliday(): void
    {
        if ($this->newHoliday && ! in_array($this->newHoliday, $this->cal['holidays'], true)) {
            $this->cal['holidays'][] = $this->newHoliday;
            sort($this->cal['holidays']);
        }
        $this->newHoliday = '';
    }

    public function removeHoliday(string $day): void
    {
        $this->cal['holidays'] = array_values(array_diff($this->cal['holidays'], [$day]));
    }

    public function saveCalendar(): void
    {
        $c = $this->cal;
        $this->api('PUT', $this->base().'/settings', [
            'start_date' => $c['start_date'], 'duration_days' => ($c['duration_days'] ?? '') === '' ? null : (int) $c['duration_days'],
            'work_week' => array_map('intval', $c['work_week']), 'holidays' => $c['holidays'],
        ], 'cal');
        $this->calendarOpen = false;
        $this->toast('Calendario guardado.');
    }

    public function sequence(): void
    {
        $r = $this->api('POST', $this->base().'/sequence', ['scope' => $this->scope, 'pct' => (float) $this->seqPct ?: 100], 'seq');
        $this->sequenceOpen = false;
        $this->toast(($r['dependencies'] ?? 0).' precedencia(s) creada(s).');
    }

    public function saveBaseline(): void
    {
        $this->api('POST', $this->base().'/baselines', ['name' => trim($this->baselineName)], 'bl');
        $this->baselineName = '';
        $this->toast('Línea base guardada y activa.');
    }

    public function activateBaseline(?string $id): void
    {
        $this->api('PUT', $this->base().'/baselines/active', ['id' => $id ?: null]);
        $this->toast('Comparando con la línea base elegida.');
    }

    public function deleteBaseline(string $id): void
    {
        $this->api('DELETE', $this->base()."/baselines/{$id}");
        $this->toast('Línea base eliminada.');
    }

    // --- Gráfico -------------------------------------------------------------------------------------

    /** Geometría del Gantt: eje, filas visibles, barras y flechas de precedencia. */
    protected function layout(array $g): array
    {
        $s = $g['summary'];
        $rows = $this->onlyCritical ? array_values(array_filter($g['rows'], fn ($r) => $r['row_type'] === 'ITEM' && $r['critical'])) : $g['rows'];
        $ends = array_filter([$s['finish'], $s['deadline'], $s['baseline']['finish'] ?? null, ...array_map(fn ($r) => $r['baseline']['finish'] ?? null, $g['rows'])]);
        $first = Charts::day($s['start']);
        // El eje empieza el lunes de la semana de inicio y llega a lo último que haya que mostrar.
        $origin = $first - ((int) gmdate('N', $first * 86400) - 1);
        $last = max($first, ...array_map(fn ($d) => Charts::day($d), $ends ?: [$s['start']])) + 7;
        $px = $this->zoom === 'DAY' && $last - $origin > 730 ? self::PX['WEEK'] : (self::PX[$this->zoom] ?? self::PX['WEEK']);
        $width = (int) ceil(($last - $origin + 1) * $px);
        $x = fn (string $iso) => round((Charts::day($iso) - $origin) * $px, 2);
        $work = array_flip($s['workWeek']);
        $holidays = array_flip($s['holidays']);

        $months = [];
        $ticks = [];
        for ($d = $origin; $d <= $last; $d++) {
            $ts = $d * 86400;
            if (! $months || (int) gmdate('j', $ts) === 1) {
                $months[] = ['x' => ($d - $origin) * $px, 'w' => 0, 'label' => Charts::MONTHS[(int) gmdate('n', $ts) - 1].' '.gmdate('y', $ts)];
            }
            $months[count($months) - 1]['w'] += $px;
            $dow = (int) gmdate('N', $ts);
            if ($px >= self::PX['DAY']) {
                $ticks[] = ['x' => ($d - $origin) * $px, 'label' => gmdate('j', $ts), 'off' => ! isset($work[$dow]) || isset($holidays[gmdate('Y-m-d', $ts)])];
            } elseif ($px >= self::PX['WEEK'] && $dow === 1) {
                $ticks[] = ['x' => ($d - $origin) * $px, 'label' => gmdate('j', $ts), 'off' => false];
            }
        }

        $index = array_flip(array_column($rows, 'id'));
        $links = [];
        if ($this->arrows) {
            foreach ($rows as $i => $r) {
                foreach ($r['predecessors'] ?? [] as $d) {
                    $from = isset($index[$d['id']]) ? $rows[$index[$d['id']]] : null;
                    if (! $from || ! $from['start'] || ! $r['start']) {
                        continue;
                    }
                    $x1 = $d['type'] === 'SS' ? $x($from['start']) : $x($from['finish']) + ($from['days'] ? $px : 0);
                    $x2 = $x($r['start']);
                    $y1 = $index[$d['id']] * self::ROW + self::ROW / 2;
                    $y2 = $i * self::ROW + self::ROW / 2;
                    $bend = max($x1 + 4, min($x2 - 4, $x1 + 8));
                    $links[] = ['d' => "M{$x1},{$y1} H{$bend} V{$y2} H".($x2 - 1), 'critical' => $r['critical'] && $from['critical']];
                }
            }
        }

        $tip = function (array $r) {
            $t = $r['number'].' · '.mb_substr($r['description'], 0, 80)."\n".Ui::date($r['start']).' – '.Ui::date($r['finish']).' · '.$r['days'].' día(s) laborable(s)'
                ."\n".($r['critical'] ? 'Ruta crítica' : 'Holgura: '.$r['float'].' día(s)').' · '.Ui::num($r['crews'], 2).' cuadrilla(s)';
            if ($r['baseline'] ?? null) {
                $dl = $r['baseline']['delay'];
                $t .= "\nLínea base: ".Ui::date($r['baseline']['start']).' – '.Ui::date($r['baseline']['finish']).($dl ? ' ('.($dl > 0 ? '+' : '').$dl.' d)' : '');
            }

            return $t;
        };

        return compact('rows', 'px', 'width', 'x', 'months', 'ticks', 'links', 'tip');
    }

    public function render()
    {
        $this->loaded = null;
        ['project' => $p, 'data' => $g] = $this->gantt();
        $task = $this->taskOpen && $this->taskId ? collect($g['rows'])->firstWhere('id', $this->taskId) : null;

        return view('livewire.schedule.gantt', [
            'p' => $p, 'g' => $g, 'edit' => $this->can('SCH_GANTT', 'edit'), 'L' => $g['summary']['tasks'] ? $this->layout($g) : null,
            'taskRow' => $task,
            'options' => collect($g['rows'])->where('row_type', 'ITEM')->reject(fn ($r) => $r['id'] === $this->taskId)
                ->mapWithKeys(fn ($r) => [$r['id'] => $r['number'].' · '.mb_substr($r['description'], 0, 90)])->all(),
        ])->title($p['code'].' · Programa');
    }
}
