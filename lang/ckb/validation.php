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
    'confirmed' => 'دووپاتکردنەوەی :attribute یەک ناگرێتەوە.',
    'email' => 'خانەی :attribute دەبێت ئیمەیڵێکی دروست بێت.',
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
        'string' => 'خانەی :attribute دەبێت لانیکەم :min نووسە بێت.',
    ],
    'password' => [
        'letters' => 'خانەی :attribute دەبێت لانیکەم یەک پیتی تێدا بێت.',
        'mixed' => 'خانەی :attribute دەبێت لانیکەم یەک پیتی گەورە و یەک پیتی بچووکی تێدا بێت.',
        'numbers' => 'خانەی :attribute دەبێت لانیکەم یەک ژمارەی تێدا بێت.',
        'symbols' => 'خانەی :attribute دەبێت لانیکەم یەک هێمای تێدا بێت.',
        'uncompromised' => 'ئەم :attribute لە دزینی زانیارییەکدا دەرکەوتووە. تکایە :attribute ـێکی تر هەڵبژێرە.',
    ],
    'present' => 'خانەی :attribute پێویستە.',
    'prohibits' => 'خانەی :attribute و :other پێکەوە نانێردرێن.',
    'regex' => 'شێوازی :attribute هەڵەیە.',
    'required' => 'خانەی :attribute پێویستە.',
    'required_without' => 'خانەی :attribute پێویستە کاتێک :values نەنێردرابێت.',
    'string' => 'خانەی :attribute دەبێت دەق بێت.',
    'unique' => 'ئەم :attribute پێشتر بەکارهێنراوە.',
    'uploaded' => 'بارکردنی :attribute سەرکەوتوو نەبوو.',

    'custom' => [
        'phone' => [
            'regex' => 'ژمارەی مۆبایل دەبێت ژمارەیەکی عێراقی بێت و بە 9647 دەست پێ بکات.',
            'unique' => 'ئەم ژمارەیە پێشتر هەژماری هەیە. بچۆ ژوورەوە، یان وشەی نهێنی بگۆڕە.',
        ],
        'email' => [
            'unique' => 'ئەم ئیمەیڵە پێشتر هەژماری هەیە. بچۆ ژوورەوە، یان وشەی نهێنی بگۆڕە.',
        ],
        'turnstile_token' => [
            'failed' => 'پشکنینی ڕۆبۆت سەرکەوتوو نەبوو. تکایە دووبارە هەوڵ بدەرەوە.',
        ],
        'code' => [
            'regex' => 'کۆدەکە دەبێت 6 ژمارە بێت.',
        ],
        'username' => [
            'regex' => 'ناوی بەکارهێنەر دەبێت 3 تا 20 نووسە بێت، یان پیتی کوردی یان پیتی لاتینی (نەک هەردووکیان)، لەگەڵ ژمارە و _، و لانیکەم یەک پیتی تێدا بێت.',
            'reserved' => 'ئەم ناوە پارێزراوە. تکایە ناوێکی تر هەڵبژێرە.',
            'cooldown' => 'دەتوانیت هەر 30 ڕۆژ جارێک ناوی بەکارهێنەرەکەت بگۆڕیت.',
        ],
        'avatar' => [
            'max' => 'وێنەکە نابێت لە 2 مێگابایت زیاتر بێت.',
            'mimes' => 'وێنەکە دەبێت JPG، PNG یان WebP بێت.',
            'corrupt' => 'ئەم وێنەیە ناخوێندرێتەوە. تکایە وێنەیەکی تر هەڵبژێرە.',
            'dimensions' => 'وێنەکە زۆر گەورەیە. نابێت لە 12 ملیۆن پیکسڵ زیاتر بێت.',
        ],
    ],

    'attributes' => [
        'phone' => 'ژمارەی مۆبایل',
        'email' => 'ئیمەیڵ',
        'login' => 'ناوی چوونەژوورەوە',
        'password' => 'وشەی نهێنی',
        'current_password' => 'وشەی نهێنیی ئێستا',
        'turnstile_token' => 'پشکنینی ڕۆبۆت',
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
