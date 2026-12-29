<?php

/**
 * Module Schools Routes
 *
 * School Management, School Workflow, School Directory
 */

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Schools\SchoolController;
use App\Http\Controllers\Api\Schools\SchoolTypeController;
use App\Http\Controllers\Api\Schools\SchoolWorkflowController;

/*
|--------------------------------------------------------------------------
| Protected Schools Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {

    // Schools CRUD
    Route::get('schools/list', [SchoolController::class, 'list'])->name('schools.list');
    Route::get('schools/map', [SchoolController::class, 'map'])->name('schools.map');
    Route::get('schools/{school}/niveaux', [SchoolController::class, 'niveaux'])->name('schools.niveaux');
    Route::get('schools/teacher', [SchoolController::class, 'getTeacherSchools'])->name('schools.teacher');
    Route::get('schools/teacher-dashboard', [SchoolController::class, 'getTeacherDashboardData'])->name('schools.teacher-dashboard');
    Route::apiResource('schools', SchoolController::class);

    // School Workflow Actions
    Route::prefix('schools/{school}')->name('schools.')->group(function () {
        Route::post('/submit', [SchoolWorkflowController::class, 'submit'])->name('submit');
        Route::post('/validate', [SchoolWorkflowController::class, 'validate'])->name('validate');
        Route::post('/deactivate', [SchoolWorkflowController::class, 'deactivate'])->name('deactivate');
        Route::post('/reactivate', [SchoolWorkflowController::class, 'reactivate'])->name('reactivate');
        Route::post('/assign-director', [SchoolController::class, 'assignDirector'])->name('assign-director');
        Route::post('/assign-enseignant', [SchoolController::class, 'assignEnseignant'])->name('assign-enseignant');
        Route::delete('/remove-enseignant/{enseignant}', [SchoolController::class, 'removeEnseignant'])->name('remove-enseignant');
    });

    // School Types (reference data)
    Route::apiResource('school-types', SchoolTypeController::class)->only(['index', 'show']);

    // School Statistics
    Route::get('schools-stats', [SchoolController::class, 'statistics'])->name('schools.statistics');
    Route::get('schools-by-status', [SchoolController::class, 'byStatus'])->name('schools.by-status');
});
