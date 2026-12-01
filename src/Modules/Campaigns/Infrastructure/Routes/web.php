<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Campaigns\Infrastructure\Http\Controllers\CampaignAiAssistController;
use Modules\Campaigns\Infrastructure\Http\Controllers\CampaignController;
use Modules\Campaigns\Infrastructure\Http\Controllers\CampaignExportController;
use Modules\Campaigns\Infrastructure\Http\Controllers\CampaignReportController;
use Modules\Campaigns\Infrastructure\Http\Controllers\CampaignStudioController;

/*
| Campaigns module — web (session + Inertia).
|
| Management routes are gated by `permission:*_CAMPAIGNS` (UI authz uses
| permissions, never roles). Static segments (`create`, `bulk-delete`,
| `bulk-restore`, `export`, `ai/*`) are declared BEFORE the `{uuid}` wildcard
| so they are never captured as a UUID. There is no `store` route — a
| campaign is always AI-born (see `ai/generate-campaign`); `create` only
| renders the 2-step wizard page. AI-assist endpoints carry a tighter
| throttle — each call is a real, billed provider request, and
| `generate-campaign` kicks off an up-to-5-iteration background job.
*/
Route::middleware(['web', 'auth', 'throttle:60,1'])->prefix('campaigns')->name('campaigns.')->group(function (): void {
    Route::get('/', [CampaignController::class, 'index'])
        ->middleware('permission:VIEW_ANY_CAMPAIGNS')->name('index');

    Route::get('/create', [CampaignController::class, 'create'])
        ->middleware('permission:CREATE_CAMPAIGNS')->name('create');

    Route::post('/', [CampaignController::class, 'store'])
        ->middleware(['permission:CREATE_CAMPAIGNS', 'throttle:5,1'])->name('store');

    Route::post('/bulk-delete', [CampaignController::class, 'bulkDelete'])
        ->middleware('permission:BULK_DELETE_CAMPAIGNS')->name('bulk-delete');

    Route::post('/bulk-restore', [CampaignController::class, 'bulkRestore'])
        ->middleware('permission:BULK_RESTORE_CAMPAIGNS')->name('bulk-restore');

    Route::post('/publish-due', [CampaignController::class, 'publishDue'])
        ->middleware(['permission:PUBLISH_CAMPAIGNS', 'throttle:10,1'])->name('publish-due');

    Route::get('/export', CampaignExportController::class)
        ->middleware(['permission:EXPORT_CAMPAIGNS', 'throttle:10,1'])->name('export');

    Route::post('/ai/suggest-topics', [CampaignAiAssistController::class, 'suggestTopics'])
        ->middleware(['permission:CREATE_CAMPAIGNS', 'throttle:10,1'])->name('ai.suggest-topics');

    Route::post('/ai/suggest-topics/stream', [CampaignAiAssistController::class, 'streamTopics'])
        ->middleware(['permission:CREATE_CAMPAIGNS', 'throttle:5,1'])->name('ai.suggest-topics.stream');

    Route::post('/ai/generate-campaign', [CampaignAiAssistController::class, 'generateCampaign'])
        ->middleware(['permission:CREATE_CAMPAIGNS', 'throttle:5,1'])->name('ai.generate-campaign');

    Route::get('/ai/{uuid}/status', [CampaignAiAssistController::class, 'status'])
        ->middleware(['permission:VIEW_CAMPAIGNS', 'throttle:30,1'])->whereUuid('uuid')->name('ai.status');

    Route::get('/{uuid}/edit', [CampaignController::class, 'edit'])
        ->middleware('permission:VIEW_CAMPAIGNS')->whereUuid('uuid')->name('edit');

    Route::get('/{uuid}/studio', [CampaignStudioController::class, 'show'])
        ->middleware(['permission:VIEW_CAMPAIGNS', 'throttle:60,1'])->whereUuid('uuid')->name('studio');

    Route::get('/{uuid}/captions', [CampaignStudioController::class, 'captions'])
        ->middleware(['permission:VIEW_CAMPAIGNS', 'throttle:60,1'])->whereUuid('uuid')->name('captions');

    Route::get('/{uuid}/assets/{asset}', [CampaignStudioController::class, 'downloadAsset'])
        ->middleware(['permission:VIEW_CAMPAIGNS', 'throttle:30,1'])
        ->whereUuid('uuid')->whereUuid('asset')->name('assets.download');

    Route::get('/{uuid}/download', [CampaignStudioController::class, 'downloadFinal'])
        ->middleware(['permission:VIEW_CAMPAIGNS', 'throttle:10,1'])->whereUuid('uuid')->name('download');

    Route::post('/{uuid}/scenes', [CampaignStudioController::class, 'addScene'])
        ->middleware(['permission:UPDATE_CAMPAIGNS', 'throttle:30,1'])->whereUuid('uuid')->name('scenes.store');

    Route::post('/{uuid}/scenes/reorder', [CampaignStudioController::class, 'reorder'])
        ->middleware(['permission:UPDATE_CAMPAIGNS', 'throttle:20,1'])->whereUuid('uuid')->name('scenes.reorder');

    Route::patch('/{uuid}/scenes/{scene}', [CampaignStudioController::class, 'updateScene'])
        ->middleware(['permission:UPDATE_CAMPAIGNS', 'throttle:60,1'])
        ->whereUuid('uuid')->whereUuid('scene')->name('scenes.update');

    Route::delete('/{uuid}/scenes/{scene}', [CampaignStudioController::class, 'deleteScene'])
        ->middleware(['permission:UPDATE_CAMPAIGNS', 'throttle:30,1'])
        ->whereUuid('uuid')->whereUuid('scene')->name('scenes.destroy');

    Route::post('/{uuid}/assets/generate', [CampaignStudioController::class, 'generateAllAssets'])
        ->middleware(['permission:GENERATE_CAMPAIGNS', 'throttle:5,1'])->whereUuid('uuid')->name('assets.generate');

    Route::post('/{uuid}/script/regenerate', [CampaignStudioController::class, 'regenerateScript'])
        ->middleware(['permission:GENERATE_CAMPAIGNS', 'throttle:5,1'])->whereUuid('uuid')->name('script.regenerate');

    Route::post('/{uuid}/scenes/{scene}/{type}', [CampaignStudioController::class, 'generateAsset'])
        ->middleware(['permission:GENERATE_CAMPAIGNS', 'throttle:10,1'])
        ->whereUuid('uuid')->whereUuid('scene')->whereIn('type', ['image', 'voiceover'])->name('scenes.asset');

    Route::post('/{uuid}/video/generate', [CampaignStudioController::class, 'confirmVideo'])
        ->middleware(['permission:GENERATE_CAMPAIGNS', 'throttle:5,1'])->whereUuid('uuid')->name('video.generate');

    Route::post('/{uuid}/scenes/{scene}/video/regenerate', [CampaignStudioController::class, 'regenerateSceneVideo'])
        ->middleware(['permission:GENERATE_CAMPAIGNS', 'throttle:5,1'])
        ->whereUuid('uuid')->whereUuid('scene')->name('scenes.video.regenerate');

    Route::post('/{uuid}/assemble', [CampaignStudioController::class, 'assemble'])
        ->middleware(['permission:GENERATE_CAMPAIGNS', 'throttle:5,1'])->whereUuid('uuid')->name('assemble');

    Route::get('/{uuid}/report', CampaignReportController::class)
        ->middleware(['permission:VIEW_CAMPAIGNS', 'throttle:20,1'])->whereUuid('uuid')->name('report');

    Route::put('/{uuid}', [CampaignController::class, 'update'])
        ->middleware('permission:UPDATE_CAMPAIGNS')->whereUuid('uuid')->name('update');

    Route::post('/{uuid}/publish', [CampaignController::class, 'publish'])
        ->middleware('permission:PUBLISH_CAMPAIGNS')->whereUuid('uuid')->name('publish');

    // Approval gate 1. A reviewer capability, not a publishing one: it
    // authorises expensive asset work, it does not put anything live.
    Route::post('/{uuid}/approve', [CampaignController::class, 'approve'])
        ->middleware('permission:UPDATE_CAMPAIGNS')->whereUuid('uuid')->name('approve');

    Route::delete('/{uuid}', [CampaignController::class, 'destroy'])
        ->middleware('permission:DELETE_CAMPAIGNS')->whereUuid('uuid')->name('destroy');

    Route::post('/{uuid}/restore', [CampaignController::class, 'restore'])
        ->middleware('permission:RESTORE_CAMPAIGNS')->whereUuid('uuid')->name('restore');
});
