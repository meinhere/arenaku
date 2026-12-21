<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\PublicVenuePayload;
use Illuminate\Http\JsonResponse;
/** Informasi publik venue (satu venue untuk instalasi ini). */
class VenueController extends Controller
{
    public function show(PublicVenuePayload $payload): JsonResponse
    {
        return response()->json($payload->build($payload->venue()));
    }
}
