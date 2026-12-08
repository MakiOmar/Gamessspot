<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Grant the New Code button to admin, sales, and account manager on existing installs.
 */
return new class extends Migration
{
    private const CAPABILITY = 'refetch-login-codes';

    private const ROLES = array('admin', 'sales', 'account manager');

    public function up(): void
    {
        foreach (self::ROLES as $name) {
            $role = Role::where('name', $name)->first();
            if (! $role) {
                continue;
            }

            $capabilities = $role->capabilities;
            if (in_array(self::CAPABILITY, $capabilities, true)) {
                continue;
            }

            $capabilities[] = self::CAPABILITY;
            $role->capabilities = $capabilities;
            $role->save();
        }
    }

    public function down(): void
    {
        foreach (self::ROLES as $name) {
            $role = Role::where('name', $name)->first();
            if (! $role) {
                continue;
            }

            $role->capabilities = array_values(array_filter(
                $role->capabilities,
                fn (string $capability) => $capability !== self::CAPABILITY
            ));
            $role->save();
        }
    }
};
