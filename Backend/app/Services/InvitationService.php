<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserWalletRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 個人專屬邀請碼 / 邀請獎勵服務
 *
 * 規則：
 * - 每個用戶一個專屬邀請碼（僅本人可見）
 * - 只有郵箱註冊可綁定邀請碼
 * - 被邀請人郵箱驗證通過後，獎勵發給邀請人（後台統一配置金幣/鑽石）
 */
class InvitationService
{
    private const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const CODE_PREFIX = 'U';

    public static function normalizeCode($code): string
    {
        return strtoupper(trim((string)$code));
    }

    /**
     * 生成唯一專屬邀請碼（U + 7 位大寫字母/數字，避開易混淆字符）
     */
    public static function generateUserInviteCode(): string
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $code = self::CODE_PREFIX;
            $length = strlen(self::CODE_CHARS);
            for ($i = 0; $i < 7; $i++) {
                $code .= self::CODE_CHARS[random_int(0, $length - 1)];
            }
            if (DB::table('users')->where('invite_code', $code)->exists()) {
                continue;
            }
            if (DB::table('invitation_codes')->where('code', $code)->exists()) {
                continue;
            }
            return $code;
        }
        throw new \RuntimeException('Failed to generate unique invite code');
    }

    /**
     * 取得用戶專屬碼，沒有則補生成
     */
    public static function ensureUserInviteCode(int $userId): ?string
    {
        if ($userId <= 0) {
            return null;
        }
        $user = DB::table('users')->where('user_id', $userId)->first(['user_id', 'invite_code']);
        if (empty($user)) {
            return null;
        }
        if (!empty($user->invite_code)) {
            return (string)$user->invite_code;
        }
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = self::generateUserInviteCode();
            try {
                $affected = DB::table('users')
                    ->where('user_id', $userId)
                    ->where(function ($q) {
                        $q->whereNull('invite_code')->orWhere('invite_code', '');
                    })
                    ->update([
                        'invite_code' => $code,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                if ($affected > 0) {
                    return $code;
                }
                $current = DB::table('users')->where('user_id', $userId)->value('invite_code');
                if (!empty($current)) {
                    return (string)$current;
                }
            } catch (\Throwable $e) {
                // 唯一索引衝突時重試
            }
        }
        $current = DB::table('users')->where('user_id', $userId)->value('invite_code');
        return empty($current) ? null : (string)$current;
    }

    /**
     * 讀取後台統一邀請獎勵配置
     */
    public static function getSettings(): array
    {
        $row = DB::table('shop_setting')->where('shop_status', '<>', -1)->orderBy('shop_id', 'asc')->first();
        return [
            'invite_enabled' => $row ? (int)($row->invite_enabled ?? 1) : 1,
            'invite_reward_coin' => $row ? max(0, (int)($row->invite_reward_coin ?? 25)) : 25,
            'invite_reward_diamond' => $row ? max(0, (int)($row->invite_reward_diamond ?? 0)) : 0,
        ];
    }

    public static function buildInviteLink(string $code): string
    {
        $base = (string)config('services.basics.invite_base_url', 'https://www.luckutcg.com/#/auth');
        $base = rtrim($base, '/');
        return $base . '?invite=' . rawurlencode($code);
    }

    /**
     * 按邀請碼查找有效邀請人
     */
    public static function findInviterByCode(string $code): ?User
    {
        $normalized = self::normalizeCode($code);
        if ($normalized === '') {
            return null;
        }
        $inviter = User::where('invite_code', $normalized)
            ->where('user_status', 1)
            ->first();
        if (empty($inviter)) {
            return null;
        }
        if (!empty($inviter->ban_until) && strtotime((string)$inviter->ban_until) > time()) {
            return null;
        }
        if (!empty($inviter->ban_reason)) {
            return null;
        }
        return $inviter;
    }

    /**
     * 註冊時校驗邀請碼
     * @return array{ok:bool,error:string,inviter:User|null,settings:array,code:string}
     */
    public static function validateForRegister(string $code, string $newEmail = '', string $newPhone = '', string $areaCode = ''): array
    {
        $settings = self::getSettings();
        $normalized = self::normalizeCode($code);
        if ($normalized === '') {
            return ['ok' => false, 'error' => 'invite_code_invalid', 'inviter' => null, 'settings' => $settings, 'code' => ''];
        }
        if ((int)$settings['invite_enabled'] !== 1) {
            return ['ok' => false, 'error' => 'invite_disabled', 'inviter' => null, 'settings' => $settings, 'code' => $normalized];
        }
        $inviter = self::findInviterByCode($normalized);
        if (empty($inviter)) {
            return ['ok' => false, 'error' => 'invite_code_invalid', 'inviter' => null, 'settings' => $settings, 'code' => $normalized];
        }
        if ($newEmail !== '' && !empty($inviter->user_email) && strcasecmp($newEmail, (string)$inviter->user_email) === 0) {
            return ['ok' => false, 'error' => 'invite_code_self', 'inviter' => null, 'settings' => $settings, 'code' => $normalized];
        }
        if ($newPhone !== '') {
            $inviterPhone = (string)($inviter->user_phone ?? '');
            $inviterArea = (string)($inviter->area_code ?? '');
            if ($inviterPhone !== '' && $inviterPhone === $newPhone
                && ($areaCode === '' || $inviterArea === '' || $inviterArea === $areaCode)) {
                return ['ok' => false, 'error' => 'invite_code_self', 'inviter' => null, 'settings' => $settings, 'code' => $normalized];
            }
        }
        return ['ok' => true, 'error' => '', 'inviter' => $inviter, 'settings' => $settings, 'code' => $normalized];
    }

    /**
     * 綁定邀請關係（被邀請人必須已有 user_id）
     * @return int|null invitation log id
     */
    public static function bindInvitee(User $invitee, User $inviter, array $settings, string $ip): ?int
    {
        $inviteeId = (int)$invitee->user_id;
        $inviterId = (int)$inviter->user_id;
        if ($inviteeId <= 0 || $inviterId <= 0 || $inviteeId === $inviterId) {
            return null;
        }
        $existing = DB::table('user_invitation_logs')->where('invitee_id', $inviteeId)->first();
        if (!empty($existing)) {
            return (int)$existing->log_id;
        }
        $now = date('Y-m-d H:i:s');
        try {
            $logId = DB::table('user_invitation_logs')->insertGetId([
                'inviter_id' => $inviterId,
                'invitee_id' => $inviteeId,
                'invite_code' => (string)$inviter->invite_code,
                'reward_coin' => (int)$settings['invite_reward_coin'],
                'reward_diamond' => (int)$settings['invite_reward_diamond'],
                'status' => 0,
                'register_ip' => $ip,
                'rewarded_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('users')->where('user_id', $inviteeId)->update([
                'inviter_id' => $inviterId,
                'invited_at' => $now,
                'updated_at' => $now,
            ]);
            return (int)$logId;
        } catch (\Throwable $e) {
            $existing = DB::table('user_invitation_logs')->where('invitee_id', $inviteeId)->first();
            if (!empty($existing)) {
                return (int)$existing->log_id;
            }
            Log::error('bindInvitee failed: ' . $e->getMessage(), [
                'inviter_id' => $inviterId,
                'invitee_id' => $inviteeId,
            ]);
            throw $e;
        }
    }

    /**
     * 發放單條邀請獎勵（冪等，只會成功一次）
     */
    public static function rewardLog(int $logId): bool
    {
        if ($logId <= 0) {
            return false;
        }
        return DB::transaction(function () use ($logId) {
            $log = DB::table('user_invitation_logs')->where('log_id', $logId)->lockForUpdate()->first();
            if (empty($log) || (int)$log->status !== 0) {
                return false;
            }
            $now = date('Y-m-d H:i:s');
            $affected = DB::table('user_invitation_logs')
                ->where('log_id', $logId)
                ->where('status', 0)
                ->update([
                    'status' => 1,
                    'rewarded_at' => $now,
                    'updated_at' => $now,
                ]);
            if ($affected <= 0) {
                return false;
            }
            $inviterId = (int)$log->inviter_id;
            $rewardCoin = max(0, (int)$log->reward_coin);
            $rewardDiamond = max(0, (int)$log->reward_diamond);
            if ($rewardCoin <= 0 && $rewardDiamond <= 0) {
                return true;
            }
            $inviter = User::where('user_id', $inviterId)->lockForUpdate()->first();
            if (empty($inviter)) {
                throw new \RuntimeException('Inviter not found: ' . $inviterId);
            }
            if ($rewardCoin > 0) {
                User::where('user_id', $inviterId)->increment('user_balance', $rewardCoin);
                UserWalletRecord::insert([
                    'user_id' => $inviterId,
                    'wallet_type' => 2,
                    'payment_mode' => 3,
                    'wallet_explain' => '邀請好友獎勵金幣',
                    'en_wallet_explain' => 'Invite friend reward coins',
                    'wallet_money' => $rewardCoin,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            if ($rewardDiamond > 0) {
                User::where('user_id', $inviterId)->increment('user_coin', $rewardDiamond);
                UserWalletRecord::insert([
                    'user_id' => $inviterId,
                    'wallet_type' => 4,
                    'payment_mode' => 4,
                    'wallet_explain' => '邀請好友獎勵鑽石',
                    'en_wallet_explain' => 'Invite friend reward diamonds',
                    'wallet_money' => $rewardDiamond,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            return true;
        });
    }

    /**
     * 發放某被邀請人所有待發放邀請獎勵
     */
    public static function rewardPendingForInvitee(int $inviteeId): int
    {
        if ($inviteeId <= 0) {
            return 0;
        }
        $logIds = DB::table('user_invitation_logs')
            ->where('invitee_id', $inviteeId)
            ->where('status', 0)
            ->pluck('log_id');
        $count = 0;
        foreach ($logIds as $logId) {
            try {
                if (self::rewardLog((int)$logId)) {
                    $count++;
                }
            } catch (\Throwable $e) {
                Log::error('rewardPendingForInvitee failed: ' . $e->getMessage(), [
                    'log_id' => $logId,
                    'invitee_id' => $inviteeId,
                ]);
            }
        }
        return $count;
    }

    /**
     * 我的邀請信息（僅本人可見自己的邀請碼）
     */
    public static function getMyInviteInfo(int $userId): array
    {
        $code = self::ensureUserInviteCode($userId);
        $settings = self::getSettings();
        $baseQuery = DB::table('user_invitation_logs')->where('inviter_id', $userId);
        $invitedCount = (clone $baseQuery)->where('status', '<>', 2)->count();
        $rewardedCount = (clone $baseQuery)->where('status', 1)->count();
        $pendingCount = (clone $baseQuery)->where('status', 0)->count();
        $totalCoin = (int)(clone $baseQuery)->where('status', 1)->sum('reward_coin');
        $totalDiamond = (int)(clone $baseQuery)->where('status', 1)->sum('reward_diamond');
        return [
            'invite_code' => $code ?? '',
            'invite_link' => $code ? self::buildInviteLink($code) : '',
            'invited_count' => $invitedCount,
            'rewarded_count' => $rewardedCount,
            'pending_count' => $pendingCount,
            'total_reward_coin' => $totalCoin,
            'total_reward_diamond' => $totalDiamond,
            'invite_enabled' => (int)$settings['invite_enabled'],
            'reward_coin' => (int)$settings['invite_reward_coin'],
            'reward_diamond' => (int)$settings['invite_reward_diamond'],
        ];
    }

    /**
     * 我的邀請記錄（被邀請人資料脫敏）
     */
    public static function getMyInviteList(int $userId, int $page = 1, int $limit = 10): array
    {
        $page = max(1, $page);
        $limit = max(1, min(100, $limit));
        $query = DB::table('user_invitation_logs as l')
            ->join('users as u', 'u.user_id', '=', 'l.invitee_id')
            ->where('l.inviter_id', $userId)
            ->where('l.status', '<>', 2);
        $total = (clone $query)->count();
        $rows = $query
            ->select(
                'l.log_id',
                'l.invitee_id',
                'l.invite_code',
                'l.reward_coin',
                'l.reward_diamond',
                'l.status',
                'l.created_at',
                'l.rewarded_at',
                'u.user_name',
                'u.user_email',
                'u.user_phone'
            )
            ->orderBy('l.log_id', 'desc')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'log_id' => (int)$row->log_id,
                'invitee_id' => (int)$row->invitee_id,
                'user_name' => (string)($row->user_name ?? ''),
                'user_email' => self::maskEmail((string)($row->user_email ?? '')),
                'user_phone' => self::maskPhone((string)($row->user_phone ?? '')),
                'status' => (int)$row->status,
                'reward_coin' => (int)$row->reward_coin,
                'reward_diamond' => (int)$row->reward_diamond,
                'created_at' => (string)($row->created_at ?? ''),
                'rewarded_at' => (string)($row->rewarded_at ?? ''),
            ];
        }
        return [
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
        ];
    }

    public static function maskEmail(string $email): string
    {
        if ($email === '') {
            return '';
        }
        $parts = explode('@', $email, 2);
        $name = $parts[0] ?? '';
        $domain = $parts[1] ?? '';
        if ($name === '') {
            return $email;
        }
        $len = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        $visible = function_exists('mb_substr') ? mb_substr($name, 0, 2) : substr($name, 0, 2);
        return $visible . str_repeat('*', max(1, $len - 2)) . ($domain !== '' ? '@' . $domain : '');
    }

    public static function maskPhone(string $phone): string
    {
        if ($phone === '') {
            return '';
        }
        $len = strlen($phone);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        return substr($phone, 0, 2) . str_repeat('*', $len - 4) . substr($phone, -2);
    }
}
