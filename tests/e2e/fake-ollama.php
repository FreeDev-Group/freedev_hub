<?php

// Fake Ollama API for the browser tests (tests/e2e/serve.sh): deterministic streamed answers,
// so CI never needs a real model. Prompts containing "slow" stream long enough to be stopped.

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
header('Content-Type: application/json');

if ($path === '/api/version') {
    echo json_encode(['version' => 'e2e']);

    return;
}

if ($path === '/api/tags') {
    echo json_encode(['models' => [['name' => 'qwen3:1.7b']]]);

    return;
}

if ($path !== '/api/chat') {
    http_response_code(404);
    echo json_encode(['error' => 'not found']);

    return;
}

$request = json_decode((string) file_get_contents('php://input'), true);
$messages = $request['messages'] ?? [];
$prompt = (string) (end($messages)['content'] ?? '');
$slow = str_contains(strtolower($prompt), 'slow');

$chunks = $slow
    ? array_fill(0, 60, 'word ')
    : ['Here is ', 'an **example** ', "of a closure:\n\n", "```php\n", '$add = fn ($a) => $a + 1;', "\necho \$add(1);\n```\n\n", "<script>window.__xss = 1</script>\n\n", 'Done.'];

header('Content-Type: application/x-ndjson');
while (ob_get_level() > 0) {
    ob_end_flush();
}

foreach ($chunks as $chunk) {
    echo json_encode(['model' => $request['model'] ?? 'qwen3:1.7b', 'message' => ['role' => 'assistant', 'content' => $chunk], 'done' => false])."\n";
    flush();
    usleep($slow ? 500_000 : 350_000);

    if (connection_aborted()) {
        return;
    }
}

echo json_encode([
    'model' => $request['model'] ?? 'qwen3:1.7b', 'message' => ['role' => 'assistant', 'content' => ''], 'done' => true, 'done_reason' => 'stop',
    'total_duration' => 2_800_000_000, 'prompt_eval_count' => 60, 'eval_count' => count($chunks),
])."\n";
