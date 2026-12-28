<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/**
 * Which AI app made a request, from a fixed list. Apps state their own name and
 * nothing verifies it, so a name is only ever matched to this list and is not
 * kept itself.
 */
final class AiApp
{
    public const OTHER = 'other';
    public const NOT_STATED = 'not_stated';

    /**
     * Code => what a stated name contains, in the order they are tried: an app
     * whose name contains another's comes first.
     *
     * @var array<string, list<string>>
     */
    private const APPS = [
        'cursor' => ['cursor'],
        'windsurf' => ['windsurf'],
        'claude_code' => ['claude-code', 'claude code', 'claude_code'],
        'claude' => ['claude'],
        'chatgpt' => ['chatgpt', 'openai'],
        'copilot' => ['copilot'],
        'vs_code' => ['visual studio code', 'vscode', 'vs_code', 'vs code'],
        'gemini' => ['gemini'],
        'perplexity' => ['perplexity'],
        'mistral' => ['mistral', 'le chat'],
    ];

    /** The code for a name as the app states it, or a code already on the list. */
    public static function fromStatedName(?string $name): string
    {
        $name = strtolower(trim($name ?? ''));
        if ($name === '' || $name === self::NOT_STATED) {
            return self::NOT_STATED;
        }
        foreach (self::APPS as $code => $parts) {
            foreach ($parts as $part) {
                if (str_contains($name, $part)) {
                    return $code;
                }
            }
        }

        return self::OTHER;
    }
}
