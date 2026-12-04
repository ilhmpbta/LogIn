<?php

namespace App\DataObjects;

/**
 * @property-read string $id
 * @property-read string $timestamp
 * @property-read string $source_server
 * @property-read string $log_type
 * @property-read string $severity
 * @property-read string $source_ip
 * @property-read int $destination_port
 * @property-read string $event_type
 * @property-read string $raw_message
 * @property-read array<string, mixed> $metadata
 */
readonly class NormalizedLogDTO
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $id,
        public string $timestamp,
        public string $source_server,
        public string $log_type,
        public string $severity,
        public string $source_ip,
        public int $destination_port,
        public string $event_type,
        public string $raw_message,
        /** @var array<string, mixed> */
        public array $metadata = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'timestamp' => $this->timestamp,
            'source_server' => $this->source_server,
            'log_type' => $this->log_type,
            'severity' => $this->severity,
            'source_ip' => $this->source_ip,
            'destination_port' => $this->destination_port,
            'event_type' => $this->event_type,
            'raw_message' => $this->raw_message,
            'metadata' => $this->metadata,
        ];
    }
}
