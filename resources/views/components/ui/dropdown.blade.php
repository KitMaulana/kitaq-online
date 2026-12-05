@props(['label' => 'Aksi', 'icon' => 'more'])
<div class="dropdown" x-data="kqDropdown" x-on:click.outside="close()" x-on:keydown.escape.window="close()">
    @isset($trigger)
        <span x-ref="trigger" class="inline-flex" x-on:click.stop="toggle()">{{ $trigger }}</span>
    @else
        <button type="button" x-ref="trigger" class="icon-btn" aria-label="{{ $label }}" :aria-expanded="open" x-on:click.stop="toggle()"><x-ui.icon :name="$icon" /></button>
    @endisset
    <div class="dropdown-menu" x-ref="menu" x-show="open" x-cloak x-transition.opacity.duration.120ms :style="menuStyle" x-on:click="close()">{{ $slot }}</div>
</div>
