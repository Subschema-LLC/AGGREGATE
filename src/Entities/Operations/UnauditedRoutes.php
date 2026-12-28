<?php

declare(strict_types=1);

namespace App\Entities\Operations;

/**
 * Routes that accept a form or a post without being administrator actions, and
 * why the audit trail leaves each one out.
 */
final class UnauditedRoutes
{
    public const REASONS = [
        'api_receive' => 'Collection requests from websites.',
        'api_logs_receive' => 'Access-log batches pushed with a website\'s log key; each saved '
            .'batch is recorded as a processing task.',
        'api_mcp_activity_receive' => 'Activity sent by a website\'s MCP server with its own key; '
            .'each saved batch is recorded as a processing task.',
        'app_login' => 'Sign-ins are recorded from the security events, under sign_ins.',
        'app_logout' => 'Sign-outs are recorded from the security events, under sign_ins.',
        'app_login_code_request' => 'Asking for a sign-in code is recorded by SignInCodeRequests, '
            .'under sign_ins.',
        'app_login_code_verify' => 'Signing in with a code is recorded from the security events, '
            .'under sign_ins.',
        'app_bi_glossary_suggestions' => 'Returns suggested labels; changes nothing.',
        'app_tag_manager_preview' => 'Tests a tag from the editor without saving it; changes '
            .'nothing but the user\'s own session.',
        'app_home' => 'The home page accepts any method and changes nothing.',
        'mcp' => 'AI assistant requests; each tool call is recorded by McpUsageLog '
            .'under assistant.',
        'mcp_oauth_register' => 'An assistant registering itself before sign-in; an '
            .'administrator\'s approval is recorded under integrations.',
        'mcp_oauth_token' => 'An assistant exchanging an approved code or renewing its tokens.',
        'mcp_oauth_revoke' => 'An assistant revoking its own tokens.',
    ];
}
