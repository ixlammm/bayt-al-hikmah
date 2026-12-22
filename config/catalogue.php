<?php

return [
    /*
     * The paper qualities a book can be listed with. These are content values
     * shown on the storefront, so they are kept as Arabic labels.
     */
    /*
     * Width in pixels of the tiny blurred cover preview returned as a data URL.
     */
    'cover_blur_width' => (int) env('CATALOGUE_COVER_BLUR_WIDTH', 16),

    'paper_qualities' => [
        'شاموا',
        'شاموا فاخر',
        'ورق أبيض',
        'ورق أصفر',
        'ورق مصقول',
        'ورق مقوى',
        'ورق مقوى مصور',
    ],

    /*
     * Names used on older book records that refer to an author stored under a
     * shorter display name. `authors:link-books` resolves them before it
     * falls back to plain text.
     */
    'author_aliases' => [
        'عبد الرحمن بن ناصر السعدي' => 'عبد الرحمن السعدي',
        'محمد بن إسماعيل البخاري' => 'البخاري',
        'عبد الغني بن عبد الواحد المقدسي' => 'عبد الغني المقدسي',
        'إبراهيم بن ضويان' => 'ابن ضويان',
        'عبد الله بن محمد بن آجروم' => 'ابن آجروم',
    ],
];
