<?php

namespace App\Filament\Pages;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Pages\ListTasks;
use App\Support\AccessMatrix;
use Filament\Pages\Page;

/**
 * Köhnə «Tapşırıq planı» ünvanı (`/task-planner`). Sahibkar (2026-10-22, bənd 7):
 * plan və siyahı BİR moduldur — lövhə indi «Tapşırıqlar» səhifəsinin içindədir
 * (`ListTasks`, «Lövhə» görünüşü, `HasTaskBoard`). Bu səhifə naviqasiyada
 * görünmür və köhnə əlfəcinləri lövhəyə yönləndirir.
 */
class TaskPlanner extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Tapşırıqlar';

    protected string $view = 'filament.pages.task-planner';

    /** Giriş qaydası lövhə ilə eynidir (Mərhələ/Tapşırıq ≥ Baxış). */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && AccessMatrix::allows($user, Domain::StagesTasks, AccessLevel::View);
    }

    public function mount(): void
    {
        $this->redirect(static::boardUrl());
    }

    public static function boardUrl(): string
    {
        return TaskResource::getUrl('index', ['display' => ListTasks::DISPLAY_BOARD]);
    }
}
