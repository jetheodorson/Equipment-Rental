<?php

namespace App\Services;

use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

final class UserManagementService
{
    private const STAFF_ONLY = 'Only department leads can manage staff accounts';

    public const HISTORY_CONFLICT = 'User has loan history and cannot be deleted';

    public function create(User $actor, array $data): int
    {
        $this->authorizeRole($actor, $data['role']);

        // Hash even hash-shaped input as plaintext. The User hashed cast
        // recognizes this configured digest. Keep expensive work outside locks.
        $hash = Hash::make($data['password']);

        return DB::transaction(function () use ($actor, $data, $hash): int {
            [$current] = $this->lockAccounts($actor->id);
            $this->authorizeRole($current, $data['role']);

            $user = new User();
            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->role = $data['role'];
            $user->password_hash = $hash;
            // MySQL supplies the active flag, ID and timestamps.
            if (! $user->save()) {
                throw new RuntimeException('Account creation failed.');
            }

            return $user->id;
        }, 3);
    }

    public function update(User $actor, int $id, array $data): void
    {
        // Reject forbidden role assignments even for nonexistent IDs.
        $this->authorizeRole($actor, $data['role']);

        DB::transaction(function () use ($actor, $id, $data): void {
            [$current, $target] = $this->lockAccounts($actor->id, $id);

            if (Gate::forUser($current)->denies('update', [$target, $data['role']])) {
                throw new AuthorizationException(self::STAFF_ONLY);
            }

            $target->name = $data['name'];
            $target->email = $data['email'];
            $target->role = $data['role'];
            $target->is_active = (bool) $data['is_active'];
            if (! $target->save()) {
                throw new RuntimeException('Account update failed.');
            }
        }, 3);
    }

    public function delete(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            [$current, $target] = $this->lockAccounts($actor->id, $id);

            if (Gate::forUser($current)->denies('delete', $target)) {
                throw new AuthorizationException($current->is($target)
                    ? 'You cannot delete your own account'
                    : self::STAFF_ONLY);
            }

            // Include returned loans. The parent lock and restrictive FK
            // prevent a concurrent checkout from losing its borrower.
            if ($target->loans()->exists()) {
                throw new DomainException(self::HISTORY_CONFLICT);
            }
            if (! $target->delete()) {
                throw new RuntimeException('Account deletion failed.');
            }
        }, 3);
    }

    private function authorizeRole(User $actor, string $role): void
    {
        if (Gate::forUser($actor)->denies('create', [User::class, $role])) {
            throw new AuthorizationException(self::STAFF_ONLY);
        }
    }

    /**
     * Read current roles under locks acquired in a consistent order, including
     * when two leads manage each other or a lead edits their own account.
     *
     * @return array{User, User|null}
     */
    private function lockAccounts(int $actorId, ?int $targetId = null): array
    {
        $accounts = User::query()
            ->select(['id', 'role', 'is_active', 'name', 'email'])
            ->whereIn('id', $targetId === null ? [$actorId] : [$actorId, $targetId])
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $actor = $accounts->get($actorId);
        if (! $actor || ! $actor->is_active) {
            throw new AuthenticationException();
        }
        if (Gate::forUser($actor)->denies('access-staff')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        $target = $targetId === null ? null : $accounts->get($targetId);
        if ($targetId !== null && ! $target) {
            throw (new ModelNotFoundException())->setModel(User::class, [$targetId]);
        }

        return [$actor, $target];
    }
}
