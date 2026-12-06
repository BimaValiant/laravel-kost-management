<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractPriceHistory extends Model
{
    protected $fillable = [
        'contract_id',
        'old_rent',
        'new_rent',
        'changed_by',
        'reason',
        'effective_date',
    ];

    protected $casts = [
        'old_rent' => 'decimal:2',
        'new_rent' => 'decimal:2',
        'effective_date' => 'date',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
