<?php

declare(strict_types=1);

namespace App\Support\MediaLibrary;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a file of a private disk. It does not check access: the caller must do it first, in every request.
 */
final class PrivateMediaResponse
{
    /**
     * Send the file, or a 304 when the browser already has it; a file missing on the disk is a 404.
     * The browser keeps its copy but asks again each time, so losing access takes effect at once.
     */
    public static function make(Request $request, Media $media): StreamedResponse
    {
        $response = new StreamedResponse(null, Response::HTTP_OK, [
            'Cache-Control' => 'private, no-cache',
            'Content-Type' => $media->mime_type,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->setEtag(hash('xxh128', $media->uuid.'|'.$media->updated_at?->getTimestamp()));

        if ($response->isNotModified($request)) {
            return $response;
        }

        $stream = Storage::disk($media->disk)->readStream($media->getPathRelativeToRoot());

        abort_if($stream === null, Response::HTTP_NOT_FOUND);

        $response->headers->set('Content-Length', (string) $media->size);

        return $response->setCallback(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        });
    }
}
