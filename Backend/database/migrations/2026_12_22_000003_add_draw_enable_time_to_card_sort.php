<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

/**
 * 卡池抽卡入口開啟時間：
 * 連續簽到解鎖從抽卡入口開啟當天起算（開啟當天簽到即第 1 天），歷史簽到不計入。
 */
class AddDrawEnableTimeToCardSort extends Migration
{
    public function up()
    {
        if (Schema::hasTable('card_sort')) {
            Schema::table('card_sort', function (Blueprint $table) {
                if (!Schema::hasColumn('card_sort', 'draw_enable_time')) {
                    $table->dateTime('draw_enable_time')->nullable()->comment('抽卡入口開啟時間（連續簽到解鎖起算時間）');
                }
            });
        }
    }

    public function down()
    {
        if (Schema::hasTable('card_sort')) {
            Schema::table('card_sort', function (Blueprint $table) {
                if (Schema::hasColumn('card_sort', 'draw_enable_time')) {
                    $table->dropColumn('draw_enable_time');
                }
            });
        }
    }
}
