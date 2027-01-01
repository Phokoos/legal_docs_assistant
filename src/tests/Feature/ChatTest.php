<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Enums\DocumentStatus;
use App\Models\Document;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private ClientInterface $claude;

    public function test_search_result_is_sent_back_and_the_answer_returned(): void
    {
        $this->contract('Acme Inc.', '2027-03-01');
        $this->contract('Acme Inc.', '2028-01-01');
        $this->contract('Acme Inc.', null);
        $this->contract('Other LLC', '2027-03-01');
        $this->fakeClaude(
            $this->toolUse('search_contracts', ['party' => 'acme', 'expires_from' => '2027-01-01', 'expires_to' => '2027-12-31']),
            $this->text('One contract.'),
        );

        $this->postJson('/chat', ['message' => 'Which Acme contracts end in 2027?'])
            ->assertOk()
            ->assertJsonPath('answer', 'One contract.')
            ->assertJsonPath('tool_calls.0.name', 'search_contracts');

        $result = $this->toolResult(1);
        $found = json_decode($result['content'], true);
        $this->assertSame(['2027-03-01'], array_column($found['contracts'], 'expiration_date'));
        $this->assertCount(1, $found['unknown_expiration']);
        $this->assertDatabaseCount('llm_calls', 2);
    }

    public function test_get_clause_returns_only_matching_paragraphs(): void
    {
        $path = storage_path('framework/testing/clause.txt');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "1. FEES. Pay monthly.\n\n2. TERMINATION. Either party may terminate.");
        $document = $this->contract('Acme Inc.', null, $path);
        $this->fakeClaude(
            $this->toolUse('get_clause', ['contract_id' => $document->id, 'clause_type' => 'termination']),
            $this->text('Done.'),
        );

        $this->postJson('/chat', ['message' => 'How can it be terminated?'])->assertOk();

        $text = json_decode($this->toolResult(1)['content'], true)['text'];
        $this->assertSame('2. TERMINATION. Either party may terminate.', $text);
        File::delete($path);
    }

    public function test_invalid_arguments_go_back_to_the_model_as_an_error(): void
    {
        $this->fakeClaude($this->toolUse('get_clause', ['contract_id' => 999, 'clause_type' => 'termination']), $this->text('Not found.'));

        $this->postJson('/chat', ['message' => 'Show contract 999'])->assertOk();

        $this->assertTrue($this->toolResult(1)['is_error']);
    }

    public function test_loop_stops_after_five_steps(): void
    {
        $this->fakeClaude(...array_fill(0, 5, $this->toolUse('search_contracts', [])));

        $this->postJson('/chat', ['message' => 'Loop'])->assertStatus(502);

        $this->assertCount(5, $this->claude->requests);
    }

    public function test_console_chat_asks_permission_and_keeps_history(): void
    {
        $this->fakeClaude(
            $this->toolUse('search_contracts', []),
            $this->text('Not allowed.'),
            $this->text('Second.'),
        );

        $this->artisan('contracts:chat')
            ->expectsQuestion('Ти', 'First question')
            ->expectsConfirmation('Дозволити виклик search_contracts?', 'no')
            ->expectsQuestion('Ти', 'Second question')
            ->expectsQuestion('Ти', 'exit')
            ->assertSuccessful();

        $this->assertTrue($this->toolResult(1)['is_error']);

        $body = (string) $this->claude->requests[2]->getBody();
        $this->assertStringContainsString('"input":{}', $body);
        $this->assertCount(5, json_decode($body, true)['messages']);
    }

    public function test_console_chat_drops_half_erased_letters(): void
    {
        $this->fakeClaude($this->text('Ok.'));

        $this->artisan('contracts:chat')
            ->expectsQuestion('Ти', "Договір\xD0 один")
            ->expectsQuestion('Ти', 'exit')
            ->assertSuccessful();

        $messages = json_decode((string) $this->claude->requests[0]->getBody(), true)['messages'];
        $this->assertSame('Договір один', $messages[0]['content']);
    }

    public function test_message_is_required(): void
    {
        $this->postJson('/chat', [])->assertJsonValidationErrors('message');
    }

    private function contract(string $party, ?string $expires, string $path = 'unused.txt'): Document
    {
        return Document::factory()->create([
            'path' => $path,
            'status' => DocumentStatus::Done,
            'metadata' => ['parties' => [['name' => $party, 'role' => null]], 'expiration_date' => $expires],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function toolResult(int $request): array
    {
        $messages = json_decode((string) $this->claude->requests[$request]->getBody(), true)['messages'];

        return end($messages)['content'][0];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function toolUse(string $name, array $input): array
    {
        return ['stop_reason' => 'tool_use', 'content' => [['type' => 'tool_use', 'id' => 'toolu_test', 'name' => $name, 'input' => (object) $input]]];
    }

    /**
     * @return array<string, mixed>
     */
    private function text(string $text): array
    {
        return ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => $text]]];
    }

    /**
     * @param  array<string, mixed>  ...$answers
     */
    private function fakeClaude(array ...$answers): void
    {
        $this->claude = new class($answers) implements ClientInterface
        {
            /** @var list<RequestInterface> */
            public array $requests = [];

            public function __construct(private array $answers) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;
                $answer = array_shift($this->answers) ?? throw new \LogicException('Unexpected request to Claude.');

                return new Response(200, ['Content-Type' => 'application/json'], json_encode($answer + [
                    'id' => 'msg_test',
                    'type' => 'message',
                    'role' => 'assistant',
                    'model' => 'claude-haiku-5-5',
                    'stop_sequence' => null,
                    'usage' => ['input_tokens' => 100, 'output_tokens' => 50],
                ]));
            }
        };

        $this->app->instance(Client::class, new Client(
            apiKey: 'test-key',
            requestOptions: ['transporter' => $this->claude, 'maxRetries' => 0],
        ));
    }
}
