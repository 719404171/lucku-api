<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CardSortLock;
use Illuminate\Http\Request;

/**
 * 後台-抽卡鎖池與排行榜設置 / 當前被鎖卡池列表
 */
class CardSortLockController extends Controller
{
    /**
     * 獲取抽卡鎖池與排行榜配置
     */
    public function getLockSettingWeb(Request $request)
    {
        $cfg = CardSortLock::settings();
        return $this->success(__('web.success'), [
            'lock_pool_enabled'        => $cfg['enabled'] ? 1 : 0,
            'ranking_enabled'          => $cfg['ranking_enabled'] ? 1 : 0,
            'lock_pool_threshold'      => $cfg['threshold'],
            'lock_pool_window_minutes' => $cfg['window_minutes'],
            'lock_pool_unlock_minutes' => $cfg['unlock_minutes'],
        ]);
    }

    /**
     * 保存抽卡鎖池與排行榜配置
     */
    public function editLockSettingWeb(Request $request)
    {
        $lockEnabled = $request->post('lock_pool_enabled', 0);
        $rankingEnabled = $request->post('ranking_enabled', 0);
        $threshold = $request->post('lock_pool_threshold', 8000);
        $windowMinutes = $request->post('lock_pool_window_minutes', 30);
        $unlockMinutes = $request->post('lock_pool_unlock_minutes', 30);

        if (!in_array((int)$lockEnabled, [0, 1], true) || !in_array((int)$rankingEnabled, [0, 1], true)) {
            return $this->error(__('web.param_error'));
        }
        if (!is_numeric($threshold) || (float)$threshold < 0) {
            return $this->error(__('web.param_error'));
        }
        if (!is_numeric($windowMinutes) || (int)$windowMinutes < 1) {
            return $this->error(__('web.param_error'));
        }
        if (!is_numeric($unlockMinutes) || (int)$unlockMinutes < 1) {
            return $this->error(__('web.param_error'));
        }

        $saved = CardSortLock::saveSettings([
            'lock_pool_enabled'        => (int)$lockEnabled,
            'ranking_enabled'          => (int)$rankingEnabled,
            'lock_pool_threshold'      => (float)$threshold,
            'lock_pool_window_minutes' => (int)$windowMinutes,
            'lock_pool_unlock_minutes' => (int)$unlockMinutes,
        ]);

        return $this->success(__('web.success'), [
            'lock_pool_enabled'        => $saved['enabled'] ? 1 : 0,
            'ranking_enabled'          => $saved['ranking_enabled'] ? 1 : 0,
            'lock_pool_threshold'      => $saved['threshold'],
            'lock_pool_window_minutes' => $saved['window_minutes'],
            'lock_pool_unlock_minutes' => $saved['unlock_minutes'],
        ]);
    }

    /**
     * 當前被鎖卡池列表（誰鎖的、何時到期）
     */
    public function getCurrentLockListWeb(Request $request)
    {
        return $this->success(__('web.success'), CardSortLock::adminCurrentLocks());
    }
}
