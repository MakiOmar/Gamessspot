<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Creating manager sales posts to orders.store, which requires manage-sell-log.
 * A permissions audit removed it from sales while leaving manage-games, so the
 * sell modal still opened but every create returned 403.
 */
return new class extends Migration
{
    private const CAPABILITY = 'manage-sell-log';

    private const ROLES = array('sales');

    public function up(): void
    {
        foreach (self::ROLES as $name) {
            $role = Role::where('name', $name)->first();
            if (! $role) {
                continue;
            }

            $capabilities = $role->capabilities;
            if (! is_array($capabilities)) {
                $capabilities = array();
            }

            if (in_array(self::CAPABILITY, $capabilities, true)) {
                continue;
            }

            $capabilities[] = self::CAPABILITY;
            $role->capabilities = array_values($capabilities);
            $role->save();
        }
    }

    public function down(): void
    {
        // Do not strip manage-sell-log on rollback — sales cannot create orders without it.
    }
};
