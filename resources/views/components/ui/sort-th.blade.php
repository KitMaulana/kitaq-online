@props(['field', 'sort' => null, 'dir' => 'asc'])
<th>
    <button type="button" wire:click="sortBy('{{ $field }}')" class="sort-th-btn @if($sort === $field) is-sorted @endif">
        <span>{{ $slot }}</span>
        @if ($sort === $field)
            <x-ui.icon :name="$dir === 'asc' ? 'arrowu' : 'arrowd'" size="sm" />
        @endif
    </button>
</th>
