<?php

namespace App\Console\Commands;

use Anthropic\Client;
use Anthropic\Messages\Model;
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
    public function handle()
    {
        $client = new Client();

        $message = $client->messages->create(
            maxTokens: 1024,
            messages: [['role' => 'user', 'content' => 'Здоров, я вивчаю тебе через SDK в API']],
            model: Model::CLAUDE_HAIKU_5_5
        );

        $textBlock = array_find($message->content, static fn($block): bool => $block->type === 'text');
        $this->info($textBlock->text);
        var_dump($message->usage);
    }
}
