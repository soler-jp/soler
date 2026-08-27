<?php

use App\Http\Middleware\AuthenticateMcpToken;
use App\Mcp\Servers\SolerServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/soler', SolerServer::class)
    ->middleware(AuthenticateMcpToken::class)
    ->name('mcp.soler');
