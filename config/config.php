<?php

return [
    // By default, API calls take the form of http://<server_name>/[<storage_route_prefix>/]<storage_service_name>/<file_path>
    'storage_route_prefix'         => env('DF_STORAGE_ROUTE_PREFIX'),
    // File chunk size for downloadable files in Byte. Default is 10MB
    'file_chunk_size'              => env('DF_FILE_CHUNK_SIZE', 10000000),
    // Allow local file services rooted inside the application's own directories (other than
    // storage and public). Off by default.
    'file_allow_application_directories' => env('DF_FILE_ALLOW_APPLICATION_DIRECTORIES', false),
];
