<?php

namespace App\Services\Chat;

use Anthropic\Messages\Tool;

interface ChatTool
{
    public function definition(): Tool;

    /**
     * @param  array<string, mixed>  $input  Arguments chosen by the model, not trusted.
     * @return array<string, mixed>
     */
    public function run(array $input): array;
}
