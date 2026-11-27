<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\Auth;

final class InventoryAccess
{
    public static function isManager(): bool
    {
        return (bool) Auth::user()?->can('inventory.manage');
    }

    public static function canSeeAll(): bool
    {
        return (bool) Auth::user()?->canAny(['inventory.manage', 'inventory.view']);
    }

    /** پروندهٔ کارمندیِ کاربر جاری (برای «اموال من») */
    public static function myStaff(): ?Staff
    {
        $id = Auth::id();

        return $id ? Staff::where('user_id', $id)->first() : null;
    }
}
