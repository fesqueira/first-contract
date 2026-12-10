<?php

namespace App\Services\Mapping;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;

/**
 * Calls the OpenAI chat completions API and returns its answer as JSON that follows a schema
 * (structured outputs). The key and model come from config/services.php (OPENAI_API_KEY, OPENAI_MODEL).
 */
final class OpenAiClient
{
    public function __construct(
        private readonly Http $http,
        private readonly ?string $key,
        public readonly string $model = 'gpt-4o-mini',
        private readonly string $baseUrl = 'https://api.openai.com/v1',
        private readonly int $timeout = 30,
    ) {}

    public function configured(): bool
    {
        return $this->key !== null && trim($this->key) !== '';
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function json(array $messages, string $schemaName, array $schema): array
    {
        if (! $this->configured()) {
            throw new AiUnavailable('No AI key is set.');
        }

        try {
            $response = $this->http->withToken($this->key)
                ->acceptJson()
                ->timeout($this->timeout)
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                    'model' => $this->model,
                    'temperature' => 0,
                    'messages' => $messages,
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => $schemaName, 'strict' => true, 'schema' => $schema],
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new AiUnavailable('The AI could not be reached.', previous: $e);
        }

        if ($response->failed()) {
            throw new AiUnavailable('The AI answered with an error (HTTP '.$response->status().').');
        }

        $message = $response->json('choices.0.message');
        if (! empty($message['refusal'])) {
            throw new AiUnavailable('The AI declined to answer.');
        }
        $data = json_decode((string) ($message['content'] ?? ''), true);
        if (! is_array($data)) {
            throw new AiUnavailable('The AI answer could not be read.');
        }

        return $data;
    }
}
