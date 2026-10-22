<?php

namespace Tests\Feature\Scenarios;

use App\Enums\ApprovalStatus;
use App\Enums\DocumentType;
use App\Models\Approval;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\StudioWorld;
use Tests\TestCase;

/**
 * Scenario: one studio, two clients. A portal customer of client A may not see,
 * reach or change anything on client B's project — through a guessed URL, a
 * polling endpoint or a write. (Before studios were removed the same guarantees
 * were tested across two studios; the client boundary is the one that remains.)
 *
 * Every assertion goes over real HTTP so the middleware stack, route-model
 * binding and policies are exercised the way a real browser would exercise them.
 */
class ClientIsolationScenarioTest extends TestCase
{
    use RefreshDatabase;

    private StudioWorld $world;

    protected function setUp(): void
    {
        parent::setUp();

        $this->world = StudioWorld::make('alfa');
    }

    public function test_the_other_project_belongs_to_another_client(): void
    {
        $this->assertNotSame($this->world->project->client_id, $this->world->otherProject->client_id);
        $this->assertSame($this->world->client->id, $this->world->portalUser->client_id);
    }

    public function test_a_portal_customer_cannot_reach_another_clients_project(): void
    {
        $foreign = $this->world->otherProject->id;

        $reads = [
            route('portal.projects.show', $foreign),
            route('portal.brief', $foreign),
            route('portal.brief.summary', $foreign),
            route('portal.documents', $foreign),
            route('portal.payments', $foreign),
            route('portal.approvals', $foreign),
            route('portal.chat', $foreign),
            route('portal.chat.poll', $foreign),
        ];

        foreach ($reads as $url) {
            $response = $this->actingAs($this->world->portalUser, 'customer')->get($url);

            $this->assertContains(
                $response->status(),
                [403, 404],
                "A müştərisi B müştərisinin marşrutunu açdı: {$url} (status {$response->status()})",
            );
        }
    }

    public function test_a_portal_customer_cannot_write_into_another_clients_project(): void
    {
        $foreign = $this->world->otherProject;

        $chat = $this->actingAs($this->world->portalUser, 'customer')
            ->post(route('portal.chat.send', $foreign->id), ['body' => 'Yad layihəyə mesaj']);
        $this->assertContains($chat->status(), [403, 404]);
        $this->assertDatabaseMissing('chat_messages', ['body' => 'Yad layihəyə mesaj']);

        $line = $foreign->budgetLines()->create([
            'work_type' => 'Döşəmə', 'unit' => 'm2', 'qty' => 5,
            'work_price' => 10, 'material_price' => 5, 'position' => 1, 'visible_to_client' => true,
        ]);
        $approval = Approval::create([
            'approvable_type' => 'budget_line',
            'approvable_id' => $line->id,
            'project_id' => $foreign->id,
            'requested_by_user_id' => $this->world->user('owner')->id,
            'client_user_id' => $this->world->secondPortalUser->id,
            'status' => ApprovalStatus::Pending->value,
        ]);

        $decide = $this->actingAs($this->world->portalUser, 'customer')
            ->post(route('portal.approvals.decide', $approval->id), ['decision' => 'approved']);

        $this->assertContains($decide->status(), [403, 404]);
        $this->assertDatabaseHas('approvals', ['id' => $approval->id, 'status' => 'pending']);
    }

    public function test_a_portal_customer_cannot_download_another_clients_document(): void
    {
        $document = Document::create([
            'project_id' => $this->world->otherProject->id,
            'type' => DocumentType::Contract->value,
            'title' => 'B müqaviləsi',
            'file_path' => 'docs/b-contract.pdf',
            'visible_to_client' => true,
        ]);

        $response = $this->actingAs($this->world->portalUser, 'customer')
            ->get(route('portal.documents.download', [
                'project' => $this->world->otherProject->id,
                'document' => $document->id,
            ]));

        $this->assertContains($response->status(), [403, 404]);
    }

    public function test_the_second_client_sees_only_its_own_project(): void
    {
        $this->actingAs($this->world->secondPortalUser, 'customer')
            ->get(route('portal.projects.show', $this->world->otherProject->id))
            ->assertOk();

        $response = $this->actingAs($this->world->secondPortalUser, 'customer')
            ->get(route('portal.projects.show', $this->world->project->id));

        $this->assertContains($response->status(), [403, 404]);
    }
}
