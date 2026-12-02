<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\DashboardAnalysisController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\MemberTaskController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectAttachmentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectTaskController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('manual.show', ['view' => 'about']);
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');
Route::get('/dashboard/departments', [DashboardAnalysisController::class, 'departments'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard.departments');
Route::get('/dashboard/trend', [DashboardAnalysisController::class, 'trend'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard.trend');

Route::get('/manual', [ManualController::class, 'show'])->name('manual.show');
Route::get('/manual/presentation.pdf', [ManualController::class, 'presentation'])->name('manual.presentation');
Route::get('/manual/assets/{file}', [ManualController::class, 'asset'])
    ->where('file', '[A-Za-z0-9_\-\.]+\.(png|jpe?g|gif|svg|webp)$')
    ->name('manual.asset');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/project-attachments/{project_attachment}/download', [ProjectAttachmentController::class, 'download'])
        ->name('project-attachments.download');
    Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::post('/projects/{project}/submit', [ApprovalController::class, 'submit'])->name('projects.submit');
    Route::post('/projects/{project}/take-back', [ApprovalController::class, 'takeBack'])->name('projects.takeBack');
    Route::post('/projects/{project}/approve', [ApprovalController::class, 'approve'])->name('projects.approve');
    Route::post('/projects/{project}/reject', [ApprovalController::class, 'reject'])->name('projects.reject');
    Route::get('/projects/{project}/budget-input', [BudgetController::class, 'edit'])->name('projects.budget-input');
    Route::post('/projects/{project}/budget-actuals', [BudgetController::class, 'store'])->name('projects.budget-actuals.store');
    Route::post('/projects/{project}/budget-actuals/{budgetActual}/reverse', [BudgetController::class, 'reverse'])
        ->scopeBindings()
        ->name('projects.budget-actuals.reverse');
    Route::post('/projects/{project}/tasks', [ProjectTaskController::class, 'store'])->name('projects.tasks.store');
    Route::put('/projects/{project}/tasks/{task}', [ProjectTaskController::class, 'update'])->name('projects.tasks.update');
    Route::put('/projects/{project}/tasks/{task}/status', [ProjectTaskController::class, 'updateStatus'])->name(
        'projects.tasks.status.update',
    );
    Route::delete('/projects/{project}/tasks/{task}', [ProjectTaskController::class, 'destroy'])->name('projects.tasks.destroy');
    Route::post('/projects/{project}/tasks/{task}/comments', [ProjectTaskController::class, 'storeComment'])->name('projects.tasks.comments.store');

    Route::get('/member-tasks', [MemberTaskController::class, 'index'])->name('member-tasks.index');
    Route::put('/member-tasks/{task}/status', [MemberTaskController::class, 'updateStatus'])->name('member-tasks.status.update');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
