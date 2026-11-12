<?php

namespace App\Services\Portal;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\Stage;
use App\Models\Task;
use App\Notifications\PortalProjectUpdate;
use App\Observers\StageObserver;
use App\Observers\TaskObserver;
use Throwable;

/**
 * Müştərinin layihəsində yeni mərhələ / tapşırıq açılanda portal bildirişi
 * (+ e-poçt) göndərir. Observer-lər çağırır ({@see StageObserver},
 * {@see TaskObserver}), ona görə mərhələni və tapşırığı hansı
 * yol yaradırsa yaratsın (panel, şablon, avtomatlaşdırma) bildiriş gedir.
 *
 * Qaydalar:
 *  - Qaralama (`draft`) layihə müştəriyə görünmür — bildiriş də getmir.
 *  - Arxiv layihəyə yeni iş açılmır sayılır — bildiriş getmir.
 *  - Şablon bir kliklə çoxlu mərhələ açır: {@see collectStages()} onları
 *    BİR bildirişdə birləşdirir (8 ayrı məktub əvəzinə «8 yeni mərhələ»).
 *  - Bildiriş xətası (SMTP limiti və s.) mərhələnin/tapşırığın yaranmasını
 *    pozmur — jurnala düşür (ApprovalService::notifySafely ilə eyni qayda).
 *
 * `scoped` qeydiyyatdadır (AppServiceProvider): toplama vəziyyəti sorğu
 * daxilində observer ilə servis arasında paylaşılır.
 */
class ClientActivityNotifier
{
    /** @var list<Stage>|null null — toplama aktiv deyil */
    private ?array $collected = null;

    public function stageCreated(Stage $stage): void
    {
        if ($this->collected !== null) {
            $this->collected[] = $stage;

            return;
        }

        $project = $this->notifiableProject($stage->project_id);

        if ($project !== null) {
            $this->send($project, new PortalProjectUpdate(PortalProjectUpdate::KIND_STAGE, $project, $stage));
        }
    }

    public function taskCreated(Task $task): void
    {
        $stage = $task->stage_id ? Stage::query()->find($task->stage_id) : null;
        $project = $this->notifiableProject($task->project_id ?? $stage?->project_id);

        if ($project === null) {
            return;
        }

        // Yad layihənin mərhələsinə istinad (pozulmuş data) linkə düşməsin.
        if ($stage !== null && (int) $stage->project_id !== (int) $project->id) {
            $stage = null;
        }

        $this->send($project, new PortalProjectUpdate(PortalProjectUpdate::KIND_TASK, $project, $stage, $task));
    }

    /**
     * `$callback` daxilində yaranan mərhələlər üçün tək bildiriş.
     */
    public function collectStages(callable $callback): mixed
    {
        // İç-içə çağırışda xarici toplama davam edir.
        if ($this->collected !== null) {
            return $callback();
        }

        $this->collected = [];

        try {
            $result = $callback();
        } finally {
            $stages = $this->collected;
            $this->collected = null;
        }

        $this->sendCollected($stages);

        return $result;
    }

    /** @param  list<Stage>  $stages */
    private function sendCollected(array $stages): void
    {
        if ($stages === []) {
            return;
        }

        if (count($stages) === 1) {
            $this->stageCreated($stages[0]);

            return;
        }

        $project = $this->notifiableProject($stages[0]->project_id);

        if ($project !== null) {
            $this->send($project, new PortalProjectUpdate(PortalProjectUpdate::KIND_STAGES, $project, count: count($stages)));
        }
    }

    private function notifiableProject(?int $projectId): ?Project
    {
        $project = $projectId ? Project::query()->with('client.clientUsers')->find($projectId) : null;

        if ($project === null || $project->client === null) {
            return null;
        }

        if (in_array($project->status, [ProjectStatus::Draft, ProjectStatus::Archived], true)) {
            return null;
        }

        return $project;
    }

    private function send(Project $project, PortalProjectUpdate $notification): void
    {
        foreach ($project->client->clientUsers as $clientUser) {
            try {
                $clientUser->notify($notification);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
