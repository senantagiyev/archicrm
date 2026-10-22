<?php

namespace App\Filament\Resources\TaskResource\Pages;

use App\Enums\TaskStatus;
use App\Filament\Concerns\HasTaskBoard;
use App\Filament\Resources\TaskResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * «Tapşırıqlar» — TƏK modul (sahibkar, 2026-10-22): «Siyahı» (cədvəl) və
 * «Lövhə» (status sütunları, əvvəlki «Tapşırıq planı») bir səhifədə, başlıqdakı
 * keçidlə. Köhnə `/task-planner` ünvanı bura `?display=board` ilə yönləndirir.
 */
class ListTasks extends ListRecords
{
    use HasTaskBoard;

    protected static string $resource = TaskResource::class;

    public const DISPLAY_LIST = 'list';

    public const DISPLAY_BOARD = 'board';

    #[Url]
    public string $display = self::DISPLAY_LIST;

    public function mount(): void
    {
        parent::mount();

        if (! in_array($this->display, [self::DISPLAY_LIST, self::DISPLAY_BOARD], true)) {
            $this->display = self::DISPLAY_LIST;
        }
    }

    public function isBoard(): bool
    {
        return $this->display === self::DISPLAY_BOARD;
    }

    public function updatedDisplay(): void
    {
        $this->boardGroups = null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\Action::make('showList')
                    ->label('Siyahı')
                    ->icon('heroicon-o-list-bullet')
                    ->color(fn () => $this->isBoard() ? 'gray' : 'primary')
                    ->action(fn () => $this->display = self::DISPLAY_LIST),
                Actions\Action::make('showBoard')
                    ->label('Lövhə')
                    ->icon('heroicon-o-view-columns')
                    ->color(fn () => $this->isBoard() ? 'primary' : 'gray')
                    ->action(fn () => $this->display = self::DISPLAY_BOARD),
            ])->buttonGroup(),
            Actions\CreateAction::make()->label('Yeni tapşırıq'),
        ];
    }

    /** Lövhə rejimində cədvəl (və onun tabları) yerinə status sütunları. */
    public function content(Schema $schema): Schema
    {
        if ($this->isBoard()) {
            return $schema->components([
                View::make('filament.resources.tasks.board'),
            ]);
        }

        return parent::content($schema);
    }

    public function getTabs(): array
    {
        // NOTE: the closure parameter MUST be named $query — Filament injects
        // evaluate() arguments by parameter name, and an unmatched name gets a
        // model-less Builder resolved from the container.
        $open = fn (Builder $query) => $query->whereNotIn('status', [TaskStatus::Done->value, TaskStatus::Cancelled->value]);
        $mine = fn (Builder $query) => $query->where('assignee_user_id', auth()->id());

        return [
            'my_today' => Tab::make('Bu gün (mənim)')
                ->modifyQueryUsing(fn (Builder $query) => $open($mine($query))->whereDate('deadline', '<=', today())),
            'my_week' => Tab::make('Bu həftə (mənim)')
                ->modifyQueryUsing(fn (Builder $query) => $open($mine($query))->whereDate('deadline', '<=', today()->endOfWeek())),
            'overdue' => Tab::make('Gecikmiş')
                ->modifyQueryUsing(fn (Builder $query) => $open($query)->whereDate('deadline', '<', today())),
            'open' => Tab::make('Açıq')
                ->modifyQueryUsing(fn (Builder $query) => $open($query)),
            'all' => Tab::make('Hamısı'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'open';
    }
}
