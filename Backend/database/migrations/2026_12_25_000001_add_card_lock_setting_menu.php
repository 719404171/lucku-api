<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 後台新增「抽卡鎖池與排行榜設置」菜單（幂等）
 * 掛在店鋪管理 parent=29 下，與邀請設置同級
 */
return new class extends Migration {

    public function up(): void
    {
        $now = date('Y-m-d H:i:s');
        $path = '/card-lock-setting';

        if (DB::table('menu')->where('path', $path)->exists()) {
            return;
        }

        $menuId = DB::table('menu')->insertGetId([
            'menu_name' => '锁池与排行榜',
            'en_menu_name' => 'Card Lock & Ranking',
            'parent' => 29,
            'icon' => null,
            'path' => $path,
            'redirect' => 'shop/card-lock-setting',
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 複製「邀請設置」菜單（/invite-setting）已授權的角色，保證與其同權限
        $copyMenu = DB::table('menu')->where('path', '/invite-setting')->first();
        $roleIds = [];
        if ($copyMenu) {
            $roleIds = DB::table('role_menu')
                ->where('menu_id', $copyMenu->menu_id)
                ->where('status', 1)
                ->pluck('role_id')
                ->all();
        }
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
        $menuIds = DB::table('menu')->whereIn('path', ['/card-lock-setting'])->pluck('menu_id')->all();
        if (!empty($menuIds)) {
            DB::table('role_menu')->whereIn('menu_id', $menuIds)->delete();
            DB::table('menu')->whereIn('menu_id', $menuIds)->delete();
        }
    }
};
