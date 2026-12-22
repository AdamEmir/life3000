<?php

namespace App\Modules\Nutrition\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Llm\Services\PhotoStore;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a meal's private photo to its owner.
 */
class MealPhotoController extends Controller
{
    /**
     * The photo inline, never cached.
     *
     * Refused: 404 when the meal is not the user's, has no photo, or the file is gone.
     */
    public function show(Request $request, PhotoStore $photos, int $meal): StreamedResponse
    {
        $path = $request->user()->meals()->findOrFail($meal)->photo_path;

        abort_unless($path !== null && $photos->exists($path), 404);

        return $photos->response($path);
    }
}
