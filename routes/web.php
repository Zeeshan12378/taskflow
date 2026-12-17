<?php

use App\Http\Controllers\AcceptInvitationLink;
use App\Http\Controllers\RunScheduledTask;
use App\Http\Controllers\ShowTaskAttachment;
use App\Http\Controllers\UploadTaskAttachment;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::view('/features', 'pages.features')->name('features');
Route::view('/about', 'pages.about')->name('about');
Route::view('/ai', 'pages.ai')->name('ai');

Route::livewire('/login', 'auth.login')
    ->middleware('guest')
    ->name('login');

Route::livewire('/register', 'auth.register')
    ->middleware('guest')
    ->name('register');

Route::livewire('/forgot-password', 'auth.forgot-password')
    ->middleware('guest')
    ->name('password.request');

Route::livewire('/reset-password/{token}', 'auth.reset-password')
    ->middleware('guest')
    ->name('password.reset');

Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
    $request->fulfill();

    return redirect()->route('dashboard');
})
    ->middleware(['auth', 'signed', 'throttle:6,1'])
    ->name('verification.verify');

Route::get('/invitations/{token}', AcceptInvitationLink::class)
    ->middleware('throttle:20,1')
    ->name('invitations.accept');

Route::get('/attachments/{attachment}', ShowTaskAttachment::class)
    ->middleware(['auth', 'throttle:120,1'])
    ->name('attachments.show');

Route::post('/projects/{project}/tasks/{task}/attachments', UploadTaskAttachment::class)
    ->middleware(['auth', 'throttle:30,1'])
    ->whereNumber(['project', 'task'])
    ->name('projects.tasks.attachments.store');

Route::livewire('/dashboard', 'dashboard.index')
    ->middleware('auth')
    ->name('dashboard');

Route::livewire('/projects', 'projects.index')
    ->middleware('auth')
    ->name('projects.index');

Route::livewire('/teams', 'teams.index')
    ->middleware('auth')
    ->name('teams.index');

Route::get('/pulse', function () {
    $user = auth()->user();
    $team = ($user->current_team_id !== null ? $user->teams()->find($user->current_team_id) : null)
        ?? $user->teams()->orderBy('name')->first();

    return $team === null
        ? redirect()->route('teams.index')->with('status', 'Create a team first. Team pulse shows how a team is doing.')
        : redirect()->route('teams.pulse', $team);
})->middleware('auth')->name('pulse');

Route::livewire('/teams/{team}/pulse', 'teams.pulse')
    ->middleware('auth')
    ->whereNumber('team')
    ->name('teams.pulse');

Route::livewire('/teams/{team}', 'teams.show')
    ->middleware('auth')
    ->name('teams.show');

Route::livewire('/projects/create', 'projects.form')
    ->middleware('auth')
    ->name('projects.create');

Route::livewire('/projects/{project}/board', 'projects.board')
    ->middleware('auth')
    ->name('projects.board');

Route::livewire('/projects/{project}/list', 'projects.list')
    ->middleware('auth')
    ->name('projects.list');

Route::livewire('/projects/{project}/sprints', 'projects.sprints')
    ->middleware('auth')
    ->name('projects.sprints');

Route::livewire('/projects/{project}/calendar', 'projects.calendar')
    ->middleware('auth')
    ->name('projects.calendar');

Route::livewire('/projects/{project}/reports', 'projects.reports')
    ->middleware('auth')
    ->name('projects.reports');

Route::livewire('/projects/{project}/tasks/create', 'tasks.form')
    ->middleware('auth')
    ->name('projects.tasks.create');

Route::livewire('/projects/{project}/tasks/{task}/edit', 'tasks.form')
    ->middleware('auth')
    ->name('projects.tasks.edit');

Route::livewire('/projects/{project}/edit', 'projects.form')
    ->middleware('auth')
    ->name('projects.edit');

Route::livewire('/projects/{project}', 'projects.show')
    ->middleware('auth')
    ->name('projects.show');

Route::livewire('/tasks', 'tasks.index')
    ->middleware('auth')
    ->name('tasks.index');

Route::livewire('/my-tasks', 'tasks.index')
    ->middleware('auth')
    ->name('tasks.mine');

Route::livewire('/notifications', 'notifications.index')
    ->middleware('auth')
    ->name('notifications.index');

Route::livewire('/profile', 'profile.index')
    ->middleware('auth')
    ->name('profile');

Route::livewire('/settings', 'settings.index')
    ->middleware('auth')
    ->name('settings');

Route::get('/cron/{task}', RunScheduledTask::class)
    ->middleware('throttle:10,1')
    ->name('cron.run');
