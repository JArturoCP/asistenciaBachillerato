<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $role = DB::table('access_roles')->where('slug', 'orientador')->first();
        $perm = DB::table('access_permissions')->where('code', 'scan.use')->first();

        if ($role && $perm) {
            $exists = DB::table('access_permission_role')
                ->where('role_id', $role->id)
                ->where('permission_id', $perm->id)
                ->exists();

            if (!$exists) {
                DB::table('access_permission_role')->insert([
                    'role_id' => $role->id,
                    'permission_id' => $perm->id,
                ]);
            }
        }
    }

    public function down(): void
    {
        $role = DB::table('access_roles')->where('slug', 'orientador')->first();
        $perm = DB::table('access_permissions')->where('code', 'scan.use')->first();

        if ($role && $perm) {
            DB::table('access_permission_role')
                ->where('role_id', $role->id)
                ->where('permission_id', $perm->id)
                ->delete();
        }
    }
};
