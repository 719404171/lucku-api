<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserInvitationLog;
use App\Services\InvitationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 後台-個人專屬邀請設置 / 邀請記錄
 */
class UserInvitationController extends Controller
{
    /**
     * 獲取邀請設置
     */
    public function getInviteSettingWeb(Request $request)
    {
        return $this->success(__('web.success'), InvitationService::getSettings());
    }

    /**
     * 保存邀請設置
     */
    public function editInviteSettingWeb(Request $request)
    {
        $enabled = (int)$request->post('invite_enabled', 1);
        $coin = (int)$request->post('invite_reward_coin', 25);
        $diamond = (int)$request->post('invite_reward_diamond', 0);

        if (!in_array($enabled, [0, 1], true) || $coin < 0 || $diamond < 0) {
            return $this->error(__('web.param_error'));
        }

        $row = DB::table('shop_setting')->where('shop_status', '<>', -1)->orderBy('shop_id', 'asc')->first();
        if (empty($row)) {
            return $this->error(__('web.network_error'));
        }

        DB::table('shop_setting')->where('shop_id', $row->shop_id)->update([
            'invite_enabled' => $enabled,
            'invite_reward_coin' => $coin,
            'invite_reward_diamond' => $diamond,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->success(__('web.success'), [
            'invite_enabled' => $enabled,
            'invite_reward_coin' => $coin,
            'invite_reward_diamond' => $diamond,
        ]);
    }

    /**
     * 獲取邀請記錄列表
     */
    public function getInviteLogListWeb(Request $request)
    {
        $model = new UserInvitationLog();
        $datas = $model->getListWeb($request->post());
        return $this->success(__('web.success'), $datas);
    }
}
