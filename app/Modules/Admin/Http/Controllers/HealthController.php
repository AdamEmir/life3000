<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Services\AppHealth;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin app health page: queue, failed jobs (retry or delete), push failures and scheduler heartbeats.
 */
class HealthController extends Controller
{
    /**
     * Show the health snapshot.
     */
    public function index(AppHealth $health): Response
    {
        return Inertia::render('admin/Health', [
            'health' => $health->snapshot(CarbonImmutable::now()),
        ]);
    }

    /**
     * Put one failed job back on the queue. An unknown uuid is a 404.
     */
    public function retry(string $uuid): RedirectResponse
    {
        $this->findFailed($uuid);

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return back();
    }

    /**
     * Delete one failed job. An unknown uuid is a 404.
     */
    public function forget(string $uuid): RedirectResponse
    {
        $this->findFailed($uuid);

        Artisan::call('queue:forget', ['id' => $uuid]);

        return back();
    }

    /**
     * Abort with 404 unless the uuid is in failed_jobs.
     */
    private function findFailed(string $uuid): void
    {
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
    }
}
