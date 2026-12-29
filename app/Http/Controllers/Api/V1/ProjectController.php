<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Idempotent;
use App\Http\Requests\Api\V1\StoreProjectRequest;
use App\Http\Requests\Api\V1\UpdateProjectRequest;
use App\Http\Resources\V1\ProjectResource;
use App\Models\Project;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    /**
     * List the projects the signed-in user belongs to.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $projects = Project::query()
            ->visibleTo($request->user())
            ->with('owner')
            ->withCount(['members', 'openTasks'])
            ->latest('id')
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return ProjectResource::collection($projects);
    }

    /**
     * Create a project owned by the signed-in user.
     */
    #[HeaderParameter(Idempotent::HEADER, 'Any unique string per create, for example a UUID. Send the same one when repeating a request that may already have arrived.', type: 'string', required: false, example: '4f1c9a52-7d0e-4b1f-9a53-2f6f0a6f3c11')]
    public function store(StoreProjectRequest $request): JsonResponse
    {
        $project = $request->user()->ownedProjects()->create($request->validated());

        return (new ProjectResource($project->load('owner', 'members')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a project with its owner, members and open task count.
     */
    public function show(Project $project): ProjectResource
    {
        Gate::authorize('view', $project);

        return new ProjectResource($project->load('owner', 'members')->loadCount('openTasks'));
    }

    /**
     * Rename a project or change its description (owner only).
     */
    public function update(UpdateProjectRequest $request, Project $project): ProjectResource
    {
        $project->update($request->validated());

        return new ProjectResource($project->load('owner', 'members'));
    }

    /**
     * Delete a project and all of its tasks (owner only).
     */
    public function destroy(Project $project): Response
    {
        Gate::authorize('delete', $project);

        $project->delete();

        return response()->noContent();
    }
}
