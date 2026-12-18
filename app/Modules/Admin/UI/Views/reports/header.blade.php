<?php declare(strict_types=1); ?>

{{--
    What Chrome prints above each page of a PDF report. It is a document of its own, without the styles of the
    report, so its styles are written in each element. $document is a ReportDocumentData.
--}}

<div
    style="
        display: flex;
        justify-content: space-between;
        gap: 24px;
        width: 100%;
        margin: 0 15mm;
        font-family: 'Helvetica Neue', Helvetica, Arial, 'Liberation Sans', sans-serif;
        font-size: 10px;
        color: #4b5563;
    "
>
    <span style="white-space: nowrap">{{ config('app.name') }}</span>
    <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap">{{ $document->title }}</span>
</div>
