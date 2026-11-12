<?php

namespace App\Notifications;

use App\Models\ClientUser;
use App\Models\Project;
use App\Models\Stage;
use App\Models\Task;
use App\Services\Portal\ClientActivityNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Müştəriyə (ClientUser) layihəsində yeni mərhələ və ya tapşırıq açıldığını
 * bildirir. Göndərən: {@see ClientActivityNotifier}.
 *
 * Mətn MÜŞTƏRİNİN dilində qurulur (`ClientUser::$locale`): bildiriş bazaya
 * hazır mətn kimi yazılır, ona görə göndərildiyi anın dili — heyətin paneldəki
 * dili yox — müştərinin dili olmalıdır.
 *
 * `url` portalın mərhələ səhifəsinə aparır (tapşırıqda `#task-ID`); həmin
 * səhifə açılanda bu mərhələnin bildirişləri oxunmuş sayılır.
 */
class PortalProjectUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public const KIND_STAGE = 'stage';

    public const KIND_STAGES = 'stages';

    public const KIND_TASK = 'task';

    /**
     * @param  string  $kind  self::KIND_*
     * @param  int  $count  KIND_STAGES üçün: bir dəfəyə açılan mərhələlərin sayı
     */
    public function __construct(
        public string $kind,
        public Project $project,
        public ?Stage $stage = null,
        public ?Task $task = null,
        public int $count = 1,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $this->clientLocale($notifiable);

        return (new MailMessage)
            ->subject($this->title($locale).' — '.$this->project->name)
            ->line($this->title($locale))
            ->line($this->body($locale))
            ->action(t('portal.notify_open', [], $locale), $this->url());
    }

    public function toDatabase(object $notifiable): array
    {
        $locale = $this->clientLocale($notifiable);

        // `task_id` portalın «Tapşırıqlar» süzgəcinə düşür, qalanları
        // «Layihələr»ə (NotificationController::index).
        return array_filter([
            'kind' => $this->kind,
            'title' => $this->title($locale),
            'body' => $this->body($locale),
            'url' => $this->url(),
            'project_id' => $this->project->id,
            'stage_id' => $this->stage?->id,
            'task_id' => $this->task?->id,
        ], fn ($value) => $value !== null);
    }

    public function url(): string
    {
        if ($this->stage === null) {
            return route('portal.stages', $this->project);
        }

        $url = route('portal.stages.show', [$this->project, $this->stage]);

        return $this->task ? $url.'#task-'.$this->task->id : $url;
    }

    private function title(string $locale): string
    {
        return match ($this->kind) {
            self::KIND_TASK => t('portal.notify_task_title', ['task' => $this->task?->title], $locale),
            self::KIND_STAGES => t('portal.notify_stages_title', ['count' => $this->count], $locale),
            default => t('portal.notify_stage_title', ['stage' => $this->stage?->name], $locale),
        };
    }

    private function body(string $locale): string
    {
        return match ($this->kind) {
            self::KIND_TASK => t('portal.notify_task_body', [
                'project' => $this->project->name,
                'stage' => $this->stage?->name ?? '—',
            ], $locale),
            default => t('portal.notify_stage_body', ['project' => $this->project->name], $locale),
        };
    }

    private function clientLocale(object $notifiable): string
    {
        $locale = $notifiable instanceof ClientUser ? $notifiable->locale : null;

        return in_array($locale, ['az', 'ru', 'en'], true) ? $locale : config('app.locale', 'az');
    }
}
