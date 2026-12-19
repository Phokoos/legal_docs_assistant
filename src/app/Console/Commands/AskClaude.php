<?php

namespace App\Console\Commands;

use Anthropic\Client;
use Anthropic\Messages\Model;
use App\Models\LlmCall;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('claude:ask')]
#[Description('Command description')]
class AskClaude extends Command
{
    /**
     * Execute the console command.
     */
    private const MODEL = Model::CLAUDE_HAIKU_5_5;

    public function handle(): void
    {
        $client = new Client();
        $start = microtime(true);

        $message = $client->messages->create(
            maxTokens: 1024,
            messages: [['role' => 'user', 'content' => 'Здоров, я вивчаю тебе через SDK в API']],
            model: self::MODEL
        );
        $ms = (int)round((microtime(true) - $start) * 1000);

        $textBlock = array_find($message->content, static fn($block): bool => $block->type === 'text');
        $this->info($textBlock->text);
        LlmCall::record(self::MODEL->value, $message->usage, $ms);
    }
}
