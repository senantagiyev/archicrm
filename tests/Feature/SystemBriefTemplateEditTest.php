<?php

namespace Tests\Feature;

use App\Filament\Resources\BriefTemplateResource\Pages\EditBriefTemplate;
use App\Filament\Resources\BriefTemplateResource\Pages\ListBriefTemplates;
use App\Filament\Resources\BriefTemplateResource\RelationManagers\QuestionsRelationManager;
use App\Filament\Resources\BriefTemplateResource\RelationManagers\SectionsRelationManager;
use App\Models\BriefAnswer;
use App\Models\BriefQuestion;
use App\Models\BriefSection;
use App\Models\BriefTemplate;
use App\Models\User;
use App\Services\Brief\BriefBuilderService;
use App\Services\Brief\BriefService;
use App\Support\AccessMatrix;
use Database\Seeders\BriefQuestionBankSeeder;
use Database\Seeders\TranslationSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Features\SupportRedirects\SupportRedirects;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Sistem şablonunun BİRBAŞA redaktəsi (studiyalar silindikdən sonra nüsxə yoxdur).
 *
 *  • «Redaktə et» sistem şablonunun özünü açır; yalnız Brif = Tam;
 *  • redaktə şablonu seeder-dən ayırır (`customized_at`) — `db:seed` admin
 *    dəyişikliyini əzmir, redaktə olunmamış şablon isə bankla sinxron qalır;
 *  • sistem şablonu silinmir (seeder onu yenidən yaradardı), fərdi brif silinir;
 *  • redaktə şərti məntiqi, tərcümələri və bankın əlavə sahələrini itirmir;
 *    xüsusi tipli sualın konfiqi toxunulmaz qalır;
 *  • cavabı olan sual silinmir, gizlədilir — admin cavabı oxuya bilir;
 *  • bölmələr idarə olunur, sual bölmələr arasında köçürülür (otaq ↔ ümumi yox);
 *  • istifadədə olan şablonun redaktəsindən sonra müştərinin cavabı yerində
 *    qalır və portal yeni mətni göstərir.
 */
class SystemBriefTemplateEditTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $studio;

    private BriefTemplate $system;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TranslationSeeder::class);
        $this->seed(BriefQuestionBankSeeder::class);

        $this->studio = StudioWorld::make('fork');
        $this->system = BriefTemplate::default();
    }

    protected function tearDown(): void
    {
        AccessMatrix::flushCache();

        parent::tearDown();
    }

    // ═══════════════════════ 1. Birbaşa redaktə ═══════════════════════

    public function test_the_edit_button_opens_the_system_template_itself(): void
    {
        $this->asStaff('owner');

        Livewire::test(ListBriefTemplates::class)
            ->assertTableActionVisible('edit', $this->system)
            ->assertTableActionDoesNotExist('customize');

        Livewire::test(EditBriefTemplate::class, ['record' => $this->system->getRouteKey()])
            ->assertOk()
            ->assertSee('Bu, sistem şablonudur');

        $this->assertTrue(QuestionsRelationManager::canViewForRecord($this->system, EditBriefTemplate::class));
        $this->assertTrue(SectionsRelationManager::canViewForRecord($this->system, EditBriefTemplate::class));
        $this->assertSame(3, BriefTemplate::count(), 'Redaktə nüsxə yaratmamalıdır.');
    }

    public function test_only_full_brief_access_may_edit(): void
    {
        $viewer = $this->asStaff('visualizer');

        $this->assertFalse($viewer->can('update', $this->system));
        $this->assertFalse(QuestionsRelationManager::canViewForRecord($this->system, EditBriefTemplate::class));

        Livewire::test(ListBriefTemplates::class)
            ->assertTableActionHidden('edit', $this->system);
    }

    public function test_reseeding_the_bank_does_not_touch_an_edited_system_template(): void
    {
        $this->asStaff('owner');
        $question = $this->systemQuestion($this->system, 'object_type');

        $this->assertNull($this->system->customized_at);

        app(BriefBuilderService::class)->updateQuestion($question, [
            'label' => 'Bizim variant', 'type' => 'select',
            'option_list' => [['value' => 'new', 'label' => 'A'], ['value' => 'repair', 'label' => 'B']],
        ]);

        $this->assertNotNull($this->system->fresh()->customized_at, 'Redaktə şablonu seeder-dən ayırmalıdır.');

        $count = $this->system->questions()->count();
        $this->seed(BriefQuestionBankSeeder::class);

        $this->assertSame('Bizim variant', $question->fresh()->getTranslation('label', 'az'));
        $this->assertSame($count, $this->system->fresh()->questions()->count());

        // Redaktə olunmamış sistem şablonu bankla sinxron qalır.
        $quick = BriefTemplate::where('key', 'quick')->firstOrFail();
        $quick->forceFill(['name' => ['az' => 'Əl ilə dəyişdirilib']])->save();
        $this->seed(BriefQuestionBankSeeder::class);
        $this->assertSame('Quick Brief', $quick->fresh()->getTranslation('name', 'az'));
    }

    public function test_reseeding_keeps_the_admins_default_and_active_choices(): void
    {
        $owner = $this->asStaff('owner');
        $custom = app(BriefBuilderService::class)->createTemplate('Bizim brif', null, $owner);

        $this->system->forceFill(['is_default' => false, 'active' => false])->save();
        BriefTemplate::where('key', 'commercial')->update(['is_default' => true]);

        $this->seed(BriefQuestionBankSeeder::class);

        $this->assertFalse($this->system->fresh()->active, 'Seeder söndürülmüş şablonu yandırmamalıdır.');
        $this->assertFalse($this->system->fresh()->is_default);
        $this->assertSame('commercial', BriefTemplate::default()->key);
        $this->assertNotNull($custom->fresh());
    }

    public function test_a_system_template_cannot_be_deleted_but_an_unused_custom_brief_can(): void
    {
        $owner = $this->asStaff('owner');
        $custom = app(BriefBuilderService::class)->createTemplate('Silinəcək', null, $owner);

        $this->assertFalse($owner->can('delete', $this->system));
        $this->assertTrue($owner->can('delete', $custom));

        Livewire::test(ListBriefTemplates::class)
            ->assertTableActionHidden('delete', $this->system)
            ->callTableAction('delete', $custom);

        $this->assertNull(BriefTemplate::find($custom->id));

        $used = app(BriefBuilderService::class)->createTemplate('Göndərilmiş', null, $owner);
        app(BriefService::class)->present($this->studio->project, $used, $owner);
        AccessMatrix::flushCache();
        $this->assertFalse($owner->fresh()->can('delete', $used->fresh()), 'Göndərilmiş brif silinməməlidir.');
    }

    // ═══════════════════════ 3. Redaktə nəyi qoruyur ═══════════════════════

    public function test_editing_keeps_skip_logic_group_translations_and_option_extras(): void
    {
        $owner = $this->asStaff('owner');

        // Bankdakı variant «formanın bilmədiyi» sahə daşıyır (rəng kodları),
        // sualın rus dilində etiketi var — nüsxəyə keçməli və redaktədən sağ çıxmalıdır.
        $systemQuestion = BriefQuestion::whereIn('brief_section_id', $this->system->sections()->select('id'))
            ->where('key', 'object_type')->firstOrFail();
        $options = $systemQuestion->options;
        $options[0]['colors'] = ['#fff', '#000'];
        $options[0]['label']['ru'] = 'Новостройка';
        $systemQuestion->forceFill([
            'options' => $options,
            'label' => $systemQuestion->getTranslations('label') + ['ru' => 'Тип объекта'],
            'skip_logic' => ['question' => 'contact_full_name', 'operator' => 'filled'],
            'group' => 'Obyekt',
        ])->save();

        $fork = $this->system;
        $question = $systemQuestion;

        $this->questionsManager($fork)
            ->mountTableAction('edit', $question)
            ->assertTableActionDataSet(['label' => $systemQuestion->getTranslation('label', 'az'), 'type' => 'select'])
            ->setTableActionData([
                'label' => 'Obyekt nədir?',
                'option_list' => [
                    ['value' => $options[0]['value'], 'label' => 'Yeni tikili'],
                    ['value' => $options[1]['value'], 'label' => $options[1]['label']['az']],
                    ['value' => null, 'label' => 'Yeni variant'],
                ],
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $question->refresh();

        $this->assertSame('Obyekt nədir?', $question->getTranslation('label', 'az'));
        $this->assertSame('Тип объекта', $question->getTranslation('label', 'ru'), 'Rus etiketi itməməlidir.');
        $this->assertSame(['question' => 'contact_full_name', 'operator' => 'filled'], $question->skip_logic, 'Şərti məntiq redaktədə silinməməlidir.');
        $this->assertSame('Obyekt', $question->group);

        $this->assertCount(3, $question->options);
        $this->assertSame($options[0]['value'], $question->options[0]['value'], 'Variant açarı sabit qalmalıdır.');
        $this->assertSame('Yeni tikili', $question->options[0]['label']['az']);
        $this->assertSame('Новостройка', $question->options[0]['label']['ru']);
        $this->assertSame(['#fff', '#000'], $question->options[0]['colors'], 'Bankın əlavə sahələri qorunmalıdır.');
        $this->assertStringStartsWith('opt-', $question->options[2]['value']);
    }

    public function test_a_special_bank_type_keeps_its_structure_while_its_text_is_edited(): void
    {
        $owner = $this->asStaff('owner');
        $fork = $this->system;
        $inventory = $this->systemQuestion($fork, 'room_inventory');
        $config = $inventory->options;

        $this->questionsManager($fork)
            ->mountTableAction('edit', $inventory)
            ->assertTableActionDataSet(['type' => 'room_inventory'])
            ->setTableActionData(['label' => 'Hansı otaqlarınız var?'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $inventory->refresh();
        $this->assertSame('Hansı otaqlarınız var?', $inventory->getTranslation('label', 'az'));
        $this->assertSame('room_inventory', $inventory->type, 'Xüsusi tip dəyişdirilməməlidir.');
        $this->assertSame($config, $inventory->options, 'Otaq növlərinin siyahısı toxunulmaz qalmalıdır.');

        // Payload tipi dəyişməyə çalışsa belə (disabled sahə saxtalaşdırılıb) servis tipi saxlayır.
        app(BriefBuilderService::class)->updateQuestion($inventory, ['label' => 'Otaqlar', 'type' => 'text']);
        $this->assertSame('room_inventory', $inventory->fresh()->type);
        $this->assertSame($config, $inventory->fresh()->options);

        // Konstruktor xüsusi tipdə YENİ sual yaratmır.
        $this->expectException(InvalidArgumentException::class);
        app(BriefBuilderService::class)->addQuestion($fork, ['type' => 'matrix', 'label' => 'x']);
    }

    public function test_an_answered_question_is_hidden_not_deleted_and_the_answer_stays_readable(): void
    {
        $owner = $this->asStaff('owner');
        $fork = $this->system;
        $brief = app(BriefService::class)->present($this->studio->project, $fork, $owner);

        $answered = $this->systemQuestion($fork, 'object_type');
        $untouched = $this->systemQuestion($fork, 'object_address');
        BriefAnswer::create([
            'brief_id' => $brief->id, 'brief_question_id' => $answered->id,
            'value' => $answered->options[0]['value'], 'answered_at' => now(),
        ]);

        $rm = $this->questionsManager($fork);
        $rm->callTableAction('delete', $answered);
        $rm->callTableAction('delete', $untouched);

        $this->assertNull(BriefQuestion::find($untouched->id), 'Cavabsız sual həqiqətən silinir.');

        $answered->refresh();
        $this->assertFalse($answered->active, 'Cavablı sual gizlədilməlidir.');
        $this->assertFalse($fork->fresh()->questions()->whereKey($answered->id)->exists(), 'Konstruktorda görünməməlidir.');

        // Admin cavabı sualın etiketi ilə oxuyur.
        $answer = BriefAnswer::where('brief_question_id', $answered->id)->firstOrFail();
        $this->assertSame($answered->getTranslation('label', 'az'), $answer->question->getTranslation('label', 'az'));
        $this->assertNotSame('—', $answer->question->displayValue($answer->value));

        // Portal gizli sualı artıq göstərmir.
        $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.brief.section', [$this->studio->project, $answered->section]))
            ->assertOk()
            ->assertDontSee($answered->getTranslation('label', 'az'));
    }

    // ═══════════════════════ 4. Bölmələr ═══════════════════════

    public function test_sections_can_be_added_renamed_and_questions_placed_and_moved(): void
    {
        $owner = $this->asStaff('owner');
        $fork = $this->system;

        $sections = Livewire::test(SectionsRelationManager::class, [
            'ownerRecord' => $fork, 'pageClass' => EditBriefTemplate::class,
        ]);

        $sections->callTableAction('create', data: ['name' => 'Bizim əlavə bölmə', 'intro' => 'Qısa izah'])
            ->assertHasNoTableActionErrors();

        $extra = BriefSection::where('brief_template_id', $fork->id)->latest('id')->firstOrFail();
        $this->assertSame('Bizim əlavə bölmə', $extra->getTranslation('name', 'az'));
        $this->assertSame('Qısa izah', $extra->getTranslation('intro', 'az'));
        $this->assertNull($extra->room_type);

        $first = $fork->sections()->firstOrFail();
        $original = $first->getTranslations('name');
        $sections->callTableAction('edit', $first, data: ['name' => 'Əsas məlumat', 'intro' => '', 'position' => $first->position, 'active' => true])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Əsas məlumat', $first->fresh()->getTranslation('name', 'az'));
        $this->assertSame(array_diff_key($original, ['az' => 1]), array_diff_key($first->fresh()->getTranslations('name'), ['az' => 1]));

        // Sual seçilmiş bölməyə düşür.
        $this->questionsManager($fork)
            ->callTableAction('create', data: ['brief_section_id' => $extra->id, 'type' => 'boolean', 'label' => 'Ev heyvanınız var?'])
            ->assertHasNoTableActionErrors();
        $new = BriefQuestion::where('brief_section_id', $extra->id)->firstOrFail();
        $this->assertSame('boolean', $new->type);

        // Ümumi bölmələr arasında köçürmə olur…
        $moved = $this->systemQuestion($fork, 'object_address');
        app(BriefBuilderService::class)->updateQuestion($moved, ['label' => $moved->getTranslation('label', 'az'), 'brief_section_id' => $extra->id]);
        $this->assertSame($extra->id, $moved->fresh()->brief_section_id);
        $this->assertSame('object_address', $moved->fresh()->key, 'Köçürmə açarı dəyişməməlidir.');

        // …otaq bölməsinə isə yox.
        $room = $fork->sections()->whereNotNull('room_type')->firstOrFail();
        try {
            app(BriefBuilderService::class)->updateQuestion($moved->fresh(), ['label' => 'x', 'brief_section_id' => $room->id]);
            $this->fail('Ümumi sual otaq bölməsinə köçürülməməlidir.');
        } catch (InvalidArgumentException) {
            $this->assertSame($extra->id, $moved->fresh()->brief_section_id);
        }

        // Başqa şablonun bölməsi qəbul edilmir.
        $this->expectException(InvalidArgumentException::class);
        app(BriefBuilderService::class)->addQuestion($fork, [
            'brief_section_id' => BriefTemplate::where('key', 'quick')->firstOrFail()->sections()->firstOrFail()->id, 'type' => 'text', 'label' => 'yad',
        ]);
    }

    public function test_section_removal_rules_protect_answers_and_rooms(): void
    {
        $owner = $this->asStaff('owner');
        $fork = $this->system;
        $service = app(BriefBuilderService::class);

        $withQuestions = $fork->sections()->whereNull('room_type')->firstOrFail();
        $room = $fork->sections()->whereNotNull('room_type')->firstOrFail();

        foreach ([$withQuestions, $room] as $section) {
            try {
                $service->deleteSection($section);
                $this->fail('Bu bölmə silinməməlidir: '.$section->key);
            } catch (InvalidArgumentException) {
                $this->assertNotNull($section->fresh());
            }
        }

        // Sualı olan bölmə deaktiv edilir — portal onu göstərmir.
        $service->updateSection($withQuestions, ['name' => $withQuestions->getTranslation('name', 'az'), 'active' => false]);
        $this->assertFalse($withQuestions->fresh()->active);

        // Boş bölmə silinir.
        $empty = $service->addSection($fork, ['name' => 'Boş']);
        $service->deleteSection($empty);
        $this->assertNull($empty->fresh());

        // Sonuncu aktiv bölmə söndürülmür.
        $custom = $service->createTemplate('Tək bölməli', null, $owner);
        $this->expectException(InvalidArgumentException::class);
        $service->updateSection($custom->primarySection, ['name' => 'x', 'active' => false]);
    }

    public function test_renaming_a_single_section_brief_renames_its_section_but_a_system_template_keeps_its_sections(): void
    {
        $owner = $this->asStaff('owner');
        $service = app(BriefBuilderService::class);

        $custom = $service->createTemplate('Köhnə ad', null, $owner);
        $service->renameTemplate($custom, 'Yeni ad', 'Təsvir');
        $this->assertSame('Yeni ad', $custom->fresh()->primarySection->getTranslation('name', 'az'));

        $fork = $this->system;
        $firstSectionName = $fork->sections()->firstOrFail()->getTranslation('name', 'az');
        $englishName = $fork->getTranslation('name', 'en', false);

        Livewire::test(EditBriefTemplate::class, ['record' => $fork->getRouteKey()])
            ->assertSee('Bu, sistem şablonudur')
            ->fillForm(['title' => 'Bizim Premium brif', 'summary' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $fork->refresh();
        $this->assertSame('Bizim Premium brif', $fork->getTranslation('name', 'az'));
        $this->assertSame($englishName, $fork->getTranslation('name', 'en', false), 'Digər dillər qorunmalıdır.');
        $this->assertSame($firstSectionName, $fork->sections()->firstOrFail()->getTranslation('name', 'az'), 'Çox bölməli brifdə birinci bölmə öz adını saxlayır.');
    }

    // ═══════════════════════ 5. Müştəri tərəfi ═══════════════════════

    public function test_editing_a_template_in_use_keeps_the_clients_answers_and_the_portal_renders_it(): void
    {
        $owner = $this->asStaff('owner');

        // Müştəri sistem şablonu ilə doldurmağa başlayıb.
        $brief = app(BriefService::class)->present($this->studio->project, $this->system, $owner);
        $question = $this->systemQuestion($this->system, 'object_type');
        $value = $question->options[1]['value'];
        BriefAnswer::create(['brief_id' => $brief->id, 'brief_question_id' => $question->id, 'value' => $value, 'answered_at' => now()]);

        // Studiya şablonu birbaşa redaktə edir.
        $options = collect($question->options)->map(fn ($o) => ['value' => $o['value'], 'label' => $o['label']['az']])->all();
        $options[1]['label'] = 'Studiyanın öz adı';
        app(BriefBuilderService::class)->updateQuestion($question, ['label' => 'Obyekt nədir?', 'type' => 'select', 'option_list' => $options]);

        $brief = $brief->fresh();
        $this->assertSame($this->system->id, $brief->brief_template_id);
        $this->assertSame($value, app(BriefService::class)->valuesByKey($brief)['object_type'] ?? null, 'Cavab yerində qalmalıdır.');
        $this->assertSame('Studiyanın öz adı', app(BriefService::class)->summaryPanel($brief)['type']);

        $this->actingAs($this->studio->portalUser, 'customer')
            ->get(route('portal.brief.section', [$this->studio->project, $question->section]))
            ->assertOk()
            ->assertSee('Obyekt nədir?')
            ->assertSee('Studiyanın öz adı');
    }

    // ═══════════════════════ Köməkçilər ═══════════════════════

    private function asStaff(string $role, ?StudioWorld $world = null): User
    {
        $world ??= $this->studio;
        $user = $world->user($role);

        // Aktyor dəyişəndə sessiya/redirect vəziyyəti təmizlənir — bax BriefBuilderTest.
        $this->flushSession();
        while (SupportRedirects::$redirectorCacheStack !== []) {
            app()->instance('redirect', array_pop(SupportRedirects::$redirectorCacheStack));
        }

        AccessMatrix::flushCache();
        $this->actingAs($user);
        Filament::setCurrentPanel('app');

        return $user;
    }

    private function systemQuestion(BriefTemplate $template, string $key): BriefQuestion
    {
        return BriefQuestion::whereIn('brief_section_id', BriefSection::where('brief_template_id', $template->id)->select('id'))
            ->where('key', $key)
            ->where('active', true)
            ->firstOrFail();
    }

    private function questionsManager(BriefTemplate $template): Testable
    {
        return Livewire::test(QuestionsRelationManager::class, [
            'ownerRecord' => $template->fresh(),
            'pageClass' => EditBriefTemplate::class,
        ]);
    }
}
