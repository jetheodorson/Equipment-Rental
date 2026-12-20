<?php

namespace App\Models;

use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'due_date',
    'return_condition',
    'return_condition_notes',
])]
class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use HasFactory;

    /**
     * The database table associated with the model.
     */
    protected $table = 'loans';

    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'id';

    /**
     * MySQL manages the created_at and updated_at timestamps.
     */
    public $timestamps = false;

    /**
     * Get the borrower associated with this loan.
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(User::class, 'borrower_id');
    }

    /**
     * Get the equipment associated with this loan.
     */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class, 'equipment_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'borrower_id' => 'integer',
            'equipment_id' => 'integer',
            'checkout_date' => 'datetime',
            'due_date' => 'date:Y-m-d',
            'return_date' => 'datetime',
            'active_equipment_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
