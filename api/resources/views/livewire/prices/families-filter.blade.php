<div class="flex rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
  @foreach (\App\Support\Web\Options::INPUT_TYPE as $v => $l)
    <button type="button" wire:click="$set('type', '{{ $v }}')" class="rounded px-3 py-1.5 {{ $this->type === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</button>
  @endforeach
</div>
