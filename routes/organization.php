<?php

use Illuminate\Support\Facades\Route;

/*
| Organization area. Every route here needs:
|   auth          a signed-in user (EnsureAccountActive + ResolveTenant run for all web routes),
|   organization  organization staff whose tenant context is their own organization,
|   permission:…  the Spatie permission for the screen (added per route),
| and the controller still authorizes each record through its Policy.
*/
Route::middleware(['auth', 'organization'])->group(function () {
    // Lead, import, team, assignment and review screens are added here from Phase 3 onwards.
});
