<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

/**
 * 卡池解鎖條件：
 * - 每日充值達標解鎖（每日 0 點重置）
 * - 每日消費達標解鎖（每日 0 點重置）
 * - 錢包餘額達標解鎖（即時）
 * - 連續簽到 N 天永久解鎖（一次性獎勵金幣）
 * - 每日指定時間段內才可抽（支援多段與跨午夜）
 * 另建 card_sort_unlock_log 記錄永久解鎖（目前用於連續簽到）。
 */
class AddUnlockConditionsToCardSort extends Migration
{
    public function up()
    {
        if (Schema::hasTable('card_sort')) {
            Schema::table('card_sort', function (Blueprint $table) {
                if (!Schema::hasColumn('card_sort', 'unlock_daily_recharge')) {
                    $table->decimal('unlock_daily_recharge', 10, 2)->default(0)->comment('每日充值達標金額（0=不限制）');
                }
                if (!Schema::hasColumn('card_sort', 'unlock_daily_consume')) {
                    $table->decimal('unlock_daily_consume', 10, 2)->default(0)->comment('每日消費達標金額（0=不限制）');
                }
                if (!Schema::hasColumn('card_sort', 'unlock_wallet_balance')) {
                    $table->decimal('unlock_wallet_balance', 10, 2)->default(0)->comment('錢包餘額達標金額（0=不限制）');
                }
                if (!Schema::hasColumn('card_sort', 'unlock_checkin_days')) {
                    $table->integer('unlock_checkin_days')->default(0)->comment('連續簽到天數解鎖（0=不啟用）');
                }
                if (!Schema::hasColumn('card_sort', 'unlock_checkin_coin')) {
                    $table->integer('unlock_checkin_coin')->default(0)->comment('連續簽到解鎖一次性獎勵金幣');
                }
                if (!Schema::hasColumn('card_sort', 'unlock_time_ranges')) {
                    $table->text('unlock_time_ranges')->nullable()->comment('每日可抽時間段，如 10:00-12:00,18:00-20:00（空=不限制）');
                }
            });
        }

        if (!Schema::hasTable('card_sort_unlock_log')) {
            Schema::create('card_sort_unlock_log', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->integer('user_id')->default(0)->comment('用戶ID');
                $table->integer('card_sort_id')->default(0)->comment('卡池ID');
                $table->string('unlock_type', 32)->default('')->comment('解鎖類型：checkin=連續簽到');
                $table->string('remark', 255)->default('')->comment('備註/發獎說明');
                $table->timestamps();
                $table->unique(['user_id', 'card_sort_id', 'unlock_type'], 'uniq_user_sort_type');
            });
        }
    }

    public function down()
    {
        if (Schema::hasTable('card_sort_unlock_log')) {
            Schema::drop('card_sort_unlock_log');
        }
        if (Schema::hasTable('card_sort')) {
            Schema::table('card_sort', function (Blueprint $table) {
                foreach (['unlock_daily_recharge', 'unlock_daily_consume', 'unlock_wallet_balance', 'unlock_checkin_days', 'unlock_checkin_coin', 'unlock_time_ranges'] as $column) {
                    if (Schema::hasColumn('card_sort', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
}
