<?php

namespace App\Services\Ai;

use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response as McpResponse;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool as McpTool;

/**
 * Runs a writing tool with confirmed arguments as if an MCP client had called it,
 * so the tool checks role, project access, plan limits and input itself. The
 * request of a calling tool (submit-change-form) is put back afterwards.
 */
class McpToolRunner
{
    /**
     * @param  array<string, mixed>  $arguments
     */
    public function run(McpTool $tool, array $arguments): McpResponse|ResponseFactory
    {
        $container = app();
        $outer = $container->bound(McpRequest::class) ? $container->make(McpRequest::class) : null;
        $container->instance(McpRequest::class, new McpRequest($arguments));

        try {
            return $container->call([$tool, 'handle']);
        } finally {
            if ($outer instanceof McpRequest) {
                $container->instance(McpRequest::class, $outer);
            } else {
                $container->forgetInstance(McpRequest::class);
            }
        }
    }
}
