<?php

namespace App\Services;

use Anthropic\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * One place that talks to the AI provider: Google Gemini by default, Anthropic Claude with
 * AI_PROVIDER=anthropic (config/services.php). Every caller asks for a JSON object that
 * matches a schema, and gets null back when the AI is off (no key), the request fails or the
 * model declines; callers then fall back to what the panel did before.
 *
 * Callers must only send what the job needs: never client names, phones or addresses.
 */
class AiClient
{
    /** Claude models that accept the server-side refusal fallback ("default" routing). */
    private const CLAUDE_FALLBACK_MODELS = ['claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-fable-5-2', 'claude-fable-5-1'];

    private ?Client $claude = null;

    /** "gemini" (default) or "anthropic", from AI_PROVIDER. */
    public function provider(): string
    {
        return config('services.ai.provider') === 'anthropic' ? 'anthropic' : 'gemini';
    }

    public function enabled(): bool
    {
        $key = $this->provider() === 'anthropic' ? config('services.anthropic.api_key') : config('services.gemini.api_key');

        return trim((string) $key) !== '';
    }

    /**
     * One structured-output request. $depth "quick" for short sorting / writing jobs,
     * "think" for questions about numbers that need a little reasoning.
     *
     * @param array<int, array{type: string, data: string}> $files recordings to listen to (Gemini only, see canHear())
     */
    public function ask(string $system, string $prompt, array $schema, string $purpose, string $depth = 'quick', array $files = []): ?array
    {
        if (!$this->enabled() || ($files && !$this->canHear())) {
            return null;
        }

        return $this->provider() === 'anthropic'
            ? $this->askClaude($system, $prompt, $schema, $purpose, $depth)
            : $this->askGemini($system, $prompt, $schema, $purpose, $depth, $files);
    }

    /** Recordings: only Gemini takes audio here. */
    public function canHear(): bool
    {
        return $this->enabled() && $this->provider() === 'gemini';
    }

    /** Google Gemini, generateContent REST call with a JSON schema for the answer. */
    private function askGemini(string $system, string $prompt, array $schema, string $purpose, string $depth, array $files = []): ?array
    {
        $parts = array_map(fn ($f) => ['inlineData' => ['mimeType' => $f['type'], 'data' => base64_encode($f['data'])]], $files);
        $parts[] = ['text' => $prompt];
        $model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');

        try {
            $response = Http::timeout((int) config('services.gemini.timeout', 25) * ($files ? 2 : 1))
                ->withHeaders(['x-goog-api-key' => (string) config('services.gemini.api_key')])
                ->post('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents'          => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig'  => [
                        'responseMimeType'   => 'application/json',
                        'responseJsonSchema' => $schema,
                        // near-off thinking keeps short jobs fast and cheap; questions about numbers get a little more
                        'thinkingConfig'     => ['thinkingLevel' => $depth === 'think' ? 'low' : 'minimal'],
                    ],
                ]);

            if (!$response->successful()) {
                Log::warning("AI {$purpose} failed: Gemini HTTP {$response->status()}: " . Str::limit($response->body(), 300));

                return null;
            }

            $candidate = $response->json('candidates.0') ?? [];
            $text = '';
            foreach ((array) data_get($candidate, 'content.parts', []) as $part) {
                if (empty($part['thought']) && isset($part['text'])) {
                    $text .= $part['text'];
                }
            }
            if ($text === '') {
                Log::info("AI {$purpose}: Gemini gave no answer (" . (data_get($candidate, 'finishReason') ?? $response->json('promptFeedback.blockReason') ?? 'unknown') . ').');

                return null;
            }

            Log::info("AI {$purpose}", [
                'model'  => $model,
                'input'  => $response->json('usageMetadata.promptTokenCount'),
                'output' => $response->json('usageMetadata.candidatesTokenCount'),
            ]);

            $data = json_decode($text, true);

            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            Log::warning("AI {$purpose} failed: " . get_class($e) . ': ' . Str::limit($e->getMessage(), 300));

            return null;
        }
    }

    /** Anthropic Claude (AI_PROVIDER=anthropic). */
    private function askClaude(string $system, string $prompt, array $schema, string $purpose, string $depth): ?array
    {
        $model = (string) config('services.anthropic.model', 'claude-opus-5-5');

        try {
            $args = [
                'model'        => $model,
                'maxTokens'    => 8000,
                'system'       => $system,
                'messages'     => [['role' => 'user', 'content' => $prompt]],
                'outputConfig' => ['effort' => $depth === 'think' ? 'medium' : 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            ];

            if (in_array($model, self::CLAUDE_FALLBACK_MODELS, true)) {
                // if the model declines, the API re-runs the request on a suitable model in the same call
                $message = $this->claude()->beta->messages->create(
                    ...$args,
                    betas: ['server-side-fallback-2026-07-01'],
                    fallbacks: 'default',
                );
            } else {
                $message = $this->claude()->messages->create(...$args);
            }

            if ($message->stopReason === 'refusal') {
                Log::info("AI {$purpose}: the model declined.");

                return null;
            }

            $text = '';
            foreach ($message->content as $block) {
                if ($block->type === 'text') {
                    $text .= $block->text;
                }
            }

            Log::info("AI {$purpose}", [
                'model'  => $message->model ?? $model,
                'input'  => $message->usage->inputTokens ?? null,
                'output' => $message->usage->outputTokens ?? null,
            ]);

            $data = json_decode($text, true);

            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            Log::warning("AI {$purpose} failed: " . get_class($e) . ': ' . Str::limit($e->getMessage(), 300));

            return null;
        }
    }

    private function claude(): Client
    {
        return $this->claude ??= new Client(
            apiKey: (string) config('services.anthropic.api_key'),
            requestOptions: ['timeout' => (float) config('services.anthropic.timeout', 25), 'maxRetries' => 1],
        );
    }

    /** Ya-phala is always plain য after the virama; models sometimes write য় there (প্য়াচ -> প্যাচ). */
    public static function fixBangla(string $text): string
    {
        return str_replace(["\u{09CD}\u{09DF}", "\u{09CD}\u{09AF}\u{09BC}"], "\u{09CD}\u{09AF}", $text);
    }
}
