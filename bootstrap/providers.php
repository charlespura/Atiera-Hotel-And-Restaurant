<?php

use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    Laravel\Fortify\FortifyServiceProvider::class,
    Laravel\Passkeys\PasskeysServiceProvider::class,
    App\Providers\FortifyServiceProvider::class,
];
