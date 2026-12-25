<?php

namespace App\Modules\Weight\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Weight\Services\ProgressPhotoStore;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The only way a progress photo leaves the server: decrypted for its owner, never cached.
 */
class ProgressPhotoImageController extends Controller
{
    /**
     * Serve a photo as a JPEG (thumbnail by default, ?size=full for the large one).
     *
     * Refused: 404 for another user's photo, an unknown size, or a missing or unreadable file.
     */
    public function show(Request $request, ProgressPhotoStore $store, int $photo): Response
    {
        $size = $request->query('size', 'thumb');
        abort_unless(in_array($size, ['thumb', 'full'], true), 404);

        $row = $request->user()->progressPhotos()->findOrFail($photo);
        $path = $size === 'full' ? $row->path : $row->thumb_path;
        abort_unless($store->exists($path), 404);

        try {
            return $store->response($path);
        } catch (DecryptException) {
            abort(404);
        }
    }
}
