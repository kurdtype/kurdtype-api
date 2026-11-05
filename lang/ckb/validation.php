<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Sorani Kurdish text for the rules the API uses so far. Add a rule here
    | when an endpoint starts using it, otherwise its message falls back to
    | English.
    |
    */

    'regex' => 'شێوازی :attribute هەڵەیە.',
    'required' => 'خانەی :attribute پێویستە.',
    'string' => 'خانەی :attribute دەبێت دەق بێت.',
    'unique' => 'ئەم :attribute پێشتر بەکارهێنراوە.',

    'custom' => [
        'phone' => [
            'regex' => 'ژمارەی مۆبایل دەبێت ژمارەیەکی عێراقی بێت و بە 9647 دەست پێ بکات.',
        ],
        'code' => [
            'regex' => 'کۆدەکە دەبێت 6 ژمارە بێت.',
        ],
        'username' => [
            'regex' => 'ناوی بەکارهێنەر دەبێت 3 تا 20 نووسە بێت: پیتی کوردی، پیتی لاتینی، ژمارە و _.',
        ],
    ],

    'attributes' => [
        'phone' => 'ژمارەی مۆبایل',
        'code' => 'کۆد',
        'username' => 'ناوی بەکارهێنەر',
    ],

];
