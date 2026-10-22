<?php

namespace App\Http\Controllers\Portal;

use App\Enums\ApprovalStatus;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\ResolvesClientProjects;
use App\Models\ProcurementFile;
use App\Services\Procurement\ProcurementFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portalın «Komplektasiya» bölməsi — fayl əsaslı (sahibkar, 2026-10-22, bənd 9).
 *
 * Müştəri yalnız ona GÖNDƏRİLMİŞ faylları görür (`sent_version_id` dolu) və
 * yalnız göndərilmiş versiyaları yükləyə bilər; studiyanın qaralaması və hələ
 * göndərilməmiş yeni versiyası görünmür. Fayllar qapalı diskdədir və yalnız bu
 * controller-in marşrutu ilə (müştəri sərhədi yoxlanaraq) verilir.
 *
 * Müştərinin qərarı («Razılaşdırıram» / «Düzəliş tələb edirəm») ümumi
 * `portal.approvals.decide` marşrutundan keçir — rədddə şərh məcburidir,
 * arxivlənmiş layihədə yazma bağlıdır, poçt xətası qərarı sındırmır.
 * Müştəri statusu YALNIZ bu iki qərarla dəyişir; «Sifariş edildi» və
 * «Çatdırıldı» studiyanın faktlarıdır (təchizat zənciri studiyadadır).
 *
 * Köhnə pozisiya cədvəli (`procurement_items`), onun CSV ixracı, foto və əlavə
 * marşrutları portaldan çıxarılıb; köhnə ixrac linki bu səhifəyə yönləndirir.
 */
class ProcurementController extends Controller
{
    use ResolvesClientProjects;

    public function index(int $project): View
    {
        $project = $this->clientProject($project);
        $this->markSectionSeen('procurement', $project);

        $files = $project->procurementFiles()
            ->visibleToClient()
            ->with([
                'sentVersion',
                'versions' => fn ($query) => $query->whereNotNull('sent_at'),
                // Geri çəkilmiş (draft) göndərişlər müştərinin tarixçəsində yoxdur.
                'approvals' => fn ($query) => $query
                    ->whereIn('status', [ApprovalStatus::Pending->value, ApprovalStatus::Approved->value, ApprovalStatus::Rejected->value])
                    ->with('clientUser:id,name')
                    ->orderByDesc('id'),
            ])
            ->latest('sent_at')
            ->get();

        $decidable = $project->status !== ProjectStatus::Archived;

        return view('portal.procurement', compact('project', 'files', 'decidable'));
    }

    /** Köhnə «CSV yüklə» linki (pozisiya cədvəli gizlənib) — səhifəyə yönləndirir. */
    public function export(int $project): RedirectResponse
    {
        $project = $this->clientProject($project);

        return redirect()->route('portal.procurement', $project);
    }

    public function download(int $project, int $file, int $version, int $index, ProcurementFileService $service): StreamedResponse
    {
        $project = $this->clientProject($project);

        /** @var ProcurementFile $record */
        $record = $project->procurementFiles()->visibleToClient()->findOrFail($file);

        // Yalnız müştəriyə göndərilmiş versiya — sonradan yüklənmiş daxili versiya yox.
        $sentVersion = $record->versions()->whereNotNull('sent_at')->findOrFail($version);

        return $service->download($sentVersion, $index);
    }
}
