<?php

namespace App\Http\Controllers\Api\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Respons JSON publik dengan cache browser/CDN singkat dan revalidasi
 * murah lewat ETag: isi berubah, ETag berubah, respons 200 baru;
 * isi sama, 304 tanpa body.
 */
trait PublicCacheHeaders
{
    protected function cachedJson(Request $request, array $payload): JsonResponse
    {
        $etag = '"'.md5(json_encode($payload)).'"';
        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'public, max-age=30, stale-while-revalidate=30');
        }

        return response()->json($payload)
            ->header('ETag', $etag)
            ->header('Cache-Control', 'public, max-age=30, stale-while-revalidate=30');
    }
}
