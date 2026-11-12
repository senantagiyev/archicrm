<x-portal.shell :title="$stage->name" :project="$project" active="stages">
    @php
        // stages.blade.php ilə eyni rəng məntiqi.
        $chip = fn ($s) => match ($s) {
            \App\Enums\StageStatus::Done => 'bg-ok-soft text-ok',
            \App\Enums\StageStatus::Overdue => 'bg-error-soft text-error',
            \App\Enums\StageStatus::InProgress, \App\Enums\StageStatus::Review => 'bg-sel-bg text-ink',
            default => 'bg-neutral-soft text-black/55',
        };
        $taskChip = fn ($s) => match ($s) {
            \App\Enums\TaskStatus::Done => 'bg-ok-soft text-ok',
            \App\Enums\TaskStatus::InProgress, \App\Enums\TaskStatus::Review => 'bg-sel-bg text-ink',
            default => 'bg-neutral-soft text-black/55',
        };
    @endphp

    <a href="{{ route('portal.stages', $project) }}" class="mb-4 inline-flex items-center gap-1 text-helper font-semibold text-black/55 hover:text-ink">
        ← {{ t('portal.stage_back') }}
    </a>

    {{-- Başlıq: ad, status, tarixlər, məsul, hazırlıq --}}
    <section class="mb-6 rounded-ds-xl border border-black/8 bg-card px-5 py-5" data-stage-detail="{{ $stage->id }}">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <h1 class="min-w-0 text-heading font-semibold">{{ $stage->name }}</h1>
            <span @class(['rounded-pill px-3 py-1 text-helper font-medium', $chip($stage->status)])>
                {{ $stage->status->translatedLabel() }}
            </span>
        </div>

        <dl class="mt-4 grid gap-x-6 gap-y-3 text-helper sm:grid-cols-2 lg:grid-cols-4">
            @if ($stage->date_plan_start || $stage->date_plan_end)
                <div>
                    <dt class="text-black/50">{{ t('portal.stage_plan') }}</dt>
                    <dd class="mt-0.5 font-semibold">{{ $stage->date_plan_start?->format('d.m.Y') ?? '…' }} — {{ $stage->date_plan_end?->format('d.m.Y') ?? '…' }}</dd>
                </div>
            @endif
            @if ($stage->date_fact_start || $stage->date_fact_end)
                <div>
                    <dt class="text-black/50">{{ t('portal.stage_fact') }}</dt>
                    <dd class="mt-0.5 font-semibold">{{ $stage->date_fact_start?->format('d.m.Y') ?? '…' }} — {{ $stage->date_fact_end?->format('d.m.Y') ?? '…' }}</dd>
                </div>
            @endif
            @if ($stage->responsible)
                <div>
                    <dt class="text-black/50">{{ t('portal.stage_responsible') }}</dt>
                    <dd class="mt-0.5 font-semibold">{{ $stage->responsible->name }}</dd>
                </div>
            @endif
            <div>
                <dt class="text-black/50">{{ t('portal.stage_readiness') }}</dt>
                <dd class="mt-1.5 flex items-center gap-2">
                    <span class="inline-block h-1.5 w-28 overflow-hidden rounded-pill bg-neutral-soft">
                        <span class="block h-full rounded-pill bg-yellow-line" style="width: {{ max(0, min(100, (int) $stage->readiness)) }}%"></span>
                    </span>
                    <span class="font-semibold">{{ (int) $stage->readiness }}%</span>
                </dd>
            </div>
        </dl>
    </section>

    <div class="grid gap-6 lg:grid-cols-[1fr_1.15fr]">
        {{-- Tapşırıqlar: ad, status, son tarix, məsul. Təsvir daxili qeyddir — göstərilmir. --}}
        <section aria-labelledby="stage-tasks-title">
            <h2 id="stage-tasks-title" class="mb-3 text-title font-semibold">{{ t('portal.stage_tasks') }} <span class="text-black/40">({{ $tasks->count() }})</span></h2>
            <div class="overflow-hidden rounded-ds-xl border border-black/8 bg-card">
                @forelse ($tasks as $task)
                    <div id="task-{{ $task->id }}" data-task="{{ $task->id }}"
                         class="scroll-mt-24 border-b border-black/5 px-5 py-3.5 last:border-0 target:bg-sel-bg">
                        <div class="flex items-start justify-between gap-3">
                            <p @class(['min-w-0 text-body font-semibold', 'text-black/50 line-through' => $task->status === \App\Enums\TaskStatus::Done])>{{ $task->title }}</p>
                            <span @class(['shrink-0 rounded-pill px-2.5 py-0.5 text-helper font-medium', $taskChip($task->status)])>
                                {{ $task->status->translatedLabel() }}
                            </span>
                        </div>
                        <p class="mt-1 text-helper text-black/55">
                            @if ($task->deadline)
                                {{ t('portal.task_deadline') }}: {{ $task->deadline->format('d.m.Y') }}
                            @endif
                            @if ($task->deadline && $task->assignee) · @endif
                            @if ($task->assignee) {{ $task->assignee->name }} @endif
                        </p>
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-body text-black/55">{{ t('portal.stage_no_tasks') }}</p>
                @endforelse
            </div>
        </section>

        {{-- Fayllar: yalnız müştəriyə DƏRC EDİLMİŞ versiyalar. Hər fayl: bax (PDF/şəkil) və yüklə. --}}
        <section aria-labelledby="stage-files-title">
            <h2 id="stage-files-title" class="mb-3 text-title font-semibold">{{ t('portal.stage_files') }} <span class="text-black/40">({{ $materials->count() }})</span></h2>
            <div class="space-y-3">
                @forelse ($materials as $material)
                    <article class="rounded-ds-xl border border-black/8 bg-card px-5 py-4" data-stage-material="{{ $material['material_id'] }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-body font-semibold">{{ $material['title'] }}</p>
                                <p class="mt-0.5 text-helper text-black/55">
                                    {{ $material['label'] }} · {{ $material['version'] }}
                                    @if ($material['date']) · {{ $material['date']->format('d.m.Y') }} @endif
                                </p>
                            </div>
                            @if ($material['state'] && $material['state']['value'] !== 'not_sent')
                                <span class="shrink-0 rounded-pill bg-neutral-soft px-2.5 py-0.5 text-helper font-medium text-black/65">{{ $material['state']['label'] }}</span>
                            @endif
                        </div>

                        <ul class="mt-3 space-y-2">
                            @foreach ($material['files'] as $file)
                                <li class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-ds-lg bg-neutral-soft/60 px-3.5 py-2.5 text-helper">
                                    <span class="min-w-0 flex-1 truncate font-medium">{{ $file['name'] }}</span>
                                    @if ($file['size'])
                                        <span class="text-black/45">{{ number_format(max(1, $file['size'] / 1024), 0, '.', ' ') }} KB</span>
                                    @endif
                                    @if ($file['view_url'])
                                        <a href="{{ $file['view_url'] }}" target="_blank" rel="noopener" class="font-semibold underline underline-offset-2" data-file-view>{{ t('portal.file_view') }}</a>
                                    @endif
                                    <a href="{{ $file['url'] }}" class="font-semibold underline underline-offset-2" data-file-download>{{ t('portal.file_download') }}</a>
                                </li>
                            @endforeach
                        </ul>

                        {{-- Şərh və təsdiq «Fayllar»dakı eyni kartdadır. --}}
                        <a href="{{ route('portal.files', [$project, 'stage' => $stage->id]) }}#material-{{ $material['material_id'] }}"
                           class="mt-3 inline-flex text-helper font-semibold text-black/60 underline underline-offset-2 hover:text-ink">
                            {{ t('portal.file_comment_open') }} →
                        </a>
                    </article>
                @empty
                    <p class="rounded-ds-xl border border-black/8 bg-card px-5 py-10 text-center text-body text-black/55">{{ t('portal.stage_no_files') }}</p>
                @endforelse
            </div>
        </section>
    </div>
</x-portal.shell>
