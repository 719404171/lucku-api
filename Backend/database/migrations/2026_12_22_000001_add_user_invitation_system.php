<?php

use App\Services\InvitationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 個人專屬邀請碼 + 邀請獎勵系統
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasColumn('users', 'invite_code')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('invite_code', 16)->nullable()->after('user_number');
                $table->unsignedBigInteger('inviter_id')->nullable()->after('invite_code');
                $table->dateTime('invited_at')->nullable()->after('inviter_id');
            });
            Schema::table('users', function (Blueprint $table) {
                $table->unique('invite_code', 'uniq_users_invite_code');
                $table->index('inviter_id', 'idx_users_inviter_id');
            });
        }

        if (!Schema::hasTable('user_invitation_logs')) {
            Schema::create('user_invitation_logs', function (Blueprint $table) {
                $table->bigIncrements('log_id');
                $table->unsignedBigInteger('inviter_id');
                $table->unsignedBigInteger('invitee_id');
                $table->string('invite_code', 16);
                $table->integer('reward_coin')->default(0);
                $table->integer('reward_diamond')->default(0);
                $table->tinyInteger('status')->default(0)->comment('0待发放 1已发放 2已撤销');
                $table->string('register_ip', 45)->nullable();
                $table->dateTime('rewarded_at')->nullable();
                $table->timestamps();
                $table->unique('invitee_id', 'uniq_user_invitation_invitee');
                $table->index('inviter_id', 'idx_user_invitation_inviter');
                $table->index('invite_code', 'idx_user_invitation_code');
                $table->index('status', 'idx_user_invitation_status');
                $table->index('created_at', 'idx_user_invitation_created');
            });
        }

        if (!Schema::hasColumn('shop_setting', 'invite_enabled')) {
            Schema::table('shop_setting', function (Blueprint $table) {
                $table->tinyInteger('invite_enabled')->default(1)->after('email_verify_required');
                $table->integer('invite_reward_coin')->default(25)->after('invite_enabled');
                $table->integer('invite_reward_diamond')->default(0)->after('invite_reward_coin');
            });
        }

        // 為現有用戶批量生成專屬邀請碼
        $query = DB::table('users')
            ->select('user_id')
            ->where(function ($q) {
                $q->whereNull('invite_code')->orWhere('invite_code', '');
            })
            ->orderBy('user_id');

        $query->chunkById(200, function ($users) {
            foreach ($users as $u) {
                try {
                    $code = InvitationService::generateUserInviteCode();
                    DB::table('users')
                        ->where('user_id', $u->user_id)
                        ->where(function ($q) {
                            $q->whereNull('invite_code')->orWhere('invite_code', '');
                        })
                        ->update([
                            'invite_code' => $code,
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                } catch (\Throwable $e) {
                    // 單個用戶生成失敗不阻塞整體遷移，後續查詢時會補生成
                }
            }
        }, 'user_id');
    }

    public function down(): void
    {
        if (Schema::hasTable('user_invitation_logs')) {
            Schema::dropIfExists('user_invitation_logs');
        }
        if (Schema::hasColumn('users', 'invite_code')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('uniq_users_invite_code');
                $table->dropIndex('idx_users_inviter_id');
                $table->dropColumn(['invite_code', 'inviter_id', 'invited_at']);
            });
        }
        if (Schema::hasColumn('shop_setting', 'invite_enabled')) {
            Schema::table('shop_setting', function (Blueprint $table) {
                $table->dropColumn(['invite_enabled', 'invite_reward_coin', 'invite_reward_diamond']);
            });
        }
    }
};
