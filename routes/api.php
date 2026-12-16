<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectInvitationController;
use App\Http\Controllers\Api\ProjectMemberController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('register', [AuthController::class, 'register'])
        ->middleware('throttle:10,1');
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1');

    Route::middleware('auth.token')->group(function (): void {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('auth.token')->prefix('profile')->group(function (): void {
    Route::get('/', [ProfileController::class, 'show']);
    Route::post('/', [ProfileController::class, 'store']);
    Route::patch('/', [ProfileController::class, 'update']);
});

Route::middleware('auth.token')->get('users/search', [UserController::class, 'search']);

Route::middleware('auth.token')->prefix('invitations')->group(function (): void {
    Route::get('/', [ProjectInvitationController::class, 'mine']);
    Route::post('{invitation}/accept', [ProjectInvitationController::class, 'accept']);
    Route::post('{invitation}/decline', [ProjectInvitationController::class, 'decline']);
});

Route::middleware('auth.token')->prefix('projects')->group(function (): void {
    Route::get('/', [ProjectController::class, 'index']);
    Route::post('/', [ProjectController::class, 'store']);

    Route::prefix('{project}')->scopeBindings()->group(function (): void {
        Route::get('/', [ProjectController::class, 'show'])->middleware('project.can:projects.view');
        Route::patch('/', [ProjectController::class, 'update'])->middleware('project.can:projects.update');
        Route::delete('/', [ProjectController::class, 'destroy'])->middleware('project.can:projects.delete');

        Route::get('members', [ProjectMemberController::class, 'index'])->middleware('project.can:members.view');
        Route::get('invitations', [ProjectInvitationController::class, 'index'])->middleware('project.can:members.view');
        Route::post('invitations', [ProjectInvitationController::class, 'store'])->middleware('project.can:members.invite');
        Route::delete('invitations/{invitation}', [ProjectInvitationController::class, 'destroy'])->middleware('project.can:members.invite');
        Route::patch('members/{member}', [ProjectMemberController::class, 'update'])->middleware('project.can:roles.assign');
        Route::delete('members/{member}', [ProjectMemberController::class, 'destroy'])->middleware('project.can:members.remove');

        Route::get('tasks', [TaskController::class, 'index'])->middleware('project.can:tasks.view');
        Route::post('tasks', [TaskController::class, 'store'])->middleware('project.can:tasks.create');
        Route::get('tasks/{task}', [TaskController::class, 'show'])->middleware('project.can:tasks.view');
        Route::patch('tasks/{task}', [TaskController::class, 'update'])->middleware('project.can:tasks.view');
        Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->middleware('project.can:tasks.delete');
    });
});
