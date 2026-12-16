<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispatchLoad extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'work_day', 'sequence', 'driver', 'company', 'load_number', 'status',
        'pickup', 'delivery', 'amount', 'remarks_amount', 'applied_for_payment', 'quote_request_id',
    ];

    protected function casts(): array
    {
        return [
            'work_day' => 'date',
            'amount' => 'decimal:2',
            'remarks_amount' => 'decimal:2',
            'applied_for_payment' => 'boolean',
        ];
    }

    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }
}
