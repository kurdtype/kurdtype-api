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

    'array' => 'خانەی :attribute دەبێت لیستێک بێت.',
    'boolean' => 'خانەی :attribute دەبێت ڕاست یان هەڵە بێت.',
    'between' => [
        'numeric' => 'خانەی :attribute دەبێت لە نێوان :min و :max بێت.',
    ],
    'enum' => 'بەهای :attribute هەڵەیە.',
    'file' => 'خانەی :attribute دەبێت فایل بێت.',
    'in' => 'بەهای :attribute هەڵەیە.',
    'integer' => 'خانەی :attribute دەبێت ژمارەی تەواو بێت.',
    'list' => 'خانەی :attribute دەبێت لیستێک بێت.',
    'max' => [
        'array' => 'خانەی :attribute نابێت لە :max دانە زیاتر بێت.',
        'numeric' => 'خانەی :attribute نابێت لە :max زیاتر بێت.',
        'string' => 'خانەی :attribute نابێت لە :max نووسە زیاتر بێت.',
    ],
    'min' => [
        'numeric' => 'خانەی :attribute نابێت لە :min کەمتر بێت.',
    ],
    'present' => 'خانەی :attribute پێویستە.',
    'regex' => 'شێوازی :attribute هەڵەیە.',
    'required' => 'خانەی :attribute پێویستە.',
    'string' => 'خانەی :attribute دەبێت دەق بێت.',
    'unique' => 'ئەم :attribute پێشتر بەکارهێنراوە.',
    'uploaded' => 'بارکردنی :attribute سەرکەوتوو نەبوو.',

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
        'avatar' => [
            'max' => 'وێنەکە نابێت لە 2 مێگابایت زیاتر بێت.',
            'mimes' => 'وێنەکە دەبێت JPG، PNG یان WebP بێت.',
            'corrupt' => 'ئەم وێنەیە ناخوێندرێتەوە. تکایە وێنەیەکی تر هەڵبژێرە.',
            'dimensions' => 'وێنەکە زۆر گەورەیە. نابێت لە 20 ملیۆن پیکسڵ زیاتر بێت.',
        ],
    ],

    'attributes' => [
        'phone' => 'ژمارەی مۆبایل',
        'code' => 'کۆد',
        'username' => 'ناوی بەکارهێنەر',
        'count' => 'ژمارەی وشەکان',
        'duration' => 'ماوە',
        'period' => 'سەردەم',
        'language' => 'زمان',
        'theme' => 'ڕووکار',
        'font_size' => 'قەبارەی فۆنت',
        'sound' => 'دەنگ',
        'caret' => 'نیشانەی نووسین',
        'avatar' => 'وێنە',
        'page' => 'پەڕە',
        'keystrokes' => 'لێدانی کلیلەکان',
        'keystrokes.*' => 'لێدانی کلیل',
        'keystrokes.*.k' => 'کلیل',
        'keystrokes.*.t' => 'کاتی کلیل',
    ],

];
