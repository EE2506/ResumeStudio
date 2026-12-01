<?php

use App\Http\Controllers\DeveloperController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentShareController;
use App\Http\Controllers\EmailVerificationCodeController;
use App\Http\Controllers\GoogleAuthController;
use App\Models\Document;
use App\Support\DeveloperAccess;
use App\Support\WorkspaceAvailability;
use Illuminate\Auth\Middleware\RequirePassword;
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
        'templates' => Document::TEMPLATES + Document::CV_TEMPLATES,
    ]);
})->name('home');

if (Features::enabled(Features::emailVerification())) {
    Route::post('email/verify-code', EmailVerificationCodeController::class)
        ->middleware(['auth', 'throttle:12,1,verification-code'])->name('verification.code');
}

Route::prefix('auth/google')->name('google.')->middleware('throttle:20,1,google-oauth')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('redirect', [GoogleAuthController::class, 'redirect'])->name('redirect');
        Route::get('onboarding', [GoogleAuthController::class, 'onboarding'])
            ->middleware('cache.headers:private;no_store')->name('onboarding');
        Route::post('onboarding', [GoogleAuthController::class, 'register'])->name('register');
    });
    Route::get('callback', [GoogleAuthController::class, 'callback'])->name('callback');
    Route::post('link', [GoogleAuthController::class, 'link'])
        ->middleware(['auth', 'verified', RequirePassword::using(passwordTimeoutSeconds: 600)])
        ->name('link');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function (Request $request) {
        $user = $request->user();
        $plan = $user->membershipPlan();
        $documentsEnabled = Gate::allows('create', Document::class);
        $view = match ($request->query('view')) {
            'archive' => 'archive',
            'trash' => 'trash',
            default => 'active',
        };
        $list = match ($view) {
            'archive' => $user->documents()->whereNotNull('archived_at'),
            'trash' => $user->documents()->onlyTrashed(),
            default => $user->documents()->whereNull('archived_at'),
        };
        $documents = $documentsEnabled
            ? $list->latest('updated_at')->orderByDesc('id')->paginate(20)->appends($view === 'active' ? [] : ['view' => $view])->through(fn (Document $document): array => [
                'id' => $document->id,
                'title' => $document->title,
                'type' => $document->type,
                'cvVariant' => $document->resolvedCvVariant(),
                'revision' => $document->revision,
                'recoveryEndsAt' => $document->deleted_at?->addDays(Document::RECOVERY_DAYS)->toIso8601String(),
                'canRestore' => $document->deleted_at === null || $document->deleted_at->addDays(Document::RECOVERY_DAYS)->gt(now()),
            ])
            : null;

        Inertia::encryptHistory();

        return Inertia::render('Dashboard', [
            'memberName' => $user->name,
            'plan' => $plan,
            'documents' => $documents,
            'documentView' => $view,
            'savedDocumentCount' => $documentsEnabled && $plan === 'Normal' ? $user->documents()->count() : null,
            'documentLimit' => $plan === 'Normal' ? Document::NORMAL_LIMIT : null,
            'websiteLimit' => Document::WEBSITE_LIMIT,
            'websiteLength' => Document::WEBSITE_LENGTH,
            'websiteLabelLength' => Document::WEBSITE_LABEL_LENGTH,
            'companyAddressLength' => Document::COMPANY_ADDRESS_LENGTH,
            'documentStatus' => $request->session()->get('documentStatus'),
            'recoveryDays' => Document::RECOVERY_DAYS,
            'developerMode' => WorkspaceAvailability::enabled() && DeveloperAccess::hasSession($user, $request) ? $request->session()->get(DeveloperAccess::MODE_SESSION, 'developer') : null,
            'developerEnrollment' => WorkspaceAvailability::enabled() && DeveloperAccess::isOwner($user) && ! DeveloperAccess::hasSession($user, $request),
        ]);
    })->middleware('cache.headers:private;no_store')->name('dashboard');

    Route::prefix('dev')->name('developer.')->middleware('cache.headers:private;no_store')->group(function () {
        Route::get('/', [DeveloperController::class, 'show'])->name('show');
        Route::patch('mode', [DeveloperController::class, 'mode'])->name('mode');
        Route::patch('users/{member}/membership', [DeveloperController::class, 'membership'])->name('membership');
        Route::patch('users/{member}/account', [DeveloperController::class, 'account'])->name('account');
    });

    Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::post('documents/import', [DocumentController::class, 'importDocument'])
        ->middleware('throttle:12,1,document-import')->name('documents.import-content');
    Route::get('documents/{document}', [DocumentController::class, 'show'])
        ->middleware('cache.headers:private;no_store')->name('documents.show');
    Route::patch('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::post('documents/{document}/convert', [DocumentController::class, 'convert'])->name('documents.convert');
    Route::post('documents/{document}/professional-profile', [DocumentController::class, 'saveProfile'])->name('documents.profile.save');
    Route::patch('documents/{document}/lifecycle', [DocumentController::class, 'lifecycle'])
        ->withTrashed()->name('documents.lifecycle');
    Route::post('documents/{document}/versions/{version}/restore', [DocumentController::class, 'restore'])
        ->whereNumber('version')->name('documents.restore');
    Route::get('documents/{document}/pdf/{paper}', [DocumentController::class, 'pdf'])
        ->whereIn('paper', ['a4', 'letter'])->middleware('throttle:10,1')->name('documents.pdf');
    Route::get('documents/{document}/health/{paper}', [DocumentController::class, 'health'])
        ->whereIn('paper', ['a4', 'letter'])->middleware('throttle:10,1,document-health')->name('documents.health');
    Route::post('documents/{document}/share', [DocumentController::class, 'publish'])
        ->middleware('throttle:12,1,share-write')->name('documents.publish');
    Route::delete('documents/{document}/share', [DocumentController::class, 'unpublish'])->name('documents.unpublish');
});

Route::get('r/{token}', [DocumentShareController::class, 'show'])->where('token', '[a-f0-9]{48}')
    ->middleware('throttle:60,1,share-view')->name('shares.show');
Route::get('r/{token}/pdf/{paper}', [DocumentShareController::class, 'pdf'])->where('token', '[a-f0-9]{48}')
    ->whereIn('paper', ['a4', 'letter'])->middleware('throttle:8,1,share-pdf')->name('shares.pdf');

require __DIR__.'/settings.php';
