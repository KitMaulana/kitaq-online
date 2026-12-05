@props(['steps' => [], 'current' => 1])
<div class="stepper" aria-label="Langkah">
    @foreach ($steps as $i => $label)
        @php $n = $i + 1; @endphp
        <div @class(['step', 'on' => $n === $current, 'done' => $n < $current])>
            <span class="n">@if($n < $current)<x-ui.icon name="check" size="sm" />@else{{ $n }}@endif</span>
            <span>{{ $label }}</span>
        </div>
        @if (! $loop->last)<div class="step-line"></div>@endif
    @endforeach
</div>
