{{--
    Komplektasiya faylının kartı (Komplektasiya → «Tarixçə»): vəziyyət,
    müştərinin son cavabı, versiyalar (fayl linkləri avtorizasiyalı
    `procurement-files.download` marşrutuna gedir) və tarixçə.

    @var \App\Models\ProcurementFile $file
    @var list<array{at: \Illuminate\Support\Carbon|null, actor: ?string, text: string, comment: ?string}> $history
    @var \App\Models\Approval|null $decision
--}}
@php
    $badge = fn (string $color) => match ($color) {
        'success' => 'bg-green-100 text-green-800',
        'warning' => 'bg-amber-100 text-amber-800',
        'danger' => 'bg-red-100 text-red-800',
        'info' => 'bg-sky-100 text-sky-800',
        default => 'bg-gray-100 text-gray-700',
    };
@endphp

<div class="space-y-6 text-sm">
    <dl class="grid grid-cols-2 gap-3">
        <div>
            <dt class="text-gray-500">Status</dt>
            <dd><span class="rounded px-2 py-0.5 text-xs font-semibold {{ $badge($file->status->color()) }}">{{ $file->status->label() }}</span></dd>
        </div>
        <div>
            <dt class="text-gray-500">Müştəri görür</dt>
            <dd class="font-medium">{{ $file->sentVersion ? 'v'.$file->sentVersion->version_number : 'Heç nə (göndərilməyib)' }}</dd>
        </div>
        <div>
            <dt class="text-gray-500">Göndərilib</dt>
            <dd class="font-medium">{{ $file->sent_at?->format('d.m.Y H:i') ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-gray-500">Müştərinin son cavabı</dt>
            <dd class="font-medium">
                @if ($decision)
                    {{ $decision->status === \App\Enums\ApprovalStatus::Approved ? 'Razılaşdırdı' : 'Düzəliş tələb etdi' }}
                    · {{ $decision->decided_at?->format('d.m.Y H:i') }}
                    @if ($decision->comment)
                        <span class="mt-1 block whitespace-pre-line font-normal text-gray-700">«{{ $decision->comment }}»</span>
                    @endif
                @else
                    —
                @endif
            </dd>
        </div>
        @if ($file->note)
            <div class="col-span-2">
                <dt class="text-gray-500">Qeyd</dt>
                <dd class="whitespace-pre-line">{{ $file->note }}</dd>
            </div>
        @endif
        @if ($file->cancel_reason)
            <div class="col-span-2">
                <dt class="text-gray-500">Ləğv səbəbi</dt>
                <dd class="whitespace-pre-line">{{ $file->cancel_reason }}</dd>
            </div>
        @endif
    </dl>

    <section>
        <h3 class="mb-2 text-base font-bold">Versiyalar</h3>
        <ol class="space-y-3">
            @foreach ($file->versions as $version)
                <li class="rounded-lg border border-gray-200 p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">v{{ $version->version_number }}</span>
                        @if ((int) $file->current_version_id === (int) $version->id)
                            <span class="rounded bg-gray-900 px-2 py-0.5 text-xs font-semibold text-white">Cari</span>
                        @endif
                        @if ($version->sent_at)
                            <span class="rounded px-2 py-0.5 text-xs font-semibold {{ $badge('info') }}">Müştəriyə göndərilib {{ $version->sent_at->format('d.m.Y') }}</span>
                        @endif
                        <span class="text-gray-500">{{ $version->created_at?->format('d.m.Y H:i') }} · {{ $version->uploadedBy?->name ?? '—' }}</span>
                    </div>
                    @if ($version->change_note)
                        <p class="mt-1 whitespace-pre-line text-gray-700">{{ $version->change_note }}</p>
                    @endif
                    <ul class="mt-2 space-y-1">
                        @foreach ($version->files() as $index => $attachment)
                            <li>
                                <a href="{{ route('procurement-files.download', [$version, $index]) }}" target="_blank" class="font-medium text-primary-600 underline">
                                    {{ $attachment['name'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ol>
    </section>

    <section>
        <h3 class="mb-2 text-base font-bold">Tarixçə</h3>
        <ol class="space-y-2">
            @forelse ($history as $event)
                <li class="border-l-2 border-gray-200 pl-3">
                    <p class="font-medium">{{ $event['text'] }}</p>
                    <p class="text-xs text-gray-500">{{ $event['at']?->format('d.m.Y H:i') }}@if ($event['actor']) · {{ $event['actor'] }}@endif</p>
                    @if ($event['comment'])
                        <p class="mt-1 whitespace-pre-line text-gray-700">{{ $event['comment'] }}</p>
                    @endif
                </li>
            @empty
                <li class="text-gray-500">Tarixçə boşdur.</li>
            @endforelse
        </ol>
    </section>
</div>
