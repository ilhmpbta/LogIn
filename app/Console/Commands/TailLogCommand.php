<?php

namespace App\Console\Commands;

use App\DataObjects\NormalizedLogDTO;
use App\Jobs\ProcessIngestedLogJob;
use App\Services\LogIngestion\LogParserManager;
use Illuminate\Console\Command;

class TailLogCommand extends Command
{
    protected $signature = 'tail:log
        {path : Absolute path to the log file to tail}
        {--source-type=system_log : Source type key used by the parser manager}
        {--source-server=localhost : Source server name to attach to parsed logs}';

    protected $description = 'Tail a log file and dispatch each line as an ingested log job';

    public function handle(LogParserManager $parserManager): int
    {
        $path = $this->argument('path');

        if (! is_file($path) || ! is_readable($path)) {
            $this->components->error("Log file not found or not readable: {$path}");

            return self::FAILURE;
        }

        $this->components->info("Tailing {$path} (source-type={$this->option('source-type')}, source-server={$this->option('source-server')})");
        $this->components->warn('Press Ctrl+C to stop.');

        $file = new \SplFileObject($path, 'r');
        $file->setFlags(\SplFileObject::READ_AHEAD | \SplFileObject::SKIP_EMPTY | \SplFileObject::DROP_NEW_LINE);

        // Start at the end of the file so we only tail newly appended lines.
        $file->seek($file->getSize());

        while ((bool) config('log_ingestion.tail_running', true)) {
            if ($file->eof()) {
                usleep(2_000_000);

                continue;
            }

            $line = $file->fgets();

            $dto = $parserManager->parse(
                $this->option('source-type'),
                $line,
            );

            // Attach source server context via metadata.
            $dto = new NormalizedLogDTO(
                id: $dto->id,
                timestamp: $dto->timestamp,
                source_server: $this->option('source-server'),
                log_type: $dto->log_type,
                severity: $dto->severity,
                source_ip: $dto->source_ip,
                destination_port: $dto->destination_port,
                event_type: $dto->event_type,
                raw_message: $dto->raw_message,
                metadata: array_merge($dto->metadata, ['source_server_override' => $this->option('source-server')]),
            );

            ProcessIngestedLogJob::dispatch($dto)->onQueue('ingestion');

            $this->line("Dispatched: [{$dto->log_type}] {$dto->event_type} from {$dto->source_ip}");
        }

        return self::SUCCESS;
    }
}
