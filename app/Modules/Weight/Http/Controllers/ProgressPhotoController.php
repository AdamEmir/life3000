<?php

namespace App\Modules\Weight\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Weight\Data\ProgressPhotoData;
use App\Modules\Weight\Enums\PhotoPose;
use App\Modules\Weight\Exceptions\UnreadablePhoto;
use App\Modules\Weight\Http\Requests\DestroyAllProgressPhotosRequest;
use App\Modules\Weight\Http\Requests\StoreProgressPhotoRequest;
use App\Modules\Weight\Http\Requests\UpdatePhotoPrivacyRequest;
use App\Modules\Weight\Services\NearestReadings;
use App\Modules\Weight\Services\ProgressPhotoStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Progress photos: list metadata, upload (re-encoded and encrypted), delete one or all, the privacy setting.
 */
class ProgressPhotoController extends Controller
{
    /**
     * Show the Photos page. Never sends file paths: images come from the image route.
     *
     * Props: photos (ProgressPhotoData list, newest date first then front, side, back), hidePhotos, today.
     */
    public function index(Request $request, NearestReadings $nearest): Response
    {
        $user = $request->user();
        $photos = $user->progressPhotos()->get()
            ->sort(fn ($a, $b) => [$b->taken_on->toDateString(), $a->pose->order()] <=> [$a->taken_on->toDateString(), $b->pose->order()])
            ->values();
        $readings = $nearest->forDates($user, array_values(array_unique($photos->map(fn ($p) => $p->taken_on->toDateString())->all())));

        $response = Inertia::render('weight/Photos', [
            'photos' => $photos->map(fn ($p) => ProgressPhotoData::fromModel($p, $readings[$p->taken_on->toDateString()] ?? null))->all(),
            'hidePhotos' => $user->hide_progress_photos,
            'today' => $user->today()->toDateString(),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * Store a photo for a date and pose; a second photo for the same date and pose replaces the first.
     *
     * Refused: 422 on a bad file, future date or unknown pose, or when the image cannot be decoded.
     */
    public function store(StoreProgressPhotoRequest $request, ProgressPhotoStore $store): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();

        try {
            $stored = $store->store($user->id, $request->file('photo'));
        } catch (UnreadablePhoto) {
            throw ValidationException::withMessages(['photo' => __('This photo could not be read. Try another one.')]);
        }

        $old = [];

        try {
            $attributes = [
                'path' => $stored->path,
                'thumb_path' => $stored->thumbPath,
                'width' => $stored->width,
                'height' => $stored->height,
            ];
            $existing = $user->progressPhotos()
                ->whereDate('taken_on', $data['taken_on'])
                ->where('pose', PhotoPose::from($data['pose'])->value)
                ->first();

            if ($existing !== null) {
                $old = [$existing->path, $existing->thumb_path];
                $existing->update($attributes);
            } else {
                $user->progressPhotos()->create($attributes + ['taken_on' => $data['taken_on'], 'pose' => $data['pose']]);
            }
        } catch (Throwable $e) {
            $store->delete($stored->path, $stored->thumbPath);

            throw $e;
        }

        $store->delete(...$old);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo saved.')]);

        return back();
    }

    /**
     * Delete one photo and its files.
     *
     * Refused: 404 when the photo is not the user's.
     */
    public function destroy(Request $request, int $photo): RedirectResponse
    {
        $request->user()->progressPhotos()->findOrFail($photo)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo deleted.')]);

        return back();
    }

    /**
     * Delete every photo of the user and all their progress files, after the password check.
     *
     * Refused: 422 on a wrong password.
     */
    public function destroyAll(DestroyAllProgressPhotosRequest $request, ProgressPhotoStore $store): RedirectResponse
    {
        $user = $request->user();

        $user->progressPhotos()->delete();
        $store->deleteAllFor($user->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('All progress photos deleted.')]);

        return back();
    }

    /**
     * Save the "hide photos until tapped" setting.
     *
     * Refused: 422 when the value is not a boolean.
     */
    public function updatePrivacy(UpdatePhotoPrivacyRequest $request): RedirectResponse
    {
        $request->user()->update(['hide_progress_photos' => $request->boolean('hide_progress_photos')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Setting saved.')]);

        return back();
    }
}
