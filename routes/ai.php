<?php

use App\Http\Controllers\McpClients;
use App\Http\Middleware\McpAccess;
use App\Mcp\LogServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Mcp::oauthRoutes(registration: false);
Route::post('oauth/register', [McpClients::class, 'registration'])
    ->middleware('throttle:10,1,mcp-registration')->name('mcp.oauth.register');

Mcp::web('/mcp', LogServer::class)
    ->middleware(['throttle:60,1,mcp', McpAccess::class]);
