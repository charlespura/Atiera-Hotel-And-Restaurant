<?php

// Controllers handle the request and the response; the queries live in the department's services and query classes.
arch('controllers do not run SQL themselves')
    ->expect('App\Http\Controllers')
    ->not->toUse('App\Support\Db');

// The same rule for the query builder. The controllers listed here still hold a few queries and will move them later;
// take a controller off the list once its queries are in a service.
arch('controllers do not use the query builder')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB')
    ->ignoring([
        'App\Http\Controllers\Shared\StepUpController',
        'App\Http\Controllers\Hr3\Leave\LeaveRequestController',
        'App\Http\Controllers\Hr3\Leave\LeaveBalanceController',
        'App\Http\Controllers\Hr3\Shift\CalendarController',
        'App\Http\Controllers\Log1\Logistics\RequestsController',
    ]);
