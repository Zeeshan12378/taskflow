<?php

namespace Tests\Feature;

use App\Http\Controllers\UploadTaskAttachment;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TaskAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.attachments_disk' => 'attachments-test']);
        Storage::fake('attachments-test');
    }

    public function test_an_editor_attaches_an_image_and_it_is_logged_and_listed(): void
    {
        [$project, $task, $owner] = $this->projectWithTask();

        $response = $this->actingAs($owner)->postJson($this->uploadUrl($project, $task), [
            'image' => UploadedFile::fake()->image('homepage.png', 1200, 800),
        ]);

        $response->assertCreated();
        $attachment = $task->attachments()->sole();
        $this->assertSame('homepage.png', $attachment->original_name);
        $this->assertSame('attachments-test', $attachment->disk);
        Storage::disk('attachments-test')->assertExists($attachment->path);
        $this->assertStringStartsWith("task-attachments/{$project->id}/{$task->id}/", $attachment->path);
        $this->assertSame('attached homepage.png', $task->activities()->latest('id')->firstOrFail()->summary());

        Livewire::actingAs($owner)
            ->test('tasks.attachments', ['projectId' => $project->id, 'taskId' => $task->id])
            ->assertSee('1 attached')
            ->assertSee(route('attachments.show', $attachment), false);

        $this->actingAs($owner)->get(route('attachments.show', $attachment))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_only_images_up_to_the_size_limit_are_accepted(): void
    {
        [$project, $task, $owner] = $this->projectWithTask();

        $this->actingAs($owner)->postJson($this->uploadUrl($project, $task), [
            'image' => UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->actingAs($owner)->postJson($this->uploadUrl($project, $task), [
            'image' => UploadedFile::fake()->create('drawing.svg', 2, 'image/svg+xml'),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->actingAs($owner)->postJson($this->uploadUrl($project, $task), [
            'image' => UploadedFile::fake()->image('huge.jpg')->size(UploadTaskAttachment::MAX_KILOBYTES + 1),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->assertSame(0, $task->attachments()->count());
    }

    public function test_a_task_holds_a_limited_number_of_images(): void
    {
        [$project, $task, $owner] = $this->projectWithTask();

        for ($index = 0; $index < UploadTaskAttachment::MAX_PER_TASK; $index++) {
            $task->attachments()->create([
                'user_id' => $owner->id,
                'disk' => 'attachments-test',
                'path' => "task-attachments/{$index}.png",
                'original_name' => "{$index}.png",
                'mime_type' => 'image/png',
                'size' => 100,
            ]);
        }

        $this->actingAs($owner)->postJson($this->uploadUrl($project, $task), [
            'image' => UploadedFile::fake()->image('one-more.png'),
        ])->assertUnprocessable()->assertJsonPath('message', 'A task can hold up to 20 images. Remove one to add another.');
    }

    public function test_viewers_can_see_images_but_not_add_or_remove_them(): void
    {
        [$project, $task, $owner] = $this->projectWithTask();
        $viewer = User::factory()->create();
        $project->team->members()->attach($viewer->id, ['role' => 'viewer']);

        $this->actingAs($viewer)->postJson($this->uploadUrl($project, $task), [
            'image' => UploadedFile::fake()->image('sneaky.png'),
        ])->assertForbidden();

        $this->actingAs($owner)->postJson($this->uploadUrl($project, $task), [
            'image' => UploadedFile::fake()->image('mockup.png'),
        ])->assertCreated();
        $attachment = $task->attachments()->sole();

        $this->actingAs($viewer)->get(route('attachments.show', $attachment))->assertOk();

        Livewire::actingAs($viewer)
            ->test('tasks.attachments', ['projectId' => $project->id, 'taskId' => $task->id])
            ->assertDontSee('Drop images here')
            ->call('removeAttachment', $attachment->id)
            ->assertForbidden();

        $this->assertModelExists($attachment);
    }

    public function test_people_outside_the_project_cannot_see_an_image(): void
    {
        [$project, $task, $owner] = $this->projectWithTask();
        $this->actingAs($owner)->postJson($this->uploadUrl($project, $task), [
            'image' => UploadedFile::fake()->image('private.png'),
        ])->assertCreated();

        $this->actingAs(User::factory()->create())
            ->get(route('attachments.show', $task->attachments()->sole()))
            ->assertForbidden();
    }

    public function test_removing_an_image_deletes_the_file_and_logs_it(): void
    {
        [$project, $task, $owner] = $this->projectWithTask();
        $this->actingAs($owner)->postJson($this->uploadUrl($project, $task), [
            'image' => UploadedFile::fake()->image('old-logo.png'),
        ])->assertCreated();
        $attachment = $task->attachments()->sole();

        Livewire::actingAs($owner)
            ->test('tasks.attachments', ['projectId' => $project->id, 'taskId' => $task->id])
            ->call('removeAttachment', $attachment->id)
            ->assertDispatched('task-modal-refresh')
            ->assertSee('Drop images here');

        $this->assertModelMissing($attachment);
        Storage::disk('attachments-test')->assertMissing($attachment->path);
        $this->assertSame('removed the image old-logo.png', $task->activities()->latest('id')->firstOrFail()->summary());
    }

    /**
     * @return array{0: Project, 1: Task, 2: User}
     */
    private function projectWithTask(): array
    {
        $owner = User::factory()->create();
        $team = Team::query()->create(['owner_id' => $owner->id, 'name' => 'Design team']);
        $team->members()->attach($owner->id, ['role' => 'owner']);

        $project = $owner->projects()->create(['name' => 'Website refresh', 'team_id' => $team->id]);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        $task = $project->tasks()->create([
            'user_id' => $owner->id,
            'project_status_id' => $project->statuses()->firstOrFail()->id,
            'title' => 'Refresh the homepage',
            'priority' => 'medium',
        ]);

        return [$project, $task, $owner];
    }

    private function uploadUrl(Project $project, Task $task): string
    {
        return route('projects.tasks.attachments.store', ['project' => $project->id, 'task' => $task->id]);
    }
}
