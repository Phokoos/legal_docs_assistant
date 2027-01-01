<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Enums\DocumentStatus;
use App\Models\Document;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

class ExtractContractsTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'parties' => [['name' => 'Acme Inc.', 'role' => 'Supplier'], ['name' => 'Beta LLC', 'role' => null]],
        'agreement_date' => '2020-01-15',
        'expiration_date' => '2023-01-14',
        'term' => '3 years',
        'governing_law' => 'New York',
        'auto_renewal' => null,
    ];

    private string $dir;

    private ClientInterface $claude;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/contracts');
        File::deleteDirectory($this->dir);
        File::ensureDirectoryExists($this->dir);
        File::put($this->dir.'/a.txt', 'Contract between Acme Inc. and Beta LLC.');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_valid_answer_is_saved(): void
    {
        $this->fakeClaude(self::VALID);

        $this->artisan('contracts:extract', ['dir' => $this->dir])->assertSuccessful();

        $document = Document::sole();
        $this->assertSame(DocumentStatus::Done, $document->status);
        $this->assertEquals(self::VALID, $document->metadata);
        $this->assertNotNull($document->processed_at);
        $this->assertDatabaseCount('llm_calls', 1);
    }

    public function test_invalid_answer_is_retried_once_with_the_errors(): void
    {
        $this->fakeClaude([...self::VALID, 'agreement_date' => 'January 2020'], self::VALID);

        $this->artisan('contracts:extract', ['dir' => $this->dir])->assertSuccessful();

        $this->assertSame(DocumentStatus::Done, Document::sole()->status);
        $this->assertDatabaseCount('llm_calls', 2);
        $this->assertStringContainsString('agreement date', (string) $this->claude->requests[1]->getBody());
    }

    public function test_second_invalid_answer_marks_the_document_failed_and_logs(): void
    {
        Log::spy();
        $invalid = [...self::VALID, 'parties' => []];
        $this->fakeClaude($invalid, $invalid);

        $this->artisan('contracts:extract', ['dir' => $this->dir])->assertFailed();

        $document = Document::sole();
        $this->assertSame(DocumentStatus::Failed, $document->status);
        $this->assertNull($document->metadata);
        $this->assertStringContainsString('parties', $document->error);
        $this->assertDatabaseCount('llm_calls', 2);
        Log::shouldHaveReceived('error')->once();
    }

    public function test_second_run_skips_done_documents(): void
    {
        $this->fakeClaude(self::VALID);

        $this->artisan('contracts:extract', ['dir' => $this->dir])->assertSuccessful();
        $this->artisan('contracts:extract', ['dir' => $this->dir])->assertSuccessful();

        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseCount('llm_calls', 1);
    }

    /**
     * Replaces the SDK's HTTP transport, so no request leaves the test.
     *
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

                return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'id' => 'msg_test',
                    'type' => 'message',
                    'role' => 'assistant',
                    'model' => 'claude-haiku-5-5',
                    'content' => [['type' => 'text', 'text' => json_encode($answer)]],
                    'stop_reason' => 'end_turn',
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
