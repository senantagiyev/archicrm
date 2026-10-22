<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Enums\DiaryEntryKind;
use App\Enums\DiaryEntryStatus;
use App\Enums\PunchIssuePriority;
use App\Enums\PunchIssueStatus;
use App\Filament\Actions\ChangesAndDecisionsAction;
use App\Filament\Resources\ProjectResource;
use App\Models\DiaryEntry;
use App\Models\Project;
use App\Models\PunchListIssue;
use App\Models\Supervision\SupervisionEntry;
use App\Models\User;
use App\Rules\SafeUpload;
use App\Services\Supervision\PunchIssueTimeline;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use RuntimeException;

/**
 * Layihə kartı → «Müəllif nəzarəti» (TZ §8, ssenari 3). Sahibkar (2026-10-22,
 * bənd 8): «Səfərlər və hesabatlar» və «İradlar» BİR siyahıdır — xronologiya,
 * «Növ» nişanı və «Hamısı / Səfərlər / Hesabatlar / İradlar» süzgəci, bir
 * «Əlavə et» düyməsi (növ seçimi ilə).
 *
 * Sətirlər `SupervisionEntry` (iki cədvəlin UNION-u, yalnız oxunur) üzərindən
 * gəlir; hər əməliyyat əsl qeydə (`DiaryEntry` / `PunchListIssue`) gedir və
 * onun öz policy-si ilə yoxlanılır. Əvvəlki iki RM-in bütün əməliyyatları
 * saxlanılıb: səfərdən «İrad yarat» (foto təkrar yüklənmir), qeydin statusu,
 * müştəriyə dərc / dərcdən çıxarma; iradın nəticəsi, bağlanması, yenidən işə
 * qaytarılması, müzakirə və tarixçə, «Dəyişikliklər və qərarlar».
 * Portal gündəliyi dəyişməyib — iradlar daxili qalır.
 */
class SupervisionRelationManager extends RelationManager
{
    protected static bool $isLazy = false;

    protected static string $relationship = 'supervisionEntries';

    protected static ?string $title = 'Müəllif nəzarəti';

    protected static ?string $modelLabel = 'Qeyd';

    protected static ?string $pluralModelLabel = 'Səfərlər, hesabatlar və iradlar';

    /**
     * Layihə səhifəsində bu tabın birbaşa linki (bildiriş, dashboard, icmal).
     *
     * Tab açarı `ProjectResource::getRelations()`-dakı açardır (`supervision`) —
     * sabit rəqəm yazılmır ki, yeni tab əlavə olunanda link başqa taba düşməsin.
     */
    public static function urlFor(Project $project): string
    {
        $key = array_search(static::class, ProjectResource::getRelations(), true);

        return ProjectResource::getUrl('edit', array_filter([
            'record' => $project,
            'relation' => $key === false ? null : (string) $key,
        ], fn ($value) => $value !== null));
    }

    /**
     * Sətrin açarı əsl qeyddən də hesablana bilsin (`SupervisionEntry::keyFor`):
     * keçidlər və testlər `DiaryEntry` / `PunchListIssue` ötürəndə həmin sətir
     * tapılır — iki cədvəlin id-ləri toqquşmur.
     */
    public function getTableRecordKey(Model|array $record): string
    {
        if ($record instanceof DiaryEntry || $record instanceof PunchListIssue) {
            return (string) SupervisionEntry::keyFor($record);
        }

        return parent::getTableRecordKey($record);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $this->restrictToVisibleTypes($query)
                ->with(['diaryEntry.project', 'diaryEntry.author', 'issue.project', 'issue.responsible', 'person']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('occurred_on')->orderByDesc('uid'))
            ->description('Obyektə səfərlər, hesabatlar və aşkar edilən iradlar — bir xronologiyada. Dərc olunan səfər/hesabatı müştəri portalda görür; iradlar daxilidir. Səfərdə aşkar edilən iradı sətirdəki «İrad yarat» ilə açın — səfərin fotoları yenidən yüklənmədən irada keçir. İradın məsul şəxsi bildiriş alır, «Nəticəni qeyd et» ilə düzəlişi təsdiqləyir, yoxlayan isə bağlayır və ya yenidən işə qaytarır.')
            ->columns([
                Tables\Columns\ImageColumn::make('photo')
                    ->label('Foto')
                    ->disk('public')
                    ->state(fn (SupervisionEntry $record) => $record->subject()?->photoPaths()[0] ?? null)
                    ->square()
                    ->imageSize(48),
                Tables\Columns\TextColumn::make('type')
                    ->label('Növ')
                    ->badge()
                    ->formatStateUsing(fn (SupervisionEntry $record) => $record->typeLabel())
                    ->color(fn (SupervisionEntry $record) => $record->typeColor()),
                Tables\Columns\TextColumn::make('occurred_on')
                    ->label('Tarix')
                    ->date('d.m.Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('title')
                    ->label('Qeyd / irad')
                    ->limit(90)
                    ->wrap()
                    ->searchable()
                    ->description(fn (SupervisionEntry $record) => $record->room),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (SupervisionEntry $record) => $record->statusLabel())
                    ->color(fn (SupervisionEntry $record) => $record->statusColor()),
                Tables\Columns\TextColumn::make('person.name')
                    ->label('Məsul / müəllif')
                    ->placeholder('—')
                    // İşçi ona təyin olunmuş iradı siyahıda dərhal tanısın.
                    ->weight(fn (SupervisionEntry $record) => $record->isIssue() && $record->responsible_user_id === auth()->id() ? 'bold' : null)
                    ->icon(fn (SupervisionEntry $record) => $record->isIssue() && $record->responsible_user_id === auth()->id() ? 'heroicon-m-user' : null),
                Tables\Columns\TextColumn::make('due_date')
                    ->label('Müddət')
                    ->date('d.m.Y')
                    ->placeholder('—')
                    ->color(fn (SupervisionEntry $record) => $record->isOverdue() ? 'danger' : null)
                    ->visibleFrom('md'),
                Tables\Columns\TextColumn::make('published_at')
                    ->label('Portal')
                    ->state(fn (SupervisionEntry $record) => $record->isIssue()
                        ? 'Daxili'
                        : ($record->published_at ? $record->published_at->format('d.m.Y H:i') : 'Qaralama'))
                    ->badge()
                    ->color(fn (SupervisionEntry $record) => ! $record->isIssue() && $record->published_at ? 'success' : 'gray')
                    ->visibleFrom('md'),
                Tables\Columns\TextColumn::make('issues_count')
                    ->label('İradlar')
                    ->state(fn (SupervisionEntry $record) => $record->isIssue() ? null : $record->issues_count)
                    ->placeholder('—')
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'warning' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->label('Növ')
                    ->placeholder('Hamısı')
                    ->options(SupervisionEntry::typeOptions()),
                Tables\Filters\Filter::make('assigned_to_me')
                    ->label('Mənə təyin olunan iradlar')
                    ->toggle()
                    ->query(fn (Builder $query) => $query
                        ->where('type', SupervisionEntry::TYPE_ISSUE)
                        ->where('responsible_user_id', auth()->id())),
                Tables\Filters\SelectFilter::make('issue_status')
                    ->label('İradın statusu')
                    ->options(collect(PunchIssueStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()]))
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->where('type', SupervisionEntry::TYPE_ISSUE)->where('status', $data['value'])
                        : $query),
                Tables\Filters\SelectFilter::make('diary_status')
                    ->label('Səfər / hesabatın statusu')
                    ->options(DiaryEntryStatus::options())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->where('type', '!=', SupervisionEntry::TYPE_ISSUE)->where('status', $data['value'])
                        : $query),
                Tables\Filters\SelectFilter::make('priority')
                    ->label('İradın prioriteti')
                    ->options(collect(PunchIssuePriority::cases())->mapWithKeys(fn ($p) => [$p->value => $p->label()])),
                Tables\Filters\TernaryFilter::make('published')
                    ->label('Portalda dərc')
                    ->placeholder('Hamısı')
                    ->trueLabel('Dərc olunub')
                    ->falseLabel('Qaralama')
                    ->queries(
                        true: fn (Builder $query) => $query->where('type', '!=', SupervisionEntry::TYPE_ISSUE)->whereNotNull('published_at'),
                        false: fn (Builder $query) => $query->where('type', '!=', SupervisionEntry::TYPE_ISSUE)->whereNull('published_at'),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->headerActions([
                $this->createAction(),
            ])
            ->actions([
                $this->recordResolutionAction(),
                $this->closeAction(),
                $this->createIssueAction(),
                Actions\ActionGroup::make([
                    $this->changeStatusAction(),
                    $this->publishAction(),
                    $this->unpublishAction(),
                    $this->historyAction(),
                    $this->returnForReworkAction(),
                    ChangesAndDecisionsAction::make(subject: fn (SupervisionEntry $record) => $record->isIssue() ? $record->subject() : null),
                    $this->editAction(),
                    $this->deleteAction(),
                ]),
            ]);
    }

    /** İstifadəçinin görə bilmədiyi növün sətirləri siyahıya düşmür. */
    private function restrictToVisibleTypes(Builder $query): Builder
    {
        $user = auth()->user();

        if (! $user?->can('viewAny', DiaryEntry::class)) {
            $query->where('type', SupervisionEntry::TYPE_ISSUE);
        }

        if (! $user?->can('viewAny', PunchListIssue::class)) {
            $query->where('type', '!=', SupervisionEntry::TYPE_ISSUE);
        }

        return $query;
    }

    // ─────────────── Əlavə et (növ seçimi ilə) ───────────────

    /** @return array<string, string> İstifadəçinin yarada bildiyi növlər. */
    private function creatableTypes(): array
    {
        $user = auth()->user();

        return collect(SupervisionEntry::typeOptions())
            ->filter(fn (string $label, string $type) => $type === SupervisionEntry::TYPE_ISSUE
                ? (bool) $user?->can('create', PunchListIssue::class)
                : (bool) $user?->can('create', DiaryEntry::class))
            ->all();
    }

    private function createAction(): Action
    {
        return Action::make('create')
            ->label('Əlavə et')
            ->icon('heroicon-o-plus')
            ->visible(fn () => $this->creatableTypes() !== [])
            ->modalHeading('Müəllif nəzarəti — yeni qeyd')
            ->modalSubmitActionLabel('Əlavə et')
            ->modalWidth(Width::ThreeExtraLarge)
            ->fillForm(fn (): array => [
                'type' => array_key_first($this->creatableTypes()),
                'diary' => [
                    'visited_on' => today()->toDateString(),
                    'status' => DiaryEntryStatus::New->value,
                ],
                'issue' => ['priority' => PunchIssuePriority::Normal->value],
            ])
            ->schema([
                Forms\Components\ToggleButtons::make('type')
                    ->label('Növ')
                    ->options(fn () => $this->creatableTypes())
                    ->inline()
                    ->required()
                    ->live(),
                Group::make($this->diaryFields())
                    ->statePath('diary')
                    ->columns(['default' => 1, 'sm' => 2])
                    ->visible(fn (Get $get) => in_array($get('type'), [SupervisionEntry::TYPE_VISIT, SupervisionEntry::TYPE_REPORT], true)),
                Group::make($this->issueFields())
                    ->statePath('issue')
                    ->columns(['default' => 1, 'sm' => 2])
                    ->visible(fn (Get $get) => $get('type') === SupervisionEntry::TYPE_ISSUE),
            ])
            ->action(function (array $data): void {
                $type = $data['type'] ?? null;
                abort_unless(array_key_exists((string) $type, $this->creatableTypes()), 403);

                /** @var Project $project */
                $project = $this->getOwnerRecord();

                if ($type === SupervisionEntry::TYPE_ISSUE) {
                    $issue = (array) ($data['issue'] ?? []);

                    $project->punchListIssues()->create(array_merge($issue, [
                        // Məsul şəxslə açılan irad dərhal «Təyin edilib»-dir.
                        'status' => filled($issue['responsible_user_id'] ?? null)
                            ? PunchIssueStatus::Assigned->value
                            : PunchIssueStatus::Open->value,
                    ]));
                } else {
                    $project->diaryEntries()->create(array_merge((array) ($data['diary'] ?? []), [
                        'kind' => $type,
                        // Müəllif həmişə serverdən — formada redaktə olunan sahə deyil.
                        'author_user_id' => auth()->id(),
                    ]));
                }
            })
            ->successNotificationTitle('Əlavə edildi');
    }

    // ─────────────── Formalar ───────────────

    /** Səfər / hesabatın redaktə forması (növ dəyişdirilə bilir). */
    public function diaryForm(Schema $schema): Schema
    {
        return $schema->components($this->diaryFields(withKind: true))->columns(['default' => 1, 'sm' => 2]);
    }

    /** İradın redaktə forması (status da daxil). */
    public function issueForm(Schema $schema, PunchListIssue $issue): Schema
    {
        return $schema->components($this->issueFields($issue))->columns(['default' => 1, 'sm' => 2]);
    }

    /** @return array<int, mixed> Səfər / hesabatın sahələri. */
    private function diaryFields(bool $withKind = false): array
    {
        return array_values(array_filter([
            $withKind ? Forms\Components\ToggleButtons::make('kind')
                ->label('Növ')
                ->options(DiaryEntryKind::options())
                ->inline()
                ->required()
                ->columnSpanFull() : null,
            Forms\Components\DatePicker::make('visited_on')
                ->label('Səfər / hesabat tarixi')
                ->maxDate(fn () => today()->addDay()),
            Forms\Components\Select::make('status')
                ->label('Status')
                ->options(DiaryEntryStatus::options())
                ->required()
                ->native(false)
                ->helperText('Qeydin icra vəziyyəti. Dərc olunmuş qeydin statusunu müştəri də görür.'),
            Forms\Components\Textarea::make('body')
                ->label('Qeyd')
                ->required()
                ->rows(4)
                ->maxLength(2000)
                ->helperText('Obyektdən qısa qeyd — müştəri portalda bunu görəcək.')
                ->columnSpanFull(),
            Forms\Components\FileUpload::make('photos')
                ->label('Fotolar')
                ->image()
                ->multiple()
                ->reorderable()
                ->maxFiles(10)
                ->maxSize(SafeUpload::MAX_KILOBYTES)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                ->rules([SafeUpload::image()])
                ->helperText('SVG və icra olunan fayllar qəbul edilmir.')
                // Disk AÇIQ yazılmalıdır: portal və heyət tərəfi `public`
                // diskindən oxuyur (defolt `local` müştəridə 404 verirdi).
                ->disk('public')
                ->directory('diary-photos')
                ->columnSpanFull(),
            Forms\Components\DateTimePicker::make('published_at')
                ->label('Dərc tarixi')
                ->native(false)
                ->seconds(false)
                ->helperText('Boş qalsa qeyd qaralamadır və müştəriyə görünmür.')
                ->columnSpanFull(),
        ]));
    }

    /** @return array<int, mixed> İradın sahələri (telefondan qısa forma + «Əlavə məlumat»). */
    private function issueFields(?PunchListIssue $record = null): array
    {
        return array_values(array_filter([
            Forms\Components\TextInput::make('title')
                ->label('Nə aşkar edilib?')
                ->placeholder('Məs.: Mətbəxdə kafel çatlayıb')
                ->required()
                ->maxLength(191)
                ->columnSpanFull(),
            self::photoUpload('photos', 'Fotolar')
                ->helperText('Telefondan birbaşa kamera ilə çəkin və ya qalereyadan seçin (10 fotoya qədər). Fotolar iradın içində saxlanır — başqa yerdə yenidən yükləmək lazım deyil.'),
            Forms\Components\Select::make('responsible_user_id')
                ->label('Məsul şəxs')
                ->options(fn () => $this->responsibleOptions($record))
                ->searchable()
                ->native(false)
                ->helperText('Siyahıda yalnız bu layihəni aça bilən işçilər var. Məsul şəxs bildiriş alır.'),
            // Telefonda brauzerin öz tarix seçicisi daha rahatdır.
            Forms\Components\DatePicker::make('due_date')
                ->label('Aradan qaldırılma müddəti'),
            // Yaradılışda status avtomatikdir (məsul şəxs varsa «Təyin edilib»).
            $record ? Forms\Components\Select::make('status')
                ->label('Status')
                ->options(collect(PunchIssueStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()]))
                ->required()
                ->native(false)
                ->helperText('Düzəlişin nəticəsi, bağlama və yenidən işə qaytarma sətirdəki düymələrlədir — tarixçə orada saxlanır.') : null,
            Section::make('Əlavə məlumat')
                ->collapsed()
                ->columns(['default' => 1, 'sm' => 2])
                ->columnSpanFull()
                ->schema([
                    Forms\Components\TextInput::make('room')
                        ->label('Otaq / zona')
                        ->maxLength(191),
                    Forms\Components\Select::make('priority')
                        ->label('Prioritet')
                        ->options(collect(PunchIssuePriority::cases())->mapWithKeys(fn ($p) => [$p->value => $p->label()]))
                        ->required()
                        ->native(false),
                    Forms\Components\Textarea::make('description')
                        ->label('Təsvir')
                        ->rows(3)
                        ->columnSpanFull(),
                    Forms\Components\Select::make('diary_entry_id')
                        ->label('Səfər / hesabat')
                        ->helperText('İrad hansı səfərdə aşkar edilib (istəyə görə).')
                        ->options(fn () => $this->diaryOptions())
                        ->searchable()
                        ->native(false)
                        ->columnSpanFull(),
                ]),
        ]));
    }

    // ─────────────── Ümumi sətir əməliyyatları ───────────────

    private function editAction(): Action
    {
        return Action::make('edit')
            ->label('Redaktə et')
            ->icon('heroicon-o-pencil-square')
            ->visible(fn (SupervisionEntry $record) => $this->may('update', $record))
            ->modalHeading(fn (SupervisionEntry $record) => $record->typeLabel().' — redaktə')
            ->modalSubmitActionLabel('Yadda saxla')
            ->modalWidth(Width::ThreeExtraLarge)
            ->fillForm(fn (SupervisionEntry $record): array => $record->subject()?->attributesToArray() ?? [])
            ->schema(fn (Schema $schema, SupervisionEntry $record) => $record->isIssue()
                ? $this->issueForm($schema, $record->subject())
                : $this->diaryForm($schema))
            ->action(function (SupervisionEntry $record, array $data): void {
                abort_unless($this->may('update', $record), 403);

                $record->subject()->update($data);
            })
            ->successNotificationTitle('Yadda saxlanıldı');
    }

    private function deleteAction(): Action
    {
        return Action::make('delete')
            ->label('Sil')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn (SupervisionEntry $record) => $this->may('delete', $record))
            ->requiresConfirmation()
            ->modalHeading(fn (SupervisionEntry $record) => $record->typeLabel().' silinsin?')
            ->action(function (SupervisionEntry $record): void {
                abort_unless($this->may('delete', $record), 403);

                $record->subject()->delete();
            })
            ->successNotificationTitle('Silindi');
    }

    private function may(string $ability, SupervisionEntry $record): bool
    {
        $subject = $record->subject();

        return $subject !== null && (bool) auth()->user()?->can($ability, $subject);
    }

    // ─────────────── Səfər / hesabat əməliyyatları ───────────────

    /**
     * Səfərdə aşkar edilən iradı birbaşa bu qeyddən açmaq (ssenari 3).
     *
     * Seçilən fotolar irada YOL kimi keçir — fayl kopyalanmır və yenidən
     * yüklənmir; irad eyni siyahıda görünür və səfərə bağlıdır.
     */
    private function createIssueAction(): Action
    {
        return Action::make('createIssue')
            ->label('İrad yarat')
            ->icon('heroicon-o-exclamation-triangle')
            ->color('warning')
            ->visible(fn (SupervisionEntry $record) => ! $record->isIssue()
                && auth()->user()?->can('create', PunchListIssue::class)
                && auth()->user()?->can('update', $this->getOwnerRecord()))
            ->modalHeading('Səfərdən irad yarat')
            ->modalSubmitActionLabel('İrad yarat')
            ->schema(fn (SupervisionEntry $record) => [
                Forms\Components\TextInput::make('title')
                    ->label('Nə aşkar edilib?')
                    ->required()
                    ->maxLength(191),
                Forms\Components\CheckboxList::make('photos')
                    ->label('Səfərin fotolarından')
                    ->helperText('Seçilən fotolar irada əlavə olunur — yenidən yükləmək lazım deyil.')
                    ->options(fn () => collect($record->subject()->photoPaths())
                        ->mapWithKeys(fn (string $path, int $index) => [$path => new HtmlString(
                            '<img src="'.e(Storage::disk('public')->url($path)).'" alt="Foto '.($index + 1).'" style="height:64px;width:64px;object-fit:cover;border-radius:6px">'
                        )])
                        ->all())
                    ->allowHtml()
                    // Yalnız bu qeydin öz fotoları (yad yol → validasiya xətası).
                    ->in(fn () => $record->subject()->photoPaths())
                    ->columns(4)
                    ->visible(fn () => $record->subject()->photoPaths() !== []),
                Forms\Components\Select::make('responsible_user_id')
                    ->label('Məsul şəxs')
                    ->options(fn () => $this->responsibleOptions(null))
                    ->searchable()
                    ->native(false),
                Forms\Components\DatePicker::make('due_date')
                    ->label('Aradan qaldırılma müddəti'),
            ])
            ->action(function (SupervisionEntry $record, array $data): void {
                /** @var DiaryEntry $entry */
                $entry = $record->subject();

                // Yalnız bu qeydin öz fotoları — brauzerdən gələn yad yol qəbul edilmir.
                $photos = array_values(array_intersect($entry->photoPaths(), (array) ($data['photos'] ?? [])));

                $this->getOwnerRecord()->punchListIssues()->create([
                    'diary_entry_id' => $entry->getKey(),
                    'title' => $data['title'],
                    'photos' => $photos,
                    'responsible_user_id' => $data['responsible_user_id'] ?? null,
                    'due_date' => $data['due_date'] ?? null,
                    'status' => filled($data['responsible_user_id'] ?? null)
                        ? PunchIssueStatus::Assigned->value
                        : PunchIssueStatus::Open->value,
                ]);
            })
            ->successNotificationTitle('İrad yaradıldı — siyahıda «İrad» kimi görünür');
    }

    /** Statusu tam formanı açmadan dəyişmək — obyektdə tez-tez yenilənir. */
    private function changeStatusAction(): Action
    {
        return Action::make('changeStatus')
            ->label('Statusu dəyiş')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn (SupervisionEntry $record) => ! $record->isIssue() && $this->may('update', $record))
            ->modalHeading('Qeydin statusunu dəyiş')
            ->modalSubmitActionLabel('Yadda saxla')
            ->fillForm(fn (SupervisionEntry $record) => ['status' => $record->status])
            ->schema([
                Forms\Components\Select::make('status')
                    ->label('Status')
                    ->options(DiaryEntryStatus::options())
                    ->required()
                    ->native(false),
            ])
            ->action(function (SupervisionEntry $record, array $data): void {
                abort_unless($this->may('update', $record), 403);

                $record->subject()->update(['status' => $data['status']]);
            })
            ->successNotificationTitle('Status yeniləndi');
    }

    /** Dərc müştəriyə yazmaqdır: yalnız redaktə hüququ olan qaralamanı portala çıxarır. */
    private function publishAction(): Action
    {
        return Action::make('publish')
            ->label('Dərc et')
            ->icon('heroicon-o-paper-airplane')
            ->color('info')
            ->visible(fn (SupervisionEntry $record) => ! $record->isIssue()
                && $record->published_at === null
                && $this->may('update', $record))
            ->requiresConfirmation()
            ->modalHeading('Qeydi müştəriyə dərc et')
            ->modalDescription('Qeyd və fotolar müştəri portalında görünəcək.')
            ->action(function (SupervisionEntry $record): void {
                abort_unless($this->may('update', $record), 403);

                $record->subject()->update(['published_at' => now()]);
            });
    }

    private function unpublishAction(): Action
    {
        return Action::make('unpublish')
            ->label('Dərcdən çıxar')
            ->icon('heroicon-o-eye-slash')
            ->color('gray')
            ->visible(fn (SupervisionEntry $record) => ! $record->isIssue()
                && $record->published_at !== null
                && $this->may('update', $record))
            ->requiresConfirmation()
            ->action(function (SupervisionEntry $record): void {
                abort_unless($this->may('update', $record), 403);

                $record->subject()->update(['published_at' => null]);
            });
    }

    // ─────────────── İrad əməliyyatları ───────────────

    /** Məsul şəxs (və ya redaktə hüququ olan) düzəlişin nəticəsini yazır. */
    private function recordResolutionAction(): Action
    {
        return Action::make('recordResolution')
            ->label('Nəticəni qeyd et')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->button()
            ->visible(fn (SupervisionEntry $record) => $record->isIssue()
                && ! in_array($record->subject()?->status, PunchListIssue::RESOLVED_STATUSES, true)
                && $this->may('update', $record))
            ->modalHeading(fn (SupervisionEntry $record) => 'Düzəlişin nəticəsi — '.$record->title)
            ->modalDescription('Nə edildiyini yazın və mümkünsə düzəlişdən sonrakı fotonu əlavə edin. İrad «Həll edilib» olur və yoxlamaya keçir.')
            ->modalSubmitActionLabel('Yadda saxla')
            ->schema([
                Forms\Components\Textarea::make('resolution_note')
                    ->label('Nə edildi?')
                    ->required()
                    ->rows(3)
                    ->maxLength(2000),
                self::photoUpload('resolved_photos', 'Düzəlişdən sonra foto'),
            ])
            ->action(function (SupervisionEntry $record, array $data): void {
                abort_unless($this->may('update', $record), 403);

                $record->subject()->recordResolution(
                    auth()->user(),
                    $data['resolution_note'],
                    (array) ($data['resolved_photos'] ?? []),
                );
            })
            ->successNotificationTitle('Nəticə qeyd edildi — irad yoxlamaya keçdi');
    }

    /** Yoxlayan düzəlişi qəbul edir. */
    private function closeAction(): Action
    {
        return Action::make('closeIssue')
            ->label('Bağla')
            ->icon('heroicon-o-lock-closed')
            ->color('primary')
            ->button()
            ->visible(fn (SupervisionEntry $record) => $record->isIssue()
                && in_array($record->subject()?->status, PunchListIssue::REVIEWABLE_STATUSES, true)
                && $this->may('update', $record))
            ->modalHeading(fn (SupervisionEntry $record) => 'İradı bağla — '.$record->title)
            ->modalDescription(fn (SupervisionEntry $record) => filled($record->subject()?->resolution_note)
                ? 'Məsul şəxsin qeydi: «'.str($record->subject()->resolution_note)->limit(300).'»'
                : 'Düzəliş yoxlanılıb və qəbul edilir.')
            ->modalSubmitActionLabel('Bağla')
            ->schema([
                Forms\Components\Textarea::make('comment')
                    ->label('Şərh (istəyə görə)')
                    ->rows(2)
                    ->maxLength(2000),
            ])
            ->action(fn (SupervisionEntry $record, array $data, Action $action) => $this->runTransition(
                $action,
                $record,
                fn (PunchListIssue $issue) => $issue->close(auth()->user(), $data['comment'] ?? null),
            ))
            ->successNotificationTitle('İrad bağlandı');
    }

    /** Yoxlayan düzəlişi qəbul etmir — səbəb müzakirəyə düşür. */
    private function returnForReworkAction(): Action
    {
        return Action::make('returnForRework')
            ->label('Yenidən işə qaytar')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->visible(fn (SupervisionEntry $record) => $record->isIssue()
                && in_array($record->subject()?->status, [...PunchListIssue::REVIEWABLE_STATUSES, PunchIssueStatus::Closed], true)
                && $this->may('update', $record))
            ->modalHeading(fn (SupervisionEntry $record) => 'Yenidən işə qaytar — '.$record->title)
            ->modalSubmitActionLabel('Qaytar')
            ->schema([
                Forms\Components\Textarea::make('reason')
                    ->label('Nə düzəldilməyib?')
                    ->required()
                    ->rows(3)
                    ->maxLength(2000),
            ])
            ->action(fn (SupervisionEntry $record, array $data, Action $action) => $this->runTransition(
                $action,
                $record,
                fn (PunchListIssue $issue) => $issue->returnForRework(auth()->user(), $data['reason']),
            ))
            ->successNotificationTitle('İrad yenidən işə qaytarıldı');
    }

    /**
     * Müzakirə və tarixçə: fotolar, düzəlişin nəticəsi, bütün dəyişikliklər və
     * şərhlər. Şərh yazmaq redaktə hüququ tələb edir.
     */
    private function historyAction(): Action
    {
        return Action::make('history')
            ->label('Müzakirə və tarixçə')
            ->icon('heroicon-o-chat-bubble-left-right')
            ->color('gray')
            ->visible(fn (SupervisionEntry $record) => $record->isIssue() && $this->may('view', $record))
            ->slideOver()
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(fn (SupervisionEntry $record) => $record->title)
            ->modalContent(fn (SupervisionEntry $record) => view('filament.supervision.punch-issue-history', [
                'issue' => $record->subject()->loadMissing(['responsible', 'createdBy', 'resolvedBy', 'closedBy', 'diaryEntry']),
                'timeline' => app(PunchIssueTimeline::class)->for($record->subject()),
            ]))
            ->schema(fn (SupervisionEntry $record) => $this->may('update', $record)
                ? [
                    Forms\Components\Textarea::make('comment')
                        ->label('Şərh yaz')
                        ->helperText('Daxili müzakirə — müştəriyə göstərilmir.')
                        ->required()
                        ->rows(2)
                        ->maxLength(2000),
                ]
                : [])
            ->modalSubmitActionLabel('Şərhi göndər')
            // `$action` burada pəncərənin «göndər» düyməsidir (Filament onu ötürür).
            ->modalSubmitAction(fn (SupervisionEntry $record, Action $action) => $this->may('update', $record) ? $action : false)
            ->modalCancelActionLabel('Bağla')
            ->action(function (SupervisionEntry $record, array $data): void {
                abort_unless($this->may('update', $record), 403);

                $record->subject()->addComment(auth()->user(), $data['comment']);
            })
            ->successNotificationTitle('Şərh əlavə edildi');
    }

    /** Keçid qadağandırsa (başqası eyni anda dəyişib) 500 əvəzinə səbəb göstərilir. */
    private function runTransition(Action $action, SupervisionEntry $record, callable $callback): void
    {
        abort_unless($this->may('update', $record), 403);

        try {
            $callback($record->subject());
        } catch (RuntimeException|InvalidArgumentException $e) {
            Notification::make()->danger()->title('Status dəyişdirilmədi')->body($e->getMessage())->send();

            $action->halt();
        }
    }

    /** Telefon kamerası və ya qalereya: şəkillər yüklənmədən əvvəl kiçildilir. */
    public static function photoUpload(string $name, string $label): Forms\Components\FileUpload
    {
        return Forms\Components\FileUpload::make($name)
            ->label($label)
            ->image()
            ->multiple()
            ->reorderable()
            ->appendFiles()
            ->maxFiles(10)
            ->maxSize(SafeUpload::MAX_KILOBYTES)
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
            ->rules([SafeUpload::image()])
            // Telefon fotosu 4–12 MB olur; obyektdə mobil internetlə yükləmə
            // uzun çəkməsin deyə brauzer onu 1920 px-ə qədər kiçildir.
            ->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth('1920')
            ->automaticallyResizeImagesToHeight('1920')
            ->automaticallyUpscaleImagesWhenResizing(false)
            ->panelLayout('grid')
            ->openable()
            ->downloadable()
            // Disk AÇIQ yazılmalıdır: yükləyən və oxuyan eyni diski göstərməlidir.
            ->disk('public')
            ->directory('punchlist')
            ->columnSpanFull();
    }

    /**
     * Məsul şəxs seçimləri: layihəyə girişi olan işçilər (`assignableUsers`).
     * Girişi OLMAYAN birinə artıq təyin edilmiş iradın adı siyahıdan itməsin —
     * xəbərdarlıqla saxlanılır.
     *
     * @return array<int, string>
     */
    private function responsibleOptions(?PunchListIssue $record): array
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();

        $options = PunchListIssue::assignableUsers($project)->pluck('name', 'id')->all();

        $currentId = $record?->responsible_user_id;

        if ($currentId && ! array_key_exists($currentId, $options)) {
            $current = User::query()->find($currentId);

            if ($current) {
                $options[$current->id] = $current->name.' (layihəyə girişi yoxdur)';
            }
        }

        return $options;
    }

    /** @return array<int, string> Layihənin səfər / hesabat qeydləri. */
    private function diaryOptions(): array
    {
        return DiaryEntry::query()
            ->where('project_id', $this->getOwnerRecord()->getKey())
            ->latest('id')
            ->limit(100)
            ->get()
            ->mapWithKeys(fn (DiaryEntry $entry) => [
                $entry->id => $entry->kind->label().' · '
                    .($entry->visited_on ?? $entry->created_at)?->format('d.m.Y').' — '
                    .str($entry->body)->limit(60),
            ])
            ->all();
    }
}
