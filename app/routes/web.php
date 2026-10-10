<?php

use Illuminate\Support\Facades\Route;

// Until the tanya.guru app exists, the home page is the "coming soon" page (moved here 10 Oct 2026
// from the static copy the old server served).
Route::view('/', 'coming-soon');
