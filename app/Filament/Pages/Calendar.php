<?php

namespace App\Filament\Pages;

use App\Enums\AccessLevel;
use App\Enums\Domain;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\User;
use App\Support\AccessMatrix;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Unified calendar (TZ §8.7): meetings, stage plan-ends, task deadlines, payment
 * and invoice due dates. Events are fetched from route('calendar.events'),
 * already scoped to the user's accessible projects.
 *
 * Görüşlər YALNIZ təqvimdə idarə olunur (sahibkar, 2026-10-22 — ayrıca
 * «Görüşlər» modulu silindi): «Görüş əlavə et» düyməsi və ya boş günə klik
 * yaratma modalını açır, görüşə klik isə redaktə/silmə modalını. Forma, sorğu
 * və iştirakçı qaydaları əvvəl `MeetingResource`-da idi — indi buradadır.
 * Bir görüşə birbaşa keçid: `Calendar::meetingUrl()` (`?action=editMeeting`).
 * Tapşırıq, mərhələ və ödəniş hadisələri öz səhifələrinə aparır.
 */
class Calendar extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|\UnitEnum|null $navigationGroup = 'Layihələr';

    protected static ?int $navigationSort = 15;

    protected static ?string $navigationLabel = 'Təqvim';

    protected static ?string $title = 'Təqvim';

    protected string $view = 'filament.pages.calendar';

    /**
     * Məzmun aşağı qatda (CalendarController) onsuz da kəsilir, amma TZ §5.20-ə
     * görə icazə UI gizlətməsi ilə deyil, serverdə tətbiq olunur — səhifə qatı da
     * bağlanmalıdır, əks halda bütün domenləri boş olan rol ekranı 200 ilə açır.
     *
     * Domen Mərhələ/Tapşırıq, səviyyə Baxış: təqvimin onurğası mərhələ plan
     * tarixləri və tapşırıq son tarixləridir. Standart altı rolun hamısında bu
     * domen ən azı Baxış səviyyəsindədir (mühasib = Baxış), ona görə heç kim
     * mövcud girişini itirmir; pul sətirləri isə kontrollerdə ayrıca
     * Ödənişlər = Baxış şərti ilə süzülür.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && AccessMatrix::allows($user, Domain::StagesTasks, AccessLevel::View);
    }

    /** Görüşün redaktə modalını açan keçid (bildirişlər, dashboard, təqvim feed-i). */
    public static function meetingUrl(Meeting|int $meeting, ?string $panel = null): string
    {
        return static::getUrl([
            'action' => 'editMeeting',
            'actionArguments' => ['meeting' => $meeting instanceof Meeting ? $meeting->getKey() : $meeting],
        ], panel: $panel);
    }

    public function canCreateMeetings(): bool
    {
        return auth()->user()?->can('create', Meeting::class) ?? false;
    }

    protected function getHeaderActions(): array
    {
        return [$this->createMeetingAction()];
    }

    /**
     * Yeni görüş. Boş günə klikləyəndə JS `{date: 'Y-m-d'}` ötürür və başlama
     * vaxtı həmin günün 10:00-ı ilə doldurulur.
     */
    public function createMeetingAction(): Action
    {
        return Action::make('createMeeting')
            ->label('Görüş əlavə et')
            ->icon('heroicon-o-plus')
            ->visible(fn () => $this->canCreateMeetings())
            ->authorize(fn () => $this->canCreateMeetings())
            ->modalHeading('Yeni görüş')
            ->modalWidth(Width::FourExtraLarge)
            ->schema(fn (Schema $schema) => static::meetingForm($schema))
            ->fillForm(fn (array $arguments): array => [
                'starts_at' => $this->dayStart($arguments['date'] ?? null),
            ])
            ->action(function (array $data): void {
                abort_unless($this->canCreateMeetings(), 403);

                Meeting::create($data);

                Notification::make()->success()->title('Görüş təqvimə əlavə edildi')->send();
                $this->dispatch('calendar-refresh');
            });
    }

    /**
     * Mövcud görüşü redaktə və ya silmək. Görüş `meetingQuery()` ilə tapılır —
     * «yalnız öz layihələri» rolu yad layihənin görüşünü id ilə aça bilməz
     * (404); dəyişmək/silmək policy ilə ayrıca yoxlanılır.
     */
    public function editMeetingAction(): Action
    {
        return Action::make('editMeeting')
            ->modalHeading('Görüşü redaktə et')
            ->modalWidth(Width::FourExtraLarge)
            ->schema(fn (Schema $schema) => static::meetingForm($schema))
            ->fillForm(fn (array $arguments): array => $this->meeting($arguments)->attributesToArray())
            ->disabledForm(fn (array $arguments): bool => ! $this->may('update', $arguments))
            ->modalSubmitActionLabel('Yadda saxla')
            ->modalSubmitAction(fn (Action $action, array $arguments) => $this->may('update', $arguments) ? $action : false)
            ->extraModalFooterActions(fn (Action $action, array $arguments): array => $this->may('delete', $arguments)
                ? [$action->makeModalSubmitAction('delete', arguments: ['delete' => true])
                    ->label('Sil')
                    ->color('danger')]
                : [])
            ->action(function (array $data, array $arguments): void {
                $meeting = $this->meeting($arguments);

                if ($arguments['delete'] ?? false) {
                    abort_unless($this->may('delete', $arguments), 403);
                    $meeting->delete();
                    Notification::make()->success()->title('Görüş silindi')->send();
                } else {
                    abort_unless($this->may('update', $arguments), 403);
                    $meeting->update($data);
                    Notification::make()->success()->title('Görüş yeniləndi')->send();
                }

                $this->dispatch('calendar-refresh');
            });
    }

    /** Görüş forması — köhnə «Görüşlər» modulunun bütün sahələri. */
    public static function meetingForm(Schema $form): Schema
    {
        return $form->schema([
            Section::make('Görüş məlumatları')->columns(2)->schema([
                Forms\Components\Select::make('project_id')
                    ->label('Layihə')
                    ->options(fn () => static::scopedProjectQuery()->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->required()
                    ->native(false),
                Forms\Components\TextInput::make('title')
                    ->label('Başlıq')
                    ->required()
                    ->maxLength(191),
                Forms\Components\DateTimePicker::make('starts_at')
                    ->label('Başlama vaxtı')
                    ->required()
                    ->seconds(false)
                    ->native(false),
                Forms\Components\DateTimePicker::make('ends_at')
                    ->label('Bitmə vaxtı')
                    // Bitmə başlanğıcdan əvvəl olanda görüş təqvimə mənfi
                    // uzunluqlu hadisə kimi düşürdü.
                    ->after('starts_at')
                    ->seconds(false)
                    ->native(false),
                Forms\Components\TextInput::make('location')
                    ->label('Yer')
                    ->maxLength(191),
                Forms\Components\TextInput::make('online_link')
                    ->label('Onlayn keçid')
                    ->url()
                    ->maxLength(191),
            ]),

            Section::make('İştirakçılar və protokol')->columns(2)->schema([
                Forms\Components\Select::make('participants')
                    ->label('İştirakçılar')
                    ->multiple()
                    // Ad yox, `users.id` saxlanılır: işçinin adı dəyişəndə köhnə
                    // görüşün iştirakçısı itmir.
                    ->options(fn () => static::participantOptions())
                    // `options()` closure ilə verildiyi üçün Filament avtomatik
                    // `in` qaydası ƏLAVƏ ETMİR — əl ilə qurulmuş Livewire yükü
                    // BAŞQA STUDİYANIN `users.id`-sini iştirakçı massivinə yazdıra
                    // bilərdi. Qayda hər elementə serverdə AÇIQ verilir.
                    ->nestedRecursiveRules([fn () => Rule::in(array_keys(static::participantOptions()))])
                    ->searchable()
                    ->native(false)
                    ->columnSpanFull(),
                Forms\Components\TextInput::make('recording_link')
                    ->label('Protokol / yazı keçidi')
                    ->url()
                    ->maxLength(191)
                    ->helperText('Görüşün protokolu və ya video yazısına keçid.')
                    ->columnSpanFull(),
            ]),

            Section::make()->schema([
                Forms\Components\Textarea::make('notes')
                    ->label('Qeydlər')
                    ->rows(3)
                    ->autosize(),
            ]),
        ]);
    }

    /**
     * İstifadəçinin görə bildiyi görüşlər: «yalnız öz layihələri» rolu üçün
     * meneceri və ya üzvü olduğu layihələrin görüşləri.
     *
     * @return Builder<Meeting>
     */
    public static function meetingQuery(): Builder
    {
        $query = Meeting::query();
        $user = auth()->user();

        if ($user && AccessMatrix::requiresOwnProject($user)) {
            $query->whereHas('project', fn (Builder $project) => $project
                ->where('manager_user_id', $user->id)
                ->orWhereHas('members', fn (Builder $member) => $member->whereKey($user->id)));
        }

        return $query;
    }

    /**
     * İştirakçı ola biləcək işçilər — həm seçim siyahısı, həm də validasiya
     * mənbəyi (ikisi BİR yerdən oxunur). `User` qlobal studiya scope-u ilə
     * onsuz da məhdudlaşır; burada yalnız aktivlik və sıra.
     *
     * @return array<int, string>
     */
    protected static function participantOptions(): array
    {
        return User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Cari istifadəçinin görə bildiyi layihələr — forma dropdown-u və (Filament
     * Select seçilmiş dəyəri `options()`-a görə yoxladığı üçün) serverdə
     * validasiya. «Yalnız öz layihələri» rolu yad layihəyə görüş yarada bilmir.
     */
    protected static function scopedProjectQuery(): Builder
    {
        $query = Project::query();
        $user = auth()->user();

        if ($user && AccessMatrix::requiresOwnProject($user)) {
            // Qruplaşdırma vacibdir: `orWhere` başqa şərtlərlə (soft delete və s.)
            // qarışmasın.
            $query->where(fn (Builder $project) => $project
                ->where('manager_user_id', $user->id)
                ->orWhereHas('members', fn (Builder $member) => $member->whereKey($user->id)));
        }

        return $query;
    }

    private function may(string $ability, array $arguments): bool
    {
        return auth()->user()?->can($ability, $this->meeting($arguments)) ?? false;
    }

    private function meeting(array $arguments): Meeting
    {
        return static::meetingQuery()->findOrFail((int) ($arguments['meeting'] ?? 0));
    }

    private function dayStart(?string $date): ?string
    {
        if (blank($date)) {
            return null;
        }

        try {
            return Carbon::parse($date)->setTime(10, 0)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
