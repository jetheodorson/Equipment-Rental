<?php

namespace App\Models;

use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'asset_tag',
    'description',
    'location',
    'equipment_condition',
])]
class Equipment extends Model
{
    /** @use HasFactory<EquipmentFactory> */
    use HasFactory;

    /**
     * The database table associated with the model.
     */
    protected $table = 'equipment';

    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'id';

    /**
     * MySQL manages the created_at and updated_at timestamps.
     */
    public $timestamps = false;

    /**
     * Get the complete loan history for this equipment item.
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class, 'equipment_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
