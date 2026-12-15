@php
  use App\Livewire\Schedule\Gantt as G;
  use App\Support\Web\Charts;
  $s = $g['summary'];
  $leftW = array_sum(array_column(G::LEFT, 0));
  $btns = '';
  if ($edit) {
    $btns .= '<button type="button" class="btn btn-default" wire:click="openCalendar">'.Ui::icon('calendar-cog', 16).' Calendario</button>';
    $btns .= '<button type="button" class="btn btn-default" wire:click="$set(\'sequenceOpen\', true)">'.Ui::icon('link', 16).' Encadenar</button>';
  }
  $btns .= '<button type="button" class="btn btn-default" wire:click="$set(\'baselinesOpen\', true)">'.Ui::icon('stack-2', 16).' Líneas base</button>';
  if (Ui::can('SCH_GANTT', 'download')) {
    $btns .= view('partials.download-menu', ['links' => ['PDF' => route('schedule.export', ['id' => $p['id'], 'what' => 'gantt', 'format' => 'pdf']), 'Excel' => route('schedule.export', ['id' => $p['id'], 'what' => 'gantt', 'format' => 'xlsx'])]])->render();
  }
  $actions = $btns;
  $legend = fn ($color, $label, $thin = false) => '<span class="flex items-center gap-1.5 text-xs"><span class="inline-block w-4 rounded-sm" style="height: '.($thin ? 4 : 10).'px; background: '.$color.'"></span>'.e($label).'</span>';
@endphp
<div>
  @include('partials.schedule-header', ['s' => $s, 'current' => 'SCH_GANTT'])

  @if (! $L)
    <div class="card py-10 text-center dimmed">El presupuesto no tiene partidas. Agréguelas en el presupuesto de la obra y aparecerán aquí.</div>
  @else
    <div class="mb-2 flex flex-wrap items-center gap-4">
      <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
        @foreach (['DAY' => 'Días', 'WEEK' => 'Semanas', 'MONTH' => 'Meses'] as $v => $l)
          <button type="button" wire:click="$set('zoom', '{{ $v }}')" class="rounded px-3 py-1 {{ $zoom === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</button>
        @endforeach
      </div>
      <label class="inline-flex items-center gap-1.5 text-xs"><input type="checkbox" class="h-4 w-4 accent-ocre-700" wire:model.live="arrows"> Precedencias</label>
      <label class="inline-flex items-center gap-1.5 text-xs"><input type="checkbox" class="h-4 w-4 accent-ocre-700" wire:model.live="onlyCritical"> Solo ruta crítica</label>
      <span wire:loading class="text-xs dimmed">Calculando…</span>
      <div class="ml-auto flex flex-wrap gap-3">
        {!! $legend('var(--viz-2)', 'Ruta crítica') !!}{!! $legend('var(--viz-1)', 'Con holgura') !!}
        @if ($s['baseline']){!! $legend('var(--viz-base)', 'Línea base: '.$s['baseline']['name'], true) !!}@endif
      </div>
    </div>
    @if ($s['dependencies'] === 0)
      <div class="mb-2 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200">
        Sin precedencias, todas las partidas empiezan el primer día. {{ $edit ? 'Use «Encadenar» para ordenarlas en secuencia o abra cada partida para indicar de cuál depende.' : '' }}
      </div>
    @endif

    @php ['rows' => $rows, 'px' => $px, 'width' => $width, 'x' => $x] = $L; $dayPx = $px >= G::PX['DAY']; @endphp
    <div class="card overflow-hidden p-0" x-data="{ tip: null, tx: 0, ty: 0 }" @mousemove="tx = $event.clientX; ty = $event.clientY">
      <div class="max-h-[min(70vh,900px)] overflow-auto">
        <div class="gantt" style="width: {{ $leftW + $width }}px">
          <div class="gantt-head">
            <div class="gantt-row" style="height: 44px">
              <div class="gantt-left items-end pb-1.5" style="width: {{ $leftW }}px">
                @foreach (G::LEFT as [$w, $label, $isNum])<div style="width: {{ $w }}px" @class(['text-right' => $isNum])>{{ $label }}</div>@endforeach
              </div>
              <div class="relative" style="width: {{ $width }}px">
                @foreach ($L['months'] as $m)
                  <div class="absolute top-0.5 h-5 overflow-hidden whitespace-nowrap pl-1 text-xs font-semibold" style="left: {{ $m['x'] }}px; width: {{ $m['w'] }}px; border-left: 1px solid var(--viz-grid)">{{ $m['w'] > 34 ? $m['label'] : '' }}</div>
                @endforeach
                @foreach ($L['ticks'] as $t)
                  <div @class(['absolute top-6 text-[11px]', 'text-red-600' => $t['off'], 'dimmed' => ! $t['off'], 'text-center' => $dayPx, 'pl-0.5' => ! $dayPx])
                       style="left: {{ $t['x'] }}px; width: {{ $dayPx ? $px : 7 * $px }}px; border-left: 1px solid var(--viz-grid)">{{ $t['label'] }}</div>
                @endforeach
              </div>
            </div>
          </div>

          <div class="relative">
            {{-- Fines de semana y feriados (vista por días) y plazo del contrato. --}}
            <div class="pointer-events-none absolute top-0" style="left: {{ $leftW }}px; width: {{ $width }}px; height: {{ count($rows) * G::ROW }}px">
              @foreach (array_filter($L['ticks'], fn ($t) => $t['off']) as $t)<div class="absolute inset-y-0" style="left: {{ $t['x'] }}px; width: {{ $px }}px; background: var(--gantt-weekend)"></div>@endforeach
              @if ($s['deadline'])
                <div class="absolute inset-y-0 border-l-[1.5px] border-dashed border-zinc-400" style="left: {{ $x($s['deadline']) + $px }}px">
                  <span class="absolute left-1 top-0.5 whitespace-nowrap bg-white px-1 text-xs dimmed dark:bg-zinc-900">Plazo {{ Ui::date($s['deadline']) }}</span>
                </div>
              @endif
            </div>
            @foreach ($rows as $r)
              @php $item = $r['row_type'] === 'ITEM'; @endphp
              <div wire:key="g-{{ $r['id'] }}" @class(['gantt-row', 'gantt-chapter' => ! $item, 'cursor-pointer' => $item]) @if ($item) wire:click="openTask('{{ $r['id'] }}')" @endif>
                <div class="gantt-left" style="width: {{ $leftW }}px">
                  <div class="mono" style="width: {{ G::LEFT[0][0] }}px">{{ $r['number'] }}</div>
                  <div style="width: {{ G::LEFT[1][0] }}px" title="{{ $r['description'] }}">{{ $r['description'] }}</div>
                  <div class="text-right" style="width: {{ G::LEFT[2][0] }}px">{{ $item ? $r['days'].($r['duration_days'] !== null ? '*' : '') : '' }}</div>
                  <div style="width: {{ G::LEFT[3][0] }}px">{{ Ui::date($r['start']) }}</div>
                  <div style="width: {{ G::LEFT[4][0] }}px">{{ Ui::date($r['finish']) }}</div>
                  <div class="text-right" style="width: {{ G::LEFT[5][0] }}px">@if ($item){!! $r['critical'] ? '<b class="text-ocre-700 dark:text-ocre-400">0 · crít.</b>' : e($r['float']) !!}@endif</div>
                  <div class="mono" style="width: {{ G::LEFT[6][0] }}px" title="{{ Charts::predText($r['predecessors'] ?? []) }}">{{ Charts::predText($r['predecessors'] ?? []) }}</div>
                </div>
                <div class="relative" style="width: {{ $width }}px">
                  @if (! $item && $r['start'])<div class="gantt-sum" style="left: {{ $x($r['start']) }}px; width: {{ $x($r['finish']) - $x($r['start']) + $px }}px"></div>@endif
                  @if ($item && ($r['baseline'] ?? null))<div class="gantt-base" style="left: {{ $x($r['baseline']['start']) }}px; width: {{ max(3, $x($r['baseline']['finish']) - $x($r['baseline']['start']) + $px) }}px"></div>@endif
                  @if ($item && $r['start'])
                    @if ($r['days'] === 0)
                      <div class="gantt-milestone" style="left: {{ $x($r['start']) - 6 }}px" @mouseenter="tip = @js($L['tip']($r))" @mouseleave="tip = null"></div>
                    @else
                      <div @class(['gantt-bar', 'crit' => $r['critical']]) style="left: {{ $x($r['start']) }}px; width: {{ max(3, $x($r['finish']) - $x($r['start']) + $px) }}px" @mouseenter="tip = @js($L['tip']($r))" @mouseleave="tip = null"></div>
                    @endif
                  @endif
                </div>
              </div>
            @endforeach
            @if ($L['links'])
              <svg class="pointer-events-none absolute top-0 overflow-visible" style="left: {{ $leftW }}px" width="{{ $width }}" height="{{ count($rows) * G::ROW }}" aria-hidden="true">
                <defs>
                  <marker id="arr" viewBox="0 0 6 6" refX="5" refY="3" markerWidth="6" markerHeight="6" orient="auto"><path d="M0,0 L6,3 L0,6 z" class="fill-zinc-400" /></marker>
                  <marker id="arr-c" viewBox="0 0 6 6" refX="5" refY="3" markerWidth="6" markerHeight="6" orient="auto"><path d="M0,0 L6,3 L0,6 z" fill="var(--viz-2)" /></marker>
                </defs>
                @foreach ($L['links'] as $l)
                  <path d="{{ $l['d'] }}" fill="none" @if ($l['critical']) stroke="var(--viz-2)" @else class="stroke-zinc-400" @endif stroke-width="1" opacity="0.8" marker-end="url(#{{ $l['critical'] ? 'arr-c' : 'arr' }})" />
                @endforeach
              </svg>
            @endif
          </div>
        </div>
      </div>
      <div x-show="tip" x-cloak class="pointer-events-none fixed z-50 max-w-xs whitespace-pre-line rounded-md border border-zinc-200 bg-white px-2.5 py-2 text-xs shadow-md dark:border-zinc-700 dark:bg-zinc-800"
           :style="`left: ${Math.min(tx + 14, window.innerWidth - 330)}px; top: ${ty + 14}px`" x-text="tip"></div>
    </div>
    <p class="mt-2 text-xs dimmed">Duración = cantidad ÷ (rendimiento × cuadrillas), en días laborables. FC: fin-comienzo (con % de avance de la predecesora); CC: comienzo-comienzo; +n: días de desfase.{{ $edit ? ' Haga clic en una partida para ajustarla.' : '' }}</p>
  @endif

  {{-- Partida --}}
  <x-modal wire:model="taskOpen" :title="$taskRow ? 'Partida '.$taskRow['number'] : ''" width="max-w-4xl">
    @if ($taskRow)
      @php $auto = (int) ceil((float) $taskRow['quantity'] / max(1e-9, (float) $taskRow['yield'] * ((float) ($task['crews'] ?? 1) ?: 1))); @endphp
      <div class="space-y-4">
        <p class="text-sm">{{ $taskRow['description'] }}</p>
        <div class="flex flex-wrap gap-5 text-sm dimmed">
          <span>Cantidad: <b>{{ Ui::num($taskRow['quantity'], 2) }} {{ $taskRow['unit_code'] }}</b></span>
          <span>Rendimiento: <b>{{ Ui::num($taskRow['yield'], 2) }} por día</b></span>
          <span>Programada: <b>{{ Ui::date($taskRow['start']) }} – {{ Ui::date($taskRow['finish']) }}</b></span>
        </div>
        <div class="grid gap-3 sm:grid-cols-3">
          <x-field label="Cuadrillas" for="t-crews" :hint="'Duración calculada: '.$auto.' día(s)'"><input id="t-crews" type="number" step="any" min="0.01" max="1000" class="input num" wire:model.live.debounce.400ms="task.crews" @disabled(! $edit)></x-field>
          <x-field label="Duración fija (días laborables)" for="t-dur" hint="Vacío = la calculada. 0 = hito"><input id="t-dur" type="number" step="1" min="0" max="3650" class="input num" wire:model="task.duration_days" @disabled(! $edit)></x-field>
          <x-field label="No empezar antes de" for="t-min"><input id="t-min" type="date" class="input" wire:model="task.min_start" @disabled(! $edit)></x-field>
        </div>
        <div>
          <div class="mb-1 flex items-center justify-between">
            <b class="text-sm">Predecesoras</b>
            @if ($edit)<button type="button" class="btn btn-light btn-sm" wire:click="addPred">{!! Ui::icon('plus', 14) !!} Agregar</button>@endif
          </div>
          @if (empty($task['preds']))
            <p class="text-sm dimmed">Ninguna: empieza el primer día de la obra (o en la fecha indicada).</p>
          @else
            <table class="tbl">
              <thead><tr><th>Partida</th><th class="w-48">Relación</th><th class="w-28">% ejecutado</th><th class="w-24">Desfase (d)</th><th class="w-10"></th></tr></thead>
              <tbody>
                @foreach ($task['preds'] as $i => $d)
                  <tr wire:key="pd-{{ $i }}">
                    <td><select class="input input-sm" wire:model="task.preds.{{ $i }}.id" @disabled(! $edit)><option value="">Elegir partida…</option>@foreach ($options as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></td>
                    <td><select class="input input-sm" wire:model.live="task.preds.{{ $i }}.type" @disabled(! $edit)><option value="FS">FC: fin-comienzo</option><option value="SS">CC: comienzo-comienzo</option></select></td>
                    <td><input type="number" min="1" max="100" class="input input-sm num" wire:model="task.preds.{{ $i }}.pct" @disabled(! $edit || $d['type'] !== 'FS')></td>
                    <td><input type="number" step="1" min="-365" max="365" class="input input-sm num" wire:model="task.preds.{{ $i }}.lag" @disabled(! $edit)></td>
                    <td>@if ($edit)<button type="button" class="btn btn-subtle btn-icon text-red-600" wire:click="removePred({{ $i }})" aria-label="Quitar">{!! Ui::icon('trash', 16) !!}</button>@endif</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          @endif
          <p class="mt-1 text-xs dimmed">Fin-comienzo al 60 %: empieza cuando la predecesora lleva el 60 % de sus días. El desfase va en días laborables; negativo adelanta.</p>
        </div>
        @if ($taskError)<div class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">{{ $taskError }}</div>@endif
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">{{ $edit ? 'Cancelar' : 'Cerrar' }}</button>
      @if ($edit)<button type="button" class="btn btn-primary" wire:click="saveTask" wire:loading.attr="disabled">Guardar</button>@endif
    </x-slot:footer>
  </x-modal>

  {{-- Calendario --}}
  <x-modal wire:model="calendarOpen" title="Calendario de la obra" width="max-w-2xl">
    @if ($calendarOpen)
      <div class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-2">
          <x-field label="Fecha de inicio" for="c-start" error="cal.start_date" required><input id="c-start" type="date" class="input" wire:model="cal.start_date"></x-field>
          <x-field label="Plazo del contrato (días continuos)" for="c-days" error="cal.duration_days"><input id="c-days" type="number" step="1" min="1" max="10000" class="input num" wire:model="cal.duration_days"></x-field>
        </div>
        <div><div class="label">Días laborables</div>
          <div class="flex flex-wrap gap-4">@foreach (Charts::WEEKDAYS as $v => $l)<label class="inline-flex items-center gap-1.5 text-sm"><input type="checkbox" class="h-4 w-4 accent-ocre-700" value="{{ $v }}" wire:model="cal.work_week"> {{ $l }}</label>@endforeach</div>
          @error('cal.work_week')<div class="field-error">{{ $message }}</div>@enderror
        </div>
        <div>
          <div class="label">Feriados y días no laborables</div>
          <div class="mb-2 flex gap-2"><input type="date" class="input w-48" wire:model="newHoliday" aria-label="Feriado"><button type="button" class="btn btn-light" wire:click="addHoliday">Agregar</button></div>
          <div class="flex flex-wrap gap-1.5">
            @forelse ($cal['holidays'] ?? [] as $h)
              <span class="badge {{ Ui::BADGE['gray'] }} gap-1" wire:key="h-{{ $h }}">{{ Ui::date($h) }}<button type="button" wire:click="removeHoliday('{{ $h }}')" aria-label="Quitar {{ Ui::date($h) }}">{!! Ui::icon('x', 12) !!}</button></span>
            @empty <span class="text-sm dimmed">Ninguno.</span> @endforelse
          </div>
        </div>
        <p class="text-xs dimmed">La fecha de inicio y el plazo son los mismos de los datos de la obra.</p>
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="saveCalendar">Guardar</button>
    </x-slot:footer>
  </x-modal>

  {{-- Encadenar --}}
  <x-modal wire:model="sequenceOpen" title="Encadenar partidas">
    <div class="space-y-3">
      <p class="text-sm">Cada partida empieza después de la anterior, en el orden del presupuesto.</p>
      <label class="flex items-center gap-2 text-sm"><input type="radio" value="ALL" wire:model="scope" class="accent-ocre-700"> Toda la obra en una sola secuencia</label>
      <label class="flex items-center gap-2 text-sm"><input type="radio" value="CHAPTER" wire:model="scope" class="accent-ocre-700"> Cada capítulo por su lado (los capítulos empiezan juntos)</label>
      <x-field label="Empezar cuando la anterior lleve (%)" for="seq-pct" hint="100 % = cuando termine. Un valor menor solapa las partidas." error="seq.pct">
        <input id="seq-pct" type="number" min="1" max="100" class="input num w-32" wire:model="seqPct">
      </x-field>
      @if ($g['summary']['dependencies'] > 0)
        <div class="rounded-md border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200">Se reemplazan todas las precedencias que tiene el programa.</div>
      @endif
    </div>
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="sequence" wire:loading.attr="disabled">Encadenar</button>
    </x-slot:footer>
  </x-modal>

  {{-- Líneas base --}}
  @php $canBl = Ui::can('SCH_GANTT', 'add_new'); $active = collect($g['baselines'])->firstWhere('is_active', true)['id'] ?? ''; @endphp
  <x-modal wire:model="baselinesOpen" title="Líneas base" width="max-w-2xl">
    <div class="space-y-3">
      <p class="text-sm dimmed">Una línea base guarda las fechas y montos del programa de hoy para compararlos después. No cambia aunque cambie el presupuesto.</p>
      @if ($canBl)
        <form wire:submit="saveBaseline" class="flex items-end gap-2">
          <x-field label="Guardar el programa actual como" for="bl-name" class="flex-1" error="bl.name"><input id="bl-name" class="input" maxlength="100" placeholder="Programa del contrato" wire:model="baselineName"></x-field>
          <button type="submit" class="btn btn-primary">Guardar</button>
        </form>
      @endif
      @if (! $g['baselines'])
        <p class="text-sm dimmed">La obra no tiene líneas base.</p>
      @else
        <table class="tbl">
          <thead><tr><th class="w-20">Comparar</th><th>Nombre</th><th>Inicio</th><th>Fin</th><th class="w-10"></th></tr></thead>
          <tbody>
            <tr><td><input type="radio" name="bl-active" class="accent-ocre-700" @checked($active === '') @disabled(! $canBl) wire:click="activateBaseline(null)" aria-label="Ninguna"></td><td colspan="4" class="dimmed">Ninguna</td></tr>
            @foreach ($g['baselines'] as $bl)
              <tr wire:key="bl-{{ $bl['id'] }}">
                <td><input type="radio" name="bl-active" class="accent-ocre-700" @checked($bl['is_active']) @disabled(! $canBl) wire:click="activateBaseline('{{ $bl['id'] }}')" aria-label="{{ $bl['name'] }}"></td>
                <td>{{ $bl['name'] }}</td><td>{{ Ui::date($bl['start_date']) }}</td><td>{{ Ui::date($bl['finish_date']) }}</td>
                <td>@if (Ui::can('SCH_GANTT', 'delete'))
                  <button type="button" class="btn btn-subtle btn-icon text-red-600" aria-label="Eliminar {{ $bl['name'] }}"
                          x-on:click="$store.confirm.ask(@js('¿Eliminar «'.$bl['name'].'»? No se puede recuperar.'), () => $wire.deleteBaseline('{{ $bl['id'] }}'), { title: 'Eliminar línea base', ok: 'Eliminar', danger: true })">{!! Ui::icon('trash', 16) !!}</button>
                @endif</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
  </x-modal>
</div>
