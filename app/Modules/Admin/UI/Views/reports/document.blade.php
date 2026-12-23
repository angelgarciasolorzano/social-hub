<?php declare(strict_types=1); ?>

{{--
    A monitoring report as a PDF. $document is a ReportDocumentData, with every text ready to print. The
    logo, the styles and the script of the charts travel inside the document, so Chrome asks for nothing over the
    network. A short table (15 rows or fewer) moves whole to the next page rather than being split; a longer one
    repeats its headings on each page. A row is never split in two.
    A long name in the first column breaks anywhere before it squeezes the others.
--}}

@use('Illuminate\Support\Facades\Vite')

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <title>{{ $document->title }}</title>
    <style>
        {!! Vite::content('resources/css/reports.css') !!}
    </style>
</head>

<body class="bg-white text-sm text-gray-900">
    <header class="flex h-[235mm] break-after-page flex-col justify-between">
        <div class="flex items-center justify-between">
            <img
                class="h-12"
                src="data:image/svg+xml;base64,{{ base64_encode((string) file_get_contents(public_path('logo.svg'))) }}"
                alt=""
            />
            <p class="text-base font-semibold text-gray-600">{{ config('app.name') }}</p>
        </div>

        <div>
            <div class="h-1.5 w-20 bg-[#257de0]"></div>
            <h1 class="mt-6 text-4xl leading-tight font-bold wrap-anywhere">{{ $document->title }}</h1>

            @if ($document->subtitle !== null)
                <p class="mt-3 text-xl text-gray-600">{{ $document->subtitle }}</p>
            @endif

            <p class="mt-1 text-base text-gray-600">{{ $document->period }}</p>
        </div>

        <div class="border-t border-gray-300 pt-4 text-gray-600">
            <p>{{ $document->generatedAt }}</p>

            @if ($document->generatedBy !== null)
                <p class="wrap-anywhere">{{ $document->generatedBy }}</p>
            @endif
        </div>
    </header>

    <main class="space-y-8">
        @foreach ($document->sections as $section)
            <section class="space-y-4">
                <h2 class="break-after-avoid border-b border-gray-300 pb-2 text-lg font-bold wrap-anywhere">
                    {{ $section->title }}
                </h2>

                @foreach ($section->paragraphs as $paragraph)
                    <p class="wrap-anywhere text-gray-700">{{ $paragraph }}</p>
                @endforeach

                @if ($section->facts !== [])
                    <dl class="divide-y divide-gray-200">
                        @foreach ($section->facts as $fact)
                            <div class="grid break-inside-avoid grid-cols-[14rem_1fr] gap-4 py-2">
                                <dt class="text-gray-600">{{ $fact['label'] }}</dt>
                                <dd class="font-medium wrap-anywhere">{{ $fact['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @foreach ($section->charts as $chart)
                    @include('admin::reports.chart', ['chart' => $chart])
                @endforeach

                @foreach ($section->tables as $table)
                    @php
                        $keepsTogether = \count($table['rows']) <= 15;
                    @endphp

                    <div data-report-table @class(['break-inside-avoid' => $keepsTogether])>
                        <table class="w-full text-left text-xs">
                            <thead class="table-header-group">
                                <tr class="border-b border-gray-300 bg-gray-100">
                                    @foreach ($table['headings'] as $heading)
                                        <th scope="col" class="px-2 py-2 font-semibold">{{ $heading }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($table['rows'] as $row)
                                    <tr class="break-inside-avoid border-b border-gray-200">
                                        @foreach ($row as $cell)
                                            <td class="px-2 py-1.5 align-top not-first:max-w-[45mm] not-first:wrap-break-word first:wrap-anywhere">
                                                {{ $cell }}
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            </section>
        @endforeach
    </main>

    <script type="module">
        {!! Vite::content('resources/js/reports/charts.ts') !!}
    </script>
</body>
</html>
