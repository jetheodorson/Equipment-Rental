<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Represents an application user.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password_hash
 * @property string $role
 * @property bool $is_active
 * @property-read Carbon $created_at
 * @property-read Carbon $updated_at
 * @property-read Collection<int, Loan> $loans
 */

#[Fillable(['name', 'email'])]
#[Hidden(['password_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The database table associated with the model.
     */
    protected $table = 'users';

    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'id';

    /**
     * MySQL manages the created_at and updated_at timestamps.
     */
    public $timestamps = false;

    /**
     * The existing schema does not support remember tokens.
     */
    protected $rememberTokenName = null;

    /**
     * Use the existing password hash column for authentication.
     */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * Normalize legacy Node.js bcrypt hashes for Laravel authentication.
     *
     * Node.js bcrypt generates hashes using the $2b$ prefix.
     * PHP recognizes the equivalent $2y$ prefix for bcrypt validation.
     * Normalize in memory without modifying the stored password hash.
     */
    public function getAuthPassword(): ?string
    {
        $hash = parent::getAuthPassword();

        if (is_string($hash) && str_starts_with($hash, '$2b$')) {
            return '$2y$' . substr($hash, 4);
        }

        return $hash;
    }

    /**
     * Get all loans associated with this borrower.
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class, 'borrower_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
