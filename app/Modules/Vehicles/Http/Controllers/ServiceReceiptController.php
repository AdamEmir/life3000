<?php

namespace App\Modules\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Llm\Services\PhotoStore;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a service record's private receipt photo to its owner.
 */
class ServiceReceiptController extends Controller
{
    /**
     * The receipt inline, never cached.
     *
     * Refused: 404 when the car is not the user's, the record is not that car's, has no receipt, or the file is gone.
     */
    public function show(Request $request, PhotoStore $photos, int $vehicle, int $record): StreamedResponse
    {
        $path = $request->user()->vehicles()->findOrFail($vehicle)->serviceRecords()->findOrFail($record)->receipt_path;

        abort_unless($path !== null && $photos->exists($path), 404);

        return $photos->response($path);
    }
}
