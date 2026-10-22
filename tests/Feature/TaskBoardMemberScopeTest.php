<?php

namespace Tests\Feature;

use App\Filament\Resources\TaskResource;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\AccessMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskBoardMemberScopeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tapşırıq görünürlüyü iki qatlıdır: LAYİHƏ (üzvlük) və TAPŞIRIĞIN ÖZÜ.
     *
     * Layihə meneceri/sahibkar (Tapşırıq = Tam) layihənin bütün lövhəsini görür.
     * Sıravi işçi (dizayner) üzvü olduğu layihədə yalnız ÖZÜNƏ təyin olunan
     * tapşırığı görür — həmkarınınkini yox (müştəri tələbi, 2026-10-01). Üzvü
     * olmadığı layihədə isə ona təyin edilən tapşırıq da bağlıdır.
     */
    public function test_project_member_sees_only_own_tasks_and_the_manager_sees_the_board(): void
    {
        value(function (): void {
            $owner = User::create(['name' => 'Owner', 'email' => 'owner@scope.az', 'password' => 'secret123', 'role' => 'owner']);
            $designer = User::create(['name' => 'Designer', 'email' => 'designer@scope.az', 'password' => 'secret123', 'role' => 'designer']);
            $other = User::create(['name' => 'Other', 'email' => 'other@scope.az', 'password' => 'secret123', 'role' => 'designer']);
            $stranger = User::create(['name' => 'Stranger', 'email' => 'stranger@scope.az', 'password' => 'secret123', 'role' => 'designer']);
            $client = Client::create(['name' => 'Client', 'status' => 'client']);
            $project = Project::create([
                'client_id' => $client->id, 'name' => 'Project', 'type' => 'apartment',
                'status' => 'active', 'manager_user_id' => $owner->id,
            ]);
            $project->members()->attach([$designer->id, $other->id], ['project_role' => 'designer']);
            $stage = $project->stages()->create(['name' => 'Design', 'position' => 1]);
            $ownTask = Task::create(['project_id' => $project->id, 'stage_id' => $stage->id, 'title' => 'Own', 'status' => 'todo', 'assignee_user_id' => $designer->id]);
            $otherTask = Task::create(['project_id' => $project->id, 'stage_id' => $stage->id, 'title' => 'Other', 'status' => 'todo', 'assignee_user_id' => $other->id]);

            auth()->login($designer);
            $visibleTaskIds = TaskResource::getEloquentQuery()->pluck('id')->all();

            $this->assertEqualsCanonicalizing([$ownTask->id], $visibleTaskIds);
            $this->assertTrue($designer->can('update', $ownTask));
            $this->assertFalse($designer->can('view', $otherTask), 'Həmkarın tapşırığı görünməməlidir.');

            // Menecer (sahibkar) isə bütün lövhəni görür.
            auth()->login($owner);
            AccessMatrix::flushCache();
            $this->assertEqualsCanonicalizing([$ownTask->id, $otherTask->id], TaskResource::getEloquentQuery()->pluck('id')->all());

            // Üzvü olmayan işçi üçün eyni lövhə bağlıdır — hətta tapşırıq ona
            // təyin edilsə belə.
            $strangerTask = Task::create(['project_id' => $project->id, 'stage_id' => $stage->id, 'title' => 'Stranger', 'status' => 'todo', 'assignee_user_id' => $stranger->id]);

            auth()->login($stranger);
            $this->assertSame([], TaskResource::getEloquentQuery()->pluck('id')->all());
            $this->assertFalse($stranger->can('view', $strangerTask));
        });
    }
}
