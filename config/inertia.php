<?php

return [
    'ssr' => ['enabled' => (bool) env('INERTIA_SSR_ENABLED', false)],
    'testing' => ['ensure_pages_exist' => true, 'page_paths' => [resource_path('js/Pages')], 'page_extensions' => ['vue']],
];
