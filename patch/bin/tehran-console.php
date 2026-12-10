<?php
require_once dirname(__DIR__) . '/app/Patch/Tehran.php';
\App\Patch\Tehran::apply();
require __DIR__ . '/console.php';
\App\Patch\Tehran::apply();
\App\Patch\Tehran::database(\Illuminate\Database\Capsule\Manager::connection('default')->getPdo());
