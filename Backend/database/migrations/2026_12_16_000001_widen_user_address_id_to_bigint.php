<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * user_address.address_id 原為 INT AUTO_INCREMENT，
 * 若曾被寫入接近 INT 上限的 id，AUTO_INCREMENT 會卡在 2147483647，
 * 之後新增地址就會報 Duplicate entry '2147483647'。
 * 這裡改成 BIGINT UNSIGNED，避免主鍵耗盡。
 */
class WidenUserAddressIdToBigint extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('user_address')) {
            return;
        }
        $column = DB::selectOne("SHOW COLUMNS FROM `user_address` WHERE Field = 'address_id'");
        if (empty($column) || stripos($column->Type, 'bigint') !== false) {
            return;
        }
        DB::statement('ALTER TABLE `user_address` MODIFY `address_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT');
    }

    public function down()
    {
        // 不回退：若已產生超過 INT 上限的 id，回退會失敗或造成主鍵衝突
    }
}
