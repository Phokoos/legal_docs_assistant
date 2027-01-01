<?php

namespace App\Services;

/**
 * JSON schema sent to Claude and the Laravel rules that re-check its answer.
 */
class ContractSchema
{
    /**
     * @return array<string, mixed>
     */
    public static function jsonSchema(): array
    {
        $nullableString = static fn (string $description): array => [
            'type' => ['string', 'null'],
            'description' => $description,
        ];

        return self::object([
            'parties' => [
                'type' => 'array',
                'description' => 'Every party that enters into the contract.',
                'items' => self::object([
                    'name' => ['type' => 'string', 'description' => 'Full legal name as written in the contract.'],
                    'role' => $nullableString('Role defined in the contract, e.g. Supplier or Licensee.'),
                ]),
            ],
            'agreement_date' => [
                'type' => ['string', 'null'],
                'format' => 'date',
                'description' => 'Date of the contract (YYYY-MM-DD). Null if it is blank or not stated.',
            ],
            'expiration_date' => [
                'type' => ['string', 'null'],
                'format' => 'date',
                'description' => 'Last day of the initial term (YYYY-MM-DD), ignoring renewals. Fill it only if the contract states it or it follows from dates the contract states. Null if it depends on an unstated date or an event, or the contract has no fixed end.',
            ],
            'term' => $nullableString('Duration of the contract, briefly, as the contract words it.'),
            'governing_law' => $nullableString('Jurisdiction whose law governs the contract.'),
            'auto_renewal' => [
                'type' => ['boolean', 'null'],
                'description' => 'True if the contract renews automatically, false if it does not or needs a new agreement, null if it says nothing about renewal.',
            ],
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'parties' => ['required', 'array', 'min:1'],
            'parties.*' => ['required', 'array:name,role'],
            'parties.*.name' => ['required', 'string', 'max:255'],
            'parties.*.role' => ['present', 'nullable', 'string', 'max:255'],
            'agreement_date' => ['present', 'nullable', 'date_format:Y-m-d'],
            'expiration_date' => ['present', 'nullable', 'date_format:Y-m-d'],
            'term' => ['present', 'nullable', 'string', 'max:1000'],
            'governing_law' => ['present', 'nullable', 'string', 'max:255'],
            'auto_renewal' => ['present', 'nullable', 'boolean:strict'],
        ];
    }

    /**
     * Every property is required: a missing value is expressed as null.
     *
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
