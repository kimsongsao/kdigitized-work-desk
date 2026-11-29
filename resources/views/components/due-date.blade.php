@props(['date' => null, 'overdue' => false, 'done' => false])

@if ($date)
    @php
        $daysLeft = (int) today()->diffInDays($date, false);
        $isSoon = ! $done && ! $overdue && $daysLeft <= 2;
    @endphp
    <span {{ $attributes->class([
        'badge',
        'bg-red-lt' => $overdue,
        'bg-orange-lt' => $isSoon,
        'bg-green-lt' => $done,
        'bg-secondary-lt' => ! $overdue && ! $isSoon && ! $done,
    ]) }} title="{{ $date->translatedFormat('l, j F Y') }}">
        <i class="ti {{ $overdue ? 'ti-alarm' : 'ti-calendar' }}"></i>
        @if ($daysLeft === 0 && ! $done)
            {{ __('Today') }}
        @elseif ($daysLeft === 1 && ! $done)
            {{ __('Tomorrow') }}
        @else
            {{ $date->translatedFormat($date->isCurrentYear() ? 'j M' : 'j M Y') }}
        @endif
    </span>
@endif
