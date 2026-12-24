<?php

namespace App\Modules\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Account\Services\DataExport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * "Your data" settings page and the ZIP download.
 */
class DataExportController extends Controller
{
    /**
     * Show the page that explains the export and links to the download.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/Data');
    }

    /**
     * Download everything the user logged as a ZIP of CSV files (password confirmation required by the route).
     */
    public function download(Request $request, DataExport $export): BinaryFileResponse|SymfonyResponse
    {
        // Inertia cannot show a file: ask it for a full browser load of this URL instead.
        if ($request->inertia()) {
            return Inertia::location(route('account.data.export'));
        }

        $user = $request->user();
        $name = 'life3000-export-'.$user->today()->format('Y-m-d').'.zip';

        return response()->download($export->build($user), $name)->deleteFileAfterSend();
    }
}
