<?php

namespace App\Services\LogIngestion;

use App\DataObjects\NormalizedLogDTO;

interface LogParserInterface
{
    public function sourceType(): string;

    public function parse(string $rawLine): NormalizedLogDTO;
}
