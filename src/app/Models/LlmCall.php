<?php

namespace App\Models;

use Anthropic\Messages\Usage;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * @method static create(array $array)
 */
class LlmCall extends Model
{
    protected $fillable = [
        'model',
        'input_tokens',
        'output_tokens',
        'duration_ms',
        'cost_usd'
    ];


    /**
     * @param string $model
     * @param Usage $usage
     * @param int $durationMs
     * @return self
     */
    public static function record(string $model, Usage $usage, int $durationMs): self
    {
        $price = config('llm.prices')[$model] ?? null;

        if ($price === null) {
            throw new RuntimeException("Немає тарифу для моделі {$model} у config/llm.php");
        }

        $cost = ($usage->inputTokens * $price['input']
                + $usage->outputTokens * $price['output']) / 1_000_000;

        return self::create([
            'model' => $model,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'duration_ms' => $durationMs,
            'cost_usd' => round($cost, 6),
        ]);
    }
}
