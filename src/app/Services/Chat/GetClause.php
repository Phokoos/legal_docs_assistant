<?php

namespace App\Services\Chat;

use Anthropic\Messages\Tool;
use App\Enums\ClauseType;
use App\Models\Document;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class GetClause implements ChatTool
{
    private const MAX_CHARS = 8000;

    public function definition(): Tool
    {
        return Tool::with(
            name: 'get_clause',
            description: 'Get the paragraphs of one contract that deal with a clause type. Matching is by keywords, so the result may include unrelated paragraphs or miss some. Take contract_id from search_contracts.',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'contract_id' => ['type' => 'integer'],
                    'clause_type' => ['type' => 'string', 'enum' => array_column(ClauseType::cases(), 'value')],
                ],
                'required' => ['contract_id', 'clause_type'],
                'additionalProperties' => false,
            ],
        );
    }

    public function run(array $input): array
    {
        $data = Validator::make($input, [
            'contract_id' => ['required', 'integer', 'exists:documents,id'],
            'clause_type' => ['required', Rule::enum(ClauseType::class)],
        ])->validate();

        $document = Document::findOrFail($data['contract_id']);
        $pattern = ClauseType::from($data['clause_type'])->pattern();
        $path = str_starts_with($document->path, '/') ? $document->path : base_path($document->path);

        $matches = collect(preg_split('/\R\s*\R/', File::get($path)))
            ->map(fn (string $paragraph): string => trim($paragraph))
            ->filter(fn (string $paragraph): bool => preg_match($pattern, $paragraph) === 1);

        // Paragraphs that name the clause in their opening words go first, so the limit cuts passing mentions.
        [$headed, $other] = $matches->partition(fn (string $p): bool => preg_match($pattern, mb_substr($p, 0, 80)) === 1);

        $text = $headed->concat($other)->implode("\n\n");

        return [
            'contract_id' => $document->id,
            'clause_type' => $data['clause_type'],
            'text' => mb_substr($text, 0, self::MAX_CHARS),
            'truncated' => mb_strlen($text) > self::MAX_CHARS,
        ];
    }
}
