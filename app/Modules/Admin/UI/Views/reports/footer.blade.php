<?php declare(strict_types=1); ?>

{{--
    What Chrome prints below each page of a PDF report, with the styles in each element like the header. Chrome
    writes the numbers inside the elements with the classes pageNumber and totalPages.
--}}

<div
    style="
        display: flex;
        justify-content: space-between;
        width: 100%;
        margin: 0 15mm;
        font-family: 'Helvetica Neue', Helvetica, Arial, 'Liberation Sans', sans-serif;
        font-size: 10px;
        color: #4b5563;
    "
>
    <span>{{ $document->generatedAt }}</span>
    <span>
        {!!
            strtr(e(__('admin/monitoring.reports.document.page')), [
                ':page' => '<span class="pageNumber"></span>',
                ':total' => '<span class="totalPages"></span>',
            ])
        !!}
    </span>
</div>
