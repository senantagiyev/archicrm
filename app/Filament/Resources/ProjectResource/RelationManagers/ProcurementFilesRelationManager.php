<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\ApprovalStatus;
use App\Enums\ProcurementFileStatus;
use App\Models\ProcurementFile;
use App\Models\Project;
use App\Rules\SafeUpload;
use App\Services\Procurement\ProcurementFileService;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * «Komplektasiya» tabı — fayl əsaslı (sahibkar, 2026-10-22, bənd 9).
 *
 * Komplektasiya Excel/PDF fayllarıdır: yüklənir, müştəriyə göndərilir, müştəri
 * portalda razılaşdırır və ya düzəliş istəyir, studiya sifariş/çatdırılmanı
 * qeyd edir. Yeni versiya köhnəni silmir. Statuslar və keçidlər:
 * {@see ProcurementFileStatus}.
 *
 * Köhnə pozisiya cədvəli (`procurement_items`) bu tabda artıq göstərilmir —
 * məlumat bazada qalır.
 */
class ProcurementFilesRelationManager extends RelationManager
{
    protected static bool $isLazy = false;

    protected static string $relationship = 'procurementFiles';

    protected static ?string $title = 'Komplektasiya';

    protected static ?string $modelLabel = 'Komplektasiya faylı';

    protected static ?string $pluralModelLabel = 'Komplektasiya faylları';

    /** Redaktə: yalnız ad və qeyd (fayl yalnız «Yeni versiya» ilə dəyişir). */
    public function form(Schema $form): Schema
    {
        return $form->schema([
            Forms\Components\TextInput::make('title')
                ->label('Ad')
                ->required()
                ->maxLength(191)
                ->columnSpanFull(),
            Forms\Components\Textarea::make('note')
                ->label('Qeyd')
                ->rows(3)
                ->maxLength(2000)
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['project', 'currentVersion', 'sentVersion', 'approvals.clientUser'])
                ->withCount('versions'))
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Ad')
                    ->weight(FontWeight::Bold)
                    ->searchable()
                    ->description(fn (ProcurementFile $record) => $record->note ? str($record->note)->limit(80)->toString() : null)
                    ->wrap(),
                Tables\Columns\TextColumn::make('current_version')
                    ->label('Fayl')
                    ->state(fn (ProcurementFile $record) => $record->currentVersion
                        ? 'v'.$record->currentVersion->version_number.' · '.collect($record->currentVersion->files())->pluck('name')->implode(', ')
                        : '—')
                    ->description(fn (ProcurementFile $record) => $this->versionHint($record))
                    ->url(fn (ProcurementFile $record) => $record->currentVersion && $record->currentVersion->files() !== []
                        ? route('procurement-files.download', [$record->currentVersion, 0])
                        : null)
                    ->openUrlInNewTab()
                    ->wrap(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (ProcurementFileStatus $state) => $state->label())
                    ->color(fn (ProcurementFileStatus $state) => $state->color())
                    ->description(fn (ProcurementFile $record) => $record->status === ProcurementFileStatus::Cancelled && $record->cancel_reason
                        ? str($record->cancel_reason)->limit(60)->toString()
                        : null),
                Tables\Columns\TextColumn::make('sent_at')
                    ->label('Göndərilib')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                Tables\Columns\TextColumn::make('client_answer')
                    ->label('Müştərinin cavabı')
                    ->state(fn (ProcurementFile $record) => $this->clientAnswer($record))
                    ->description(fn (ProcurementFile $record) => $this->clientAnswerMeta($record))
                    ->placeholder('—')
                    ->wrap(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Yenilənib')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(ProcurementFileStatus::options()),
            ])
            ->headerActions([
                $this->createAction(),
            ])
            ->actions([
                $this->historyAction(),
                $this->sendAction(),
                $this->newVersionAction(),
                Actions\ActionGroup::make([
                    $this->transitionAction('markOrdered', 'Sifariş edildi', 'heroicon-o-shopping-cart', ProcurementFileStatus::Ordered),
                    $this->transitionAction('markDelivered', 'Çatdırıldı', 'heroicon-o-truck', ProcurementFileStatus::Delivered),
                    $this->cancelAction(),
                    Actions\EditAction::make()->label('Redaktə et'),
                    Actions\DeleteAction::make()
                        ->requiresConfirmation()
                        ->modalDescription('Yalnız müştəriyə heç vaxt göndərilməmiş qaralama silinir.'),
                ]),
            ])
            ->emptyStateHeading('Hələ komplektasiya faylı yoxdur')
            ->emptyStateDescription('Komplektasiya siyahısını Excel (xlsx, xls, csv) və ya PDF kimi yükləyin, sonra «Müştəriyə göndər» ilə razılaşdırmaya göndərin.');
    }

    // ───────────────────────────── Əməliyyatlar ─────────────────────────────

    private function createAction(): Actions\CreateAction
    {
        return Actions\CreateAction::make()
            ->label('Fayl yüklə')
            ->icon('heroicon-o-arrow-up-tray')
            ->modalHeading('Yeni komplektasiya faylı')
            ->schema(fn (): array => [
                Forms\Components\TextInput::make('title')
                    ->label('Ad')
                    ->required()
                    ->maxLength(191),
                $this->filesField(),
                Forms\Components\Textarea::make('note')
                    ->label('Qeyd')
                    ->rows(2)
                    ->maxLength(2000),
            ])
            ->using(function (array $data): Model {
                $this->authorizeOnProject('update');

                return app(ProcurementFileService::class)->create($this->project(), $data, auth()->user());
            })
            ->successNotificationTitle('Komplektasiya faylı yükləndi');
    }

    private function newVersionAction(): Actions\Action
    {
        return Actions\Action::make('newVersion')
            ->label('Yeni versiya')
            ->icon('heroicon-o-document-plus')
            ->color('gray')
            ->visible(fn (ProcurementFile $record) => $record->status->acceptsNewVersion()
                && auth()->user()?->can('update', $record))
            ->modalHeading(fn (ProcurementFile $record) => 'Yeni versiya: '.$record->title)
            ->modalDescription(fn (ProcurementFile $record) => $record->sentVersion
                ? 'Əvvəlki versiyalar saxlanılır. Müştəri hələ v'.$record->sentVersion->version_number.' versiyasını görür — yeni versiya yalnız «Müştəriyə göndər» ilə ona açılır.'
                : 'Əvvəlki versiyalar saxlanılır.')
            ->schema([
                $this->filesField(),
                Forms\Components\Textarea::make('change_note')
                    ->label('Nə dəyişib?')
                    ->rows(2)
                    ->maxLength(2000),
            ])
            ->action(function (ProcurementFile $record, array $data, ProcurementFileService $service): void {
                abort_unless(auth()->user()?->can('update', $record), 403);

                $service->addVersion($record, $data['files'] ?? [], $data['file_names'] ?? [], auth()->user(), $data['change_note'] ?? null);
            })
            ->successNotificationTitle('Yeni versiya əlavə olundu');
    }

    private function sendAction(): Actions\Action
    {
        return Actions\Action::make('send')
            ->label('Müştəriyə göndər')
            ->icon('heroicon-o-paper-airplane')
            ->color('warning')
            ->visible(fn (ProcurementFile $record) => $record->status->canBeSent()
                && $record->currentVersion !== null
                && auth()->user()?->can('update', $record))
            ->modalHeading(fn (ProcurementFile $record) => 'Müştəriyə göndər: '.$record->title)
            ->modalDescription(fn (ProcurementFile $record) => 'v'.$record->currentVersion?->version_number
                .' müştəri portalında açılacaq, müştərinin hesablarına bildiriş gedəcək. Müştəri razılaşdıra və ya şərhlə düzəliş tələb edə bilər.')
            ->schema([
                Forms\Components\Textarea::make('note')
                    ->label('Müştəriyə qeyd')
                    ->rows(2)
                    ->maxLength(2000),
                Forms\Components\DatePicker::make('respond_by')
                    ->label('Cavab müddəti')
                    ->helperText('Boş qalsa, layihənin cavab pəncərəsi tətbiq olunur.')
                    ->minDate(today())
                    ->native(false),
            ])
            ->action(function (ProcurementFile $record, array $data, ProcurementFileService $service): void {
                abort_unless(auth()->user()?->can('update', $record), 403);

                $service->send(
                    $record,
                    auth()->user(),
                    $data['note'] ?? null,
                    filled($data['respond_by'] ?? null) ? Carbon::parse($data['respond_by']) : null,
                );
            })
            ->successNotificationTitle('Fayl müştəriyə göndərildi');
    }

    private function transitionAction(string $name, string $label, string $icon, ProcurementFileStatus $to): Actions\Action
    {
        return Actions\Action::make($name)
            ->label($label)
            ->icon($icon)
            ->visible(fn (ProcurementFile $record) => $record->status->canTransitionTo($to)
                && auth()->user()?->can('update', $record))
            ->requiresConfirmation()
            ->modalHeading(fn (ProcurementFile $record) => $label.': '.$record->title)
            ->action(function (ProcurementFile $record, ProcurementFileService $service) use ($to): void {
                abort_unless(auth()->user()?->can('update', $record), 403);

                match ($to) {
                    ProcurementFileStatus::Ordered => $service->markOrdered($record),
                    ProcurementFileStatus::Delivered => $service->markDelivered($record),
                    default => null,
                };
            })
            ->successNotificationTitle('Status yeniləndi: '.$to->label());
    }

    private function cancelAction(): Actions\Action
    {
        return Actions\Action::make('cancel')
            ->label('Ləğv et')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (ProcurementFile $record) => $record->status->canTransitionTo(ProcurementFileStatus::Cancelled)
                && auth()->user()?->can('update', $record))
            ->schema([
                Forms\Components\Textarea::make('cancel_reason')
                    ->label('Ləğv səbəbi (məcburi)')
                    ->required()
                    ->rows(2)
                    ->maxLength(2000),
            ])
            ->modalHeading(fn (ProcurementFile $record) => 'Ləğv et: '.$record->title)
            ->modalDescription('Müştəriyə açıq cavabsız sorğu geri çəkilir. Fayl və tarixçə qalır.')
            ->action(function (ProcurementFile $record, array $data, ProcurementFileService $service): void {
                abort_unless(auth()->user()?->can('update', $record), 403);

                $service->cancel($record, (string) $data['cancel_reason']);
            })
            ->successNotificationTitle('Komplektasiya faylı ləğv edildi');
    }

    private function historyAction(): Actions\Action
    {
        return Actions\Action::make('history')
            ->label('Tarixçə')
            ->icon('heroicon-o-clock')
            ->color('gray')
            ->visible(fn (ProcurementFile $record) => auth()->user()?->can('view', $record))
            ->slideOver()
            ->modalHeading(fn (ProcurementFile $record) => $record->title)
            ->modalContent(fn (ProcurementFile $record, ProcurementFileService $service) => view('filament.procurement-files.card', [
                'file' => $record->load(['versions.uploadedBy', 'sentVersion', 'currentVersion']),
                'history' => $service->history($record),
                'decision' => $record->latestDecision(),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Bağla');
    }

    // ───────────────────────────── Köməkçilər ─────────────────────────────

    private function filesField(): Forms\Components\FileUpload
    {
        return Forms\Components\FileUpload::make('files')
            ->label('Fayl(lar)')
            ->multiple()
            ->maxFiles(10)
            ->required()
            ->acceptedFileTypes(ProcurementFileService::acceptedFileTypes())
            ->maxSize(SafeUpload::MAX_KILOBYTES)
            ->rules([ProcurementFileService::uploadRule()])
            ->helperText('Excel (xlsx, xls, csv) və ya PDF, hər fayl 100 MB-a qədər. Bir versiyada Excel və PDF birlikdə ola bilər.')
            ->disk(ProcurementFileService::DISK)
            ->directory(ProcurementFileService::DIRECTORY)
            ->visibility('private')
            ->storeFileNamesIn('file_names')
            ->columnSpanFull();
    }

    private function versionHint(ProcurementFile $record): ?string
    {
        $parts = [$record->versions_count.' versiya'];

        if ($record->sentVersion) {
            $parts[] = 'müştəri v'.$record->sentVersion->version_number.' görür';
        }

        if ($record->sentVersion && $record->hasUnsentNewerVersion()) {
            $parts[] = 'yeni versiya göndərilməyib';
        }

        return implode(' · ', $parts);
    }

    private function clientAnswer(ProcurementFile $record): ?string
    {
        if ($record->pendingApproval() !== null) {
            return 'Cavab gözlənilir';
        }

        $decision = $record->latestDecision();

        if ($decision === null) {
            return null;
        }

        return $decision->status === ApprovalStatus::Approved
            ? 'Razılaşdırdı'.($decision->comment ? ': '.$decision->comment : '')
            : 'Düzəliş: '.$decision->comment;
    }

    private function clientAnswerMeta(ProcurementFile $record): ?string
    {
        $pending = $record->pendingApproval();

        if ($pending !== null) {
            return $pending->respond_by ? 'Müddət: '.$pending->respond_by->format('d.m.Y') : null;
        }

        $decision = $record->latestDecision();

        return $decision?->decided_at
            ? trim(($decision->clientUser?->name ?? 'Müştəri').' · '.$decision->decided_at->format('d.m.Y H:i'))
            : null;
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();

        return $project;
    }

    private function authorizeOnProject(string $ability): void
    {
        $probe = new ProcurementFile(['project_id' => $this->project()->id]);
        $probe->setRelation('project', $this->project());

        Gate::authorize($ability, $probe);
    }
}
