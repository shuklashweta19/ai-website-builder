<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EditorController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\ProjectIntakeController;
use App\Http\Controllers\PublishController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SourceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ProjectIntakeController::class, 'create'])->name('projects.create');
Route::post('/projects', [ProjectIntakeController::class, 'store'])->name('projects.store');
Route::get('/p/{token}', [ProjectIntakeController::class, 'show'])->name('projects.show');

Route::get('/p/{token}/sources', [SourceController::class, 'index'])->name('projects.sources');
Route::get('/p/{token}/sources/status', [SourceController::class, 'status'])->name('projects.sources.status');
Route::get('/p/{token}/sources/{source}/preview', [ReviewController::class, 'previewSource'])->name('projects.sources.preview');
Route::post('/p/{token}/sources/{source}/retry', [SourceController::class, 'retry'])->name('projects.sources.retry');
Route::post('/p/{token}/sources/{source}/paste', [SourceController::class, 'paste'])->name('projects.sources.paste');

Route::get('/p/{token}/review', [ReviewController::class, 'index'])->name('projects.review');
Route::post('/p/{token}/review/extract', [ReviewController::class, 'extractPending'])->name('projects.review.extract');
Route::post('/p/{token}/review/candidates', [ReviewController::class, 'selectCandidate'])->name('projects.review.candidates');
Route::post('/p/{token}/review/category', [ReviewController::class, 'confirmCategory'])->name('projects.review.category');
Route::post('/p/{token}/review/conflicts', [ReviewController::class, 'resolveConflict'])->name('projects.review.conflicts');
Route::post('/p/{token}/review/menu-items', [ReviewController::class, 'confirmMenuItems'])->name('projects.review.menu-items');
Route::post('/p/{token}/review/facts', [ReviewController::class, 'storeFact'])->name('projects.review.facts.store');
Route::patch('/p/{token}/review/facts/{fact}', [ReviewController::class, 'updateFact'])->name('projects.review.facts.update');
Route::delete('/p/{token}/review/facts/{fact}', [ReviewController::class, 'destroyFact'])->name('projects.review.facts.destroy');
Route::post('/p/{token}/review/missing/skip', [ReviewController::class, 'skipMissing'])->name('projects.review.missing.skip');
Route::post('/p/{token}/review/ready', [ReviewController::class, 'confirmReady'])->name('projects.review.ready');

Route::post('/p/{token}/generate', [GenerationController::class, 'start'])->name('projects.generate');
Route::get('/p/{token}/generating', [GenerationController::class, 'show'])->name('projects.generating');
Route::get('/p/{token}/generating/status', [GenerationController::class, 'status'])->name('projects.generating.status');

Route::get('/p/{token}/editor', [EditorController::class, 'index'])->name('projects.editor');
Route::get('/p/{token}/preview', [EditorController::class, 'preview'])->name('projects.preview');
Route::post('/p/{token}/editor/recheck', [EditorController::class, 'recheck'])->name('projects.editor.recheck');
Route::patch('/p/{token}/editor/sections/{section}', [EditorController::class, 'updateSection'])->name('projects.editor.sections.update');
Route::patch('/p/{token}/editor/sections/{section}/visibility', [EditorController::class, 'toggleVisibility'])->name('projects.editor.sections.visibility');
Route::patch('/p/{token}/editor/theme', [EditorController::class, 'updateTheme'])->name('projects.editor.theme');
Route::post('/p/{token}/editor/sections/{section}/regenerate', [EditorController::class, 'regenerateSection'])->name('projects.editor.sections.regenerate');
Route::post('/p/{token}/editor/sections/{section}/sentences/{index}/confirm', [EditorController::class, 'confirmUnsupportedSentence'])->name('projects.editor.sentences.confirm');
Route::delete('/p/{token}/editor/sections/{section}/sentences/{index}', [EditorController::class, 'removeSentence'])->name('projects.editor.sentences.remove');

Route::post('/p/{token}/publish', [PublishController::class, 'publish'])->name('projects.publish');
Route::get('/p/{token}/published', [PublishController::class, 'published'])->name('projects.published');
Route::get('/p/{token}/published/download', [PublishController::class, 'downloadZip'])->name('projects.published.download');
Route::get('/p/{token}/published/qr', [PublishController::class, 'qrDownload'])->name('projects.published.qr');
Route::get('/p/{token}/poster', [PublishController::class, 'poster'])->name('projects.poster');

Route::get('/s/{slug}', [PublishController::class, 'showPublic'])->name('sites.show');
Route::get('/s/{slug}/media/{source}', [PublishController::class, 'publicMedia'])->name('sites.media');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});
