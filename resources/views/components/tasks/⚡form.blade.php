<?php

use App\Actions\Tasks\MoveTaskToStatus;
use App\Enums\StatusCategory;
use App\Enums\StatusTransitionBlocker;
use App\Models\Project;
use App\Models\ProjectLabel;
use App\Models\ProjectStatus;
use App\Models\Cycle;
use App\Models\Task;
use App\Models\TaskTemplate;
use App\Support\RichText;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Task · Orbitasks')] class extends Component
{
    #[Locked]
    public int $projectId;

    #[Locked]
    public ?int $taskId = null;

    /**
     * True for viewers: the task is shown but nothing in it can be changed.
     */
    #[Locked]
    public bool $readOnly = false;

    public string $title = '';

    public string $description = '';

    public string $statusId = '';

    public string $priority = 'medium';

    public string $type = 'task';

    public string $blockedReason = '';

    public string $dueDate = '';

    public string $githubUrl = '';

    public string $assigneeId = '';

    public string $reviewerId = '';

    public string $cycleId = '';

    public string $storyPoints = '';

    /** @var array<int, array{text: string, completed: bool}> */
    public array $checklistItems = [];

    /** @var array<int, int|string> */
    public array $selectedLabelIds = [];

    public string $labelName = '';

    public string $labelColor = 'slate';

    public string $labelMessage = '';

    public string $selectedTaskTemplate = '';

    public string $templateName = '';

    public string $templateMessage = '';

    public bool $modal = false;

    public bool $editingTitle = false;

    public bool $editingDescription = false;

    public ?string $editingDetailField = null;

    #[Computed]
    public function project(): Project
    {
        return Project::query()->accessibleTo(auth()->user())->with(['statuses', 'team.members', 'members', 'user'])->findOrFail($this->projectId);
    }

    #[Computed]
    public function task(): ?Task
    {
        if ($this->taskId === null) {
            return null;
        }

        return $this->project->tasks()->with(['status', 'assignee', 'cycle', 'labels'])->findOrFail($this->taskId);
    }

    /**
     * Warns when the chosen assignee already has more work than is healthy.
     */
    #[Computed]
    public function assigneeCapacityWarning(): ?string
    {
        if (! ctype_digit($this->assigneeId)) {
            return null;
        }

        $assignee = $this->project->assignableMembers()->firstWhere('id', (int) $this->assigneeId);

        return $assignee === null ? null : \App\Support\TeamPulse::capacityWarning($assignee);
    }

    #[Computed]
    public function visibleTaskCycle(): ?Cycle
    {
        $cycle = $this->task?->cycle;

        if ($cycle?->project_id === $this->projectId) {
            return $cycle;
        }

        if (
            $cycle !== null
            && $cycle->project_id === null
            && $cycle->team_id === $this->project->team_id
            && $this->canAssignTeamCycle
        ) {
            return $cycle;
        }

        return null;
    }

    #[Computed]
    public function canAssignTeamCycle(): bool
    {
        return $this->project->team?->members->contains('id', auth()->id()) ?? false;
    }

    #[Computed]
    public function availableCycles()
    {
        $currentCycleId = $this->task?->cycle_id;
        $canViewCurrentCycle = $currentCycleId !== null
            && Cycle::query()
                ->whereKey($currentCycleId)
                ->where(function ($query): void {
                    $query->where('project_id', $this->projectId);

                    if ($this->canAssignTeamCycle && $this->project->team_id !== null) {
                        $query->orWhere('team_id', $this->project->team_id);
                    }
                })
                ->exists();

        return Cycle::query()
            ->where(function ($query): void {
                $query->where('project_id', $this->projectId);

                if ($this->canAssignTeamCycle && $this->project->team_id !== null) {
                    $query->orWhere('team_id', $this->project->team_id);
                }
            })
            ->where(fn ($query) => $query->where(fn ($query) => $query->whereIn('status', ['planned', 'active'])->whereDate('end_date', '>=', today()))
                ->when($canViewCurrentCycle, fn ($query) => $query->orWhereKey($currentCycleId)))
            ->orderBy('start_date')
            ->get();
    }

    #[Computed]
    public function taskTemplates()
    {
        return $this->project->taskTemplates()->get();
    }

    #[Computed]
    public function projectLabels()
    {
        return $this->project->labels()->get();
    }

    public function mount(int $project, ?int $task = null, bool $modal = false): void
    {
        $this->modal = $modal;
        $record = Project::query()->accessibleTo(auth()->user())->with(['statuses', 'team.members', 'members', 'user'])->findOrFail($project);
        $this->authorize('view', $record);
        $this->projectId = $record->id;

        if ($task === null) {
            $this->authorize('create', [Task::class, $record]);
            $this->statusId = (string) $record->statuses->first()?->id;

            return;
        }

        $taskRecord = $record->tasks()->findOrFail($task);
        $this->authorize('view', $taskRecord);
        $this->readOnly = auth()->user()->cannot('update', $taskRecord);

        $this->taskId = $taskRecord->id;
        $this->title = $taskRecord->title;
        $this->description = $taskRecord->description ?? '';
        $this->statusId = (string) $taskRecord->project_status_id;
        $this->priority = $taskRecord->priority;
        $this->type = $taskRecord->type;
        $this->blockedReason = $taskRecord->blocked_reason ?? '';
        $this->dueDate = $taskRecord->due_date?->format('Y-m-d') ?? '';
        $this->githubUrl = $taskRecord->github_url ?? '';
        $this->assigneeId = (string) ($taskRecord->assignee_id ?? '');
        $this->reviewerId = (string) ($taskRecord->reviewer_id ?? '');
        $this->cycleId = (string) ($taskRecord->cycle_id ?? '');
        $this->storyPoints = (string) ($taskRecord->story_points ?? '');
        $this->checklistItems = $taskRecord->checklist ?? [];
        $this->selectedLabelIds = $taskRecord->labels->modelKeys();
    }

    public function editInlineField(string $field): void
    {
        abort_unless(in_array($field, ['title', 'description'], true), 404);
        abort_if($this->taskId === null, 404);
        $this->authorize('update', $this->task);
        $this->editingTitle = $field === 'title';
        $this->editingDescription = $field === 'description';
        $this->resetValidation($field);
    }

    public function cancelInlineField(string $field): void
    {
        abort_unless(in_array($field, ['title', 'description'], true), 404);
        $task = $this->task;
        abort_if($task === null, 404);
        $this->{$field} = $field === 'title' ? $task->title : ($task->description ?? '');
        $this->editingTitle = false;
        $this->editingDescription = false;
        $this->resetValidation($field);
    }

    public function saveInlineField(string $field): void
    {
        abort_unless(in_array($field, ['title', 'description'], true), 404);
        $task = $this->task;
        abort_if($task === null, 404);
        $this->authorize('update', $task);
        if ($field === 'description') {
            $this->description = RichText::sanitize($this->description);
        }
        $rules = $field === 'title'
            ? ['title' => ['required', 'string', 'max:180']]
            : ['description' => ['nullable', 'string', 'max:20000']];
        if ($field === 'title') {
            $this->title = trim($this->title);
        }

        $validated = $this->validate($rules);
        if ($field === 'description' && mb_strlen(RichText::plainText($validated['description'] ?? '')) > 5000) {
            $this->addError('description', 'The description may not be greater than 5000 characters.');

            return;
        }
        $value = $field === 'title' ? trim($validated[$field]) : ($validated[$field] ?: null);
        $task->update([$field => $value]);
        $this->{$field} = $value ?? '';
        $this->editingTitle = false;
        $this->editingDescription = false;
        unset($this->task);
        $this->dispatch('task-modal-refresh');
    }

    public function applyTaskTemplate(): void
    {
        abort_if($this->taskId !== null, 404);

        $project = $this->project;
        $this->authorize('create', [Task::class, $project]);
        $validated = $this->validate([
            'selectedTaskTemplate' => [
                'required',
                'integer',
                Rule::exists('task_templates', 'id')->where('project_id', $project->id),
            ],
        ]);
        $template = $project->taskTemplates()->findOrFail($validated['selectedTaskTemplate']);

        $this->title = $template->title;
        $this->description = $template->description ?? '';
        $this->type = $template->type;
        $this->priority = $template->priority;
        $this->storyPoints = (string) ($template->story_points ?? '');
        $this->checklistItems = array_map(
            fn (array $item): array => ['text' => $item['text'], 'completed' => false],
            $template->checklist ?? [],
        );
        $this->templateMessage = 'Template applied. Add task-specific details before saving.';
        $this->resetValidation(['title', 'description', 'type', 'priority', 'storyPoints', 'selectedTaskTemplate', 'checklistItems']);
    }

    public function saveTaskTemplate(): void
    {
        $project = $this->project;
        $this->authorize('update', $project);

        $this->templateName = trim($this->templateName);
        $this->title = trim($this->title);
        $this->description = RichText::sanitize($this->description);
        $this->trimChecklistItemText();

        $validated = $this->validate([
            'templateName' => [
                'required',
                'string',
                'max:100',
                Rule::unique('task_templates', 'name')->where('project_id', $project->id),
            ],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:20000'],
            'type' => ['required', Rule::in(Task::TYPES)],
            'priority' => ['required', Rule::in(Task::PRIORITIES)],
            'storyPoints' => ['nullable', 'integer', Rule::in([1, 2, 3, 5, 8, 13, 21])],
            ...$this->checklistRules(),
        ]);

        if (mb_strlen(RichText::plainText($validated['description'] ?? '')) > 5000) {
            $this->addError('description', 'The description may not be greater than 5000 characters.');

            return;
        }

        $project->taskTemplates()->create([
            'created_by' => auth()->id(),
            'name' => $validated['templateName'],
            'title' => $validated['title'],
            'description' => $validated['description'] ?: null,
            'type' => $validated['type'],
            'priority' => $validated['priority'],
            'story_points' => blank($validated['storyPoints'] ?? null) ? null : $validated['storyPoints'],
            'checklist' => $this->templateChecklist($validated['checklistItems'] ?? []),
        ]);

        $this->templateName = '';
        $this->templateMessage = 'Task template saved.';
        $this->dispatch('task-templates-changed');
        $this->resetValidation('templateName');
        unset($this->taskTemplates);
    }

    public function addChecklistItem(): void
    {
        $this->authorizeChecklistChanges();

        if (count($this->checklistItems) >= 30) {
            $this->addError('checklistItems', 'A checklist may contain no more than 30 items.');

            return;
        }

        $this->checklistItems[] = ['text' => '', 'completed' => false];
        $this->resetValidation('checklistItems');
    }

    public function removeChecklistItem(int $index): void
    {
        $this->authorizeChecklistChanges();
        abort_unless(array_key_exists($index, $this->checklistItems), 404);

        unset($this->checklistItems[$index]);
        $this->checklistItems = array_values($this->checklistItems);
        $this->resetValidation('checklistItems');
    }

    public function saveChecklist(): void
    {
        $task = $this->task;
        abort_if($task === null, 404);
        $this->authorize('update', $task);
        $this->trimChecklistItemText();
        $validated = $this->validate($this->checklistRules());

        $task->update(['checklist' => $validated['checklistItems'] ?? []]);
        $this->checklistItems = $task->refresh()->checklist ?? [];
        $this->resetValidation('checklistItems');
        unset($this->task);
        $this->dispatch('task-modal-refresh');
    }

    public function deleteTaskTemplate(int $templateId): void
    {
        $project = $this->project;
        $this->authorize('update', $project);
        $project->taskTemplates()->findOrFail($templateId)->delete();
        $this->templateMessage = 'Task template deleted.';
        $this->dispatch('task-templates-changed');
        unset($this->taskTemplates);
    }

    public function createProjectLabel(): void
    {
        $project = $this->project;
        $this->authorize('view', $project);
        $this->labelName = trim($this->labelName);

        $validated = $this->validate([
            'labelName' => [
                'required',
                'string',
                'max:40',
                Rule::unique('project_labels', 'name')->where('project_id', $project->id),
            ],
            'labelColor' => ['required', Rule::in(ProjectLabel::COLORS)],
        ]);

        $label = $project->labels()->create([
            'name' => $validated['labelName'],
            'color' => $validated['labelColor'],
        ]);
        $this->selectedLabelIds[] = $label->id;
        $this->labelName = '';
        $this->labelColor = 'slate';
        $this->labelMessage = 'Project label created.';
        $this->resetValidation(['labelName', 'labelColor']);
        unset($this->projectLabels);
    }

    public function deleteProjectLabel(int $labelId): void
    {
        $project = $this->project;
        $this->authorize('update', $project);
        $label = $project->labels()->findOrFail($labelId);
        $label->delete();
        $this->selectedLabelIds = array_values(array_filter(
            $this->selectedLabelIds,
            fn (mixed $selectedLabelId): bool => (int) $selectedLabelId !== $label->id,
        ));
        $this->labelMessage = 'Project label deleted.';
        unset($this->projectLabels, $this->task);
    }

    public function editDetailField(string $field): void
    {
        abort_unless(in_array($field, ['type', 'statusId', 'priority', 'dueDate', 'githubUrl', 'assigneeId', 'reviewerId', 'cycleId', 'storyPoints', 'blockedReason'], true), 404);
        $task = $this->task;
        abort_if($task === null, 404);
        $this->authorize('update', $task);
        $this->editingDetailField = $field;
        $this->resetValidation($field);
    }

    public function cancelDetailField(string $field): void
    {
        abort_unless(in_array($field, ['type', 'statusId', 'priority', 'dueDate', 'githubUrl', 'assigneeId', 'reviewerId', 'cycleId', 'storyPoints', 'blockedReason'], true), 404);
        $task = $this->task;
        abort_if($task === null, 404);
        $this->authorize('update', $task);

        $this->{$field} = match ($field) {
            'type' => $task->type,
            'statusId' => (string) $task->project_status_id,
            'priority' => $task->priority,
            'dueDate' => $task->due_date?->format('Y-m-d') ?? '',
            'githubUrl' => $task->github_url ?? '',
            'assigneeId' => (string) ($task->assignee_id ?? ''),
            'reviewerId' => (string) ($task->reviewer_id ?? ''),
            'cycleId' => (string) ($task->cycle_id ?? ''),
            'storyPoints' => (string) ($task->story_points ?? ''),
            'blockedReason' => $task->blocked_reason ?? '',
        };
        $this->editingDetailField = null;
        $this->resetValidation($field);
    }

    public function saveDetailField(string $field): void
    {
        abort_unless(in_array($field, ['type', 'statusId', 'priority', 'dueDate', 'githubUrl', 'assigneeId', 'reviewerId', 'cycleId', 'storyPoints', 'blockedReason'], true), 404);
        $task = $this->task;
        abort_if($task === null, 404);
        $this->authorize('update', $task);
        if ($field === 'blockedReason') {
            $this->blockedReason = RichText::sanitize($this->blockedReason);
        }
        $project = $this->project;
        $currentStatus = $task->status;
        $status = $field === 'statusId' ? $project->statuses()->findOrFail($this->statusId) : $currentStatus;
        $rules = match ($field) {
            'type' => ['type' => ['required', Rule::in(Task::TYPES)]],
            'statusId' => ['statusId' => ['required', 'integer', Rule::exists('project_statuses', 'id')->where('project_id', $project->id)]],
            'priority' => ['priority' => ['required', Rule::in(Task::PRIORITIES)]],
            'dueDate' => ['dueDate' => ['nullable', 'date']],
            'githubUrl' => ['githubUrl' => $this->githubUrlRules()],
            'assigneeId' => ['assigneeId' => ['nullable', 'integer', Rule::in($project->assignableMemberIds())]],
            'reviewerId' => ['reviewerId' => [$currentStatus?->requiresReviewer() ? 'required' : 'nullable', 'integer', Rule::in($project->assignableMemberIds())]],
            'cycleId' => ['cycleId' => ['nullable', 'integer', ...$this->cycleAssignmentRules($project, $task->cycle_id)]],
            'storyPoints' => ['storyPoints' => ['nullable', 'integer', Rule::in([1, 2, 3, 5, 8, 13, 21])]],
            'blockedReason' => ['blockedReason' => [$currentStatus?->isBlocked() ? 'required' : 'nullable', 'string', 'max:10000']],
        };
        if ($field === 'blockedReason' && $currentStatus?->isBlocked() && RichText::isEmpty($this->blockedReason)) {
            $this->addError('blockedReason', 'A blocked reason is required.');

            return;
        }
        $validated = $this->validate($rules);
        if ($field === 'blockedReason' && mb_strlen(RichText::plainText($validated['blockedReason'] ?? '')) > 1000) {
            $this->addError('blockedReason', 'The blocked reason may not be greater than 1000 characters.');

            return;
        }

        $blocker = $field === 'statusId' ? app(MoveTaskToStatus::class)->blocker($task, $status) : null;

        if ($blocker !== null) {
            $this->addError('statusId', match ($blocker) {
                StatusTransitionBlocker::ReviewerRequired => 'Assign a reviewer before moving this task into review.',
                StatusTransitionBlocker::BlockedReasonRequired => 'Add a blocked reason before moving this task to Blocked.',
            });

            return;
        }

        $databaseField = match ($field) {
            'statusId' => 'project_status_id',
            'dueDate' => 'due_date',
            'githubUrl' => 'github_url',
            'assigneeId' => 'assignee_id',
            'reviewerId' => 'reviewer_id',
            'cycleId' => 'cycle_id',
            'storyPoints' => 'story_points',
            'blockedReason' => 'blocked_reason',
            default => $field,
        };
        $value = $validated[$field] ?? null;
        $value = in_array($field, ['githubUrl', 'assigneeId', 'reviewerId', 'cycleId', 'storyPoints'], true) && blank($value) ? null : $value;
        $attributes = [$databaseField => $value];

        if ($field === 'statusId' && ! $status->isBlocked()) {
            $attributes['blocked_reason'] = null;
            $this->blockedReason = '';
        }

        $task->update($attributes);
        $this->{$field} = $value === null ? '' : (string) $value;
        $this->editingDetailField = null;
        unset($this->task);
        $this->dispatch('task-modal-refresh');
    }

    /**
     * The project's first Done column, used by the "Mark done" button.
     */
    #[Computed]
    public function doneStatus(): ?ProjectStatus
    {
        return $this->project->statuses->first(fn (ProjectStatus $status): bool => $status->category === StatusCategory::Done);
    }

    /**
     * How many people follow this task, and whether you are one of them.
     *
     * @return array{count: int, mine: bool}
     */
    #[Computed]
    public function watching(): array
    {
        $task = $this->task;

        if ($task === null) {
            return ['count' => 0, 'mine' => false];
        }

        return [
            'count' => $task->watchers()->count(),
            'mine' => $task->watchers()->whereKey(auth()->id())->exists(),
        ];
    }

    public function toggleWatch(): void
    {
        $task = $this->task;
        abort_if($task === null, 404);
        $this->authorize('view', $task);
        $task->watchers()->toggle([auth()->id()]);
        unset($this->watching);
    }

    #[On('task-watchers-changed')]
    public function refreshWatchers(): void
    {
        unset($this->watching);
    }

    public function markDone(): void
    {
        $doneStatus = $this->doneStatus;
        abort_if($doneStatus === null, 404);
        $this->statusId = (string) $doneStatus->id;
        $this->saveDetailField('statusId');
    }

    public function save(): void
    {
        $project = Project::query()->accessibleTo(auth()->user())->findOrFail($this->projectId);
        $this->authorize('view', $project);
        $this->description = RichText::sanitize($this->description);
        $this->blockedReason = trim(RichText::sanitize($this->blockedReason));
        $this->trimChecklistItemText();
        $targetStatus = $project->statuses()->whereKey($this->statusId)->first();
        $statusIsBlocked = $targetStatus?->isBlocked() ?? false;
        $canAssignTeamCycle = $project->team?->members->contains('id', auth()->id()) ?? false;
        $currentStatusId = $this->taskId === null ? null : $project->tasks()->whereKey($this->taskId)->value('project_status_id');
        $currentCycleId = $this->taskId === null ? null : $project->tasks()->whereKey($this->taskId)->value('cycle_id');
        $isEnteringReview = $targetStatus?->requiresReviewer()
            && ($currentStatusId === null || (int) $currentStatusId !== (int) $this->statusId);

        $rules = [
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:20000'],
            'statusId' => [
                'required',
                'integer',
                Rule::exists('project_statuses', 'id')->where('project_id', $project->id),
            ],
            'priority' => ['required', Rule::in(Task::PRIORITIES)],
            'type' => ['required', Rule::in(Task::TYPES)],
            'storyPoints' => ['nullable', 'integer', Rule::in([1, 2, 3, 5, 8, 13, 21])],
            ...$this->checklistRules(),
            'blockedReason' => [$statusIsBlocked ? 'required' : 'nullable', 'string', 'max:10000'],
            'dueDate' => ['nullable', 'date'],
            'githubUrl' => $this->githubUrlRules(),
            'assigneeId' => ['nullable', 'integer', Rule::in($project->assignableMemberIds())],
            'reviewerId' => [$isEnteringReview ? 'required' : 'nullable', 'integer', Rule::in($project->assignableMemberIds())],
            'selectedLabelIds' => ['nullable', 'array', 'max:20'],
            'selectedLabelIds.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('project_labels', 'id')->where('project_id', $project->id),
            ],
        ];

        $rules['cycleId'] = ['nullable', 'integer', ...$this->cycleAssignmentRules($project, $currentCycleId)];

        $validated = $this->validate($rules);

        if (mb_strlen(RichText::plainText($validated['description'] ?? '')) > 5000) {
            $this->addError('description', 'The description may not be greater than 5000 characters.');

            return;
        }

        if ($statusIsBlocked && RichText::isEmpty($validated['blockedReason'] ?? '')) {
            $this->addError('blockedReason', 'A blocked reason is required.');

            return;
        }

        if (mb_strlen(RichText::plainText($validated['blockedReason'] ?? '')) > 1000) {
            $this->addError('blockedReason', 'The blocked reason may not be greater than 1000 characters.');

            return;
        }

        $attributes = [
            'title' => $validated['title'],
            'description' => $validated['description'],
            'project_status_id' => $validated['statusId'],
            'priority' => $validated['priority'],
            'type' => $validated['type'],
            'story_points' => blank($validated['storyPoints'] ?? null) ? null : $validated['storyPoints'],
            'checklist' => $validated['checklistItems'] ?? [],
            'blocked_reason' => $statusIsBlocked ? $validated['blockedReason'] : null,
            'due_date' => $validated['dueDate'] ?: null,
            'github_url' => $validated['githubUrl'] ?: null,
            'assignee_id' => $validated['assigneeId'] ?: null,
            'reviewer_id' => $validated['reviewerId'] ?: null,
        ];

        $attributes['cycle_id'] = $validated['cycleId'] ?: null;

        if ($this->taskId !== null) {
            $task = $project->tasks()->findOrFail($this->taskId);
            $this->authorize('update', $task);
            DB::transaction(function () use ($task, $attributes, $validated): void {
                $task->update($attributes);
                $this->syncTaskLabels($task, array_map('intval', $validated['selectedLabelIds'] ?? []));
            });
            session()->flash('status', 'Task updated.');
        } else {
            $this->authorize('create', [Task::class, $project]);
            DB::transaction(function () use ($project, $attributes, $validated): void {
                $task = $project->tasks()->create($attributes + ['user_id' => auth()->id()]);
                $this->syncTaskLabels($task, array_map('intval', $validated['selectedLabelIds'] ?? []));
            });
            session()->flash('status', 'Task created.');
        }

        if ($this->modal) {
            $this->dispatch('task-modal-saved');

            return;
        }

        $this->redirectRoute('projects.board', ['project' => $project]);
    }

    /**
     * @return array<int, \Closure|string>
     */
    private function githubUrlRules(): array
    {
        return [
            'nullable',
            'string',
            'max:2048',
            'url:https',
            function (string $attribute, mixed $value, \Closure $fail): void {
                $parts = parse_url($value);

                if (
                    ! is_array($parts)
                    || strtolower((string) ($parts['host'] ?? '')) !== 'github.com'
                    || isset($parts['user'])
                    || isset($parts['pass'])
                ) {
                    $fail('The GitHub reference must be an https://github.com URL.');
                }
            },
        ];
    }

    /**
     * @param  array<int, int>  $labelIds
     */
    private function syncTaskLabels(Task $task, array $labelIds): void
    {
        $labelIds = array_values(array_unique($labelIds));
        $previousLabels = $task->labels()->orderBy('name')->pluck('name')->all();
        $nextLabels = $this->project->labels()
            ->whereIn('id', $labelIds)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        if ($previousLabels === $nextLabels) {
            return;
        }

        $task->labels()->sync($labelIds);
        $task->recordActivity('updated', [
            'labels' => [
                'from' => $previousLabels === [] ? null : implode(', ', $previousLabels),
                'to' => $nextLabels === [] ? null : implode(', ', $nextLabels),
            ],
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function checklistRules(): array
    {
        return [
            'checklistItems' => ['nullable', 'array', 'max:30'],
            'checklistItems.*' => ['required', 'array:text,completed'],
            'checklistItems.*.text' => ['required', 'string', 'max:180'],
            'checklistItems.*.completed' => ['required', 'boolean'],
        ];
    }

    private function authorizeChecklistChanges(): void
    {
        if ($this->taskId !== null) {
            $this->authorize('update', $this->task);

            return;
        }

        $this->authorize('create', [Task::class, $this->project]);
    }

    private function trimChecklistItemText(): void
    {
        foreach ($this->checklistItems as $index => $item) {
            if (is_array($item) && isset($item['text']) && is_string($item['text'])) {
                $this->checklistItems[$index]['text'] = trim($item['text']);
            }
        }
    }

    /**
     * @param array<int, array{text: string, completed?: bool}> $items
     * @return array<int, array{text: string, completed: bool}>
     */
    private function templateChecklist(array $items): array
    {
        return array_map(
            fn (array $item): array => ['text' => $item['text'], 'completed' => false],
            $items,
        );
    }

    /**
     * @return array<int, \Illuminate\Validation\Rules\Exists>
     */
    private function cycleAssignmentRules(Project $project, ?int $currentCycleId): array
    {
        return [
            Rule::exists('cycles', 'id')->where(function ($query) use ($project, $currentCycleId): void {
                $query->where('project_id', $project->id);

                if ($project->team_id !== null && $this->canAssignTeamCycle) {
                    $query->orWhere('team_id', $project->team_id);
                }

                if ($currentCycleId !== null) {
                    $query->orWhere('id', $currentCycleId);
                }
            })->where(fn ($query) => $query
                ->where(fn ($query) => $query->whereIn('status', ['planned', 'active'])->whereDate('end_date', '>=', today()))
                ->when($currentCycleId !== null, fn ($query) => $query->orWhere('id', $currentCycleId))),
        ];
    }
};
?>

<main @class(['mx-auto w-full max-w-3xl flex-1 px-4 py-8 sm:px-6 lg:px-8 lg:py-10' => ! $modal, 'w-full' => $modal])>
    @unless ($modal)
        <a href="{{ route('projects.board', $projectId) }}" wire:navigate class="inline-flex items-center gap-2 rounded text-sm font-medium text-indigo-600 transition hover:text-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600"><span aria-hidden="true">←</span> Back to board</a>
    @endunless

    @if ($modal && $taskId)
        <header class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white/90 px-5 py-3 backdrop-blur-md sm:px-8">
            <nav aria-label="Task path" class="flex min-w-0 items-center truncate text-sm font-medium text-slate-500">{{ $this->project->name }}@foreach ($this->task->ancestors() as $ancestor)<span class="px-1" aria-hidden="true">/</span><button type="button" wire:click="$dispatch('task-modal-open', { taskId: {{ $ancestor->id }} })" title="{{ $ancestor->title }}" class="font-mono hover:text-indigo-600 focus:outline-none focus-visible:underline">{{ $ancestor->issueKey($this->project) }}</button>@endforeach<span class="px-1" aria-hidden="true">/</span><span class="rounded-full bg-indigo-50 px-2.5 py-0.5 font-mono text-xs font-semibold text-indigo-700" aria-current="page">{{ $this->task->issueKey($this->project) }}</span></nav>
            <div class="ml-4 flex shrink-0 items-center gap-2">
                @if ($readOnly)
                    <span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700">{{ $this->task->status?->name ?? 'No status' }}</span>
                @else
                    <label for="headerStatus" class="sr-only">Status</label>
                    <select id="headerStatus" wire:model="statusId" wire:change="saveDetailField('statusId')" class="rounded-full border border-slate-200 bg-white py-1.5 pl-3 pr-8 text-sm font-semibold text-slate-800 shadow-soft focus:border-indigo-400 focus:ring-indigo-600/20">@foreach ($this->project->statuses as $status)<option value="{{ $status->id }}">{{ $status->name }}</option>@endforeach</select>
                    @if ($this->doneStatus && $this->task->project_status_id !== $this->doneStatus->id)
                        <button type="button" wire:click="markDone" class="hidden items-center gap-1.5 rounded-full bg-emerald-700 px-3.5 py-1.5 text-sm font-semibold text-white shadow-soft transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 sm:inline-flex"><span aria-hidden="true">✓</span> Mark done</button>
                    @endif
                @endif
                <button type="button" wire:click="toggleWatch" aria-pressed="{{ $this->watching['mine'] ? 'true' : 'false' }}" title="{{ $this->watching['mine'] ? 'Stop watching' : 'Watch to hear about changes and comments' }}" @class(['hidden rounded-full border px-3.5 py-1.5 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 md:inline-flex', 'border-indigo-200 bg-indigo-50 text-indigo-800' => $this->watching['mine'], 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' => ! $this->watching['mine']])>{{ $this->watching['mine'] ? 'Watching' : 'Watch' }} · {{ $this->watching['count'] }}</button>
                <button type="button" x-data="{ copied: false }" x-on:click="navigator.clipboard.writeText(@js(route('projects.board', ['project' => $projectId, 'task' => $taskId]))); copied = true; setTimeout(() => copied = false, 1600)" class="hidden rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 md:inline-flex"><span x-text="copied ? 'Link copied' : 'Copy link'">Copy link</span></button>
                <button type="button" wire:click="$dispatch('task-modal-close')" aria-label="Close task details" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xl text-slate-500 transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">×</button>
            </div>
        </header>
        @error('statusId')<p role="alert" class="mx-5 mt-3 rounded-xl bg-red-50 px-4 py-2 text-sm text-red-700 sm:mx-8">{{ $message }}</p>@enderror
        <div class="grid min-w-0 gap-6 p-5 sm:p-8 lg:grid-cols-[minmax(0,1fr)_23rem]">
            <div class="min-w-0">
                <fieldset @disabled($readOnly) class="m-0 min-w-0 border-0 p-0">
                @if ($readOnly)<p role="status" class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">You have view-only access to this project. You can read this task and join the discussion, but not change it.</p>@endif
                @if ($editingTitle)
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1"><label for="inlineTitle" class="sr-only">Task title</label><input id="inlineTitle" type="text" wire:model="title" maxlength="180" autofocus @error('title') aria-invalid="true" @enderror class="w-full rounded-lg border border-indigo-400 bg-white px-3 py-2.5 text-xl font-bold text-slate-900 outline-none ring-4 ring-indigo-600/10">@error('title') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror</div>
                        <button type="button" wire:click="saveInlineField('title')" aria-label="Save title" class="rounded-full bg-indigo-600 px-3 py-2 text-white hover:bg-indigo-700">✓</button><button type="button" wire:click="cancelInlineField('title')" aria-label="Cancel title edit" class="rounded-lg border border-slate-300 px-3 py-2 text-slate-600">×</button>
                    </div>
                @else
                    <button type="button" wire:click="editInlineField('title')" class="group w-full rounded text-left font-display text-3xl font-extrabold tracking-tight text-slate-900 hover:text-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600"><span>{{ $this->task->title }}</span><span class="ml-2 text-sm font-normal text-slate-400 opacity-0 transition group-hover:opacity-100">Edit</span></button>
                @endif

                @php
                    $statusCategory = $this->task->status?->category?->value;
                    $priorityLevel = $this->task->priority;
                @endphp
                <div class="mt-4 flex flex-wrap items-center gap-2 text-xs font-semibold">
                    <span @class([
                        'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1',
                        'bg-slate-100 text-slate-700' => in_array($statusCategory, [null, 'todo'], true),
                        'bg-amber-50 text-amber-800' => $statusCategory === 'in_progress',
                        'bg-blue-50 text-blue-800' => $statusCategory === 'review',
                        'bg-red-50 text-red-700' => $statusCategory === 'blocked',
                        'bg-emerald-50 text-emerald-800' => $statusCategory === 'done',
                    ])><span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $this->task->status?->name ?? 'No status' }}</span>
                    <span @class([
                        'rounded-full px-2.5 py-1 capitalize',
                        'bg-red-600 text-white' => $priorityLevel === 'urgent',
                        'bg-orange-100 text-orange-800' => $priorityLevel === 'high',
                        'bg-amber-100 text-amber-900' => $priorityLevel === 'medium',
                        'bg-slate-100 text-slate-600' => ! in_array($priorityLevel, ['urgent', 'high', 'medium'], true),
                    ])>{{ $priorityLevel }} priority</span>
                    <span class="rounded-full border border-slate-200 px-2.5 py-1 capitalize text-slate-600">{{ $this->task->type }}</span>
                    @if ($this->task->due_date)
                        <span @class(['rounded-full px-2.5 py-1', 'bg-red-50 text-red-700' => $this->task->due_date->isPast() && $statusCategory !== 'done', 'border border-slate-200 text-slate-600' => ! ($this->task->due_date->isPast() && $statusCategory !== 'done')])>Due {{ $this->task->due_date->format('M j') }}</span>
                    @endif
                </div>


                <dl class="mt-6 grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4" aria-label="Task details">
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Assignee</dt><dd class="min-w-0">@if ($editingDetailField === 'assigneeId')<div class="flex min-w-0 items-center gap-1.5"><select wire:model.live="assigneeId" aria-label="Task assignee" class="min-w-0 flex-1 rounded-md border border-indigo-300 bg-white px-2 py-1.5 text-sm"><option value="">Unassigned</option>@foreach ($this->project->assignableMembers() as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach</select><button type="button" wire:click="saveDetailField('assigneeId')" aria-label="Save assignee" class="rounded-full bg-indigo-600 px-2 py-1 text-white">✓</button><button type="button" wire:click="cancelDetailField('assigneeId')" aria-label="Cancel assignee edit" class="rounded-md border border-slate-300 px-2 py-1 text-slate-600">×</button></div>@else<button type="button" wire:click="editDetailField('assigneeId')" class="w-full truncate rounded-md px-2 py-1.5 text-left text-sm text-slate-800 hover:bg-slate-50">{{ $this->task->assignee?->name ?? 'Unassigned' }}</button>@endif @error('assigneeId')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror @if ($this->assigneeCapacityWarning)<p role="status" class="mt-1 rounded-lg bg-amber-50 px-2 py-1 text-xs text-amber-800">{{ $this->assigneeCapacityWarning }}</p>@endif</dd></div>
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Priority</dt><dd class="min-w-0">@if ($editingDetailField === 'priority')<div class="flex min-w-0 items-center gap-1.5"><select wire:model="priority" aria-label="Task priority" class="min-w-0 flex-1 rounded-md border border-indigo-300 bg-white px-2 py-1.5 text-sm"><option value="urgent">Urgent</option><option value="high">High</option><option value="medium">Medium</option><option value="low">Low</option></select><button type="button" wire:click="saveDetailField('priority')" aria-label="Save priority" class="rounded-full bg-indigo-600 px-2 py-1 text-white">✓</button><button type="button" wire:click="cancelDetailField('priority')" aria-label="Cancel priority edit" class="rounded-md border border-slate-300 px-2 py-1 text-slate-600">×</button></div>@else<button type="button" wire:click="editDetailField('priority')" class="w-full rounded-md px-2 py-1.5 text-left text-sm capitalize text-slate-800 hover:bg-slate-50">{{ $this->task->priority }}</button>@endif @error('priority')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</dd></div>
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Type</dt><dd class="min-w-0">@if ($editingDetailField === 'type')<div class="flex min-w-0 items-center gap-1.5"><select wire:model="type" aria-label="Task type" class="min-w-0 flex-1 rounded-md border border-indigo-300 bg-white px-2 py-1.5 text-sm"><option value="task">Task</option><option value="bug">Bug</option><option value="feature">Feature</option></select><button type="button" wire:click="saveDetailField('type')" aria-label="Save task type" class="rounded-full bg-indigo-600 px-2 py-1 text-white">✓</button><button type="button" wire:click="cancelDetailField('type')" aria-label="Cancel task type edit" class="rounded-md border border-slate-300 px-2 py-1 text-slate-600">×</button></div>@else<button type="button" wire:click="editDetailField('type')" class="w-full rounded-md px-2 py-1.5 text-left text-sm capitalize text-slate-800 hover:bg-slate-50">{{ $this->task->type }}</button>@endif @error('type')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</dd></div>
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Due date</dt><dd class="min-w-0">@if ($editingDetailField === 'dueDate')<div class="flex min-w-0 items-center gap-1.5"><input type="date" wire:model="dueDate" aria-label="Task due date" class="min-w-0 flex-1 rounded-md border border-indigo-300 bg-white px-2 py-1.5 text-sm"><button type="button" wire:click="saveDetailField('dueDate')" aria-label="Save due date" class="rounded-full bg-indigo-600 px-2 py-1 text-white">✓</button><button type="button" wire:click="cancelDetailField('dueDate')" aria-label="Cancel due date edit" class="rounded-md border border-slate-300 px-2 py-1 text-slate-600">×</button></div>@else<button type="button" wire:click="editDetailField('dueDate')" class="w-full rounded-md px-2 py-1.5 text-left text-sm text-slate-800 hover:bg-slate-50">{{ $this->task->due_date?->format('M j, Y') ?? 'Add due date' }}</button>@endif @error('dueDate')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</dd></div>
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">GitHub reference</dt><dd class="min-w-0">@if ($editingDetailField === 'githubUrl')<div class="flex min-w-0 items-center gap-1.5"><input type="url" wire:model="githubUrl" aria-label="GitHub reference URL" placeholder="https://github.com/owner/repo/pull/123" class="min-w-0 flex-1 rounded-md border border-indigo-300 bg-white px-2 py-1.5 text-sm"><button type="button" wire:click="saveDetailField('githubUrl')" aria-label="Save GitHub reference" class="rounded-full bg-indigo-600 px-2 py-1 text-white">✓</button><button type="button" wire:click="cancelDetailField('githubUrl')" aria-label="Cancel GitHub reference edit" class="rounded-md border border-slate-300 px-2 py-1 text-slate-600">×</button></div>@else<div class="flex min-w-0 items-center gap-1">@if ($this->task->github_url)<a href="{{ $this->task->github_url }}" target="_blank" rel="noopener noreferrer" class="min-w-0 flex-1 truncate rounded-md px-2 py-1.5 text-sm text-indigo-600 hover:underline">{{ $this->task->github_url }}</a>@else<span class="min-w-0 flex-1 truncate px-2 py-1.5 text-sm text-slate-500">No GitHub reference</span>@endif<button type="button" wire:click="editDetailField('githubUrl')" aria-label="Edit GitHub reference" class="rounded-md px-2 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-100">Edit</button></div>@endif @error('githubUrl')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</dd></div>
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Reviewer</dt><dd class="min-w-0">@if ($editingDetailField === 'reviewerId')<div class="flex min-w-0 items-center gap-1.5"><select wire:model="reviewerId" aria-label="Task reviewer" class="min-w-0 flex-1 rounded-md border border-indigo-300 bg-white px-2 py-1.5 text-sm"><option value="">No reviewer</option>@foreach ($this->project->assignableMembers() as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach</select><button type="button" wire:click="saveDetailField('reviewerId')" aria-label="Save reviewer" class="rounded-full bg-indigo-600 px-2 py-1 text-white">✓</button><button type="button" wire:click="cancelDetailField('reviewerId')" aria-label="Cancel reviewer edit" class="rounded-md border border-slate-300 px-2 py-1 text-slate-600">×</button></div>@else<button type="button" wire:click="editDetailField('reviewerId')" class="w-full truncate rounded-md px-2 py-1.5 text-left text-sm text-slate-800 hover:bg-slate-50">{{ $this->task->reviewer?->name ?? 'Unassigned' }}</button>@endif @error('reviewerId')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</dd></div>
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Reporter</dt><dd class="truncate px-2 py-1.5 text-sm text-slate-800">{{ $this->task->user?->name ?? 'Former member' }}</dd></div>
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Sprint</dt><dd class="min-w-0">@if ($editingDetailField === 'cycleId')<div class="flex min-w-0 items-center gap-1.5"><select wire:model="cycleId" aria-label="Task sprint" class="min-w-0 flex-1 rounded-md border border-indigo-300 bg-white px-2 py-1.5 text-sm"><option value="">No sprint</option>@foreach ($this->availableCycles as $cycle)<option value="{{ $cycle->id }}">{{ $cycle->project_id ? 'Project' : 'Team' }} · {{ $cycle->name }}</option>@endforeach</select><button type="button" wire:click="saveDetailField('cycleId')" aria-label="Save sprint" class="rounded-full bg-indigo-600 px-2 py-1 text-white">✓</button><button type="button" wire:click="cancelDetailField('cycleId')" aria-label="Cancel sprint edit" class="rounded-md border border-slate-300 px-2 py-1 text-slate-600">×</button></div>@else<button type="button" wire:click="editDetailField('cycleId')" class="w-full truncate rounded-md px-2 py-1.5 text-left text-sm text-indigo-600 hover:bg-slate-50">{{ $this->visibleTaskCycle?->name ?? 'Add to sprint' }}</button>@endif @error('cycleId')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</dd></div>
                    <div class="col-span-full rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Blocked reason</dt><dd class="min-w-0">@if ($editingDetailField === 'blockedReason')<div class="space-y-2"><x-rich-text-editor model="blockedReason" :value="$blockedReason" id="inlineBlockedReason" label="Blocked reason" placeholder="What is blocking this task?" min-height="5rem" compact /><div class="flex justify-end gap-1.5"><button type="button" wire:click="saveDetailField('blockedReason')" aria-label="Save blocked reason" class="rounded-full bg-indigo-600 px-2 py-1 text-white">✓</button><button type="button" wire:click="cancelDetailField('blockedReason')" aria-label="Cancel blocked reason edit" class="rounded-md border border-slate-300 px-2 py-1 text-slate-600">×</button></div></div>@else<button type="button" wire:click="editDetailField('blockedReason')" class="rich-text-output w-full whitespace-pre-line rounded-md px-2 py-1.5 text-left text-sm text-slate-700 hover:bg-slate-50">{!! \App\Support\RichText::sanitize($this->task->blocked_reason) ?: 'Add blocked reason' !!}</button>@endif @error('blockedReason')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</dd></div>
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"><dt class="px-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Estimate</dt><dd class="min-w-0">@if ($editingDetailField === 'storyPoints')<div class="flex min-w-0 items-center gap-1.5"><select wire:model="storyPoints" aria-label="Story point estimate" class="min-w-0 flex-1 rounded-md border border-indigo-300 bg-white px-2 py-1.5 text-sm"><option value="">No estimate</option>@foreach ([1, 2, 3, 5, 8, 13, 21] as $points)<option value="{{ $points }}">{{ $points }} points</option>@endforeach</select><button type="button" wire:click="saveDetailField('storyPoints')" aria-label="Save estimate" class="rounded-full bg-indigo-600 px-2 py-1 text-white">✓</button><button type="button" wire:click="cancelDetailField('storyPoints')" aria-label="Cancel estimate edit" class="rounded-md border border-slate-300 px-2 py-1 text-slate-600">×</button></div>@else<button type="button" wire:click="editDetailField('storyPoints')" class="w-full rounded-md px-2 py-1.5 text-left text-sm text-slate-800 hover:bg-slate-50">{{ $this->task->story_points ? $this->task->story_points.' points' : 'Add estimate' }}</button>@endif @error('storyPoints')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</dd></div>
                </dl>

                <div class="mt-6 rounded-3xl border border-slate-200 bg-white p-5 shadow-soft">
                    <h2 class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">Description</h2>
                    @if ($editingDescription)
                        <div class="mt-2">
                            <x-rich-text-editor model="description" :value="$description" id="inlineDescription" label="Task description" placeholder="Add a description..." min-height="8rem" class="w-full" />
                            @error('description') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            <div class="mt-2 flex gap-2"><button type="button" wire:click="saveInlineField('description')" class="rounded-full bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-700">✓ Save</button><button type="button" wire:click="cancelInlineField('description')" class="rounded-full border border-slate-300 px-3 py-1.5 text-sm font-semibold text-slate-600">× Cancel</button></div>
                        </div>
                    @else
                        <button type="button" wire:click="editInlineField('description')" class="rich-text-output mt-2 min-h-12 w-full rounded-lg p-2 text-left text-sm leading-6 text-slate-600 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">{!! \App\Support\RichText::sanitize($this->task->description) ?: '<span class="text-slate-400">Add a description...</span>' !!}</button>
                    @endif
                </div>

                </fieldset>

                <livewire:tasks.attachments :project-id="$projectId" :task-id="$taskId" :modal="$modal" :key="'task-attachments-'.$taskId" />
                <livewire:tasks.subtasks :project-id="$projectId" :task-id="$taskId" :modal="$modal" :key="'task-subtasks-'.$taskId" />
                <livewire:tasks.dependencies :project-id="$projectId" :task-id="$taskId" :modal="$modal" :key="'task-dependencies-'.$taskId" />

                <fieldset @disabled($readOnly) class="m-0 min-w-0 border-0 p-0">
                <section class="mt-6 space-y-3 rounded-3xl border border-slate-200 bg-white p-5 shadow-soft" aria-label="Task checklist">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-medium text-slate-900">Checklist <span class="font-normal text-slate-500">(optional, up to 30 items)</span></h2>
                            @if ($checklistItems !== [])
                                @php($checklistDoneCount = count(array_filter($checklistItems, fn ($item) => (bool) ($item['completed'] ?? false))))
                                <p class="mt-1 text-xs text-slate-500">{{ $checklistDoneCount }} of {{ count($checklistItems) }} complete</p>
                                <div class="mt-2 h-1.5 w-40 overflow-hidden rounded-full bg-slate-200" aria-hidden="true"><div class="h-full rounded-full bg-emerald-600 transition-all duration-500 ease-spring" style="width: {{ (int) round($checklistDoneCount / count($checklistItems) * 100) }}%"></div></div>
                            @endif
                        </div>
                        <button type="button" wire:click="addChecklistItem" class="rounded-full border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">Add item</button>
                    </div>

                    @error('checklistItems') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

                    @if ($checklistItems !== [])
                        <ul class="space-y-2">
                            @foreach ($checklistItems as $index => $item)
                                <li wire:key="modal-checklist-item-{{ $index }}" class="flex items-start gap-2">
                                    <input id="modal-checklist-item-{{ $index }}-completed" type="checkbox" wire:model="checklistItems.{{ $index }}.completed" aria-label="Mark checklist item {{ $index + 1 }} complete" class="mt-3 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                                    <div class="min-w-0 flex-1">
                                        <label for="modal-checklist-item-{{ $index }}-text" class="sr-only">Checklist item {{ $index + 1 }}</label>
                                        <input id="modal-checklist-item-{{ $index }}-text" type="text" wire:model="checklistItems.{{ $index }}.text" maxlength="180" placeholder="Describe a step" @error("checklistItems.$index.text") aria-invalid="true" @enderror class="block min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                                        @error("checklistItems.$index.text") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <button type="button" wire:click="removeChecklistItem({{ $index }})" aria-label="Remove checklist item {{ $index + 1 }}" class="mt-1 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-slate-500 hover:bg-red-50 hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600">×</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="flex justify-end">
                        <button type="button" wire:click="saveChecklist" wire:loading.attr="disabled" wire:target="saveChecklist" class="inline-flex min-h-10 items-center justify-center rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60">Save checklist</button>
                    </div>
                </section>
                </fieldset>
            </div>
            <aside class="min-w-0 lg:sticky lg:top-20 lg:self-start" aria-label="Comments and activity">
    @endif

    @if (! $modal || ! $taskId)
    <div class="{{ $modal ? 'px-5 pt-5 sm:px-8' : 'mt-5' }}">
        <p class="text-sm font-medium text-indigo-600">{{ $this->project->name }}</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $taskId ? 'Edit task' : 'Create a task' }}</h1>
        <p class="mt-2 text-sm text-slate-500">Keep the next action clear and easy to find.</p>
    </div>
    @endif

    @if ($modal && $taskId)
        <livewire:tasks.discussion :project-id="$projectId" :task-id="$taskId" :panel="true" :key="'task-discussion-panel-'.$taskId" />
    @else
    <form wire:submit="save" class="{{ $modal && $taskId ? 'space-y-5' : 'mt-7 space-y-6' }} rounded-3xl border border-slate-200 bg-white p-6 shadow-soft sm:p-8">
        @if ($readOnly)<p role="status" class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">You have view-only access to this project. You can read this task and join the discussion, but not change it.</p>@endif
        <fieldset @disabled($readOnly) class="m-0 min-w-0 space-y-6 border-0 p-0">
        @if (! $taskId)
            <section class="space-y-3 rounded-lg border border-slate-200 p-4" aria-label="Task templates">
                <div>
                    <label for="selectedTaskTemplate" class="block text-sm font-medium text-slate-900">Start from a project template</label>
                    <div class="mt-1.5 flex flex-col gap-2 sm:flex-row">
                        <select id="selectedTaskTemplate" wire:model="selectedTaskTemplate" @error('selectedTaskTemplate') aria-describedby="task-template-error" aria-invalid="true" @enderror class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                            <option value="">Choose a template</option>
                            @foreach ($this->taskTemplates as $template)
                                <option value="{{ $template->id }}">{{ $template->name }}</option>
                            @endforeach
                        </select>
                        <button type="button" wire:click="applyTaskTemplate" class="inline-flex min-h-11 items-center justify-center rounded-full border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">Apply template</button>
                    </div>
                    @error('selectedTaskTemplate') <p id="task-template-error" class="text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </section>
        @endif

        <section class="space-y-3 rounded-lg border border-slate-200 p-4" aria-label="Manage project labels">
            <div>
                <h2 class="text-sm font-medium text-slate-900">Project labels</h2>
                <p class="mt-1 text-xs text-slate-500">Add labels for everyone on this project to use.</p>
            </div>
            <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(8rem,0.5fr)_auto]">
                <div>
                    <label for="labelName" class="sr-only">New label name</label>
                    <input id="labelName" type="text" wire:model="labelName" maxlength="40" placeholder="Label name" @error('labelName') aria-invalid="true" @enderror class="min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                    @error('labelName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="labelColor" class="sr-only">Label color</label>
                    <select id="labelColor" wire:model="labelColor" @error('labelColor') aria-invalid="true" @enderror class="min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900">
                        @foreach (\App\Models\ProjectLabel::COLORS as $color)
                            <option value="{{ $color }}">{{ ucfirst($color) }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="button" wire:click="createProjectLabel" class="inline-flex min-h-10 items-center justify-center rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">Add label</button>
            </div>
            @if ($this->projectLabels->isNotEmpty())
                <ul class="flex flex-wrap gap-2" aria-label="Project labels">
                    @foreach ($this->projectLabels as $label)
                        <li wire:key="project-label-management-{{ $label->id }}" class="inline-flex items-center gap-1 rounded-full bg-slate-100 py-1 pl-2.5 pr-1">
                            <x-tasks.label :label="$label" />
                            @can('update', $this->project)
                                <button type="button" wire:click="deleteProjectLabel({{ $label->id }})" wire:confirm="Delete the {{ $label->name }} label from every task in this project?" aria-label="Delete {{ $label->name }} project label" class="inline-flex h-6 w-6 items-center justify-center rounded-full text-slate-500 hover:bg-white hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600">×</button>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($labelMessage !== '')
                <p role="status" class="text-sm font-medium text-emerald-700">{{ $labelMessage }}</p>
            @endif
        </section>

        @can('update', $this->project)
            <section class="space-y-3 rounded-lg border border-slate-200 p-4" aria-label="Manage project task templates">
                <div>
                    <label for="templateName" class="block text-sm font-medium text-slate-900">Save current task details and checklist as a template</label>
                    <div class="mt-1.5 flex flex-col gap-2 sm:flex-row">
                        <input id="templateName" type="text" wire:model="templateName" maxlength="100" placeholder="Template name" @error('templateName') aria-describedby="template-name-error" aria-invalid="true" @enderror class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                        <button type="button" wire:click="saveTaskTemplate" class="inline-flex min-h-11 items-center justify-center rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2">Save template</button>
                    </div>
                    @error('templateName') <p id="template-name-error" class="text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                @if ($this->taskTemplates->isNotEmpty())
                    <ul class="flex flex-wrap gap-2" aria-label="Saved project task templates">
                        @foreach ($this->taskTemplates as $template)
                            <li wire:key="task-template-{{ $template->id }}" class="inline-flex items-center gap-2 rounded-full bg-slate-100 py-1 pl-3 pr-1 text-sm text-slate-700">
                                <span>{{ $template->name }}</span>
                                <button type="button" wire:click="deleteTaskTemplate({{ $template->id }})" wire:confirm="Delete the {{ $template->name }} template?" aria-label="Delete {{ $template->name }} template" class="inline-flex h-7 w-7 items-center justify-center rounded-full text-slate-500 hover:bg-white hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600">×</button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <livewire:tasks.weekly-schedules :project-id="$projectId" :can-create="$taskId === null" :key="'weekly-schedules-'.$projectId" />
        @endcan

        @if ($templateMessage !== '')
            <p role="status" class="text-sm font-medium text-emerald-700">{{ $templateMessage }}</p>
        @endif

        <section class="space-y-3 rounded-lg border border-slate-200 p-4" aria-label="Task labels">
            <div>
                <h2 class="text-sm font-medium text-slate-900">Labels <span class="font-normal text-slate-500">(optional)</span></h2>
                <p class="mt-1 text-xs text-slate-500">Choose labels that describe or categorize this task.</p>
            </div>
            @if ($this->projectLabels->isNotEmpty())
                <div class="flex flex-wrap gap-2">
                    @foreach ($this->projectLabels as $label)
                        <label wire:key="task-label-choice-{{ $label->id }}" class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm hover:bg-slate-50">
                            <input type="checkbox" wire:model="selectedLabelIds" value="{{ $label->id }}" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                            <x-tasks.label :label="$label" />
                        </label>
                    @endforeach
                </div>
            @else
                <p class="text-sm text-slate-500">No labels have been created for this project yet.</p>
            @endif
            @error('selectedLabelIds') <p role="alert" class="text-sm text-red-600">{{ $message }}</p> @enderror
            @error('selectedLabelIds.*') <p role="alert" class="text-sm text-red-600">Choose only labels created for this project.</p> @enderror
        </section>

        @if (! $modal || ! $taskId)
        <div>
            <label for="title" class="block text-sm font-medium text-slate-900">Task title</label>
            <input id="title" type="text" wire:model="title" maxlength="180" required autofocus placeholder="Write the project brief" @error('title') aria-describedby="title-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none transition placeholder:text-slate-400 focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
            @error('title') <p id="title-error" class="mt-1.5 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        @endif

        @if (! $modal || ! $taskId)
        <div>
            <label class="mb-1.5 block text-sm font-medium text-slate-900">Description <span class="font-normal text-slate-500">(optional)</span></label>
            <x-rich-text-editor model="description" :value="$description" id="description" label="Task description" placeholder="Add context, notes, or acceptance criteria." min-height="8rem" />
            @error('description') <p id="description-error" class="mt-1.5 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        @endif

        <div @class([
            'grid gap-5',
            'grid-cols-1' => $modal && $taskId,
            'sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4' => ! ($modal && $taskId),
        ])>
            <div>
                <label for="type" class="block text-sm font-medium text-slate-900">Type</label>
                <select id="type" wire:model="type" required @error('type') aria-describedby="type-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                    <option value="task">Task</option>
                    <option value="bug">Bug</option>
                    <option value="feature">Feature</option>
                </select>
                @error('type') <p id="type-error" class="mt-1.5 text-sm text-red-600">Choose a supported task type.</p> @enderror
            </div>
            <div>
                <label for="statusId" class="block text-sm font-medium text-slate-900">Workflow status</label>
                <select id="statusId" wire:model="statusId" required @error('statusId') aria-describedby="status-id-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                    @foreach ($this->project->statuses as $status)
                        <option value="{{ $status->id }}">{{ $status->name }}</option>
                    @endforeach
                </select>
                @error('statusId') <p id="status-id-error" class="mt-1.5 text-sm text-red-600">Choose a status from this project.</p> @enderror
            </div>

            <div>
                <label for="priority" class="block text-sm font-medium text-slate-900">Priority</label>
                <select id="priority" wire:model="priority" required @error('priority') aria-describedby="priority-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                    <option value="low">Low</option>
                    <option value="medium">Medium</option>
                    <option value="high">High</option>
                    <option value="urgent">Urgent</option>
                </select>
                @error('priority') <p id="priority-error" class="mt-1.5 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="storyPoints" class="block text-sm font-medium text-slate-900">Story point estimate <span class="font-normal text-slate-500">(optional)</span></label>
                <select id="storyPoints" wire:model="storyPoints" @error('storyPoints') aria-describedby="story-points-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                    <option value="">No estimate</option>
                    @foreach ([1, 2, 3, 5, 8, 13, 21] as $points)<option value="{{ $points }}">{{ $points }} points</option>@endforeach
                </select>
                @error('storyPoints') <p id="story-points-error" class="mt-1.5 text-sm text-red-600">Choose a supported story point estimate.</p> @enderror
            </div>

            <div>
                <label for="dueDate" class="block text-sm font-medium text-slate-900">Due date <span class="font-normal text-slate-500">(optional)</span></label>
                <input id="dueDate" type="date" wire:model="dueDate" @error('dueDate') aria-describedby="due-date-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                @error('dueDate') <p id="due-date-error" class="mt-1.5 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="githubUrl" class="block text-sm font-medium text-slate-900">GitHub reference <span class="font-normal text-slate-500">(optional)</span></label>
                <input id="githubUrl" type="url" wire:model="githubUrl" placeholder="https://github.com/owner/repo/pull/123" @error('githubUrl') aria-describedby="github-url-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                @error('githubUrl') <p id="github-url-error" class="mt-1.5 text-sm text-red-600">{{ $message }}</p> @enderror
                <p class="mt-1.5 text-xs text-slate-500">Use an HTTPS link on github.com.</p>
            </div>

            <div>
                <label for="assigneeId" class="block text-sm font-medium text-slate-900">Assignee</label>
                <select id="assigneeId" wire:model.live="assigneeId" @error('assigneeId') aria-describedby="assignee-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                    <option value="">Unassigned</option>
                    @foreach ($this->project->assignableMembers() as $member)
                        <option value="{{ $member->id }}">{{ $member->id === auth()->id() ? 'Assign to me' : $member->name }}</option>
                    @endforeach
                </select>
                @error('assigneeId') <p id="assignee-error" class="mt-1.5 text-sm text-red-600">Choose someone who has access to this project.</p> @enderror
                <p class="mt-1.5 text-xs text-slate-500">Only project members can be assigned.</p>
                @if ($this->assigneeCapacityWarning)<p role="status" class="mt-1.5 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">{{ $this->assigneeCapacityWarning }}</p>@endif
            </div>

            <div>
                <label for="reviewerId" class="block text-sm font-medium text-slate-900">Reviewer <span class="font-normal text-slate-500">(required for review)</span></label>
                <select id="reviewerId" wire:model="reviewerId" @error('reviewerId') aria-describedby="reviewer-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                    <option value="">No reviewer</option>
                    @foreach ($this->project->assignableMembers() as $member)
                        <option value="{{ $member->id }}">{{ $member->id === auth()->id() ? 'Assign review to me' : $member->name }}</option>
                    @endforeach
                </select>
                @error('reviewerId') <p id="reviewer-error" class="mt-1.5 text-sm text-red-600">Choose a project member before moving this task into review.</p> @enderror
            </div>
            <div>
                <label for="cycleId" class="block text-sm font-medium text-slate-900">Sprint <span class="font-normal text-slate-500">(optional)</span></label>
                <select id="cycleId" wire:model="cycleId" @error('cycleId') aria-describedby="cycle-error" aria-invalid="true" @enderror class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                    <option value="">No sprint</option>
                    @foreach ($this->availableCycles as $cycle)
                        <option value="{{ $cycle->id }}">{{ $cycle->project_id ? 'Project' : 'Team' }} · {{ $cycle->name }} · {{ $cycle->start_date->format('M j') }}–{{ $cycle->end_date->format('M j') }}</option>
                    @endforeach
                </select>
                @error('cycleId') <p id="cycle-error" class="mt-1.5 text-sm text-red-600">Choose an active or upcoming sprint available to this project.</p> @enderror
            </div>
        </div>

        <section class="space-y-3 rounded-lg border border-slate-200 p-4" aria-label="Task checklist">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-medium text-slate-900">Checklist <span class="font-normal text-slate-500">(optional, up to 30 items)</span></h2>
                    @if ($checklistItems !== [])
                        <p class="mt-1 text-xs text-slate-500">{{ count(array_filter($checklistItems, fn ($item) => (bool) ($item['completed'] ?? false))) }} of {{ count($checklistItems) }} complete</p>
                    @endif
                </div>
                <button type="button" wire:click="addChecklistItem" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">Add item</button>
            </div>

            @error('checklistItems') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

            @if ($checklistItems !== [])
                <ul class="space-y-2">
                    @foreach ($checklistItems as $index => $item)
                        <li wire:key="checklist-item-{{ $index }}" class="flex items-start gap-2">
                            <input id="checklist-item-{{ $index }}-completed" type="checkbox" wire:model="checklistItems.{{ $index }}.completed" aria-label="Mark checklist item {{ $index + 1 }} complete" class="mt-3 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                            <div class="min-w-0 flex-1">
                                <label for="checklist-item-{{ $index }}-text" class="sr-only">Checklist item {{ $index + 1 }}</label>
                                <input id="checklist-item-{{ $index }}-text" type="text" wire:model="checklistItems.{{ $index }}.text" maxlength="180" placeholder="Describe a step" @error("checklistItems.$index.text") aria-invalid="true" @enderror class="block min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                                @error("checklistItems.$index.text") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <button type="button" wire:click="removeChecklistItem({{ $index }})" aria-label="Remove checklist item {{ $index + 1 }}" class="mt-1 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-slate-500 hover:bg-red-50 hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600">×</button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div>
            <label class="mb-1.5 block text-sm font-medium text-slate-900">Blocked reason <span class="font-normal text-slate-500">(required for Blocked status)</span></label>
            <x-rich-text-editor model="blockedReason" :value="$blockedReason" id="blockedReason" label="Blocked reason" placeholder="What is preventing this task from moving forward?" min-height="5rem" compact />
            @error('blockedReason') <p id="blocked-reason-error" class="mt-1.5 text-sm text-red-600">Add a reason before setting this task to Blocked.</p> @enderror
        </div>

        <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
            @if ($modal)
                <button type="button" wire:click="$dispatch('task-modal-close')" class="inline-flex min-h-11 items-center justify-center rounded-full border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">Cancel</button>
            @else
                <a href="{{ route('projects.board', $projectId) }}" wire:navigate class="inline-flex min-h-11 items-center justify-center rounded-full border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">Cancel</a>
            @endif
            <button type="submit" wire:loading.attr="disabled" wire:target="save" class="inline-flex min-h-11 items-center justify-center rounded-full bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-soft transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60">
                <span wire:loading.remove wire:target="save">{{ $taskId ? 'Save task' : 'Create task' }}</span>
                <span wire:loading wire:target="save">Saving...</span>
            </button>
        </div>
        </fieldset>
    </form>
    @endif
    @if ($modal && $taskId)
            </aside>
        </div>
    @endif

    @if ($taskId)
        @unless ($modal)
            <livewire:tasks.subtasks :project-id="$projectId" :task-id="$taskId" :modal="$modal" :key="'task-subtasks-'.$taskId" />
            <livewire:tasks.dependencies :project-id="$projectId" :task-id="$taskId" :modal="$modal" :key="'task-dependencies-'.$taskId" />
            <livewire:tasks.attachments :project-id="$projectId" :task-id="$taskId" :key="'task-attachments-'.$taskId" />
        @endunless
        @unless ($modal)
            <livewire:tasks.discussion :project-id="$projectId" :task-id="$taskId" :key="'task-discussion-'.$taskId" />
        @endunless
    @endif
</main>
