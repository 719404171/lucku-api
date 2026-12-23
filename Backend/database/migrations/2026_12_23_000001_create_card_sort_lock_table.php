<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {

    public function up(): void
    {
        // 卡池私人鎖池記錄：同一卡池同一時刻只保留一條（鎖主 + 到期時間），
        // 過期（unlock_at < now）自然失效，無需定時清理，下次觸發時覆蓋即可。
        if (!Schema::hasTable('card_sort_lock')) {
            Schema::create('card_sort_lock', function (Blueprint $table) {
                $table->bigIncrements('lock_id');
                $table->bigInteger('card_sort_id')->default(0)->comment('卡池ID');
                $table->bigInteger('locked_user_id')->default(0)->comment('鎖主用戶ID');
                $table->dateTime('locked_at')->nullable()->comment('觸發鎖池時間');
                $table->dateTime('unlock_at')->nullable()->comment('鎖池到期時間');
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
                $table->unique('card_sort_id', 'uk_csl_sort');
                $table->index('unlock_at', 'idx_csl_unlock');
            });
        }
    }

    public function down(): void
    {
        try {
            Schema::dropIfExists('card_sort_lock');
        } catch (\Throwable $e) {
            // 忽略
        }
    }
};
