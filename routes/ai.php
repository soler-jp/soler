<?php

use App\Mcp\Servers\SolerServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/soler', SolerServer::class)
    ->name('mcp.soler');
