<?php

use App\Http\Controllers\CalendarController;
use App\Http\Controllers\Staff\ChatController;
use App\Http\Controllers\Staff\DocumentController;
use App\Http\Controllers\Staff\FileController;
use App\Http\Controllers\Staff\MaterialController;
use App\Http\Controllers\Staff\ProcurementFileController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('landing'))->name('landing');
Route::get('/giris', fn () => view('entry'))->name('entry');

Route::post('/locale', function () {
    $locale = request()->string('locale')->toString();

    if (in_array($locale, ['az', 'ru', 'en'], true)) {
        session(['locale' => $locale]);
    }

    return back();
})->middleware('throttle:locale')->name('locale.switch');

Route::middleware(['auth:web'])->prefix('staff-chat')->name('staff.chat.')->group(function () {
    Route::get('/unread-count', [ChatController::class, 'unreadCount'])->middleware('throttle:staff-write')->name('unread');
    Route::get('/{project}/poll', [ChatController::class, 'poll'])->middleware('throttle:staff-write')->name('poll');
    Route::post('/{project}', [ChatController::class, 'send'])->middleware('throttle:staff-write')->name('send');
});

// Project files are authorized per record (policy + FileVisibility) instead of
// being served straight off the public storage symlink.
Route::middleware(['auth:web'])->get('/files/{file}/download', [FileController::class, 'download'])
    ->middleware('throttle:staff-write')
    ->name('files.download');

// «Fayllar» material kartlarının faylları (versiya + fayl indeksi) — eyni qayda:
// policy (FilesDocuments + layihə üzvlüyü), public disk URL-i yox.
Route::middleware(['auth:web'])->get('/materials/versions/{version}/files/{index}', [MaterialController::class, 'download'])
    ->whereNumber('index')
    ->middleware('throttle:staff-write')
    ->name('materials.download');

// Komplektasiya faylları (Excel/PDF) — qapalı diskdən, policy ilə.
Route::middleware(['auth:web'])->get('/procurement-files/versions/{version}/files/{index}', [ProcurementFileController::class, 'download'])
    ->whereNumber(['version', 'index'])
    ->middleware('throttle:staff-write')
    ->name('procurement-files.download');

// Sənədlər (müqavilə, akt və s.) — policy ilə, public disk URL-i yox.
Route::middleware(['auth:web'])->get('/documents/{document}/download', [DocumentController::class, 'download'])
    ->middleware('throttle:staff-write')
    ->name('documents.download');

// Unified staff calendar feed (TZ §8.7) — consumed by the Filament Calendar page.
Route::middleware(['auth:web'])->get('/calendar/events', [CalendarController::class, 'events'])
    ->middleware('throttle:staff-write')
    ->name('calendar.events');

require __DIR__.'/portal.php';
