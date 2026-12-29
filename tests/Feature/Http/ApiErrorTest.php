<?php

namespace Tests\Feature\Http;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ApiErrorTest extends TestCase
{
    use RefreshDatabase;

    private const array NOT_FOUND = ['message' => 'Not found.', 'code' => 'not_found'];

    /**
     * @return array<string, array{string, string, array<string, mixed>}>
     */
    public static function requestsAnOutsiderCanMake(): array
    {
        return [
            'show the project' => ['GET', '/api/v1/projects/%d', []],
            'update it with a valid body' => ['PATCH', '/api/v1/projects/%d', ['name' => 'Mine now']],
            'update it with an invalid body' => ['PATCH', '/api/v1/projects/%d', ['name' => '']],
            'delete it' => ['DELETE', '/api/v1/projects/%d', []],
            'list members' => ['GET', '/api/v1/projects/%d/members', []],
            'add a member with an invalid body' => ['POST', '/api/v1/projects/%d/members', []],
            'list tasks' => ['GET', '/api/v1/projects/%d/tasks', []],
            'list tasks with an invalid filter' => ['GET', '/api/v1/projects/%d/tasks?status=nope', []],
            'create a task with an invalid body' => ['POST', '/api/v1/projects/%d/tasks', []],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('requestsAnOutsiderCanMake')]
    public function test_a_hidden_project_and_a_missing_project_get_the_same_answer(string $method, string $path, array $payload): void
    {
        $hidden = Project::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->json($method, sprintf($path, $hidden->id), $payload)->assertNotFound()->assertExactJson(self::NOT_FOUND);
        $this->json($method, sprintf($path, $hidden->id + 1), $payload)->assertNotFound()->assertExactJson(self::NOT_FOUND);
    }

    public function test_a_hidden_task_stays_hidden_when_the_body_is_invalid(): void
    {
        $task = Task::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson("/api/v1/projects/{$task->project_id}/tasks/{$task->id}", ['status' => 'nope'])
            ->assertNotFound()
            ->assertExactJson(self::NOT_FOUND);
    }

    public function test_every_error_carries_a_stable_code(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        $this->postJson('/api/v1/auth/login')->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['message', 'code', 'errors' => ['email', 'password', 'device_name']]);
        $this->getJson('/api/v1/nowhere')->assertNotFound()->assertExactJson(self::NOT_FOUND);
        $this->putJson('/api/v1/auth/login')->assertMethodNotAllowed()->assertJsonPath('code', 'method_not_allowed');

        $member = User::factory()->create();
        $project = Project::factory()->withMembers($member)->create();
        Sanctum::actingAs($member);

        $this->deleteJson("/api/v1/projects/{$project->id}")->assertForbidden()
            ->assertExactJson(['message' => 'Only the project owner can do this.', 'code' => 'forbidden']);
    }

    public function test_an_unexpected_failure_does_not_leak_its_message(): void
    {
        Route::get('/api/v1/boom', fn () => throw new RuntimeException('SQLSTATE: secret detail'));

        $this->getJson('/api/v1/boom')->assertInternalServerError()
            ->assertExactJson(['message' => 'Server Error', 'code' => 'server_error']);
    }

    public function test_responses_may_not_be_cached_or_sniffed(): void
    {
        $this->getJson('/api/v1/me')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
