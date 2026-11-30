<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentShareController;
use App\Http\Controllers\EmailVerificationCodeController;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function (Request $request) {
    if ($request->user() === null) {
        Inertia::clearHistory();
    }

    return Inertia::render('Welcome', [
        'canRegister' => Features::enabled(Features::registration()),
    ]);
})->name('home');

if (Features::enabled(Features::emailVerification())) {
    Route::post('email/verify-code', EmailVerificationCodeController::class)
        ->middleware(['auth', 'throttle:12,1,verification-code'])->name('verification.code');
}

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function (Request $request) {
        $user = $request->user();
        $plan = $user->membershipPlan();
        $documentsEnabled = Gate::allows('create', Document::class);
        $documents = $documentsEnabled
            ? $user->documents()->latest()->orderByDesc('id')->paginate(20)->through(fn (Document $document): array => [
                'id' => $document->id,
                'title' => $document->title,
            ])
            : null;

        Inertia::encryptHistory();

        return Inertia::render('Dashboard', [
            'memberName' => $user->name,
            'plan' => $plan,
            'documents' => $documents,
            'documentLimit' => $plan === 'Normal' ? Document::NORMAL_LIMIT : null,
        ]);
    })->middleware('cache.headers:private;no_store')->name('dashboard');

    Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::get('documents/{document}', [DocumentController::class, 'show'])
        ->middleware('cache.headers:private;no_store')->name('documents.show');
    Route::patch('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::post('documents/{document}/versions/{version}/restore', [DocumentController::class, 'restore'])
        ->whereNumber('version')->name('documents.restore');
    Route::get('documents/{document}/pdf/{paper}', [DocumentController::class, 'pdf'])
        ->whereIn('paper', ['a4', 'letter'])->middleware('throttle:10,1')->name('documents.pdf');
    Route::post('documents/{document}/share', [DocumentController::class, 'publish'])
        ->middleware('throttle:12,1,share-write')->name('documents.publish');
    Route::delete('documents/{document}/share', [DocumentController::class, 'unpublish'])->name('documents.unpublish');
});

Route::get('r/{token}', [DocumentShareController::class, 'show'])->where('token', '[a-f0-9]{48}')
    ->middleware('throttle:60,1,share-view')->name('shares.show');
Route::get('r/{token}/pdf/{paper}', [DocumentShareController::class, 'pdf'])->where('token', '[a-f0-9]{48}')
    ->whereIn('paper', ['a4', 'letter'])->middleware('throttle:8,1,share-pdf')->name('shares.pdf');

require __DIR__.'/settings.php';
