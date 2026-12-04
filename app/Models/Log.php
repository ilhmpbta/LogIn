<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Log extends Model
{
    protected $primaryKey = 'id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'timestamp',
        'source_server',
        'log_type',
        'severity',
        'source_ip',
        'destination_port',
        'event_type',
        'raw_message',
        'metadata',
    ];

    protected $casts = [
        'destination_port' => 'integer',
        'metadata' => 'array',
    ];
}
