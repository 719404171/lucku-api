<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 後台新增「邀請設置」「邀請記錄」菜單（幂等）
 */
return new class extends Migration {

    public function up(): void
    {
        $now = date('Y-m-d H:i:s');

        // 邀請設置（掛在店鋪管理 parent=29 下，與邀請碼管理同級）
        $this->addMenu(
            '/invite-setting',
            'shop/invite-setting',
            '邀请设置',
            'Invitation Settings',
            29,
            36,
            $now
        );

        // 邀請記錄（掛在用戶管理 parent=9 下，與邀請碼使用記錄同級）
        $this->addMenu(
            '/invite-log',
            'user/invite-log',
            '邀请记录',
            'Invitation Records',
            9,
            59,
            $now
        );
    }

    private function addMenu(string $path, string $redirect, string $name, string $enName, int $parent, int $copyRoleMenuId, string $now): void
    {
        if (DB::table('menu')->where('path', $path)->exists()) {
            return;
        }
        $menuId = DB::table('menu')->insertGetId([
            'menu_name' => $name,
            'en_menu_name' => $enName,
            'parent' => $parent,
            'icon' => null,
            'path' => $path,
            'redirect' => $redirect,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $roleIds = DB::table('role_menu')
            ->where('menu_id', $copyRoleMenuId)
            ->where('status', 1)
            ->pluck('role_id')
            ->all();
        if (empty($roleIds)) {
            $roleIds = [1, 2];
        }
        foreach ($roleIds as $roleId) {
            if (!DB::table('role')->where('role_id', $roleId)->exists()) {
                continue;
            }
            if (DB::table('role_menu')->where('role_id', $roleId)->where('menu_id', $menuId)->exists()) {
                continue;
            }
            DB::table('role_menu')->insert([
                'role_id' => $roleId,
                'menu_id' => $menuId,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $menuIds = DB::table('menu')->whereIn('path', ['/invite-setting', '/invite-log'])->pluck('menu_id')->all();
        if (!empty($menuIds)) {
            DB::table('role_menu')->whereIn('menu_id', $menuIds)->delete();
            DB::table('menu')->whereIn('menu_id', $menuIds)->delete();
        }
    }
};
