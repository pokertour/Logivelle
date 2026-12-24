<?php

namespace App\Mcp;

use App\Alerts;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Applications extends Tool
{
    protected string $name = 'list_applications';

    protected string $description = 'List applications accessible to the signed-in user.';

    public function handle(Request $request): Response
    {
        return Response::json(Alerts::projects($request->user())->where('deleting', false)->orderBy('name')->get(['id', 'name'])->each(function ($row) {
            if (\App\Privacy::mcp($row->id) !== 'Original') {
                unset($row->name);
            }
        }));
    }
}
