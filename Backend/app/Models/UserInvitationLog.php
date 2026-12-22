<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * 個人專屬邀請記錄
 */
class UserInvitationLog extends Model
{
    protected $table = 'user_invitation_logs';
    protected $primaryKey = 'log_id';
    public $timestamps = true;

    protected $fillable = [
        'inviter_id',
        'invitee_id',
        'invite_code',
        'reward_coin',
        'reward_diamond',
        'status',
        'register_ip',
        'rewarded_at',
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    /**
     * 後台-邀請記錄列表
     */
    public function getListWeb($data)
    {
        $limit = empty($data['limit']) ? 10 : max(1, (int)$data['limit']);
        $page = max(1, (int)($data['page'] ?? 1));
        $offset = ($page - 1) * $limit;

        $inviterKeyword = trim((string)($data['inviter_keyword'] ?? ''));
        $inviteeKeyword = trim((string)($data['invitee_keyword'] ?? ''));
        $code = trim((string)($data['invite_code'] ?? $data['code'] ?? ''));
        $status = $data['status'] ?? null;
        $startTime = '';
        $endTime = '';
        if (!empty($data['time']) && is_array($data['time'])) {
            $startTime = (string)($data['time'][0] ?? '');
            $endTime = (string)($data['time'][1] ?? '');
        }

        $build = function () use ($inviterKeyword, $inviteeKeyword, $code, $status, $startTime, $endTime) {
            $query = DB::table('user_invitation_logs as l')
                ->join('users as ui', 'ui.user_id', '=', 'l.inviter_id')
                ->join('users as ue', 'ue.user_id', '=', 'l.invitee_id');

            if ($inviterKeyword !== '') {
                $kw = '%' . $inviterKeyword . '%';
                $query->where(function ($q) use ($kw) {
                    $q->where('ui.user_name', 'like', $kw)
                        ->orWhere('ui.user_email', 'like', $kw)
                        ->orWhere('ui.user_phone', 'like', $kw)
                        ->orWhere('ui.user_id', 'like', $kw);
                });
            }
            if ($inviteeKeyword !== '') {
                $kw = '%' . $inviteeKeyword . '%';
                $query->where(function ($q) use ($kw) {
                    $q->where('ue.user_name', 'like', $kw)
                        ->orWhere('ue.user_email', 'like', $kw)
                        ->orWhere('ue.user_phone', 'like', $kw)
                        ->orWhere('ue.user_id', 'like', $kw);
                });
            }
            if ($code !== '') {
                $query->where('l.invite_code', 'like', '%' . $code . '%');
            }
            if ($status !== null && $status !== '') {
                $query->where('l.status', (int)$status);
            }
            if ($startTime !== '') {
                $query->where('l.created_at', '>=', $startTime);
            }
            if ($endTime !== '') {
                $query->where('l.created_at', '<=', $endTime);
            }
            return $query;
        };

        $rows = $build()
            ->select(
                'l.log_id',
                'l.inviter_id',
                'l.invitee_id',
                'l.invite_code',
                'l.reward_coin',
                'l.reward_diamond',
                'l.status',
                'l.register_ip',
                'l.created_at',
                'l.rewarded_at',
                'ui.user_name as inviter_name',
                'ui.user_email as inviter_email',
                'ui.user_phone as inviter_phone',
                'ue.user_name as invitee_name',
                'ue.user_email as invitee_email',
                'ue.user_phone as invitee_phone'
            )
            ->orderBy('l.log_id', 'desc')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(function ($row) {
                return (array)$row;
            })
            ->toArray();

        $datas['data'] = $rows;
        $datas['count'] = $build()->count();
        $datas['total_coin'] = number_format((float)$build()->sum('l.reward_coin'), 2, '.', '');
        $datas['total_diamond'] = number_format((float)$build()->sum('l.reward_diamond'), 2, '.', '');
        return $datas;
    }
}
