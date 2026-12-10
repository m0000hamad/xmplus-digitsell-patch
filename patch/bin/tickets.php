<?php
require __DIR__ . '/tehran-console.php';
(new \App\Jobs\TicketJob)->dispatch();
