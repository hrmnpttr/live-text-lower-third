<?php

use App\Http\Middleware\RequireMcpToken;
use App\Mcp\Servers\LiturgiaServer;
use Laravel\Mcp\Facades\Mcp;

// Agen di komputer lain (LAN): POST http://IP-SERVER:8000/mcp/liturgia
// dengan header "Authorization: Bearer <LITURGIA_MCP_TOKEN>".
Mcp::web('/mcp/liturgia', LiturgiaServer::class)
    ->middleware(RequireMcpToken::class);

// Agen di komputer yang sama: php artisan mcp:start liturgia (stdio, tanpa token)
Mcp::local('liturgia', LiturgiaServer::class);
