{{-- Komplektasiya — fayl əsaslı (sahibkar, 2026-10-22, bənd 9). Müştəri ona
     göndərilmiş Excel/PDF fayllarını görür, yükləyir və cavab verir:
     «Razılaşdırıram» və ya şərhlə «Düzəliş tələb edirəm». Sifariş və
     çatdırılma statuslarını studiya qeyd edir. Köhnə geniş pozisiya cədvəli
     (procurement_items) burada artıq göstərilmir. --}}
<x-portal.shell :title="t('portal.nav_procurement')" :project="$project" active="procurement">
    <h1 class="mb-2 text-heading font-semibold">{{ t('portal.nav_procurement') }}</h1>
    <p class="mb-6 text-body text-black/55">{{ t('portal.procurement_files_intro') }}</p>

    <div class="space-y-4">
        @forelse ($files as $file)
            @php
                $pending = $file->pendingApproval();
                $decision = $file->latestDecision();
                $statusClass = match ($file->status) {
                    \App\Enums\ProcurementFileStatus::Approved, \App\Enums\ProcurementFileStatus::Delivered => 'bg-ok-soft text-ok',
                    \App\Enums\ProcurementFileStatus::ChangesRequested => 'bg-error-soft text-error',
                    default => 'bg-neutral-soft text-black/70',
                };
                $olderVersions = $file->versions->reject(fn ($v) => (int) $v->id === (int) $file->sent_version_id);
            @endphp

            <div id="procurement-file-{{ $file->id }}" class="scroll-mt-24 rounded-ds-xl border border-black/8 bg-card p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2 text-body font-semibold">
                            {{ $file->title }}
                            @if ($file->sentVersion)
                                <span class="rounded-pill bg-neutral-soft px-2 py-0.5 text-helper font-bold text-black/55">v{{ $file->sentVersion->version_number }}</span>
                            @endif
                        </p>
                        <p class="mt-1 text-helper text-black/55">
                            {{ t('portal.procurement_sent_on') }}: {{ $file->sent_at?->format('d.m.Y') ?? '—' }}
                            @if ($pending?->respond_by)
                                · <span class="{{ $pending->isOverdue() ? 'font-semibold text-error' : '' }}">
                                    {{ t('portal.respond_by') }}: {{ $pending->respond_by->format('d.m.Y') }}
                                </span>
                            @endif
                        </p>
                        @if ($file->note)
                            <p class="mt-2 whitespace-pre-line text-body text-black/70">{{ $file->note }}</p>
                        @endif
                        @if ($pending?->note)
                            <p class="mt-2 whitespace-pre-line text-body text-black/70">{{ $pending->note }}</p>
                        @endif

                        @if ($file->sentVersion)
                            <ul class="mt-3 space-y-1.5">
                                @foreach ($file->sentVersion->files() as $index => $attachment)
                                    <li>
                                        <a href="{{ route('portal.procurement.download', [$project->id, $file->id, $file->sentVersion->id, $index]) }}"
                                           class="inline-flex items-center gap-2 text-helper font-semibold text-ink underline underline-offset-2">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M12 3v12M7 11l5 5 5-5M4 20h16"/>
                                            </svg>
                                            {{ $attachment['name'] }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    @if ($decidable && $pending)
                        <div class="flex flex-wrap items-center gap-2">
                            <form method="post" action="{{ route('portal.approvals.decide', $pending) }}">
                                @csrf
                                <input type="hidden" name="decision" value="approve">
                                <button class="ui-btn ui-btn-primary h-10 px-5 text-[14px] font-semibold" data-hover="true">
                                    {{ t('portal.procurement_approve') }}
                                </button>
                            </form>
                            <button type="button"
                                onclick="document.getElementById('procurement-changes-{{ $file->id }}').toggleAttribute('hidden')"
                                class="ui-btn ui-btn-danger h-10 px-5 text-[14px] font-semibold" data-hover="true">
                                {{ t('portal.procurement_request_changes') }}
                            </button>
                        </div>
                    @else
                        <span class="rounded-pill px-3 py-1 text-helper font-medium {{ $statusClass }}">{{ $file->status->translatedLabel() }}</span>
                    @endif
                </div>

                @if ($decidable && $pending)
                    <form id="procurement-changes-{{ $file->id }}" method="post" action="{{ route('portal.approvals.decide', $pending) }}"
                        hidden class="mt-4 border-t border-black/8 pt-4">
                        @csrf
                        <input type="hidden" name="decision" value="reject">
                        <label class="mb-1.5 block text-helper font-semibold">{{ t('portal.procurement_changes_comment') }}</label>
                        <textarea name="comment" rows="3" required maxlength="2000"
                            class="w-full rounded-ds border border-black/20 px-3.5 py-2.5 text-body outline-none focus:border-ink"></textarea>
                        <button class="ui-btn ui-btn-danger mt-3 h-10 px-5 text-[14px] font-semibold" data-hover="true">
                            {{ t('portal.procurement_request_changes') }}
                        </button>
                    </form>
                @elseif ($decision?->comment)
                    <p class="mt-3 border-t border-black/8 pt-3 text-body text-black/70">
                        <span class="font-semibold">{{ t('portal.comment') }}:</span> {{ $decision->comment }}
                    </p>
                @endif

                {{-- Tarixçə: əvvəlki göndərişlər və qərarlar + əvvəl göndərilmiş versiyalar. --}}
                @if ($file->approvals->count() > 1 || $olderVersions->isNotEmpty())
                    <details class="mt-3 border-t border-black/8 pt-3">
                        <summary class="cursor-pointer text-helper font-semibold text-black/55">{{ t('portal.procurement_history') }}</summary>
                        <ul class="mt-2 space-y-1.5">
                            @foreach ($file->approvals as $approval)
                                <li class="flex flex-wrap items-baseline gap-2 text-helper text-black/55">
                                    <span>{{ $approval->created_at->format('d.m.Y') }}</span>
                                    <span>· {{ $approval->status->translatedLabel() }}</span>
                                    @if ($approval->decided_at)<span>· {{ $approval->decided_at->format('d.m.Y') }}</span>@endif
                                    @if ($approval->comment)<span class="min-w-0">· {{ $approval->comment }}</span>@endif
                                </li>
                            @endforeach
                            @foreach ($olderVersions as $version)
                                @foreach ($version->files() as $index => $attachment)
                                    <li class="text-helper text-black/55">
                                        v{{ $version->version_number }} ·
                                        <a href="{{ route('portal.procurement.download', [$project->id, $file->id, $version->id, $index]) }}" class="underline underline-offset-2">{{ $attachment['name'] }}</a>
                                    </li>
                                @endforeach
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        @empty
            <div class="rounded-ds-xl border border-black/8 bg-card px-4 py-12 text-center text-black/55">{{ t('portal.no_procurement_files') }}</div>
        @endforelse
    </div>
</x-portal.shell>
