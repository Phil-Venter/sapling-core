<?php

require __DIR__ . '/../../../vendor/autoload.php';

$request = Sapling\Http\Request::fromGlobals($_GET['trusted'] ?? []);

echo "{$request->method} from {$request->ip}";
