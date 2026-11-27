<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = app('blade.compiler');
foreach (['library', 'category', 'foo'] as $v) {
    $s = "@extends(\"x\")\n\n@php(\$editing = \$".$v."->exists)\n\nok";
    echo $v.': '.$c->compileString($s)."\n---\n";
}
