<?php

use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Weekly schedules that create a task from a saved template, managed from the task form.
 */
new class extends Component
{
    #[Locked]
    public int $projectId;

    #[Locked]
    public bool $canCreate = true;

    public string $recurringTemplateId = '';

    public string $recurringWeekday = '';

    public string $scheduleMessage = '';

    public function mount(int $projectId, bool $canCreate = true): void
    {
        $project = Project::query()->accessibleTo(auth()->user())->findOrFail($projectId);
        $this->authorize('view', $project);
        $this->projectId = $project->id;
        $this->canCreate = $canCreate;
    }

    #[Computed]
    public function project(): Project
    {
        return Project::query()->accessibleTo(auth()->user())->findOrFail($this->projectId);
    }

    #[Computed]
    public function taskTemplates(): Collection
    {
        return $this->project->taskTemplates()->get();
    }

    #[Computed]
    public function recurringTaskSchedules(): Collection
    {
        return $this->project->recurringTaskSchedules()->get();
    }

    /**
     * The task form dispatches this when a template is saved or deleted.
     */
    #[On('task-templates-changed')]
    public function refreshTemplates(): void
    {
        unset($this->taskTemplates);
    }

    public function saveRecurringTaskSchedule(): void
    {
        abort_unless($this->canCreate, 404);

        $project = $this->project;
        $this->authorize('update', $project);
        $validated = $this->validate([
            'recurringTemplateId' => [
                'required',
                'integer',
                Rule::exists('task_templates', 'id')->where('project_id', $project->id),
            ],
            'recurringWeekday' => ['required', 'integer', Rule::in(range(0, 6))],
        ]);
        $template = $project->taskTemplates()->findOrFail($validated['recurringTemplateId']);
        $nextRunOn = today()->addDay();

        while ($nextRunOn->dayOfWeek !== (int) $validated['recurringWeekday']) {
            $nextRunOn->addDay();
        }

        $project->recurringTaskSchedules()->create([
            'created_by' => auth()->id(),
            'template_name' => $template->name,
            'title' => $template->title,
            'description' => $template->description,
            'type' => $template->type,
            'priority' => $template->priority,
            'story_points' => $template->story_points,
            'checklist' => array_map(
                fn (array $item): array => ['text' => $item['text'], 'completed' => false],
                $template->checklist ?? [],
            ),
            'weekday' => $validated['recurringWeekday'],
            'next_run_on' => $nextRunOn->toDateString(),
        ]);

        $this->recurringTemplateId = '';
        $this->recurringWeekday = '';
        $this->scheduleMessage = 'Weekly task schedule created.';
        $this->resetValidation(['recurringTemplateId', 'recurringWeekday']);
        unset($this->recurringTaskSchedules);
    }

    public function toggleRecurringTaskSchedule(int $scheduleId): void
    {
        $project = $this->project;
        $this->authorize('update', $project);
        $schedule = $project->recurringTaskSchedules()->findOrFail($scheduleId);
        $isActive = ! $schedule->is_active;
        $attributes = ['is_active' => $isActive];

        if (! $isActive) {
            $nextRunOn = $schedule->next_run_on->copy();

            while ($nextRunOn->lte(today())) {
                $nextRunOn->addWeek();
            }

            $attributes['next_run_on'] = $nextRunOn->toDateString();
        }

        $schedule->update($attributes);
        $this->scheduleMessage = $schedule->is_active ? 'Weekly task schedule resumed.' : 'Weekly task schedule paused.';
        unset($this->recurringTaskSchedules);
    }

    public function deleteRecurringTaskSchedule(int $scheduleId): void
    {
        $project = $this->project;
        $this->authorize('update', $project);
        $project->recurringTaskSchedules()->findOrFail($scheduleId)->delete();
        $this->scheduleMessage = 'Weekly task schedule deleted.';
        unset($this->recurringTaskSchedules);
    }
};
?>

<div class="space-y-3">
        @if ($canCreate)
            <section class="space-y-3 rounded-lg border border-slate-200 p-4 dark:border-slate-700" aria-label="Create weekly task schedule">
                <div>
                    <h2 class="text-sm font-medium text-slate-900 dark:text-slate-200">Create a weekly task schedule</h2>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">The first task is created on the next selected weekday and gets that date as its due date. Schedules repeat until paused or deleted.</p>
                </div>
                <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(10rem,0.7fr)_auto]">
                    <div>
                        <label for="recurringTemplateId" class="sr-only">Template for recurring tasks</label>
                        <select id="recurringTemplateId" wire:model="recurringTemplateId" @error('recurringTemplateId') aria-describedby="recurring-template-error" aria-invalid="true" @enderror class="block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            <option value="">Choose a saved template</option>
                            @foreach ($this->taskTemplates as $template)
                                <option value="{{ $template->id }}">{{ $template->name }}</option>
                            @endforeach
                        </select>
                        @error('recurringTemplateId') <p id="recurring-template-error" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="recurringWeekday" class="sr-only">Weekly weekday</label>
                        <select id="recurringWeekday" wire:model="recurringWeekday" @error('recurringWeekday') aria-describedby="recurring-weekday-error" aria-invalid="true" @enderror class="block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            <option value="">Choose a weekday</option>
                            @foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $weekday => $weekdayName)
                                <option value="{{ $weekday }}">{{ $weekdayName }}</option>
                            @endforeach
                        </select>
                        @error('recurringWeekday') <p id="recurring-weekday-error" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                    </div>
                    <button type="button" wire:click="saveRecurringTaskSchedule" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2">Create schedule</button>
                </div>
            </section>
        @endif

        @if ($this->recurringTaskSchedules->isNotEmpty())
            <ul class="space-y-2" aria-label="Weekly task schedules">
                @foreach ($this->recurringTaskSchedules as $schedule)
                    <li wire:key="recurring-task-schedule-{{ $schedule->id }}" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 px-4 py-3 dark:border-slate-700">
                        <div>
                            <p class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ $schedule->template_name }} · Every {{ $schedule->next_run_on->format('l') }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $schedule->is_active ? 'Next task: '.$schedule->next_run_on->format('M j, Y') : 'Paused' }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="toggleRecurringTaskSchedule({{ $schedule->id }})" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">{{ $schedule->is_active ? 'Pause' : 'Resume' }}</button>
                            <button type="button" wire:click="deleteRecurringTaskSchedule({{ $schedule->id }})" wire:confirm="Delete this weekly task schedule?" class="rounded-md px-3 py-1.5 text-sm font-medium text-red-600 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 dark:text-red-400 dark:hover:bg-red-950">Delete</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

    @if ($scheduleMessage !== '')
        <p role="status" class="text-sm font-medium text-emerald-700 dark:text-emerald-400">{{ $scheduleMessage }}</p>
    @endif
</div>
