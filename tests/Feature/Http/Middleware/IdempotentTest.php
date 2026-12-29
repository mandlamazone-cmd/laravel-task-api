<?php

namespace Tests\Feature\Http\Middleware;

use App\Models\IdempotencyKey;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class IdempotentTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeating_a_create_returns_the_first_answer_and_makes_one_task(): void
    {
        $url = $this->tasksUrlForSignedInOwner();

        $first = $this->postJson($url, ['title' => 'Write tests'], ['Idempotency-Key' => 'abc'])
            ->assertCreated()
            ->assertHeaderMissing('Idempotency-Replayed');
        $second = $this->postJson($url, ['title' => 'Write tests'], ['Idempotency-Key' => 'abc'])
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_without_a_key_every_request_creates_a_task(): void
    {
        $url = $this->tasksUrlForSignedInOwner();

        $this->postJson($url, ['title' => 'Write tests'])->assertCreated();
        $this->postJson($url, ['title' => 'Write tests'])->assertCreated();

        $this->assertDatabaseCount('tasks', 2);
    }

    public function test_a_key_cannot_be_reused_for_a_different_body(): void
    {
        $url = $this->tasksUrlForSignedInOwner();
        $this->postJson($url, ['title' => 'First'], ['Idempotency-Key' => 'abc'])->assertCreated();

        $this->postJson($url, ['title' => 'Second'], ['Idempotency-Key' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'idempotency_key_reused');

        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_a_refused_request_can_be_corrected_with_the_same_key(): void
    {
        $url = $this->tasksUrlForSignedInOwner();

        $this->postJson($url, ['title' => ''], ['Idempotency-Key' => 'abc'])->assertJsonValidationErrors('title');
        $this->postJson($url, ['title' => 'Now it has one'], ['Idempotency-Key' => 'abc'])->assertCreated();
    }

    public function test_a_failure_after_saving_leaves_neither_the_task_nor_the_key(): void
    {
        $url = $this->tasksUrlForSignedInOwner();
        Task::created(fn () => throw new RuntimeException('Something broke after the insert.'));

        $this->postJson($url, ['title' => 'Write tests'], ['Idempotency-Key' => 'abc'])->assertInternalServerError();

        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('idempotency_keys', 0);
    }

    public function test_two_people_can_use_the_same_key(): void
    {
        foreach (User::factory()->count(2)->create() as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/v1/projects', ['name' => 'Launch'], ['Idempotency-Key' => 'abc'])
                ->assertCreated()
                ->assertJsonPath('data.owner.id', $user->id);
        }
    }

    public function test_a_key_that_is_too_long_is_refused(): void
    {
        $this->postJson($this->tasksUrlForSignedInOwner(), ['title' => 'Write tests'], ['Idempotency-Key' => str_repeat('a', 256)])
            ->assertJsonValidationErrors('Idempotency-Key');
    }

    public function test_keys_are_pruned_after_a_day(): void
    {
        $url = $this->tasksUrlForSignedInOwner();
        $this->postJson($url, ['title' => 'Old'], ['Idempotency-Key' => 'old'])->assertCreated();
        $this->travel(25)->hours();
        $this->postJson($url, ['title' => 'New'], ['Idempotency-Key' => 'new'])->assertCreated();

        $this->artisan('model:prune', ['--model' => IdempotencyKey::class])->assertSuccessful();

        $this->assertSame(['new'], IdempotencyKey::pluck('key')->all());
    }

    private function tasksUrlForSignedInOwner(): string
    {
        $project = Project::factory()->create();
        Sanctum::actingAs($project->owner);

        return "/api/v1/projects/{$project->id}/tasks";
    }
}
