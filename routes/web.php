<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{
    HomeController,
    DatasetController,
    ProfileController,
    ContributeController,
    SocialAuthController
};

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application.
| Routes are grouped by access level for better organization.
|
*/

// ===== 🌐 PUBLIC ROUTES (No Auth Required) =====

// Home & About Pages
Route::get('/', [HomeController::class, 'index'])->name('home');

Route::prefix('about')->group(function () {
    Route::get('/', [HomeController::class, 'about'])->name('about');
    Route::get('/who-we-are', [HomeController::class, 'whoWeAre'])->name('about.who-we-are');
    Route::get('/citation', [HomeController::class, 'citation'])->name('about.citation');
    Route::get('/contact', [HomeController::class, 'contact'])->name('about.contact');
});

// Datasets Routes
Route::get('/datasets', [DatasetController::class, 'index'])->name('datasets.index');
Route::get('/datasets/{dataset}', [DatasetController::class, 'show'])->name('datasets.show');
Route::get('/datasets/{dataset}/files/{file}/download', [DatasetController::class, 'download'])
     ->name('datasets.download')
     ->middleware('throttle:30,1'); // Rate limit: 30 downloads per minute

// Search (redirect to datasets with query params)
Route::get('/search', function (\Illuminate\Http\Request $request) {
    return redirect()->route('datasets.index', $request->only('q', 'task', 'area', 'instances'));
})->name('search');

// Contribute Policy (Public gate before donation form)
Route::get('/contribute', [ContributeController::class, 'policy'])->name('contribute.policy');


// ===== 🔐 AUTHENTICATED ROUTES (Login Required) =====
Route::middleware('auth')->group(function () {
    
   // Profile Routes
Route::middleware('auth')->prefix('profile')->name('profile.')->group(function () {
    Route::get('/', [ProfileController::class, 'index'])->name('index');
    Route::put('/', [ProfileController::class, 'update'])->name('update');
    Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password');
    Route::get('/datasets', [ProfileController::class, 'datasets'])->name('datasets');
    Route::get('/dataset/{dataset}', [ProfileController::class, 'showDataset'])->name('dataset.show');
    Route::put('/dataset/{dataset}/status', [ProfileController::class, 'updateDatasetStatus'])->name('dataset.update-status');
    Route::get('/edits', [ProfileController::class, 'edits'])->name('edits');
});
    
    Route::middleware('auth')->prefix('contribute/donation')->name('contribute.')->group(function () {
    // Page 1: Metadata
    Route::get('/metadata', [ContributeController::class, 'createMetadata'])->name('metadata');
    Route::post('/metadata', [ContributeController::class, 'storeMetadata'])->name('metadata.store');
    
    // Page 2: Paper
    Route::get('/paper', [ContributeController::class, 'createPaper'])->name('paper');
    Route::post('/paper', [ContributeController::class, 'storePaper'])->name('paper.store');
    
    // Page 3: Creators
    Route::get('/creators', [ContributeController::class, 'createCreators'])->name('creators');
    Route::post('/creators', [ContributeController::class, 'storeCreators'])->name('creators.store');
    
    // Page 4: Files
    Route::get('/files', [ContributeController::class, 'createFiles'])->name('files');
    Route::post('/files', [ContributeController::class, 'storeFiles'])->name('files.store');
    
    // Page 5: Keywords ⭐ BARU
    Route::get('/keywords', [ContributeController::class, 'createKeywords'])->name('keywords');
    Route::post('/keywords', [ContributeController::class, 'storeKeywords'])->name('keywords.store');
    
     // Page 6: Variable Information ⭐ BARU
    Route::get('/variable-info', [ContributeController::class, 'createVariableInfo'])->name('variable-info');
    Route::post('/variable-info', [ContributeController::class, 'storeVariableInfo'])->name('variable-info.store');
    
   // Page 7: Descriptive Questions & Submit ⭐ BARU
    Route::get('/descriptive', [ContributeController::class, 'createDescriptive'])->name('descriptive');
    Route::post('/submit', [ContributeController::class, 'submitDonation'])->name('submit');
});
});


// ===== 🔑 SOCIALITE AUTH ROUTES (Public) =====
Route::prefix('auth')->group(function () {
    
    // Google OAuth
    Route::get('/google/redirect', [SocialAuthController::class, 'redirectToGoogle'])->name('google.login');
    Route::get('/google/callback', [SocialAuthController::class, 'handleGoogleCallback']);
    
    // GitHub OAuth
    Route::get('/github/redirect', [SocialAuthController::class, 'redirectToGithub'])->name('github.login');
    Route::get('/github/callback', [SocialAuthController::class, 'handleGithubCallback']);
});


// ===== 🔄 HELPER ROUTES =====

// Fix: Redirect /dashboard to home (prevent Breeze 404 error)
Route::redirect('/dashboard', '/')->name('dashboard');

// ===== 🔄 ROUTE ALIASES (Backward Compatibility) =====
// Alias untuk route yang masih dipanggil dengan nama lama di views
Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
Route::get('/profile/datasets', [ProfileController::class, 'datasets'])->name('profile.datasets');

// ===== 🔐 LARAVEL BREEZE AUTH ROUTES =====
// DO NOT EDIT - Auto-generated by Laravel Breeze
require __DIR__.'/auth.php';
// Admin Routes
require __DIR__.'/admin.php';