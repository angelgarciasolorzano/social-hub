<?php

declare(strict_types=1);

use App\Http\Middleware\AddRequestContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $contextProbe = static fn (): array => [
        'request_id' => Context::get('request_id'),
        'surface' => Context::get('surface'),
    ];

    Route::get('/context-probe', $contextProbe);
    Route::get('/admin/context-probe', $contextProbe);
    Route::get('/context-probe/job', static function (): string {
        dispatch(static function (): void {
            Cache::put('context-probe.job-request-id', Context::get('request_id'));
        });

        return 'dispatched';
    });
});

it('tags the request with a new id and the surface it belongs to', function (string $path, string $surface): void {
    $testResponse = $this->getJson($path)->assertOk();

    $requestId = $testResponse->headers->get(AddRequestContext::REQUEST_ID_HEADER);

    expect(Str::isUuid($requestId))->toBeTrue()
        ->and($testResponse->json())->toBe(['request_id' => $requestId, 'surface' => $surface]);
})->with([
    'application' => ['/context-probe', 'app'],
    'admin panel' => ['/admin/context-probe', 'admin'],
]);

it('returns the request id on pages that are not probes', function (): void {
    $this->get('/admin/login')->assertHeader(AddRequestContext::REQUEST_ID_HEADER);
});

it('passes the request id to the jobs queued during the request', function (): void {
    $testResponse = $this->get('/context-probe/job')->assertOk();

    expect(Cache::get('context-probe.job-request-id'))
        ->toBe($testResponse->headers->get(AddRequestContext::REQUEST_ID_HEADER));
});

it('ignores the request id sent by the client', function (): void {
    $testResponse = $this->getJson('/context-probe', [AddRequestContext::REQUEST_ID_HEADER => 'client-chosen-id']);

    expect($testResponse->headers->get(AddRequestContext::REQUEST_ID_HEADER))->not->toBe('client-chosen-id')
        ->and($testResponse->json('request_id'))->not->toBe('client-chosen-id');
});
