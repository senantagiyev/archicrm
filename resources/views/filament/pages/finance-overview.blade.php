<x-filament-panels::page>
    @php
        $summary = $this->summary();
        $money = fn (?float $v) => \App\Filament\Pages\FinanceOverview::money($v);
        $card = 'rounded-2xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10';
        $th = 'px-4 py-3 text-left text-[12px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400';
        $thNum = 'px-4 py-3 text-right text-[12px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400';
        $td = 'px-4 py-3 text-[13px] text-gray-950 dark:text-white';
        $tdNum = 'px-4 py-3 text-right text-[13px] tabular-nums text-gray-950 dark:text-white';
        $undated = $this->undatedUnpaid();
    @endphp

    <div class="space-y-6">

        {{-- Ay seçimi --}}
        <div class="{{ $card }} flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-lg font-bold text-gray-950 dark:text-white">{{ $this->monthLabel() }}</h2>
                <p class="mt-1 text-[12px] text-gray-500 dark:text-gray-400">Kartlar seçilmiş ay üzrədir; «Gecikmiş» isə bu günə olan bütün gecikmiş borcdur.</p>
            </div>
            <div class="flex items-center gap-2">
                <x-filament::icon-button icon="heroicon-o-chevron-left" wire:click="previousMonth" label="Əvvəlki ay" color="gray" />
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="month" aria-label="Ay">
                        @foreach ($this->monthOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::icon-button icon="heroicon-o-chevron-right" wire:click="nextMonth" label="Növbəti ay" color="gray" />
            </div>
        </div>

        {{-- Ayın göstəriciləri --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5" data-testid="finance-tiles">
            @foreach ([
                ['label' => 'Daxil olan ödənişlər', 'value' => $summary['received'], 'tone' => 'text-emerald-600 dark:text-emerald-400', 'hint' => 'Bu ayda ödənilmiş (ödənilmə tarixinə görə)'],
                ['label' => 'Gözlənilən ödənişlər', 'value' => $summary['expected'], 'tone' => 'text-gray-950 dark:text-white', 'hint' => 'Plan tarixi bu ayda, bu gün və ya sonra; hələ ödənilməyib'],
                ['label' => 'Gecikmiş ödənişlər', 'value' => $summary['overdue'], 'tone' => $summary['overdue'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-950 dark:text-white', 'hint' => 'Plan tarixi keçib, ödənilməyib — bütün dövr'],
                ['label' => 'Ofis xərcləri', 'value' => $summary['expenses'], 'tone' => 'text-gray-950 dark:text-white', 'hint' => 'Bu ayın xərcləri (rədd edilənlər xaric)'],
                ['label' => 'Xalis nəticə', 'value' => $summary['net'], 'tone' => $summary['net'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400', 'hint' => 'Daxil olan − ofis xərcləri'],
            ] as $tile)
                <div class="{{ $card }}">
                    <p class="text-[12px] font-medium text-gray-500 dark:text-gray-400">{{ $tile['label'] }}</p>
                    <p class="mt-2 text-xl font-bold tabular-nums {{ $tile['tone'] }}">{{ $money($tile['value']) }}</p>
                    <p class="mt-2 text-[11px] leading-snug text-gray-400">{{ $tile['hint'] }}</p>
                </div>
            @endforeach
        </div>

        @if ($undated > 0)
            <p class="rounded-xl bg-amber-50 px-4 py-3 text-[13px] text-amber-800 dark:bg-amber-400/10 dark:text-amber-300">
                Plan tarixi yazılmamış {{ $money($undated) }} ödənilməmiş ödəniş var — o, nə «gözlənilən», nə «gecikmiş» sayılır. Tarixini «Ödənişlər» bölməsində yazın.
            </p>
        @endif

        {{-- 12 ay --}}
        <div class="{{ $card }} !p-0 overflow-hidden">
            <div class="px-5 pt-5">
                <h3 class="text-base font-bold text-gray-950 dark:text-white">{{ $this->selectedMonth()->year }}-ci il, aylar üzrə</h3>
                <p class="mt-1 text-[12px] text-gray-500 dark:text-gray-400">
                    «Gecikmiş» sütunu: plan tarixi həmin ayda olub, bu günə qədər ödənilməyən məbləğ (sütunun cəmi bu ilin gecikmiş borcudur).
                    Keçmiş aylarda «gözlənilən» olmur — o ayın pulu ya daxil olub, ya gecikib.
                </p>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full divide-y divide-gray-100 dark:divide-white/10" data-testid="finance-year-table">
                    <thead>
                        <tr>
                            <th class="{{ $th }}">Ay</th>
                            <th class="{{ $thNum }}">Daxil olan</th>
                            <th class="{{ $thNum }}">Gözlənilən</th>
                            <th class="{{ $thNum }}">Gecikmiş</th>
                            <th class="{{ $thNum }}">Ofis xərcləri</th>
                            <th class="{{ $thNum }}">Xalis nəticə</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                        @foreach ($this->yearRows() as $row)
                            @php($isSelected = $row['month']->format('Y-m') === $this->selectedMonth()->format('Y-m'))
                            <tr @class(['bg-amber-50/60 dark:bg-amber-400/5' => $isSelected])>
                                <td class="{{ $td }} {{ $isSelected ? 'font-bold' : '' }}">
                                    <button type="button" wire:click="$set('month', '{{ $row['month']->format('Y-m') }}')" class="hover:underline">
                                        {{ $this->monthLabel($row['month']) }}
                                    </button>
                                </td>
                                <td class="{{ $tdNum }} text-emerald-700 dark:text-emerald-400">{{ $money($row['received']) }}</td>
                                <td class="{{ $tdNum }}">{{ $money($row['expected']) }}</td>
                                <td class="{{ $tdNum }} {{ $row['overdue'] > 0 ? '!text-red-600 dark:!text-red-400' : '' }}">{{ $money($row['overdue']) }}</td>
                                <td class="{{ $tdNum }}">{{ $money($row['expenses']) }}</td>
                                <td class="{{ $tdNum }} font-semibold {{ $row['net'] < 0 ? '!text-red-600 dark:!text-red-400' : '' }}">{{ $money($row['net']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 border-gray-200 dark:border-white/20">
                        @php($totals = $this->yearTotals())
                        <tr>
                            <td class="{{ $td }} font-bold">Cəmi</td>
                            <td class="{{ $tdNum }} font-bold">{{ $money($totals['received']) }}</td>
                            <td class="{{ $tdNum }} font-bold">{{ $money($totals['expected']) }}</td>
                            <td class="{{ $tdNum }} font-bold">{{ $money($totals['overdue']) }}</td>
                            <td class="{{ $tdNum }} font-bold">{{ $money($totals['expenses']) }}</td>
                            <td class="{{ $tdNum }} font-bold">{{ $money($totals['net']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
            {{-- Gecikmiş ödənişlər --}}
            @php($overdue = $this->overduePayments())
            <div class="{{ $card }} !p-0 overflow-hidden">
                <div class="flex items-start justify-between gap-3 px-5 pt-5">
                    <div>
                        <h3 class="text-base font-bold text-gray-950 dark:text-white">Gecikmiş ödənişlər</h3>
                        <p class="mt-1 text-[12px] text-gray-500 dark:text-gray-400">Plan tarixi keçib, pul daxil olmayıb. Ən köhnəsi yuxarıda.</p>
                    </div>
                    <a href="{{ $this->overduePaymentsUrl() }}" class="shrink-0 text-[13px] font-medium text-gray-600 hover:underline dark:text-gray-300">Hamısı →</a>
                </div>
                @if ($overdue->isEmpty())
                    <p class="m-5 rounded-xl bg-emerald-50 px-4 py-3 text-[13px] font-medium text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-400">Gecikmiş ödəniş yoxdur.</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full divide-y divide-gray-100 dark:divide-white/10" data-testid="finance-overdue">
                            <thead>
                                <tr>
                                    <th class="{{ $th }}">Layihə / müştəri</th>
                                    <th class="{{ $th }}">Təyinat</th>
                                    <th class="{{ $thNum }}">Məbləğ</th>
                                    <th class="{{ $thNum }}">Gecikir</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                                @foreach ($overdue as $payment)
                                    @php($url = $this->paymentUrl($payment))
                                    <tr class="bg-red-50/50 dark:bg-red-950/20">
                                        <td class="{{ $td }}">
                                            <span class="font-semibold">{{ $payment->project?->name }}</span>
                                            <span class="block text-[12px] text-gray-500">{{ $payment->project?->client?->name ?? '—' }}</span>
                                        </td>
                                        <td class="{{ $td }}">
                                            @if ($url)
                                                <a href="{{ $url }}" class="hover:underline">{{ $payment->title }}</a>
                                            @else
                                                {{ $payment->title }}
                                            @endif
                                            <span class="block text-[12px] text-gray-500">plan: {{ $payment->due_date->format('d.m.Y') }}</span>
                                        </td>
                                        <td class="{{ $tdNum }} font-semibold">{{ $money((float) $payment->amount) }}</td>
                                        <td class="{{ $tdNum }} font-semibold !text-red-600 dark:!text-red-400">{{ $payment->daysOverdue() }} gün</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="border-t-2 border-gray-200 dark:border-white/20">
                                <tr>
                                    <td class="{{ $td }} font-bold" colspan="2">Cəmi ({{ $overdue->count() }})</td>
                                    <td class="{{ $tdNum }} font-bold">{{ $money(round((float) $overdue->sum('amount'), 2)) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Növbəti 30 gün --}}
            @php($upcoming = $this->upcomingPayments())
            <div class="{{ $card }} !p-0 overflow-hidden">
                <div class="px-5 pt-5">
                    <h3 class="text-base font-bold text-gray-950 dark:text-white">Növbəti 30 gündə gözlənilən ödənişlər</h3>
                    <p class="mt-1 text-[12px] text-gray-500 dark:text-gray-400">Plan tarixi bu gündən {{ now()->addDays(30)->format('d.m.Y') }}-dək olan, hələ ödənilməmiş ödənişlər.</p>
                </div>
                @if ($upcoming->isEmpty())
                    <p class="m-5 rounded-xl bg-gray-50 px-4 py-3 text-[13px] text-gray-600 dark:bg-white/5 dark:text-gray-300">Növbəti 30 gündə planlaşdırılmış ödəniş yoxdur.</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full divide-y divide-gray-100 dark:divide-white/10" data-testid="finance-upcoming">
                            <thead>
                                <tr>
                                    <th class="{{ $th }}">Plan tarixi</th>
                                    <th class="{{ $th }}">Layihə / müştəri</th>
                                    <th class="{{ $th }}">Təyinat</th>
                                    <th class="{{ $thNum }}">Məbləğ</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                                @foreach ($upcoming as $payment)
                                    @php($url = $this->paymentUrl($payment))
                                    <tr>
                                        <td class="{{ $td }} whitespace-nowrap">{{ $payment->due_date->format('d.m.Y') }}</td>
                                        <td class="{{ $td }}">
                                            <span class="font-semibold">{{ $payment->project?->name }}</span>
                                            <span class="block text-[12px] text-gray-500">{{ $payment->project?->client?->name ?? '—' }}</span>
                                        </td>
                                        <td class="{{ $td }}">
                                            @if ($url)
                                                <a href="{{ $url }}" class="hover:underline">{{ $payment->title }}</a>
                                            @else
                                                {{ $payment->title }}
                                            @endif
                                        </td>
                                        <td class="{{ $tdNum }} font-semibold">{{ $money((float) $payment->amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="border-t-2 border-gray-200 dark:border-white/20">
                                <tr>
                                    <td class="{{ $td }} font-bold" colspan="3">Cəmi ({{ $upcoming->count() }})</td>
                                    <td class="{{ $tdNum }} font-bold">{{ $money(round((float) $upcoming->sum('amount'), 2)) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- Layihə üzrə gəlir --}}
        @php($projects = $this->projectIncome())
        <div class="{{ $card }} !p-0 overflow-hidden">
            <div class="px-5 pt-5">
                <h3 class="text-base font-bold text-gray-950 dark:text-white">Layihələr üzrə gəlir</h3>
                <p class="mt-1 text-[12px] text-gray-500 dark:text-gray-400">
                    «Büdcə (plan)» — layihə kartındakı plan məbləği (məlumat üçün). «Müştərinin borcu» — müştərinin portalda gördüyü «Qalıq borc»un eynisi:
                    razılaşdırılmış smeta + razılaşdırılmış komplektasiya − daxil olan ödənişlər; mənfi olarsa müştəri qabaqcadan ödəyib (avans).
                    «Gözlənilən» + «Gecikmiş» = ödəniş qrafikində hələ ödənilməmiş məbləğ. Bütün dövr üzrə; xərc və marja göstərilmir.
                </p>
            </div>
            @if ($projects === [])
                <p class="m-5 rounded-xl bg-gray-50 px-4 py-3 text-[13px] text-gray-600 dark:bg-white/5 dark:text-gray-300">Ödənişi və ya müqavilə məbləği olan layihə yoxdur.</p>
            @else
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full divide-y divide-gray-100 dark:divide-white/10" data-testid="finance-projects">
                        <thead>
                            <tr>
                                <th class="{{ $th }}">Layihə</th>
                                <th class="{{ $th }}">Müştəri</th>
                                <th class="{{ $thNum }}">Büdcə (plan)</th>
                                <th class="{{ $thNum }}">Daxil olub</th>
                                <th class="{{ $thNum }}">Gözlənilən</th>
                                <th class="{{ $thNum }}">Gecikmiş</th>
                                <th class="{{ $thNum }}">Müştərinin borcu</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                            @foreach ($projects as $row)
                                <tr>
                                    <td class="{{ $td }} font-semibold">
                                        <a href="{{ $this->projectUrl($row['project']->id) }}" class="hover:underline">{{ $row['project']->name }}</a>
                                    </td>
                                    <td class="{{ $td }}">{{ $row['project']->client?->name ?? '—' }}</td>
                                    <td class="{{ $tdNum }}">{{ $money($row['contract']) }}</td>
                                    <td class="{{ $tdNum }} text-emerald-700 dark:text-emerald-400">{{ $money($row['received']) }}</td>
                                    <td class="{{ $tdNum }}">{{ $money($row['expected']) }}</td>
                                    <td class="{{ $tdNum }} {{ $row['overdue'] > 0 ? 'font-semibold !text-red-600 dark:!text-red-400' : '' }}">{{ $money($row['overdue']) }}</td>
                                    <td class="{{ $tdNum }} font-semibold">
                                        @if ($row['debt'] < 0)
                                            <span class="text-emerald-700 dark:text-emerald-400">{{ $money(abs($row['debt'])) }}</span>
                                            <span class="block text-[11px] font-normal text-gray-500">avans</span>
                                        @else
                                            {{ $money($row['debt']) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="border-t-2 border-gray-200 dark:border-white/20">
                            @php($pt = $this->projectIncomeTotals())
                            <tr>
                                <td class="{{ $td }} font-bold" colspan="2">Cəmi</td>
                                <td class="{{ $tdNum }} font-bold">{{ $money($pt['contract']) }}</td>
                                <td class="{{ $tdNum }} font-bold">{{ $money($pt['received']) }}</td>
                                <td class="{{ $tdNum }} font-bold">{{ $money($pt['expected']) }}</td>
                                <td class="{{ $tdNum }} font-bold">{{ $money($pt['overdue']) }}</td>
                                <td class="{{ $tdNum }} font-bold">
                                    {{ $money($pt['debt']) }}
                                    @if ($pt['advance'] > 0)
                                        <span class="block text-[11px] font-normal text-gray-500">avanslar (ayrıca): {{ $money($pt['advance']) }}</span>
                                    @endif
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>

        {{-- Təriflər --}}
        <details class="{{ $card }} text-[12px] text-gray-600 dark:text-gray-300">
            <summary class="cursor-pointer font-semibold text-gray-950 dark:text-white">Rəqəmlər necə hesablanır?</summary>
            <ul class="mt-3 list-disc space-y-1 pl-5">
                <li><b>Daxil olan</b> — «Ödənilib» statuslu ödənişlər, ödənilmə tarixi seçilmiş ayda olanlar.</li>
                <li><b>Gözlənilən</b> — ödənilməmiş, plan tarixi seçilmiş ayda və bu gün və ya sonra olanlar.</li>
                <li><b>Gecikmiş</b> — ödənilməmiş, plan tarixi keçmiş bütün ödənişlər (ay məhdudiyyəti yoxdur).</li>
                <li><b>Ofis xərcləri</b> — tarixi seçilmiş ayda olan xərclər; «Rədd edilib» statusu sayılmır.</li>
                <li><b>Xalis nəticə</b> — daxil olan − ofis xərcləri.</li>
                <li><b>Müştərinin borcu</b> — razılaşdırılmış smeta + razılaşdırılmış komplektasiya − daxil olan ödənişlər; müştəri portalda eyni rəqəmi görür. Cəmi sətrində yalnız borclar toplanır, avanslar ayrıca yazılır.</li>
                <li>Silinmiş layihələrin ödənişləri sayılmır. Dashboard-dakı «Maliyyə · Bu ay» kartları və «Ödənişlər» siyahısının altındakı cəmlər eyni təriflərlə hesablanır.</li>
            </ul>
        </details>
    </div>
</x-filament-panels::page>
