<?php

namespace App\Models;

use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Represents an equipment inventory item.
 *
 * @property int $id
 * @property string $name
 * @property string $asset_tag
 * @property string|null $description
 * @property string|null $location
 * @property string $status
 * @property string $equipment_condition
 * @property-read Carbon $created_at
 * @property-read Carbon $updated_at
 * @property-read Collection<int, Loan> $loans
 */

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
