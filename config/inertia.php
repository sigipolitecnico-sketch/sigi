<?php

// Las páginas viven en resources/js/pages (minúscula). En Linux las rutas distinguen
// mayúsculas: sin esto las pruebas buscan en js/Pages y fallan en el servidor y en GitHub.
return [
    'page_paths' => [resource_path('js/pages')],

    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => [resource_path('js/pages')],
        'page_extensions' => ['js', 'jsx', 'svelte', 'ts', 'tsx', 'vue'],
    ],
];
