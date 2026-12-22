<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InvitationService;
use Illuminate\Http\Request;

/**
 * 個人專屬邀請碼（用戶端）
 */
class UserInvitationController extends Controller
{
    /**
     * 校驗專屬邀請碼（註冊頁即時校驗，公開接口）
     */
    public function verifyInviteCode(Request $request)
    {
        $code = trim((string)($request->post('invite_code') ?? $request->post('code') ?? ''));
        if ($code === '') {
            return $this->parametersError(__('api.param_error'));
        }
        $result = InvitationService::validateForRegister($code);
        if (!$result['ok']) {
            return $this->error(__('api.' . $result['error']));
        }
        return $this->success(__('api.invite_code_valid'), [
            'valid' => true,
            'invite_code' => $result['code'],
        ]);
    }

    /**
     * 我的邀請信息（僅返回當前登錄用戶自己的邀請碼）
     */
    public function getMyInviteInfo(Request $request)
    {
        $user = auth('api')->user();
        if (empty($user)) {
            return $this->error(__('api.no_login'));
        }
        $info = InvitationService::getMyInviteInfo((int)$user->user_id);
        return $this->success(__('api.list_success'), $info);
    }

    /**
     * 我的邀請記錄（分頁）
     */
    public function getMyInviteList(Request $request)
    {
        $user = auth('api')->user();
        if (empty($user)) {
            return $this->error(__('api.no_login'));
        }
        $page = max(1, (int)$request->post('page', 1));
        $limit = max(1, min(100, (int)$request->post('limit', 10)));
        $data = InvitationService::getMyInviteList((int)$user->user_id, $page, $limit);
        return $this->success(__('api.list_success'), $data);
    }
}
