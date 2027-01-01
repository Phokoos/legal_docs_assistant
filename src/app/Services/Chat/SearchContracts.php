<?php

namespace App\Services\Chat;

use Anthropic\Messages\Tool;
use App\Enums\DocumentStatus;
use App\Models\Document;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SearchContracts implements ChatTool
{
    public function definition(): Tool
    {
        return Tool::with(
            name: 'search_contracts',
            description: 'Find contracts by party name and by the date their current term ends. All filters are optional. Contracts whose end date is unknown cannot be checked against a date range, so they come back separately in "unknown_expiration".',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'party' => ['type' => 'string', 'description' => 'Part of a party name, case-insensitive.'],
                    'expires_from' => ['type' => 'string', 'format' => 'date', 'description' => 'Earliest end date, YYYY-MM-DD, inclusive.'],
                    'expires_to' => ['type' => 'string', 'format' => 'date', 'description' => 'Latest end date, YYYY-MM-DD, inclusive.'],
                ],
                'additionalProperties' => false,
            ],
        );
    }

    public function run(array $input): array
    {
        $filters = Validator::make($input, [
            'party' => ['nullable', 'string'],
            'expires_from' => ['nullable', 'date_format:Y-m-d'],
            'expires_to' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();

        $party = $filters['party'] ?? null;
        $from = $filters['expires_from'] ?? null;
        $to = $filters['expires_to'] ?? null;

        // Filtered in PHP: the set is small, and JSON queries differ between Postgres and SQLite.
        $contracts = Document::query()
            ->where('status', DocumentStatus::Done)
            ->orderBy('id')
            ->get()
            ->filter(fn (Document $document): bool => $party === null || collect($document->metadata['parties'] ?? [])
                ->contains(fn (array $p): bool => Str::contains($p['name'], $party, ignoreCase: true)))
            ->map(fn (Document $document): array => [
                'contract_id' => $document->id,
                'file' => $document->original_name,
                'parties' => array_column($document->metadata['parties'] ?? [], 'name'),
                'agreement_date' => $document->metadata['agreement_date'] ?? null,
                'expiration_date' => $document->metadata['expiration_date'] ?? null,
                'term' => $document->metadata['term'] ?? null,
                'auto_renewal' => $document->metadata['auto_renewal'] ?? null,
            ]);

        if ($from === null && $to === null) {
            return ['contracts' => $contracts->values()->all()];
        }

        [$unknown, $dated] = $contracts->partition(fn (array $c): bool => $c['expiration_date'] === null);

        return [
            'contracts' => $dated
                ->filter(fn (array $c): bool => ($from === null || $c['expiration_date'] >= $from)
                    && ($to === null || $c['expiration_date'] <= $to))
                ->values()->all(),
            'unknown_expiration' => $unknown->values()->all(),
        ];
    }
}
