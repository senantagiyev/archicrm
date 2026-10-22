<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sənədin (müqavilə, akt və s.) panel yükləməsi — policy ilə. «Müqavilələr və
 * sənədlər» əvvəl `public` diskin URL-ini açırdı: linki olan hər kəs müqaviləni
 * avtorizasiyasız yükləyə bilərdi (QA, 2026-10-22). Müqavilə/akt üçün policy
 * «Ödənişlər» domenini yoxlayır (DocumentPolicy).
 */
class DocumentController extends Controller
{
    public function download(Document $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        $disk = Storage::disk('public');
        $path = (string) $document->file_path;

        // Yol disk kökündən kənara çıxırsa və ya fayl yoxdursa — 404, istisna yox.
        abort_if($path === '' || str_contains($path, '..') || ! $disk->exists($path), 404, 'Fayl tapılmadı.');

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $name = trim((string) $document->title) !== '' ? $document->title : 'sened';

        return $disk->download($path, $name.($extension !== '' ? '.'.$extension : ''));
    }
}
