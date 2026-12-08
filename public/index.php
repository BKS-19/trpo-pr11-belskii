<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Request;

$root = dirname(__DIR__);
require $root . '/src/bootstrap.php';

(new Application($root))->run(Request::fromGlobals());
