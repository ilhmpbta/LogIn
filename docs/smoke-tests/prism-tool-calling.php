<?php

/**
 * Manual smoke test for Prism tool calling against the configured gateway.
 *
 * DO NOT run in CI. This makes a live request and consumes provider quota.
 * Run from the repository root:
 *
 *   php docs/smoke-tests/prism-tool-calling.php
 *
 * This checks that the configured model receives tool definitions and returns
 * a tool call. Automated Prism::fake() tests cover the ReAct loop without
 * calling the provider.
 */

use Illuminate\Contracts\Console\Kernel;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Tool;

require __DIR__.'/../../vendor/autoload.php';
$app = require_once __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$model = config('prism.providers.openai.model');
$url = config('prism.providers.openai.url');

if (! is_string($model) || $model === '') {
    fwrite(STDERR, "FAIL - prism.providers.openai.model is not configured.\n");
    exit(1);
}

$calc = (new Tool)
    ->as('calc')
    ->for('Evaluate a math expression. You MUST use this tool for any calculation.')
    ->withStringParameter('expr', 'Math expression to evaluate, e.g. 2 + 2')
    ->using(function (string $expr): string {
        if (preg_match('/^(\d+)\s*\*\s*(\d+)$/', $expr, $matches)) {
            return (string) ((int) $matches[1] * (int) $matches[2]);
        }

        if (preg_match('/^(\d+)\s*\+\s*(\d+)$/', $expr, $matches)) {
            return (string) ((int) $matches[1] + (int) $matches[2]);
        }

        return '0';
    });

echo "=== Sending tool-calling smoke request ===\n";
echo "URL: {$url}\n";
echo "Model: {$model}\n\n";

try {
    $response = Prism::text()
        ->using(Provider::OpenAI, $model)
        ->withPrompt('You MUST call the calc tool to compute 123 * 456. Do not answer directly. Call the tool first.')
        ->withTools([$calc])
        ->withMaxSteps(1)
        ->asText();
} catch (Throwable $exception) {
    fwrite(STDERR, "FAIL - gateway request failed: {$exception->getMessage()}\n");
    exit(1);
}

echo "=== Text response ===\n";
echo ($response->text !== '' ? $response->text : '(empty)')."\n\n";

$toolCalls = $response->toolCalls ?? [];
echo '=== Tool calls count: '.count($toolCalls)." ===\n";
foreach ($toolCalls as $call) {
    echo "  tool: {$call->name}\n";
    echo '  args: '.json_encode($call->arguments)."\n";
}

echo "\n=== Finish reason ===\n";
echo $response->finishReason->value."\n";

echo "\n=== Verdict ===\n";
if (count($toolCalls) > 0) {
    echo "PASS - Prism invoked a tool through the configured gateway.\n";
    exit(0);
}

fwrite(STDERR, "FAIL - No tool calls. The model answered directly or the gateway did not forward the tools.\n");
exit(1);
