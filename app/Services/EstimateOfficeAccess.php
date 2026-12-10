<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class EstimateOfficeAccess
{
    /**
     * Restrict an existing query using its office ID column.
     *
     * System administrator: all offices.
     * Provincial administrator: active provincial offices.
     * Zonal administrator: their own active office.
     */
    public function apply(
        Builder $query,
        User $user,
        string $officeColumn
    ): Builder {
        if ((bool) $user->is_admin) {
            return $query;
        }

        $scope = app(AipRegisterScope::class)->forUser($user);

        if (! $scope) {
            return $query->whereRaw('1 = 0');
        }

        if ($scope->role === 'provincial_admin') {
            return $query->whereExists(function (Builder $office) use (
                $officeColumn
            ) {
                $office
                    ->selectRaw('1')
                    ->from('offices as estimate_access_office')
                    ->whereColumn(
                        'estimate_access_office.id',
                        $officeColumn
                    )
                    ->where(
                        'estimate_access_office.type',
                        'provincial'
                    )
                    ->where(
                        'estimate_access_office.is_active',
                        true
                    );
            });
        }

        if ($scope->role === 'zonal_admin') {
            return $query->where(
                $officeColumn,
                $scope->office_id
            );
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Check one office for a direct request or write.
     */
    public function allows(User $user, int $officeId): bool
    {
        if ((bool) $user->is_admin) {
            return true;
        }

        $scope = app(AipRegisterScope::class)->forUser($user);

        if (! $scope) {
            return false;
        }

        if ($scope->role === 'provincial_admin') {
            return DB::table('offices')
                ->where('id', $officeId)
                ->where('type', 'provincial')
                ->where('is_active', true)
                ->exists();
        }

        return $scope->role === 'zonal_admin'
            && (int) $scope->office_id === $officeId;
    }
}