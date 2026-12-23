<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 卡池私人鎖池 + 排行榜
 *
 * 規則：
 * - 同一卡池、同一用戶，在滾動窗口（app_settings.lock_pool_window_minutes，預設 30 分鐘）內
 *   消費累計達門檻（app_settings.lock_pool_threshold，預設 8000）→ 自動鎖池；
 *   鎖池期間僅鎖主可抽，到期（unlock_at）自然失效，無需定時任務。
 * - 排行榜：滾動窗口內該卡池消費金額 Top2（依 card_draw_tasks.total_cost 按用戶匯總）。
 * - 鎖池 / 排行榜各自有後台開關（app_settings.lock_pool_enabled / ranking_enabled，預設關閉）。
 */
class CardSortLock
{
    const TABLE = 'card_sort_lock';

    /**
     * 讀取鎖池 / 排行榜配置（app_settings），缺省走預設值
     * @return array{enabled:bool,ranking_enabled:bool,threshold:float,window_minutes:int,unlock_minutes:int}
     */
    public static function settings(): array
    {
        $cfg = [
            'enabled'          => false,
            'ranking_enabled'  => false,
            'threshold'        => 8000.0,
            'window_minutes'   => 30,
            'unlock_minutes'   => 30,
        ];
        try {
            if (!self::hasTable('app_settings')) {
                return $cfg;
            }
            $rows = DB::table('app_settings')
                ->whereIn('key', [
                    'lock_pool_enabled', 'ranking_enabled',
                    'lock_pool_threshold', 'lock_pool_window_minutes', 'lock_pool_unlock_minutes',
                ])
                ->pluck('value', 'key')
                ->toArray();

            if (isset($rows['lock_pool_enabled'])) {
                $cfg['enabled'] = self::toBool($rows['lock_pool_enabled']);
            }
            if (isset($rows['ranking_enabled'])) {
                $cfg['ranking_enabled'] = self::toBool($rows['ranking_enabled']);
            }
            if (isset($rows['lock_pool_threshold']) && $rows['lock_pool_threshold'] !== '') {
                $cfg['threshold'] = max(0.0, (float)$rows['lock_pool_threshold']);
            }
            if (isset($rows['lock_pool_window_minutes']) && $rows['lock_pool_window_minutes'] !== '') {
                $cfg['window_minutes'] = max(1, (int)$rows['lock_pool_window_minutes']);
            }
            if (isset($rows['lock_pool_unlock_minutes']) && $rows['lock_pool_unlock_minutes'] !== '') {
                $cfg['unlock_minutes'] = max(1, (int)$rows['lock_pool_unlock_minutes']);
            }
        } catch (\Throwable $e) {
            // 配置表異常時使用預設值
        }
        return $cfg;
    }

    /**
     * 開關值解析（支援 1/0 / true/false / 'true'/'false'）
     */
    private static function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $v = strtolower(trim((string)$value));
        return in_array($v, ['1', 'true', 'on', 'yes', 'y'], true);
    }

    private static function hasTable(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function hasLockTable(): bool
    {
        return self::hasTable(self::TABLE);
    }

    /**
     * 批量取卡池當前有效鎖（unlock_at > now），按 card_sort_id 索引
     * @param array $sortIds
     * @return array<int, array> [card_sort_id => ['locked_user_id'=>int,'locked_nickname'=>string,'locked_at'=>string,'unlock_at'=>string,'remain_minutes'=>int]]
     */
    public static function activeLocks(array $sortIds): array
    {
        $sortIds = array_values(array_unique(array_filter(array_map('intval', $sortIds))));
        if (empty($sortIds) || !self::hasLockTable()) {
            return [];
        }
        $now = date('Y-m-d H:i:s');
        $rows = DB::table(self::TABLE)
            ->whereIn('card_sort_id', $sortIds)
            ->where('unlock_at', '>', $now)
            ->get(['card_sort_id', 'locked_user_id', 'locked_at', 'unlock_at']);
        if ($rows->isEmpty()) {
            return [];
        }
        $userIds = array_values(array_unique(array_map(function ($r) {
            return (int)$r->locked_user_id;
        }, $rows->all())));
        $names = [];
        if (!empty($userIds)) {
            $names = DB::table('users')
                ->whereIn('user_id', $userIds)
                ->pluck('user_name', 'user_id')
                ->toArray();
        }
        $locks = [];
        $nowTs = time();
        foreach ($rows as $r) {
            $sid = (int)$r->card_sort_id;
            $remain = max(1, (int)ceil((strtotime((string)$r->unlock_at) - $nowTs) / 60));
            $locks[$sid] = [
                'locked_user_id'  => (int)$r->locked_user_id,
                'locked_nickname' => (string)($names[$r->locked_user_id] ?? ''),
                'locked_at'       => (string)$r->locked_at,
                'unlock_at'       => (string)$r->unlock_at,
                'remain_minutes'  => $remain,
            ];
        }
        return $locks;
    }

    /**
     * 構造列表 / 詳情接口的 lock_status（開關關閉時返回固定空結構）
     * @param array $locks    activeLocks() 的結果
     * @param mixed $currentUserId 當前登錄用戶ID
     */
    public static function buildLockStatus(int $sortId, array $locks, $currentUserId): array
    {
        $empty = [
            'locked'          => false,
            'is_owner'        => false,
            'locked_user_id'  => 0,
            'locked_nickname' => '',
            'remain_minutes'  => 0,
        ];
        if (!isset($locks[$sortId])) {
            return $empty;
        }
        $lock = $locks[$sortId];
        $ownerId = (int)$lock['locked_user_id'];
        return [
            'locked'          => true,
            'is_owner'        => ((int)$currentUserId === $ownerId),
            'locked_user_id'  => $ownerId,
            'locked_nickname' => (string)$lock['locked_nickname'],
            'remain_minutes'  => (int)$lock['remain_minutes'],
        ];
    }

    /**
     * 批量取排行榜（滾動窗口內該卡池消費金額 Top2），按 card_sort_id 索引
     * @param array $sortIds
     * @param int   $windowMinutes
     * @return array<int, array> [card_sort_id => [ ['rank'=>1,'user_id'=>..,'nickname'=>..,'avatar'=>..,'amount'=>..], ... ]]
     */
    public static function rankings(array $sortIds, int $windowMinutes): array
    {
        $sortIds = array_values(array_unique(array_filter(array_map('intval', $sortIds))));
        if (empty($sortIds) || !self::hasTable('card_draw_tasks')) {
            return [];
        }
        $windowMinutes = max(1, $windowMinutes);
        $from = date('Y-m-d H:i:s', time() - $windowMinutes * 60);

        // 各卡池按用戶匯總窗口內消費額
        $rows = DB::table('card_draw_tasks')
            ->whereIn('card_sort_id', $sortIds)
            ->where('created_at', '>=', $from)
            ->where('total_cost', '>', 0)
            ->groupBy('card_sort_id', 'user_id')
            ->selectRaw('card_sort_id, user_id, SUM(total_cost) as amount')
            ->orderBy('card_sort_id', 'asc')
            ->orderBy('amount', 'desc')
            ->get();

        // 每個卡池取前 2
        $topBySort = [];
        $userIds = [];
        foreach ($rows as $r) {
            $sid = (int)$r->card_sort_id;
            if (isset($topBySort[$sid]) && count($topBySort[$sid]) >= 2) {
                continue;
            }
            $uid = (int)$r->user_id;
            $topBySort[$sid][] = [
                'user_id' => $uid,
                'amount'  => round((float)$r->amount, 2),
            ];
            $userIds[] = $uid;
        }
        if (empty($topBySort)) {
            return [];
        }

        // 批量取用戶昵稱 / 頭像
        $userMap = [];
        $userIds = array_values(array_unique($userIds));
        if (!empty($userIds)) {
            $userRows = DB::table('users')
                ->whereIn('user_id', $userIds)
                ->get(['user_id', 'user_name', 'user_avatar']);
            foreach ($userRows as $u) {
                $userMap[(int)$u->user_id] = $u;
            }
        }

        $result = [];
        foreach ($topBySort as $sid => $items) {
            $list = [];
            foreach ($items as $idx => $item) {
                $u = $userMap[$item['user_id']] ?? null;
                $list[] = [
                    'rank'     => $idx + 1,
                    'user_id'  => $item['user_id'],
                    'nickname' => $u ? (string)($u->user_name ?? '') : '',
                    'avatar'   => $u ? (string)($u->user_avatar ?? '') : '',
                    'amount'   => $item['amount'],
                ];
            }
            $result[$sid] = $list;
        }
        return $result;
    }

    /**
     * 構造列表 / 詳情接口的 ranking（開關關閉或無數據時返回空數組）
     */
    public static function buildRanking(int $sortId, array $rankings): array
    {
        return $rankings[$sortId] ?? [];
    }

    /**
     * 抽卡前鎖池校驗（扣款前調用）：
     * 開啟鎖池且該卡池存在未過期鎖，且鎖主不是當前用戶 → 攔截
     * @return array{ok:bool,msg:string}
     */
    public static function checkCanDraw(int $userId, int $cardSortId): array
    {
        $cfg = self::settings();
        if (!$cfg['enabled'] || !self::hasLockTable()) {
            return ['ok' => true, 'msg' => ''];
        }
        $now = date('Y-m-d H:i:s');
        $lock = DB::table(self::TABLE)
            ->where('card_sort_id', $cardSortId)
            ->where('unlock_at', '>', $now)
            ->first(['locked_user_id', 'unlock_at']);
        if (empty($lock)) {
            return ['ok' => true, 'msg' => ''];
        }
        $ownerId = (int)$lock->locked_user_id;
        if ($ownerId === $userId) {
            return ['ok' => true, 'msg' => ''];
        }
        $nickname = (string)DB::table('users')->where('user_id', $ownerId)->value('user_name');
        if ($nickname === '') {
            $nickname = '其他用戶';
        }
        $remain = max(1, (int)ceil((strtotime((string)$lock->unlock_at) - time()) / 60));
        return [
            'ok'  => false,
            'msg' => __('api.lock_pool_occupied', ['nickname' => $nickname, 'remain' => $remain]),
        ];
    }

    /**
     * 扣款成功後（事務內）觸發鎖池判斷：
     * 鎖池開啟 + 該用戶該卡池滾動窗口內消費累計 >= 門檻 + 該卡池當前無未過期鎖（或鎖已過期）→ 寫鎖
     * 併發由 card_sort_id 唯一索引保證「誰先寫入誰命中」
     */
    public static function tryLockInTx(int $userId, int $cardSortId): void
    {
        try {
            $cfg = self::settings();
            if (!$cfg['enabled'] || $cfg['threshold'] <= 0 || !self::hasLockTable()) {
                return;
            }
            $nowTs = time();
            $now = date('Y-m-d H:i:s', $nowTs);
            $from = date('Y-m-d H:i:s', $nowTs - $cfg['window_minutes'] * 60);

            // 該用戶該卡池滾動窗口內消費累計（扣款成功即寫入 card_draw_tasks）
            $spent = (float)DB::table('card_draw_tasks')
                ->where('user_id', $userId)
                ->where('card_sort_id', $cardSortId)
                ->where('created_at', '>=', $from)
                ->sum('total_cost');
            if ($spent < $cfg['threshold']) {
                return;
            }

            // 已有未過期鎖則不重複觸發
            $exists = DB::table(self::TABLE)
                ->where('card_sort_id', $cardSortId)
                ->where('unlock_at', '>', $now)
                ->exists();
            if ($exists) {
                return;
            }

            $unlockAt = date('Y-m-d H:i:s', $nowTs + $cfg['unlock_minutes'] * 60);
            // 唯一索引 (card_sort_id) + INSERT ... ON DUPLICATE KEY UPDATE：
            // 僅當舊鎖已過期時才覆蓋，併發場景下由行鎖保證只有一個請求命中
            DB::statement(
                'INSERT INTO `' . self::TABLE . '` (card_sort_id, locked_user_id, locked_at, unlock_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   locked_user_id = IF(unlock_at <= VALUES(updated_at), VALUES(locked_user_id), locked_user_id),
                   locked_at      = IF(unlock_at <= VALUES(updated_at), VALUES(locked_at), locked_at),
                   unlock_at      = IF(unlock_at <= VALUES(updated_at), VALUES(unlock_at), unlock_at),
                   updated_at     = VALUES(updated_at)',
                [$cardSortId, $userId, $now, $unlockAt, $now, $now]
            );
        } catch (\Throwable $e) {
            // 鎖池觸發失敗不影響本次抽卡，記日誌排查
            \Log::warning('CardSortLock::tryLockInTx exception', [
                'user_id' => $userId, 'card_sort_id' => $cardSortId, 'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 後台：當前被鎖卡池列表（unlock_at > now）
     * @return array
     */
    public static function adminCurrentLocks(): array
    {
        if (!self::hasLockTable()) {
            return [];
        }
        $now = date('Y-m-d H:i:s');
        $rows = DB::table(self::TABLE . ' as l')
            ->join('card_sort as s', 's.card_sort_id', '=', 'l.card_sort_id')
            ->leftJoin('users as u', 'u.user_id', '=', 'l.locked_user_id')
            ->where('l.unlock_at', '>', $now)
            ->orderBy('l.unlock_at', 'asc')
            ->get([
                'l.card_sort_id', 'l.locked_user_id', 'l.locked_at', 'l.unlock_at',
                's.card_sort_name', 'u.user_name as locked_nickname',
            ]);
        $list = [];
        $nowTs = time();
        foreach ($rows as $r) {
            $list[] = [
                'card_sort_id'    => (int)$r->card_sort_id,
                'card_sort_name'  => (string)($r->card_sort_name ?? ''),
                'locked_user_id'  => (int)$r->locked_user_id,
                'locked_nickname' => (string)($r->locked_nickname ?? ''),
                'locked_at'       => (string)$r->locked_at,
                'unlock_at'       => (string)$r->unlock_at,
                'remain_minutes'  => max(1, (int)ceil((strtotime((string)$r->unlock_at) - $nowTs) / 60)),
            ];
        }
        return $list;
    }

    /**
     * 後台：保存配置（寫入 app_settings，不存在則插入）
     * @param array $data
     * @return array 保存後的配置
     */
    public static function saveSettings(array $data): array
    {
        if (!self::hasTable('app_settings')) {
            return self::settings();
        }
        $now = date('Y-m-d H:i:s');
        $values = [
            'lock_pool_enabled'           => ((int)($data['lock_pool_enabled'] ?? 0) === 1) ? '1' : '0',
            'ranking_enabled'             => ((int)($data['ranking_enabled'] ?? 0) === 1) ? '1' : '0',
            'lock_pool_threshold'         => (string)max(0, (float)($data['lock_pool_threshold'] ?? 8000)),
            'lock_pool_window_minutes'    => (string)max(1, (int)($data['lock_pool_window_minutes'] ?? 30)),
            'lock_pool_unlock_minutes'    => (string)max(1, (int)($data['lock_pool_unlock_minutes'] ?? 30)),
        ];
        foreach ($values as $key => $value) {
            DB::statement(
                'INSERT INTO `app_settings` (`key`, `value`, `updated_at`) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_at` = VALUES(`updated_at`)',
                [$key, $value, $now]
            );
        }
        return self::settings();
    }
}
