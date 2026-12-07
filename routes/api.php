<?php

use App\Core\Http\PingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rute API KayaknyaBengkel
|--------------------------------------------------------------------------
| Seluruh rute otomatis berprefix /api/v1 (lihat bootstrap/app.php).
| Rute tiap modul berada di app/Modules/{Modul}/routes.php.
*/

Route::get('ping', PingController::class)->name('ping');

foreach (glob(app_path('Modules/*/routes.php')) as $routeFile) {
    require $routeFile;
}
