<x-filament-panels::page>
    @php
        $attention = $this->attention();
        $attentionUrl = $this->attentionPageUrl();

        $showsProjects = $this->showsProjects();
        $projects = $this->activeProjects();
        $thumbs = $this->projectThumbnails($projects);

        $showsTasks = $this->showsTasks();
        $showsMeetings = $this->showsMeetings();
        $tasks = $this->todayTasks();
        $meetings = $this->todayMeetings();
        $participants = $this->meetingParticipants($meetings);
        $nextMeeting = $this->nextMeeting();
        $showsToday = $showsTasks || $showsMeetings;

        $financeTiles = $this->financeTiles();

        $createProjectUrl = $this->createProjectUrl();
        $createTaskUrl = $this->createTaskUrl();

        $card = 'rounded-2xl bg-white shadow-[0_1px_2px_rgba(16,24,40,0.04)] ring-1 ring-gray-950/[0.06] dark:bg-gray-900 dark:ring-white/10';
        $avatar = 'inline-flex shrink-0 items-center justify-center rounded-full bg-gray-100 font-semibold text-gray-700 ring-1 ring-gray-950/[0.06] dark:bg-white/10 dark:text-gray-200 dark:ring-white/10';
    @endphp

    <div class="archi-dashboard space-y-5">

        {{-- ── Salamlama + əsas əməliyyatlar ─────────────────────────────── --}}
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $this->todayLabel() }}</p>
                <h1 class="mt-1 text-3xl font-extrabold tracking-tight text-gray-950 sm:text-4xl dark:text-white">
                    Salam, {{ $this->greetingName() }}!
                </h1>
                <p class="mt-1 text-base text-gray-500 sm:text-lg dark:text-gray-400">Bu gün büroda nə baş verir?</p>
            </div>

            @if ($createProjectUrl || $createTaskUrl)
                <div class="flex shrink-0 flex-wrap gap-3">
                    @if ($createProjectUrl)
                        <a href="{{ $createProjectUrl }}" wire:navigate data-action="create-project"
                           class="inline-flex items-center gap-2 rounded-xl bg-gray-950 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-gray-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-950 dark:bg-white dark:text-gray-950 dark:hover:bg-gray-200 dark:focus-visible:outline-white">
                            <x-filament::icon icon="heroicon-m-plus" class="h-5 w-5" />
                            Layihə
                        </a>
                    @endif
                    @if ($createTaskUrl)
                        <a href="{{ $createTaskUrl }}" wire:navigate data-action="create-task"
                           class="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-semibold text-gray-950 ring-2 ring-inset ring-gray-950 transition hover:bg-gray-50 dark:bg-transparent dark:text-white dark:ring-white/70 dark:hover:bg-white/5">
                            <x-filament::icon icon="heroicon-m-plus" class="h-5 w-5" />
                            Tapşırıq
                        </a>
                    @endif
                </div>
            @endif
        </header>

        {{-- ── Diqqət tələb edir ─────────────────────────────────────────── --}}
        <section class="{{ $card }} p-4 sm:p-5" aria-labelledby="dash-attention">
            <div class="mb-3 flex items-center justify-between gap-3 px-1">
                <h2 id="dash-attention" class="flex items-center gap-2.5 text-lg font-bold text-gray-950 dark:text-white">
                    Diqqət tələb edir
                    @if ($attention['count'] > 0)
                        <span data-attention-count class="inline-flex min-w-6 items-center justify-center rounded-md bg-red-600 px-1.5 py-0.5 text-xs font-bold text-white">{{ $attention['count'] }}</span>
                    @endif
                </h2>
                @if ($attentionUrl && $attention['count'] > count($attention['items']))
                    <a href="{{ $attentionUrl }}" wire:navigate class="inline-flex items-center gap-1 text-sm font-semibold text-gray-600 hover:text-gray-950 dark:text-gray-300 dark:hover:text-white">
                        Hamısına bax <x-filament::icon icon="heroicon-m-arrow-right" class="h-4 w-4" />
                    </a>
                @endif
            </div>

            @if ($attention['items'] === [])
                <div class="flex items-center gap-3 rounded-xl border border-dashed border-gray-200 px-4 py-5 text-sm text-gray-500 dark:border-white/10 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-check-circle" class="h-6 w-6 text-emerald-500" />
                    Hazırda diqqət tələb edən iş yoxdur.
                </div>
            @else
                <ul class="space-y-2">
                    @foreach ($attention['items'] as $row)
                        <li>
                            <a @if ($row['url']) href="{{ $row['url'] }}" @endif
                               class="group flex items-center gap-3 rounded-xl border border-gray-100 bg-white px-3 py-3 transition hover:border-gray-200 hover:bg-gray-50/70 sm:gap-4 sm:px-4 dark:border-white/10 dark:bg-white/[0.02] dark:hover:bg-white/5">
                                @if ($row['tone'] === 'danger')
                                    <x-filament::icon icon="heroicon-s-exclamation-circle" class="h-8 w-8 shrink-0 text-red-600 dark:text-red-500" />
                                @else
                                    <x-filament::icon icon="heroicon-s-clock" class="h-8 w-8 shrink-0 text-amber-500" />
                                @endif

                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-2 text-[15px] sm:line-clamp-1 font-semibold text-gray-950 dark:text-white">
                                        @if ($row['project'])
                                            <span>{{ $row['project'] }}</span>
                                            <span class="mx-1.5 text-gray-400">·</span>
                                        @endif
                                        <span>{{ $row['title'] }}</span>
                                    </p>
                                    <p class="mt-0.5 line-clamp-2 text-sm text-gray-500 dark:text-gray-400">{{ $row['description'] }}</p>
                                </div>

                                {{-- Keçidi olmayan sətirdə (hüquq yoxdur) düymə və ox yalan vəd olardı. --}}
                                @if ($row['url'])
                                    <span data-attention-action class="hidden shrink-0 rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-gray-900 ring-1 ring-gray-950/10 transition group-hover:ring-gray-950/20 sm:inline-flex dark:bg-white/5 dark:text-white dark:ring-white/15">
                                        {{ $row['action'] }}
                                    </span>
                                    <x-filament::icon icon="heroicon-m-chevron-right" class="h-5 w-5 shrink-0 text-gray-400 group-hover:text-gray-700 dark:group-hover:text-gray-200" />
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- ── Aktiv layihələr + Bu gün ──────────────────────────────────── --}}
        @if ($showsProjects || $showsToday)
            <div @class(['grid grid-cols-1 gap-5', 'lg:grid-cols-3' => $showsProjects && $showsToday])>

                @if ($showsProjects)
                    <section @class([$card, 'p-4 sm:p-5', 'lg:col-span-2' => $showsToday]) aria-labelledby="dash-projects">
                        <div class="mb-3 flex items-center justify-between gap-3 px-1">
                            <h2 id="dash-projects" class="text-lg font-bold text-gray-950 dark:text-white">Aktiv layihələr</h2>
                            <a href="{{ \App\Filament\Resources\ProjectResource::getUrl() }}" wire:navigate
                               class="inline-flex items-center gap-1 text-sm font-semibold text-gray-700 hover:text-gray-950 dark:text-gray-300 dark:hover:text-white">
                                Hamısına bax <x-filament::icon icon="heroicon-m-arrow-right" class="h-4 w-4" />
                            </a>
                        </div>

                        <div class="overflow-hidden rounded-xl border border-gray-100 dark:border-white/10">
                            <div class="hidden grid-cols-[minmax(0,2.4fr)_minmax(0,1.2fr)_minmax(0,1.1fr)_minmax(0,0.8fr)_1.25rem] gap-4 border-b border-gray-100 bg-gray-50/60 px-4 py-2.5 text-xs font-medium text-gray-500 md:grid dark:border-white/10 dark:bg-white/[0.03] dark:text-gray-400">
                                <span>Layihə</span><span>Mərhələ</span><span>Məsul</span><span>Son tarix</span><span></span>
                            </div>

                            <div class="divide-y divide-gray-100 dark:divide-white/10">
                                @forelse ($projects as $project)
                                    @php
                                        $stage = $this->currentStage($project);
                                        $projectUrl = $this->projectUrl($project);
                                        $deadline = $this->deadlineInfo($project->deadline);
                                        $deadlineClasses = match ($deadline['tone']) {
                                            'danger' => 'font-semibold text-red-600 dark:text-red-400',
                                            'warning' => 'font-semibold text-amber-600 dark:text-amber-400',
                                            'muted' => 'text-gray-400',
                                            default => 'text-gray-700 dark:text-gray-300',
                                        };
                                    @endphp
                                    <a @if ($projectUrl) href="{{ $projectUrl }}" wire:navigate @endif
                                       data-project-row="{{ $project->id }}"
                                       data-deadline-tone="{{ $deadline['tone'] }}"
                                       @class(['group grid grid-cols-[minmax(0,1fr)_auto_1.25rem] items-center gap-3 px-3 py-3 transition sm:px-4 md:grid-cols-[minmax(0,2.4fr)_minmax(0,1.2fr)_minmax(0,1.1fr)_minmax(0,0.8fr)_1.25rem] md:gap-4', 'hover:bg-gray-50/70 dark:hover:bg-white/5' => $projectUrl])>
                                        <div class="flex min-w-0 items-center gap-3">
                                            @if (isset($thumbs[$project->id]))
                                                <img src="{{ $thumbs[$project->id] }}" alt="" loading="lazy"
                                                     class="h-12 w-16 shrink-0 rounded-lg bg-gray-100 object-cover ring-1 ring-gray-950/5 dark:bg-white/10">
                                            @else
                                                <span class="flex h-12 w-16 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-400 ring-1 ring-gray-950/5 dark:bg-white/10 dark:text-gray-500">
                                                    <x-filament::icon icon="heroicon-o-building-office-2" class="h-6 w-6" />
                                                </span>
                                            @endif
                                            <div class="min-w-0">
                                                <p class="truncate text-[15px] font-semibold text-gray-950 dark:text-white">{{ $project->name }}</p>
                                                <p class="truncate text-[13px] text-gray-500 dark:text-gray-400">{{ $this->projectStatusLine($project) }}</p>
                                                @if ($stage)
                                                    <span class="mt-1 inline-flex max-w-full truncate rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset md:hidden {{ $this->stagePillClasses($project, $stage) }}">{{ $stage->name }}</span>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="hidden min-w-0 md:block">
                                            @if ($stage)
                                                <span class="inline-flex max-w-full truncate rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset {{ $this->stagePillClasses($project, $stage) }}">{{ $stage->name }}</span>
                                            @else
                                                <span class="text-sm text-gray-400">—</span>
                                            @endif
                                        </div>

                                        <div class="hidden min-w-0 items-center gap-2 md:flex">
                                            @if ($project->manager)
                                                <span class="{{ $avatar }} h-8 w-8 text-[11px]">{{ $this->initials($project->manager->name) }}</span>
                                                <span class="truncate text-sm text-gray-700 dark:text-gray-300">{{ \Illuminate\Support\Str::before($project->manager->name.' ', ' ') }}</span>
                                            @else
                                                <span class="text-sm text-gray-400">—</span>
                                            @endif
                                        </div>

                                        <span class="text-right text-sm md:text-left {{ $deadlineClasses }}">{{ $deadline['label'] }}</span>

                                        @if ($projectUrl)
                                            <x-filament::icon icon="heroicon-m-chevron-right" class="h-5 w-5 text-gray-400 group-hover:text-gray-700 dark:group-hover:text-gray-200" />
                                        @else
                                            <span></span>
                                        @endif
                                    </a>
                                @empty
                                    <p class="px-4 py-10 text-center text-sm text-gray-400">Aktiv layihə yoxdur.</p>
                                @endforelse
                            </div>
                        </div>
                    </section>
                @endif

                @if ($showsToday)
                    <section class="{{ $card }} flex flex-col p-4 sm:p-5" aria-labelledby="dash-today"
                             x-data="{ tab: @js($showsTasks ? 'tasks' : 'meetings') }">
                        <div class="mb-3 flex items-end justify-between gap-3 px-1">
                            <h2 id="dash-today" class="pb-2 text-lg font-bold text-gray-950 dark:text-white">Bu gün</h2>
                            <div class="flex gap-1" role="tablist">
                                @if ($showsTasks)
                                    <button type="button" role="tab" x-on:click="tab = 'tasks'"
                                            x-bind:aria-selected="tab === 'tasks'"
                                            x-bind:class="tab === 'tasks' ? 'border-gray-950 text-gray-950 dark:border-white dark:text-white' : 'border-transparent text-gray-500 hover:text-gray-800 dark:text-gray-400'"
                                            class="border-b-2 px-3 pb-2 text-sm font-semibold transition">
                                        Tapşırıqlar
                                    </button>
                                @endif
                                @if ($showsMeetings)
                                    <button type="button" role="tab" x-on:click="tab = 'meetings'"
                                            x-bind:aria-selected="tab === 'meetings'"
                                            x-bind:class="tab === 'meetings' ? 'border-gray-950 text-gray-950 dark:border-white dark:text-white' : 'border-transparent text-gray-500 hover:text-gray-800 dark:text-gray-400'"
                                            class="border-b-2 px-3 pb-2 text-sm font-semibold transition">
                                        Görüşlər
                                    </button>
                                @endif
                            </div>
                        </div>

                        <div class="flex-1">
                            @if ($showsTasks)
                                <div x-show="tab === 'tasks'" role="tabpanel" data-tab="tasks"
                                     class="divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-100 dark:divide-white/10 dark:border-white/10">
                                    @forelse ($tasks as $task)
                                        @php $late = $task->deadline->lt(today()); @endphp
                                        <div wire:key="dash-task-{{ $task->id }}" class="flex items-center gap-3 px-3 py-3 sm:px-4">
                                            @if ($this->canComplete($task))
                                                <button type="button" wire:click="completeTask({{ $task->id }})" wire:loading.attr="disabled"
                                                        title="Tamamlandı kimi işarələ" aria-label="Tapşırığı tamamla"
                                                        class="group/tick flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-2 border-gray-300 transition hover:border-emerald-500 hover:bg-emerald-50 dark:border-gray-600 dark:hover:bg-emerald-500/10">
                                                    <x-filament::icon icon="heroicon-m-check" class="h-3.5 w-3.5 text-emerald-600 opacity-0 transition group-hover/tick:opacity-100" />
                                                </button>
                                            @else
                                                <span class="h-6 w-6 shrink-0 rounded-full border-2 border-dashed border-gray-200 dark:border-gray-700" title="Bu tapşırığı dəyişmək hüququnuz yoxdur"></span>
                                            @endif

                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-[15px] font-semibold text-gray-950 dark:text-white">{{ $task->title }}</p>
                                                <p @class(['truncate text-[13px]', 'font-medium text-red-600 dark:text-red-400' => $late, 'text-gray-500 dark:text-gray-400' => ! $late])>{{ collect([
                                                    $late ? 'Gecikib · '.$this->shortDate($task->deadline) : 'Bu gün',
                                                    $task->project?->name,
                                                ])->filter()->implode(' · ') }}</p>
                                            </div>

                                            @if ($task->assignee)
                                                <span class="hidden items-center gap-2 sm:flex">
                                                    <span class="{{ $avatar }} h-7 w-7 text-[10px]">{{ $this->initials($task->assignee->name) }}</span>
                                                    <span class="max-w-20 truncate text-sm text-gray-600 dark:text-gray-300">{{ \Illuminate\Support\Str::before($task->assignee->name.' ', ' ') }}</span>
                                                </span>
                                            @endif

                                            @if ($this->canComplete($task))
                                                <a href="{{ \App\Filament\Resources\TaskResource::getUrl('edit', ['record' => $task]) }}" wire:navigate aria-label="Tapşırığı aç"
                                                   class="shrink-0 text-gray-400 hover:text-gray-700 dark:hover:text-gray-200">
                                                    <x-filament::icon icon="heroicon-m-chevron-right" class="h-5 w-5" />
                                                </a>
                                            @endif
                                        </div>
                                    @empty
                                        <p class="px-4 py-10 text-center text-sm text-gray-400">Bu gün üçün tapşırıq yoxdur.</p>
                                    @endforelse
                                </div>
                            @endif

                            @if ($showsMeetings)
                                <div x-show="tab === 'meetings'" @if ($showsTasks) x-cloak @endif role="tabpanel" data-tab="meetings"
                                     class="divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-100 dark:divide-white/10 dark:border-white/10">
                                    @forelse ($meetings as $meeting)
                                        @php
                                            $names = $participants[$meeting->id] ?? [];
                                            $meetingUrl = $this->meetingLink($meeting);
                                        @endphp
                                        <a wire:key="dash-meeting-{{ $meeting->id }}" @if ($meetingUrl) href="{{ $meetingUrl }}" @endif data-meeting-row
                                           class="group flex items-center gap-3 px-3 py-3 transition hover:bg-gray-50/70 sm:px-4 dark:hover:bg-white/5">
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-300">
                                                <x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" />
                                            </span>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-[15px] font-semibold text-gray-950 dark:text-white">{{ $meeting->title }}</p>
                                                <p class="truncate text-[13px] text-gray-500 dark:text-gray-400">{{ collect([
                                                    $meeting->starts_at->format('H:i').($meeting->ends_at ? '–'.$meeting->ends_at->format('H:i') : ''),
                                                    $meeting->project?->name,
                                                    $meeting->location,
                                                ])->filter()->implode(' · ') }}</p>
                                            </div>
                                            @if ($names !== [])
                                                <span class="hidden -space-x-2 sm:flex" title="{{ implode(', ', $names) }}">
                                                    @foreach (array_slice($names, 0, 3) as $name)
                                                        <span class="{{ $avatar }} h-7 w-7 text-[10px] ring-2 ring-white dark:ring-gray-900">{{ $this->initials($name) }}</span>
                                                    @endforeach
                                                </span>
                                            @endif
                                            @if ($meetingUrl)
                                                <x-filament::icon icon="heroicon-m-chevron-right" class="h-5 w-5 shrink-0 text-gray-400 group-hover:text-gray-700 dark:group-hover:text-gray-200" />
                                            @endif
                                        </a>
                                    @empty
                                        <p class="px-4 py-10 text-center text-sm text-gray-400">Bu gün görüş yoxdur.</p>
                                    @endforelse
                                </div>
                            @endif
                        </div>

                        @if ($showsMeetings)
                            @php $nextMeetingUrl = $this->meetingLink($nextMeeting); @endphp
                            @if ($nextMeetingUrl)
                                <a href="{{ $nextMeetingUrl }}" data-next-meeting
                                   class="group mt-3 flex items-center gap-3 rounded-xl bg-gray-50 px-4 py-3 text-sm transition hover:bg-gray-100 dark:bg-white/5 dark:hover:bg-white/10">
                            @else
                                <div data-next-meeting class="mt-3 flex items-center gap-3 rounded-xl bg-gray-50 px-4 py-3 text-sm dark:bg-white/5">
                            @endif
                                <x-filament::icon icon="heroicon-o-calendar" class="h-5 w-5 shrink-0 text-gray-700 dark:text-gray-300" />
                                <span class="min-w-0 flex-1 truncate">
                                    <span class="font-semibold text-gray-950 dark:text-white">Növbəti görüş</span>
                                    <span class="mx-1 text-gray-400">·</span>
                                    <span class="text-gray-600 dark:text-gray-300">{{ $nextMeeting ? $this->meetingWhen($nextMeeting) : 'planlaşdırılmayıb' }}</span>
                                </span>
                            @if ($nextMeetingUrl)
                                    <x-filament::icon icon="heroicon-m-chevron-right" class="h-5 w-5 shrink-0 text-gray-400 group-hover:text-gray-700" />
                                </a>
                            @else
                                </div>
                            @endif
                        @endif
                    </section>
                @endif
            </div>
        @endif

        {{-- ── Maliyyə · Bu ay (yalnız bütün ödənişləri görən rol) ──────── --}}
        @if ($financeTiles !== [])
            <section class="{{ $card }} p-4 sm:p-5" aria-labelledby="dash-finance">
                <h2 id="dash-finance" class="mb-4 px-1 text-lg font-bold text-gray-950 dark:text-white">
                    Maliyyə <span class="mx-1 font-normal text-gray-400">·</span><span class="text-base font-medium text-gray-500 dark:text-gray-400">Bu ay</span>
                </h2>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:gap-0 lg:divide-x lg:divide-gray-100 dark:lg:divide-white/10">
                    @foreach ($financeTiles as $tile)
                        @php
                            [$iconName, $iconWrap, $valueColor] = match ($tile['key']) {
                                'received' => ['heroicon-o-arrow-down-tray', 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400', 'text-emerald-700 dark:text-emerald-400'],
                                'expected' => ['heroicon-o-clock', 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300', 'text-gray-950 dark:text-white'],
                                'overdue' => ['heroicon-o-exclamation-triangle', 'bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-400', $tile['tone'] === 'danger' ? 'text-red-600 dark:text-red-400' : 'text-gray-950 dark:text-white'],
                                default => ['heroicon-o-arrow-up-right', 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300', 'text-gray-950 dark:text-white'],
                            };
                        @endphp
                        <a @if ($tile['url']) href="{{ $tile['url'] }}" wire:navigate @endif data-finance="{{ $tile['key'] }}"
                           @class([
                               'flex items-center gap-4 rounded-xl px-2 py-2 transition lg:rounded-none lg:px-6 lg:first:pl-2',
                               'hover:bg-gray-50 dark:hover:bg-white/5' => $tile['url'],
                           ])>
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full {{ $iconWrap }}">
                                <x-filament::icon :icon="$iconName" class="h-6 w-6" />
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm text-gray-500 dark:text-gray-400">{{ $tile['label'] }}</span>
                                <span class="mt-0.5 block truncate text-2xl font-extrabold tracking-tight tabular-nums xl:text-[28px] {{ $valueColor }}">{{ $tile['value'] }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>

                <p class="mt-4 flex items-center gap-2 px-1 text-xs text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-information-circle" class="h-4 w-4 shrink-0" />
                    Gözlənilən — ödəniş tarixi bu ayın qalan günlərinə düşənlər; gecikmiş — vaxtı keçmiş bütün ödənilməmiş məbləğ.
                </p>
            </section>
        @endif

    </div>
</x-filament-panels::page>
