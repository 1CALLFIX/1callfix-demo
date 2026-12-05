<?php

namespace Tests\Feature\Support;

use Illuminate\Support\Facades\Http;

/**
 * "Speak to fill" (2026-12-05): makes Claude's reading of the spoken words return these items, so a test can prove a
 * form fills from voice without a real API call.
 */
trait FakesVoiceReader
{
    /** @param  list<array<string, mixed>>  $items */
    protected function fakeVoice(array $items): void
    {
        config(['services.ai.anthropic.api_key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => json_encode(['items' => $items])]],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 300, 'output_tokens' => 60],
        ])]);
    }
}
