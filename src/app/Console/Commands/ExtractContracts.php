<?php

namespace App\Console\Commands;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Services\ContractExtractor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

#[Signature('contracts:extract {dir=storage/app/private/cuad : Folder with .txt contracts} {--fresh : Extract again even if already done}')]
#[Description('Extract contract metadata with Claude and save it to the documents table')]
class ExtractContracts extends Command
{
    public function handle(ContractExtractor $extractor): int
    {
        $argument = $this->argument('dir');
        $dir = str_starts_with($argument, '/') ? $argument : base_path($argument);
        $files = File::isDirectory($dir) ? File::glob($dir.'/*.txt') : [];

        if ($files === []) {
            $this->error("No .txt files in {$dir}");

            return self::FAILURE;
        }

        $rows = [];
        $failed = 0;

        foreach ($files as $file) {
            $document = Document::firstOrCreate(
                ['hash' => hash_file('sha256', $file)],
                [
                    'original_name' => basename($file),
                    'path' => Str::after($file, base_path().'/'),
                    'size' => File::size($file),
                ],
            );

            if ($document->status === DocumentStatus::Done && ! $this->option('fresh')) {
                $rows[] = [basename($file), 'skipped (already done)'];

                continue;
            }

            $this->line('Processing '.basename($file).'...');
            $document->update(['status' => DocumentStatus::Processing, 'error' => null]);

            try {
                $document->update([
                    'status' => DocumentStatus::Done,
                    'metadata' => $extractor->extract(File::get($file)),
                    'processed_at' => now(),
                ]);
                $rows[] = [basename($file), 'done'];
            } catch (Throwable $e) {
                $failed++;
                $document->update([
                    'status' => DocumentStatus::Failed,
                    'error' => $e->getMessage(),
                    'processed_at' => now(),
                ]);
                Log::error('Contract extraction failed', [
                    'document_id' => $document->id,
                    'file' => $document->path,
                    'exception' => $e,
                ]);
                $rows[] = [basename($file), 'failed'];
            }
        }

        $this->table(['File', 'Result'], $rows);

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
