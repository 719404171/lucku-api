<template>
  <div class="app-container">
    <div class="df aic mb20" v-if="device==='desktop'">
      <el-popover class="mlr10" placement="bottom" trigger="click">
        <ProForm ref="searchForm" :config="SFC"></ProForm>
        <el-button type="primary" @click="onSearch('InviteLog')">{{$t('common.confirm')}}</el-button>
        <el-button type="primary" icon="el-icon-search" slot="reference">{{ $t('common.search') }}</el-button>
      </el-popover>
      <el-button type="primary" icon="el-icon-refresh" plain @click="getList('InviteLog')"></el-button>
      <el-form label-suffix="：" inline class="ml20">
        <el-form-item :label="$t('inviteLog.totalCoin')">{{ summary.total_coin }}</el-form-item>
        <el-form-item :label="$t('inviteLog.totalDiamond')">{{ summary.total_diamond }}</el-form-item>
      </el-form>
    </div>
    <div class="df aic mb20" v-else>
      <el-popover class="mlr10" placement="bottom" trigger="click">
        <ProForm ref="searchForm" :config="SFC"></ProForm>
        <el-button type="primary" @click="onSearch('InviteLog')">{{$t('common.confirm')}}</el-button>
        <el-button type="primary" icon="el-icon-search" slot="reference"></el-button>
      </el-popover>
      <el-button type="primary" icon="el-icon-refresh" plain @click="getList('InviteLog')"></el-button>
    </div>

    <ProTable index border :is-loading="isLoading" :data="list" :page="page" :column="column"
      :column-attr="{ invite_code: { minWidth: '120px' }, inviter_email: { minWidth: '180px' }, invitee_email: { minWidth: '180px' }, created_at: { minWidth: '150px' } }"
      @page-change="onPageChange('InviteLog', $event)">
      <template #reward_coin="{row}"><span style="color:#409eff;font-weight:600;">{{ row.reward_coin != null ? row.reward_coin : 0 }}</span></template>
      <template #reward_diamond="{row}"><span style="color:#e6a23c;font-weight:600;">{{ row.reward_diamond != null ? row.reward_diamond : 0 }}</span></template>
      <template #status="{row}">
        <el-tag v-if="row.status == 1" type="success">{{ $t('inviteLog.st1') }}</el-tag>
        <el-tag v-else-if="row.status == 2" type="danger">{{ $t('inviteLog.st2') }}</el-tag>
        <el-tag v-else type="warning">{{ $t('inviteLog.st0') }}</el-tag>
      </template>
    </ProTable>
  </div>
</template>

<script>
import api from '@/api'
import { inviteLog } from '@/form'
import paging from '@/mixins/paging'
export default {
  name: 'InviteLog',
  mixins: [paging],
  data() {
    return {
      SFC: inviteLog,
      summary: { total_coin: '0.00', total_diamond: '0.00' },
      column: {
        log_id: 'inviteLog.logId',
        invite_code: 'inviteLog.code',
        inviter_id: 'inviteLog.inviterId',
        inviter_name: 'inviteLog.inviterName',
        inviter_email: 'inviteLog.inviterEmail',
        invitee_id: 'inviteLog.inviteeId',
        invitee_name: 'inviteLog.inviteeName',
        invitee_email: 'inviteLog.inviteeEmail',
        reward_coin: 'inviteLog.rewardCoin',
        reward_diamond: 'inviteLog.rewardDiamond',
        status: 'inviteLog.status',
        created_at: 'inviteLog.createdAt',
        rewarded_at: 'inviteLog.rewardedAt'
      }
    }
  },
  created() {
    this.getList('InviteLog')
  },
  methods: {
    async getList(name, { page = 1, limit = 10, ...elseParams } = {}) {
      try {
        this.isLoading = true
        const { results } = await api.reqInviteLog({ page, limit, ...elseParams })
        this.list = results.data || []
        this.page.current = page
        this.page.size = limit
        this.page.total = results.count || 0
        this.summary = {
          total_coin: results.total_coin || '0.00',
          total_diamond: results.total_diamond || '0.00'
        }
      } catch (error) {
        console.log(error)
      } finally {
        this.isLoading = false
      }
    }
  }
}
</script>
