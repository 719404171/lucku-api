<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

/**
 * 卡池解鎖條件
 * - 每日充值達標（當日 00:00 重置）
 * - 每日消費達標（當日 00:00 重置）
 * - 錢包餘額達標（即時）
 * - 連續簽到 N 天（從卡池創建/上架當天起算，達標後永久解鎖）
 * - 每日指定時間段內才可抽（支援多段、跨午夜）
 * 多個條件同時配置時需全部滿足（AND）。
 */
class CardSortUnlock extends Base
{
    const UNLOCK_TYPE_CHECKIN = 'checkin';

    /**
     * 卡池解鎖相關欄位
     * @return array
     */
    public static function unlockColumns()
    {
        return [
            'unlock_daily_recharge',
            'unlock_daily_consume',
            'unlock_wallet_balance',
            'unlock_checkin_days',
            'unlock_time_ranges',
        ];
    }

    /**
     * 是否已執行解鎖欄位遷移
     * @return bool
     */
    public static function hasUnlockColumns()
    {
        return self::hasColumnCached('card_sort', 'unlock_daily_recharge');
    }

    /**
     * 批量讀取卡池解鎖條件欄位，以 card_sort_id 為鍵
     * @param array $sortIds
     * @return array<int, object>
     */
    public static function rowsForSortIds(array $sortIds)
    {
        $sortIds = array_values(array_unique(array_filter(array_map('intval', $sortIds))));
        if (empty($sortIds)) {
            return [];
        }
        $columns = ['card_sort_id'];
        foreach (self::unlockColumns() as $column) {
            if (self::hasColumnCached('card_sort', $column)) {
                $columns[] = $column;
            }
        }
        if (count($columns) <= 1) {
            return [];
        }
        // 連續簽到按卡池抽卡入口開啟時間起算，需要 draw_enable_time / created_at
        if (self::hasColumnCached('card_sort', 'draw_enable_time')) {
            $columns[] = 'draw_enable_time';
        }
        if (self::hasColumnCached('card_sort', 'created_at')) {
            $columns[] = 'created_at';
        }
        $map = [];
        $rows = DB::table('card_sort')
            ->whereIn('card_sort_id', $sortIds)
            ->select($columns)
            ->get();
        foreach ($rows as $row) {
            $map[(int)$row->card_sort_id] = $row;
        }
        return $map;
    }

    /**
     * 解析時間段配置（支援 JSON 陣列、逗號/換行/分號分隔的字串）
     * 每段格式：HH:MM-HH:MM，start > end 視為跨午夜
     * @param mixed $value
     * @return array
     */
    public static function parseTimeRanges($value)
    {
        $items = [];
        if (is_string($value)) {
            $trim = trim($value);
            if ($trim === '') {
                return [];
            }
            if ($trim[0] === '[') {
                $decoded = json_decode($trim, true);
                if (is_array($decoded)) {
                    $value = $decoded;
                }
            }
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (is_array($item) && isset($item['start'], $item['end'])) {
                    $items[] = $item['start'] . '-' . $item['end'];
                } elseif (is_string($item)) {
                    $items[] = $item;
                }
            }
        } else {
            $items[] = (string)$value;
        }

        $ranges = [];
        foreach ($items as $item) {
            $tokens = preg_split('/[\r\n,，;；]+/u', $item);
            foreach ($tokens as $token) {
                $token = trim($token);
                if (!preg_match('/^(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})$/', $token, $m)) {
                    continue;
                }
                $sh = (int)$m[1];
                $sm = (int)$m[2];
                $eh = (int)$m[3];
                $em = (int)$m[4];
                if ($sh > 23 || $eh > 23 || $sm > 59 || $em > 59) {
                    continue;
                }
                $ranges[] = [
                    'start'     => sprintf('%02d:%02d', $sh, $sm),
                    'end'       => sprintf('%02d:%02d', $eh, $em),
                    'start_min' => $sh * 60 + $sm,
                    'end_min'   => $eh * 60 + $em,
                ];
            }
        }
        return $ranges;
    }

    /**
     * 把時間段配置統一存成 "HH:MM-HH:MM,HH:MM-HH:MM" 文字（空則 null）
     * @param mixed $value
     * @return string|null
     */
    public static function normalizeTimeRangesText($value)
    {
        $ranges = self::parseTimeRanges($value);
        if (empty($ranges)) {
            return null;
        }
        $parts = [];
        foreach ($ranges as $range) {
            $parts[] = $range['start'] . '-' . $range['end'];
        }
        return implode(',', $parts);
    }

    /**
     * 當前時間是否落在允許時間段內
     * @param array $ranges parseTimeRanges 的結果
     * @param int|null $nowMin 當前分鐘數（0-1439）
     * @return bool
     */
    public static function isInTimeRanges(array $ranges, $nowMin = null)
    {
        if (empty($ranges)) {
            return true;
        }
        if ($nowMin === null) {
            $nowMin = (int)date('G') * 60 + (int)date('i');
        }
        foreach ($ranges as $range) {
            if ($range['start_min'] <= $range['end_min']) {
                if ($nowMin >= $range['start_min'] && $nowMin <= $range['end_min']) {
                    return true;
                }
            } elseif ($nowMin >= $range['start_min'] || $nowMin <= $range['end_min']) {
                // 跨午夜：例如 22:00-02:00
                return true;
            }
        }
        return false;
    }

    /**
     * 當日成功充值金額合計
     * @param int $userId
     * @return float
     */
    public static function dailyRechargeSum($userId)
    {
        $userId = (int)$userId;
        if ($userId <= 0 || !self::hasTableCached('payment_recharge_log')) {
            return 0.0;
        }
        $query = DB::table('payment_recharge_log')
            ->where('user_id', $userId)
            ->where('created_at', '>=', date('Y-m-d 00:00:00'))
            ->where('created_at', '<=', date('Y-m-d 23:59:59'));
        if (self::hasColumnCached('payment_recharge_log', 'status')) {
            $query->where('status', 1);
        }
        return round((float)$query->sum('recharge_money'), 2);
    }

    /**
     * 當日消費金額合計（錢包抽卡 wallet_type=1、提現 wallet_type=3）
     * @param int $userId
     * @return float
     */
    public static function dailyConsumeSum($userId)
    {
        $userId = (int)$userId;
        if ($userId <= 0 || !self::hasTableCached('user_wallet_record')) {
            return 0.0;
        }
        $query = DB::table('user_wallet_record')
            ->where('user_id', $userId)
            ->whereIn('wallet_type', [1, 3])
            ->where('created_at', '>=', date('Y-m-d 00:00:00'))
            ->where('created_at', '<=', date('Y-m-d 23:59:59'));
        if (self::hasColumnCached('user_wallet_record', 'wastage_status')) {
            $query->where(function ($q) {
                $q->where('wastage_status', '<>', -1)->orWhereNull('wastage_status');
            });
        }
        $sum = $query->selectRaw('COALESCE(SUM(ABS(wallet_money)), 0) as total')->value('total');
        return round((float)$sum, 2);
    }

    /**
     * 用戶當前錢包餘額（金幣）
     * @param int $userId
     * @return float
     */
    public static function walletBalance($userId)
    {
        $userId = (int)$userId;
        if ($userId <= 0 || !self::hasTableCached('users')) {
            return 0.0;
        }
        return round((float)DB::table('users')->where('user_id', $userId)->value('user_balance'), 2);
    }

    /**
     * 計算連續簽到天數（截至今天；今天未簽到則從昨天往前算）
     * @param int $userId
     * @param int $maxDays 需要計算的最大天數（0 = 預設 60 天）
     * @return int
     */
    public static function consecutiveCheckInDays($userId, $maxDays = 0)
    {
        $userId = (int)$userId;
        if ($userId <= 0 || !self::hasTableCached('check_in')) {
            return 0;
        }
        $limit = $maxDays > 0 ? $maxDays + 1 : 60;
        $dates = DB::table('check_in')
            ->where('user_id', $userId)
            ->where('check_date', '<=', date('Y-m-d'))
            ->orderBy('check_date', 'desc')
            ->limit($limit)
            ->pluck('check_date')
            ->all();
        if (empty($dates)) {
            return 0;
        }
        $dateSet = [];
        foreach ($dates as $date) {
            $dateSet[substr((string)$date, 0, 10)] = true;
        }
        $cursor = date('Y-m-d');
        if (!isset($dateSet[$cursor])) {
            $cursor = date('Y-m-d', strtotime('-1 day'));
        }
        $streak = 0;
        while (isset($dateSet[$cursor])) {
            $streak++;
            $cursor = date('Y-m-d', strtotime($cursor . ' -1 day'));
        }
        return $streak;
    }

    /**
     * 計算「卡池抽卡入口開啟後」的連續簽到天數（截至今天；今天未簽到則從昨天往前算）
     * 只統計 check_date >= 卡池抽卡入口開啟日期（開關開啟當天）的簽到記錄，開啟當天簽到即算第 1 天；
     * 中途斷簽則從最近一段連續簽到重新計算。
     * @param int $userId
     * @param string $startDate 卡池抽卡入口開啟日期（Y-m-d）
     * @param int $maxDays 需要計算的最大天數（0 = 預設 60 天）
     * @return int
     */
    public static function consecutiveCheckInDaysSince($userId, $startDate, $maxDays = 0)
    {
        $userId = (int)$userId;
        $startDate = substr((string)$startDate, 0, 10);
        if ($userId <= 0 || $startDate === '' || !self::hasTableCached('check_in')) {
            return 0;
        }
        // 卡池尚未生效（開啟日期在今天之後）時不計入任何簽到
        if ($startDate > date('Y-m-d')) {
            return 0;
        }
        $limit = $maxDays > 0 ? $maxDays + 1 : 60;
        $dates = DB::table('check_in')
            ->where('user_id', $userId)
            ->where('check_date', '>=', $startDate)
            ->where('check_date', '<=', date('Y-m-d'))
            ->orderBy('check_date', 'desc')
            ->limit($limit)
            ->pluck('check_date')
            ->all();
        if (empty($dates)) {
            return 0;
        }
        // 起算日距今超過查詢上限時，無法確認是否連續，按 0 處理（避免誤判達標）
        $daysSinceStart = (int)floor((strtotime(date('Y-m-d')) - strtotime($startDate)) / 86400) + 1;
        if ($maxDays > 0 && $daysSinceStart > $limit) {
            return 0;
        }
        $dateSet = [];
        foreach ($dates as $date) {
            $dateSet[substr((string)$date, 0, 10)] = true;
        }
        $cursor = date('Y-m-d');
        if (!isset($dateSet[$cursor])) {
            $cursor = date('Y-m-d', strtotime('-1 day'));
        }
        $streak = 0;
        while (isset($dateSet[$cursor]) && $cursor >= $startDate) {
            $streak++;
            $cursor = date('Y-m-d', strtotime($cursor . ' -1 day'));
        }
        return $streak;
    }

    /**
     * 卡池的簽到起算日期（抽卡入口開關開啟時間 draw_enable_time，取日期部分）
     * 未記錄開啟時間（舊數據）時回退到 created_at
     * @param array|object $sort card_sort 行（需含 draw_enable_time / created_at）
     * @return string Y-m-d，取不到時返回空字串
     */
    public static function checkinStartDate($sort)
    {
        $value = null;
        if (is_array($sort)) {
            $value = $sort['draw_enable_time'] ?? null;
            if (empty($value)) {
                $value = $sort['created_at'] ?? null;
            }
        } elseif (is_object($sort)) {
            $value = $sort->draw_enable_time ?? null;
            if (empty($value)) {
                $value = $sort->created_at ?? null;
            }
        }
        if (empty($value)) {
            return '';
        }
        return substr((string)$value, 0, 10);
    }

    /**
     * 已透過連續簽到永久解鎖的卡池
     * @param int $userId
     * @return array card_sort_id => true
     */
    public static function unlockedCheckinSortIds($userId)
    {
        $userId = (int)$userId;
        $map = [];
        if ($userId <= 0 || !self::hasTableCached('card_sort_unlock_log')) {
            return $map;
        }
        $ids = DB::table('card_sort_unlock_log')
            ->where('user_id', $userId)
            ->where('unlock_type', self::UNLOCK_TYPE_CHECKIN)
            ->pluck('card_sort_id')
            ->all();
        foreach ($ids as $id) {
            $map[(int)$id] = true;
        }
        return $map;
    }

    /**
     * 構建用戶當日解鎖進度上下文
     * @param int $userId
     * @param int $maxCheckinDays 卡池中最大的連續簽到要求天數
     * @param array $checkinStartDates card_sort_id => 卡池抽卡入口開啟日期（Y-m-d），用於按卡池起算連續簽到
     * @return array
     */
    public static function buildContext($userId, $maxCheckinDays = 0, array $checkinStartDates = [])
    {
        $userId = (int)$userId;
        return [
            'user_id'          => $userId,
            'daily_recharge'   => self::dailyRechargeSum($userId),
            'daily_consume'    => self::dailyConsumeSum($userId),
            'wallet_balance'   => self::walletBalance($userId),
            'checkin_days'     => self::consecutiveCheckInDays($userId, $maxCheckinDays),
            'checkin_start_dates' => $checkinStartDates,
            'checkin_unlocked' => self::unlockedCheckinSortIds($userId),
            'now_min'          => (int)date('G') * 60 + (int)date('i'),
        ];
    }

    /**
     * 評估單個卡池的解鎖狀態
     * @param array|object $sort card_sort 行（需含 unlock_* 欄位）
     * @param array $context buildContext 的結果
     * @return array {ok:bool,msg:string,conditions:array}
     */
    public static function evaluateSort($sort, array $context)
    {
        $get = function ($key, $default = null) use ($sort) {
            if (is_array($sort)) {
                return array_key_exists($key, $sort) ? $sort[$key] : $default;
            }
            return isset($sort->$key) ? $sort->$key : $default;
        };
        $formatMoney = function ($value) {
            return number_format((float)$value, 2, '.', '');
        };

        $conditions = [];
        $ok = true;
        $msg = '';

        // 每日充值
        $requiredRecharge = round((float)$get('unlock_daily_recharge', 0), 2);
        if ($requiredRecharge > 0) {
            $current = round((float)$context['daily_recharge'], 2);
            $pass = $current + 0.00001 >= $requiredRecharge;
            $conditions[] = ['type' => 'daily_recharge', 'required' => $requiredRecharge, 'current' => $current, 'ok' => $pass];
            if (!$pass) {
                $ok = false;
                if ($msg === '') {
                    $msg = __('api.unlock_daily_recharge_required', ['amount' => $formatMoney($requiredRecharge), 'current' => $formatMoney($current)]);
                }
            }
        }

        // 每日消費
        $requiredConsume = round((float)$get('unlock_daily_consume', 0), 2);
        if ($requiredConsume > 0) {
            $current = round((float)$context['daily_consume'], 2);
            $pass = $current + 0.00001 >= $requiredConsume;
            $conditions[] = ['type' => 'daily_consume', 'required' => $requiredConsume, 'current' => $current, 'ok' => $pass];
            if (!$pass) {
                $ok = false;
                if ($msg === '') {
                    $msg = __('api.unlock_daily_consume_required', ['amount' => $formatMoney($requiredConsume), 'current' => $formatMoney($current)]);
                }
            }
        }

        // 錢包餘額
        $requiredBalance = round((float)$get('unlock_wallet_balance', 0), 2);
        if ($requiredBalance > 0) {
            $current = round((float)$context['wallet_balance'], 2);
            $pass = $current + 0.00001 >= $requiredBalance;
            $conditions[] = ['type' => 'wallet_balance', 'required' => $requiredBalance, 'current' => $current, 'ok' => $pass];
            if (!$pass) {
                $ok = false;
                if ($msg === '') {
                    $msg = __('api.unlock_wallet_balance_required', ['amount' => $formatMoney($requiredBalance), 'current' => $formatMoney($current)]);
                }
            }
        }

        // 連續簽到（達標後永久解鎖）：從卡池抽卡入口開啟當天起算，歷史簽到不計入
        $requiredDays = (int)$get('unlock_checkin_days', 0);
        if ($requiredDays > 0) {
            $sid = (int)$get('card_sort_id', 0);
            $startDates = isset($context['checkin_start_dates']) && is_array($context['checkin_start_dates'])
                ? $context['checkin_start_dates'] : [];
            if (array_key_exists($sid, $startDates)) {
                $startDate = $startDates[$sid];
            } else {
                $startDate = self::checkinStartDate($sort);
            }
            $days = self::consecutiveCheckInDaysSince($context['user_id'] ?? 0, $startDate, $requiredDays);
            $unlocked = !empty($context['checkin_unlocked'][$sid]) || $days >= $requiredDays;
            $conditions[] = [
                'type'     => 'checkin',
                'required' => $requiredDays,
                'current'  => min($days, $requiredDays),
                'ok'       => $unlocked,
            ];
            if (!$unlocked) {
                $ok = false;
                if ($msg === '') {
                    $msg = __('api.unlock_checkin_required', ['days' => $requiredDays, 'current' => min($days, $requiredDays)]);
                }
            }
        }

        // 每日時間段
        $ranges = self::parseTimeRanges($get('unlock_time_ranges'));
        if (!empty($ranges)) {
            $pass = self::isInTimeRanges($ranges, isset($context['now_min']) ? (int)$context['now_min'] : null);
            $timeText = [];
            foreach ($ranges as $range) {
                $timeText[] = $range['start'] . '-' . $range['end'];
            }
            $timeText = implode(',', $timeText);
            $conditions[] = ['type' => 'time', 'required' => $timeText, 'current' => date('H:i'), 'ok' => $pass];
            if (!$pass) {
                $ok = false;
                if ($msg === '') {
                    $msg = __('api.unlock_time_required', ['time' => $timeText]);
                }
            }
        }

        return ['ok' => $ok, 'msg' => $msg, 'conditions' => $conditions];
    }

    /**
     * 抽卡前校驗：返回是否可抽及未達標提示
     * @param int $userId
     * @param int $cardSortId
     * @return array {ok:bool,msg:string,conditions:array}
     */
    public static function check($userId, $cardSortId)
    {
        $empty = ['ok' => true, 'msg' => '', 'conditions' => []];
        $cardSortId = (int)$cardSortId;
        if ($cardSortId <= 0 || !self::hasUnlockColumns()) {
            return $empty;
        }
        $columns = ['card_sort_id'];
        foreach (self::unlockColumns() as $column) {
            if (self::hasColumnCached('card_sort', $column)) {
                $columns[] = $column;
            }
        }
        if (self::hasColumnCached('card_sort', 'draw_enable_time')) {
            $columns[] = 'draw_enable_time';
        }
        if (self::hasColumnCached('card_sort', 'created_at')) {
            $columns[] = 'created_at';
        }
        if (count($columns) <= 1) {
            return $empty;
        }
        $row = DB::table('card_sort')->where('card_sort_id', $cardSortId)->select($columns)->first();
        if (empty($row)) {
            return $empty;
        }
        $startDates = [];
        $startDates[$cardSortId] = self::checkinStartDate($row);
        $context = self::buildContext($userId, (int)($row->unlock_checkin_days ?? 0), $startDates);
        return self::evaluateSort($row, $context);
    }

    /**
     * 簽到成功後處理「連續簽到解鎖」：達標寫解鎖記錄
     * 需在調用方的事務內執行
     * @param int $userId
     * @return array 本次解鎖的卡池 [{card_sort_id,days}]
     */
    public static function handleCheckIn($userId)
    {
        $result = [];
        $userId = (int)$userId;
        if ($userId <= 0 || !self::hasUnlockColumns() || !self::hasTableCached('card_sort_unlock_log')) {
            return $result;
        }
        $columns = ['card_sort_id', 'unlock_checkin_days'];
        if (self::hasColumnCached('card_sort', 'draw_enable_time')) {
            $columns[] = 'draw_enable_time';
        }
        if (self::hasColumnCached('card_sort', 'created_at')) {
            $columns[] = 'created_at';
        }
        $rows = DB::table('card_sort')
            ->where('status', '<>', -1)
            ->where('unlock_checkin_days', '>', 0)
            ->select($columns)
            ->get();
        if ($rows->isEmpty()) {
            return $result;
        }
        $unlocked = self::unlockedCheckinSortIds($userId);
        $now = date('Y-m-d H:i:s');
        foreach ($rows as $row) {
            $sid = (int)$row->card_sort_id;
            $days = (int)$row->unlock_checkin_days;
            if ($days <= 0 || !empty($unlocked[$sid])) {
                continue;
            }
            // 從該卡池抽卡入口開啟當天起算連續簽到天數，歷史簽到不計入
            $startDate = self::checkinStartDate($row);
            $streak = self::consecutiveCheckInDaysSince($userId, $startDate, $days);
            if ($streak < $days) {
                continue;
            }
            $inserted = DB::table('card_sort_unlock_log')->insertOrIgnore([
                'user_id'     => $userId,
                'card_sort_id'=> $sid,
                'unlock_type' => self::UNLOCK_TYPE_CHECKIN,
                'remark'      => '連續簽到' . $streak . '天解鎖卡池',
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            if (!$inserted) {
                continue;
            }
            $result[] = ['card_sort_id' => $sid, 'days' => $days];
        }
        return $result;
    }
}
