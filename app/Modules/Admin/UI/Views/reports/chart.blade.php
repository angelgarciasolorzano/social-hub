<?php declare(strict_types=1); ?>

{{--
    One chart of a PDF report, drawn as SVG. $chart is a ReportChartData and $drawing comes from
    ReportChartGeometry::draw(), with everything already measured: this view only places it. The legend appears with
    two or more series; a single line has its latest value written at its end instead.
--}}

<figure class="break-inside-avoid">
    <figcaption class="text-sm font-semibold text-gray-900">{{ $chart->title }}</figcaption>

    @if ($drawing['legend'] !== [])
        <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600">
            @foreach ($drawing['legend'] as $entry)
                <li class="flex items-center gap-1.5">
                    <svg width="10" height="10" aria-hidden="true">
                        <rect width="10" height="10" rx="2" fill="{{ $entry['color'] }}" />
                    </svg>
                    {{ $entry['name'] }}
                </li>
            @endforeach
        </ul>
    @endif

    <svg
        class="mt-2 w-full"
        viewBox="0 0 {{ $drawing['width'] }} {{ $drawing['height'] }}"
        role="img"
        aria-label="{{ $chart->title }}"
        font-size="11"
        fill="#4b5563"
    >
        @foreach ($drawing['valueTicks'] as $tick)
            <line
                x1="{{ $drawing['left'] }}"
                x2="{{ $drawing['right'] }}"
                y1="{{ $tick['position'] }}"
                y2="{{ $tick['position'] }}"
                stroke="{{ $loop->first ? '#9ca3af' : '#e5e7eb' }}"
            />
            <text
                x="{{ $drawing['left'] - 6 }}"
                y="{{ $tick['position'] }}"
                dy="0.35em"
                text-anchor="end"
            >{{ $tick['label'] }}</text>
        @endforeach

        @foreach ($drawing['labelTicks'] as $tick)
            <text
                x="{{ $tick['position'] }}"
                y="{{ $drawing['bottom'] + 18 }}"
                text-anchor="middle"
            >{{ $tick['label'] }}</text>
        @endforeach

        @foreach ($drawing['bars'] as $bar)
            <rect
                x="{{ $bar['x'] }}"
                y="{{ $bar['y'] }}"
                width="{{ $bar['width'] }}"
                height="{{ $bar['height'] }}"
                fill="{{ $bar['color'] }}"
            />
        @endforeach

        @foreach ($drawing['lines'] as $line)
            <polyline
                points="{{ $line['points'] }}"
                fill="none"
                stroke="{{ $line['color'] }}"
                stroke-width="2"
                stroke-linejoin="round"
                stroke-linecap="round"
            />
            <circle
                cx="{{ $line['lastX'] }}"
                cy="{{ $line['lastY'] }}"
                r="4"
                fill="{{ $line['color'] }}"
                stroke="#ffffff"
                stroke-width="2"
            />

            @if ($drawing['lastValue'] !== null)
                <text
                    x="{{ $line['lastX'] + 8 }}"
                    y="{{ $line['lastY'] }}"
                    dy="0.35em"
                    font-weight="600"
                    fill="#111827"
                >{{ $drawing['lastValue'] }}</text>
            @endif
        @endforeach
    </svg>
</figure>
