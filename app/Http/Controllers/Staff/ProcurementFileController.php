<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ProcurementFileVersion;
use App\Services\Procurement\ProcurementFileService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Komplektasiya faylının versiyası heyət üçün — policy (Procurement domeni +
 * layihə üzvlüyü) yoxlanılır; fayl qapalı (`local`) diskdən verilir.
 */
class ProcurementFileController extends Controller
{
    public function download(ProcurementFileVersion $version, ProcurementFileService $service, int $index = 0): StreamedResponse
    {
        $file = $version->procurementFile;

        abort_if($file === null, 404, 'Fayl tapılmadı.');

        Gate::authorize('view', $file);

        return $service->download($version, $index);
    }
}
