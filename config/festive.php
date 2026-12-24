<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Christmas Festive Theme Toggle
    |--------------------------------------------------------------------------
    | Set to false (or FESTIVE_CHRISTMAS_ENABLED=false in .env) after
    | Christmas to cleanly disable all holiday decorations with zero side effects.
    */
    'christmas_enabled' => (bool) env('FESTIVE_CHRISTMAS_ENABLED', true),
];
