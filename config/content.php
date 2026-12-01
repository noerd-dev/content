<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Element folder of the project
    |--------------------------------------------------------------------------
    |
    | A further folder (relative to the project root) whose `{file}.blade.php`
    | + `{file}.yml` pairs are elements, next to the `elements/` folders of the
    | modules and of resources/views/components.
    |
    */
    'elements_path' => env('CONTENT_ELEMENTS_PATH'),

    /*
    |--------------------------------------------------------------------------
    | Content types of an element without `contentTypes:`
    |--------------------------------------------------------------------------
    |
    | An element YAML names the content types it serves (`contentTypes:`).
    | One that names none serves these types — none by default; noerd/cms
    | adds the website page (`cms.page`), so website elements stay out of every
    | other kind of content.
    |
    */
    'default_element_types' => [],
];
