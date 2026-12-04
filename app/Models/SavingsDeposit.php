<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsDeposit extends Model
{
    use HasFactory;

    protected $fillable = [
        'savings_goal_id',
        'amount',
        'deposit_date',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'deposit_date' => 'date:Y-m-d',
        ];
    }

    public function savingsGoal(): BelongsTo
    {
        return $this->belongsTo(SavingsGoal::class);
    }
}
