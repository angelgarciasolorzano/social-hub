<?php declare(strict_types=1); ?>

{{--
    One chart of a PDF report. $chart is a ReportChartData, and resources/js/reports/charts.ts draws it with Chart.js.
    The size is fixed, so the chart is the same on the screen of Chrome and on the paper.
--}}

<figure class="break-inside-avoid">
    <figcaption class="text-sm font-semibold text-gray-900">{{ $chart->title }}</figcaption>

    <div class="relative mt-2 h-[60mm] w-[180mm]">
        <canvas data-chart="{{ $chart->toJson() }}" role="img" aria-label="{{ $chart->title }}"></canvas>
    </div>
</figure>
