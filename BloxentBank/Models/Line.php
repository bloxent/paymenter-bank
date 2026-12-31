<?php

namespace Paymenter\Extensions\Gateways\BloxentBank\Models;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money that came in, as the bank wrote it down. */
class Line extends Model
{
    protected $table = 'ext_bloxent_bank_lines';

    protected $guarded = [];

    protected $casts = ['day' => 'date', 'amount' => 'float', 'over' => 'float'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
