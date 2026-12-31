<?php

namespace Paymenter\Extensions\Gateways\BloxentBank\Models;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody says that the money is on its way. */
class Sent extends Model
{
    protected $table = 'ext_bloxent_bank_sent';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['at' => 'datetime'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
