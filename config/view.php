<?php

$compiledPath = env('VIEW_COMPILED_PATH', storage_path('framework/views'));
if (!is_dir($compiledPath)) {
    @mkdir($compiledPath, 0777, true);
}
@chmod($compiledPath, 0777);

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    */

    'paths' => [
        resource_path('views'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Compiled View Path
    |--------------------------------------------------------------------------
    */

    'compiled' => $compiledPath,

];

