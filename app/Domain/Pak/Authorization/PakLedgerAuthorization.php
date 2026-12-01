<?php

namespace App\Domain\Pak\Authorization;

use App\Domain\Pak\Services\ConversionService;
use App\Models\User;

/** Capability boundary only; future callers must also validate exact case/source ownership. */
final class PakLedgerAuthorization
{
    private const READ_PERMISSIONS = ['pak.case.view', 'pak.ledger.view', 'pak.conversion.view'];

    public static function allowsRead(?User $actor): bool
    {
        return self::allowsBundle($actor, self::READ_PERMISSIONS);
    }

    /** Both read-only preparation and assessment use the frozen conversion assessment bundle. */
    public static function allowsAssessment(?User $actor): bool
    {
        return self::allowsBundle($actor, array_unique([...self::READ_PERMISSIONS, ...ConversionService::PERMISSIONS]));
    }

    public static function authorizeRead(?User $actor): void
    {
        abort_unless(self::allowsRead($actor), 403);
    }

    public static function authorizeAssessment(?User $actor): void
    {
        abort_unless(self::allowsAssessment($actor), 403);
    }

    private static function allowsBundle(?User $actor, array $permissions): bool
    {
        // Do not trust permission/role relations loaded before a grant was revoked.
        $actor = $actor?->fresh();
        if ($actor === null) {
            return false;
        }
        foreach ($permissions as $permission) {
            // Existing boundary enforces persisted active state, pak.access and the permission.
            if (! PakEmployeeAuthorization::allows($actor, $permission)) {
                return false;
            }
        }

        return true;
    }
}
