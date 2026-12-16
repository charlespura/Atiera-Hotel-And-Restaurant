<?php

// Controllers handle the request and the response; the queries live in the department's services and query classes.
arch('controllers do not run SQL themselves')
    ->expect('App\Http\Controllers')
    ->not->toUse('App\Support\Db');
