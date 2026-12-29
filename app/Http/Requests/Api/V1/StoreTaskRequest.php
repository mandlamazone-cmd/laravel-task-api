<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    /**
     * Runs before validation, so an outsider gets a 404 whatever they send.
     */
    public function authorize(): bool
    {
        return Gate::authorize('view', $this->route('project'))->allowed();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'required', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', 'required', Rule::enum(TaskPriority::class)],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'assignee_id' => ['nullable', 'integer', $this->projectMemberRule()],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assignee_id.exists' => 'Tasks can only be assigned to members of this project.',
        ];
    }

    protected function projectMemberRule(): mixed
    {
        /** @var Project $project */
        $project = $this->route('project');

        return Rule::exists('project_user', 'user_id')->where('project_id', $project->id);
    }
}
