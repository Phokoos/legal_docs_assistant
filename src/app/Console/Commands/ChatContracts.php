<?php

namespace App\Console\Commands;

use Anthropic\Messages\Message;
use Anthropic\Messages\TextBlock;
use Anthropic\Messages\ToolResultBlockParam;
use Anthropic\Messages\ToolUseBlock;
use App\Services\Chat\ContractChat;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

#[Signature('contracts:chat')]
#[Description('Talk to Claude about the contracts, seeing and approving every tool call')]
class ChatContracts extends Command
{
    private const PREVIEW_CHARS = 1500;

    public function handle(ContractChat $chat): int
    {
        $history = [];

        $this->line('Порожній рядок або exit: вихід. new: почати розмову заново.');

        while (true) {
            $question = trim($this->validUtf8((string) $this->ask('Ти')));

            if ($question === '' || $question === 'exit') {
                return self::SUCCESS;
            }

            if ($question === 'new') {
                $history = [];
                $this->info('Історію очищено.');

                continue;
            }

            $step = 0;

            try {
                $chat->ask(
                    $question,
                    $history,
                    approve: fn (ToolUseBlock $call): bool => $this->confirm("Дозволити виклик {$call->name}?", true),
                    trace: function (Message|ToolResultBlockParam $event) use (&$step, &$history): void {
                        $event instanceof Message
                            ? $this->showResponse($event, ++$step, count($history))
                            : $this->showResult($event);
                    },
                );
            } catch (Throwable $e) {
                // The failed turn is not kept, so the conversation stays valid.
                $this->error($e->getMessage());
            }
        }
    }

    /**
     * Backspace in a terminal without UTF-8 mode removes one byte of a Cyrillic letter.
     * The leftover byte is invalid and cannot be sent to the API, so it is dropped.
     */
    private function validUtf8(string $text): string
    {
        $previous = mb_substitute_character();
        mb_substitute_character('none');
        $clean = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        mb_substitute_character($previous);

        return $clean;
    }

    private function showResponse(Message $message, int $step, int $earlier): void
    {
        $this->newLine();
        $this->comment("── Крок {$step}: відповідь Claude (stop_reason: {$message->stopReason}, токени: {$message->usage->inputTokens} на вході, {$message->usage->outputTokens} на виході, повідомлень з минулих запитань: {$earlier})");

        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $this->line(OutputFormatter::escape($block->text));
            }

            if ($block instanceof ToolUseBlock) {
                $this->info("Claude просить виклик: {$block->name}");
                $this->line(OutputFormatter::escape($this->pretty((object) $block->input)));
            }
        }
    }

    private function showResult(ToolResultBlockParam $result): void
    {
        $content = (string) $result->content;
        $decoded = json_decode($content);
        $text = $decoded === null ? $content : $this->pretty($decoded);

        $this->comment('── tool_result, який піде назад до Claude'.($result->isError ? ' (помилка)' : ''));
        $this->line(OutputFormatter::escape(mb_substr($text, 0, self::PREVIEW_CHARS)));

        if (mb_strlen($text) > self::PREVIEW_CHARS) {
            $this->line('... (на екрані обрізано, Claude отримає повністю)');
        }
    }

    private function pretty(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
