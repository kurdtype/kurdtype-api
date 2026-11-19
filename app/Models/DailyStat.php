<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One day's visitor counts, copied from Redis every night.
 */
#[Fillable(['date', 'visitors', 'views'])]
class DailyStat extends Model
{
    /**
     * The date is the key.
     *
     * @var string
     */
    protected $primaryKey = 'date';

    /**
     * The key is a date, not a number.
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * The key is not auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'visitors' => 'integer',
            'views' => 'integer',
        ];
    }
}
