<?php

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 *
 * @return array<string, array{    // Import name as key, description of the imported file as value
 *     path: string,               // Logical, relative or absolute path to the file
 *     type?: 'js'|'css'|'json',   // Type of the file, defaults to 'js'
 *     entrypoint?: bool,          // Whether the file is an entrypoint, for 'js' only
 * }|array{
 *     version: string,            // Version of the remote package
 *     package_specifier?: string, // Remote "package-name/path" specifier, defaults to the import name
 *     type?: 'js'|'css'|'json',
 *     entrypoint?: bool,
 *     esm?: bool,                 // Whether jsDelivr's ESM build is used, defaults to true
 * }>
 */
return [
    '@floating-ui/core' => ['version' => '1.8.0'],
    '@floating-ui/dom' => ['version' => '1.8.0'],
    '@floating-ui/utils' => ['version' => '0.2.12'],
    '@floating-ui/utils/dom' => ['version' => '0.2.12'],
    '@fortawesome/fontawesome-free' => ['version' => '7.3.1'],
    '@fortawesome/fontawesome-free/css/all.min.css' => ['version' => '7.3.1', 'type' => 'css'],
    '@fortawesome/fontawesome-free/css/fontawesome.min.css' => ['version' => '7.3.1', 'type' => 'css'],
    '@hotwired/stimulus' => ['version' => '3.2.2'],
    '@hotwired/turbo' => ['version' => '8.0.23'],
    '@popperjs/core' => ['version' => '2.11.8'],
    '@symfony/stimulus-bundle' => ['path' => './vendor/symfony/stimulus-bundle/assets/dist/loader.js'],
    '@symfony/ux-live-component' => ['path' => './vendor/symfony/ux-live-component/assets/dist/live_controller.js'],
    '@symfony/ux-router' => ['path' => './vendor/symfony/ux-router/assets/dist/router_controller.js'],
    '@zxcvbn-ts/core' => ['version' => '4.2.0'],
    '@zxcvbn-ts/dictionary-compression/decompress' => ['version' => '3.0.1'],
    '@zxcvbn-ts/language-common' => ['version' => '4.1.3'],
    '@zxcvbn-ts/language-en' => ['version' => '4.1.1'],
    'app' => ['path' => './assets/app.js', 'entrypoint' => true],
    'admin_book_creation' => ['path' => './assets/admin-book-creation.js', 'entrypoint' => true],
    'admin_edition' => ['path' => './assets/admin-edition.js', 'entrypoint' => true],
    'bootstrap' => ['version' => '6.0.0-alpha.2'],
    'bootstrap/dist/css/bootstrap.min.css' => ['version' => '6.0.0-alpha.2', 'type' => 'css'],
    'datatables.net' => ['version' => '3.1.6'],
    'datatables.net-buttons' => ['version' => '4.1.4'],
    'datatables.net-buttons-dt' => ['version' => '4.1.4'],
    'datatables.net-buttons-dt/css/buttons.dataTables.min.css' => ['version' => '4.1.4', 'type' => 'css'],
    'datatables.net-dt' => ['version' => '3.1.6'],
    'datatables.net-dt/css/dataTables.dataTables.min.css' => ['version' => '3.1.6', 'type' => 'css'],
    'fastest-levenshtein' => ['version' => '1.0.16'],
    'jquery' => ['version' => '4.0.0'],
    'select2' => ['version' => '4.1.0'],
    'select2/dist/css/select2.min.css' => ['version' => '4.1.0', 'type' => 'css'],
    'sweetalert2' => ['version' => '11.26.25'],
    'vanilla-calendar-pro' => ['version' => '3.4.1'],
    'vanilla-calendar-pro/styles/index.min.css' => ['version' => '3.4.1', 'type' => 'css'],
];
