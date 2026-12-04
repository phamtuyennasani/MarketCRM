@props(['numeric' => false, 'muted' => false])
<td {{ $attributes->class(['office-numeric' => $numeric, 'office-muted' => $muted]) }}>{{ $slot }}</td>
