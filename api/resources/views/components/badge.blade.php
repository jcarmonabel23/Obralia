@props(['color' => 'gray'])
<span {{ $attributes->merge(['class' => 'badge '.(Ui::BADGE[$color] ?? Ui::BADGE['gray'])]) }}>{{ $slot }}</span>
