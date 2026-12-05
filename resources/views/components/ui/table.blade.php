@props(['sticky' => false])
<div {{ $attributes->class(['table-wrap', 'is-sticky' => $sticky]) }}>
    <table>
        @isset($head)<thead><tr>{{ $head }}</tr></thead>@endisset
        <tbody>{{ $slot }}</tbody>
    </table>
    @isset($empty){{ $empty }}@endisset
</div>
