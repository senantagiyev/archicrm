<?php

namespace Database\Seeders;

use App\Models\BriefQuestion;
use App\Models\BriefSection;
use App\Models\BriefTemplate;
use Illuminate\Database\Seeder;

class BriefQuestionBankSeeder extends Seeder
{
    /**
     * Idempotent upsert by key. The residential bank lives in
     * database/seeders/brief/bank.php (versioned in git); a second, focused
     * commercial template is defined inline (TZ §8.8: ≥2 templates). Runtime rows
     * stay editable in Filament without breaking old answers (answers FK to
     * question ids; keys are stable).
     *
     * Sistem şablonu paneldən birbaşa redaktə olunur. Redaktə olunmuş şablona
     * (`customized_at` dolu) seeder TOXUNMUR — nə ad/təsvirə, nə bölmə və
     * suallara; əks halda növbəti `db:seed` admin dəyişikliyini əzərdi.
     * `is_default` / `active` isə yalnız şablon YARADILANDA yazılır: admin
     * defoltu başqa brifə keçirə və ya şablonu söndürə bilər.
     */
    public function run(): void
    {
        // Spec Part 8.1 — level 1: the ~3 min starter questionnaire used before /
        // right after the contract. Its question keys deliberately mirror the
        // Premium bank so BriefService::switchTemplate() carries the answers over.
        $quick = $this->upsertTemplate('quick', [
            'level' => BriefTemplate::LEVEL_QUICK,
            'name' => ['az' => 'Quick Brief', 'ru' => 'Quick Brief', 'en' => 'Quick Brief'],
            'description' => ['az' => 'Layihənin sürətli yaradılması üçün ~3 dəqiqəlik başlanğıc anket.'],
            'position' => 0,
        ], isDefault: false);

        $residential = $this->upsertTemplate('residential', [
            'level' => BriefTemplate::LEVEL_PREMIUM,
            'name' => ['az' => 'Yaşayış obyekti', 'ru' => 'Жилой объект', 'en' => 'Residential'],
            'description' => ['az' => 'Mənzil və evlər üçün tam brif.'],
            'position' => 1,
        ], isDefault: true);

        $commercial = $this->upsertTemplate('commercial', [
            'level' => BriefTemplate::LEVEL_PREMIUM,
            'name' => ['az' => 'Kommersiya obyekti', 'ru' => 'Коммерческий объект', 'en' => 'Commercial'],
            'description' => ['az' => 'Ofis, mağaza, restoran kimi obyektlər üçün qısaldılmış brif.'],
            'position' => 2,
        ], isDefault: false);

        $this->syncBank($residential, require database_path('seeders/brief/bank.php'));
        $this->syncBank($commercial, $this->commercialBank());
        $this->syncBank($quick, $this->quickBank());
    }

    /** @param  array<string, mixed>  $attributes */
    private function upsertTemplate(string $key, array $attributes, bool $isDefault): BriefTemplate
    {
        $template = BriefTemplate::query()->where('key', $key)->first();

        if ($template === null) {
            return BriefTemplate::create($attributes + ['key' => $key, 'is_default' => $isDefault, 'active' => true]);
        }

        if (! $template->isCustomized()) {
            $template->update($attributes);
        }

        return $template;
    }

    /** @param  array<int, array<string, mixed>>  $bank */
    private function syncBank(BriefTemplate $template, array $bank): void
    {
        if ($template->isCustomized()) {
            return;
        }

        foreach ($bank as $position => $sectionData) {
            $this->upsertSection($template->id, $position, $sectionData);
        }

        $this->deactivateStaleSections($template->id, array_column($bank, 'key'));
    }

    /**
     * Spec Part 8.1, level 1 — «Quick Brief», ~3 min. Every key here also exists
     * in the Premium bank (Part 9), which is what makes the Quick → Premium
     * upgrade lossless: switchTemplate() re-points the answers by key.
     */
    private function quickBank(): array
    {
        $opt = fn (array $pairs) => collect($pairs)
            ->map(fn ($label, $value) => ['value' => (string) $value, 'label' => ['az' => $label]])
            ->values()
            ->all();

        return [
            [
                'key' => 'quick_start',
                'name' => ['az' => 'Layihə haqqında qısa', 'ru' => 'Коротко о проекте', 'en' => 'Project in brief'],
                'icon' => 'bolt',
                'estimated_minutes' => 3,
                'questions' => [
                    ['key' => 'object_type', 'label' => 'Obyektin tipi', 'type' => 'select',
                        'options' => $opt(['apartment' => 'Mənzil', 'house' => 'Fərdi ev']),
                        'required' => true, 'delegatable' => false],
                    ['key' => 'object_address', 'label' => 'Obyektin ünvanı', 'type' => 'text',
                        'options' => null, 'required' => true, 'delegatable' => false],
                    ['key' => 'total_area_sqm', 'label' => 'Ümumi sahə, m²', 'type' => 'number',
                        'options' => null, 'required' => true, 'delegatable' => false],
                    ['key' => 'property_readiness', 'label' => 'Obyektin hazırlığı', 'type' => 'select',
                        'options' => $opt([
                            'new_shell' => 'Təmirsiz yeni tikili', 'resale_repaired' => 'Cari təmirlə ikinci əl',
                            'resale_raw' => 'Təmirsiz ikinci əl', 'other' => 'Digər',
                        ]),
                        'required' => false, 'delegatable' => false],
                    ['key' => 'cooperation_scope', 'label' => 'Əməkdaşlıq formatı', 'type' => 'select',
                        'options' => $opt([
                            'design_only' => 'Yalnız dizayn-layihə',
                            'design_procurement' => 'Dizayn + komplektasiya',
                            'design_supervision' => 'Dizayn + müəllif nəzarəti',
                            'turnkey' => 'Açar təhvili (təmirlə birlikdə)',
                            'rooms_only' => 'Yalnız ayrı otaqlar',
                        ]),
                        'required' => true, 'delegatable' => false],
                    // The AS-IS quick brief already asked for budget outright — the
                    // audit's point was that the detailed one did not (Part 2.2).
                    ['key' => 'project_budget_range', 'label' => 'Layihənin büdcəsi', 'type' => 'budget_range',
                        'options' => null, 'required' => true, 'delegatable' => false,
                        'help' => 'Təxmini diapazon kifayətdir.'],
                    ['key' => 'desired_completion_date', 'label' => 'İstənilən bitmə / köçmə tarixi', 'type' => 'date',
                        'options' => null, 'required' => false, 'delegatable' => false],
                    ['key' => 'style_preferences', 'label' => 'Sizə yaxın olan üslublar', 'type' => 'multiselect',
                        'options' => $opt([
                            'neoclassic' => 'Neoklassika', 'artdeco' => 'Ar-deko', 'eclectic' => 'Eklektika',
                            'minimalism' => 'Minimalizm', 'eco' => 'Eko-üslub', 'japandi' => 'Japandi',
                            'scandi' => 'Skandinav', 'industrial' => 'Sənaye', 'ethnic' => 'Etnik', 'chalet' => 'Şale',
                        ]),
                        'required' => false, 'delegatable' => true],
                    ['key' => 'special_requests', 'label' => 'Ən vacib istəyiniz', 'type' => 'textarea',
                        'options' => null, 'required' => false, 'delegatable' => false],
                    ['key' => 'contact_full_name', 'label' => 'Ad və soyad', 'type' => 'text',
                        'options' => null, 'required' => true, 'delegatable' => false],
                    ['key' => 'contact_phone', 'label' => 'Telefon', 'type' => 'text',
                        'options' => null, 'required' => true, 'delegatable' => false,
                        'help' => 'Ölkə kodu ilə, məsələn +994 50 123 45 67.'],
                    ['key' => 'pdpa_consent', 'label' => 'Şəxsi məlumatlarımın emalına razılıq verirəm', 'type' => 'consent',
                        'options' => null, 'required' => true, 'delegatable' => false,
                        'help' => 'Razılıq olmadan brif göndərilə bilməz.'],
                ],
            ],
        ];
    }

    /**
     * Sections dropped from the bank stay in the table (answers FK to their
     * questions) but leave the wizard — otherwise an old and a new revision of
     * the same brief would be shown side by side.
     *
     * @param  array<int, string>  $keys
     */
    private function deactivateStaleSections(int $templateId, array $keys): void
    {
        BriefSection::where('brief_template_id', $templateId)
            ->whereNotIn('key', $keys)
            ->update(['active' => false]);
    }

    private function upsertSection(int $templateId, int $position, array $sectionData): void
    {
        $questionCount = count($sectionData['questions']);

        $section = BriefSection::updateOrCreate(
            ['key' => $sectionData['key']],
            [
                'brief_template_id' => $templateId,
                'name' => $sectionData['name'],
                // Roomix hər bölməni bir abzaslıq giriş mətni ilə açır («Здесь
                // начинается ваш дом»). Bank bu mətnin mənbəyidir — otaq blokları
                // kimi introsuz bölmələrdə sahə boş qalır.
                'intro' => $sectionData['intro'] ?? null,
                'icon' => $sectionData['icon'] ?? null,
                'room_type' => $sectionData['room_type'] ?? null,
                // TZ §8.8: per-section time estimate. Explicit value wins, else ~20s/question.
                'estimated_minutes' => $sectionData['estimated_minutes'] ?? max(2, (int) ceil($questionCount / 3)),
                'position' => $position,
                'active' => true,
            ],
        );

        $keys = [];

        foreach ($sectionData['questions'] as $qPosition => $q) {
            // Two accepted shapes: the assoc bank format, and the legacy
            // positional [key,label,type,options,required,delegatable,skip?].
            $q = isset($q['key']) ? $q : [
                'key' => $q[0], 'label' => $q[1], 'type' => $q[2], 'options' => $q[3],
                'required' => $q[4], 'delegatable' => $q[5], 'skip' => $q[6] ?? null,
            ];

            $label = $q['label'];
            $help = $q['help'] ?? null;
            $keys[] = $q['key'];

            BriefQuestion::updateOrCreate(
                ['brief_section_id' => $section->id, 'key' => $q['key']],
                [
                    'label' => is_array($label) ? $label : ['az' => $label],
                    'help' => $help === null ? null : (is_array($help) ? $help : ['az' => $help]),
                    // Bölmə daxilindəki alt başlıq (Roomix «СТИЛЬ», «ЦВЕТ»…).
                    // Yalnız vizual çeşidləmədir — cavaba və məntiqə təsir etmir.
                    'group' => $q['group'] ?? null,
                    // «Bu suala nümunə şəkilləri gözlənilir» niyyəti; şəkillərin
                    // özü variantların içindədir və admin panelindən yüklənir.
                    'supports_inspiration' => (bool) ($q['inspire'] ?? false),
                    'type' => $q['type'],
                    // Mövcud şəkilləri qoru: seeder yenidən işlədiləndə admin
                    // yüklədiyi `image_url` / `images` dəyərləri silinməməlidir.
                    'options' => $this->mergeOptionImages($section->id, $q['key'], $q['options'] ?? null),
                    'skip_logic' => $q['skip'] ?? null,
                    'is_required' => (bool) $q['required'],
                    'allows_designer_choice' => (bool) $q['delegatable'],
                    'position' => $qPosition,
                    'active' => true,
                ],
            );
        }

        // Questions removed from the bank keep their answers but leave the form.
        BriefQuestion::where('brief_section_id', $section->id)
            ->whereNotIn('key', $keys)
            ->update(['active' => false]);
    }

    /**
     * Bankdakı variantları saxlayır, amma admin panelindən yüklənmiş şəkilləri
     * ITIRMIR.
     *
     * Bank git-dədir və `options` sahəsini bütövlükdə yenidən yazır; şəkillər
     * isə runtime-da variantın içinə (`image_url`, `images`) düşür. Bu metod
     * olmasa, seeder-in hər işləməsi bütün yüklənmiş şəkilləri silərdi.
     * Uyğunlaşdırma `value` üzrədir — etiket dəyişsə də şəkil yerində qalır.
     *
     * @param  array<int, array<string, mixed>>|null  $fresh
     * @return array<int, array<string, mixed>>|null
     */
    private function mergeOptionImages(int $sectionId, string $questionKey, ?array $fresh): ?array
    {
        if ($fresh === null) {
            return null;
        }

        $existing = BriefQuestion::where('brief_section_id', $sectionId)
            ->where('key', $questionKey)
            ->value('options');

        if (! is_array($existing)) {
            return $fresh;
        }

        // `std_or_custom` variantları `options['items']` altındadır; onların da
        // nümunə şəkilləri var, ona görə eyni birləşdirmə o siyahıya tətbiq olunur.
        if (! array_is_list($fresh)) {
            if (is_array($fresh['items'] ?? null) && is_array($existing['items'] ?? null)) {
                $fresh['items'] = $this->carryImages($existing['items'], $fresh['items']);
            }

            // matrix / color_swatch / budget_range kimi tiplərdə `options` sırf
            // konfiqdir (rows, swatches…) — orada birləşdiriləsi şəkil yoxdur.
            return $fresh;
        }

        return array_is_list($existing) ? $this->carryImages($existing, $fresh) : $fresh;
    }

    /**
     * Köhnə siyahıdakı `image_url` / `images` dəyərlərini yeni siyahıya `value`
     * üzrə köçürür — etiket dəyişsə də şəkil öz variantında qalır.
     *
     * @param  array<int, mixed>  $existing
     * @param  array<int, mixed>  $fresh
     * @return array<int, mixed>
     */
    private function carryImages(array $existing, array $fresh): array
    {
        $imagesByValue = [];
        foreach ($existing as $option) {
            if (! is_array($option) || ! isset($option['value'])) {
                continue;
            }
            $carry = array_filter([
                'image_url' => $option['image_url'] ?? null,
                'images' => $option['images'] ?? null,
            ]);
            if ($carry !== []) {
                $imagesByValue[(string) $option['value']] = $carry;
            }
        }

        if ($imagesByValue === []) {
            return $fresh;
        }

        return array_map(
            function ($option) use ($imagesByValue) {
                if (! is_array($option)) {
                    return $option;
                }

                $carry = $imagesByValue[(string) ($option['value'] ?? '')] ?? [];

                // Bankdakı boş `images => []` yüklənmiş şəkilləri üstələməməlidir.
                foreach ($carry as $field => $value) {
                    if (blank($option[$field] ?? null)) {
                        $option[$field] = $value;
                    }
                }

                return $option;
            },
            $fresh,
        );
    }

    /** Focused commercial question-set (distinct keys so it lives beside the residential bank). */
    private function commercialBank(): array
    {
        $opt = fn (array $pairs) => collect($pairs)
            ->map(fn ($label, $value) => ['value' => $value, 'label' => ['az' => $label]])
            ->values()
            ->all();

        return [
            [
                'key' => 'com_object',
                'name' => ['az' => 'Obyekt haqqında', 'ru' => 'Об объекте', 'en' => 'Object'],
                'icon' => 'heroicon-o-building-office',
                'questions' => [
                    ['com_purpose', 'Obyektin təyinatı', 'select', $opt(['office' => 'Ofis', 'retail' => 'Mağaza', 'horeca' => 'Restoran / Kafe', 'clinic' => 'Klinika', 'other' => 'Digər']), true, false],
                    ['com_area', 'Ümumi sahə (m²)', 'number', null, true, false],
                    ['com_floors', 'Mərtəbə sayı', 'number', null, false, false],
                    ['com_capacity', 'Tutum / iş yeri sayı', 'number', null, false, true],
                    ['com_condition', 'Hazırkı vəziyyət', 'select', $opt(['shell' => 'Qara çərçivə', 'fitted' => 'Təmirli', 'operating' => 'Fəaliyyətdə']), true, false],
                ],
            ],
            [
                'key' => 'com_brand',
                'name' => ['az' => 'Üslub və brend', 'ru' => 'Стиль и бренд', 'en' => 'Style & brand'],
                'icon' => 'heroicon-o-swatch',
                'questions' => [
                    ['com_brandbook', 'Brend kitabçası (brandbook) varmı?', 'select', $opt(['yes' => 'Bəli', 'no' => 'Xeyr']), false, false],
                    ['com_style_ref', 'Üslub referansları / gözləntilər', 'textarea', null, false, true],
                    ['com_colors', 'Korporativ rənglər', 'text', null, false, true],
                ],
            ],
            [
                'key' => 'com_zones',
                'name' => ['az' => 'Zonalar və funksiya', 'ru' => 'Зоны и функции', 'en' => 'Zones'],
                'icon' => 'heroicon-o-squares-2x2',
                'questions' => [
                    ['com_zones_list', 'Lazım olan zonalar', 'multiselect', $opt(['reception' => 'Qəbul / resepşn', 'work' => 'İş sahəsi', 'meeting' => 'Toplantı otağı', 'kitchen' => 'Mətbəx / istirahət', 'storage' => 'Anbar', 'sanitary' => 'Sanitar qovşaq']), true, false],
                    ['com_zoning_notes', 'Zonalaşma / axın barədə qeydlər', 'textarea', null, false, true],
                    ['com_notes', 'Əlavə tələblər', 'textarea', null, false, false],
                ],
            ],
        ];
    }
}
