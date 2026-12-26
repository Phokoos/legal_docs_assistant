<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    protected $fillable = [
        'original_name',
        'path',
        'size',
        'hash',
        'status',
        'metadata',
        'error',
        'processed_at',
    ];

    protected $attributes = [
        'status' => DocumentStatus::Pending->value,
    ];

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'metadata' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
