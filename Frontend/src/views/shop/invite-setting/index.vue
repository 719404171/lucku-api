<template>
  <div class="app-container">
    <el-card shadow="never">
      <div slot="header" class="clearfix">
        <span>{{ $t('inviteSetting.title') }}</span>
      </div>
      <el-alert :title="$t('inviteSetting.rewardTip')" type="info" :closable="false" show-icon style="margin-bottom:20px" />
      <el-form ref="form" :model="form" label-width="200px" style="max-width:680px">
        <el-form-item :label="$t('inviteSetting.enabled')">
          <el-switch v-model="form.invite_enabled" :active-value="1" :inactive-value="0" />
        </el-form-item>
        <el-form-item :label="$t('inviteSetting.rewardCoin')">
          <el-input-number v-model="form.invite_reward_coin" :min="0" :step="5" controls-position="right" />
        </el-form-item>
        <el-form-item :label="$t('inviteSetting.rewardDiamond')">
          <el-input-number v-model="form.invite_reward_diamond" :min="0" :step="1" controls-position="right" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :loading="isLoading" @click="submit">{{ $t('inviteSetting.save') }}</el-button>
        </el-form-item>
      </el-form>
    </el-card>
  </div>
</template>

<script>
import { getInviteSetting, editInviteSetting } from '@/api'
export default {
  name: 'InviteSetting',
  data() {
    return {
      isLoading: false,
      form: {
        invite_enabled: 1,
        invite_reward_coin: 25,
        invite_reward_diamond: 0
      }
    }
  },
  created() {
    this.getSetting()
  },
  methods: {
    async getSetting() {
      try {
        this.isLoading = true
        const { results } = await getInviteSetting()
        if (results) {
          this.form.invite_enabled = Number(results.invite_enabled) === 0 ? 0 : 1
          this.form.invite_reward_coin = Number(results.invite_reward_coin) || 0
          this.form.invite_reward_diamond = Number(results.invite_reward_diamond) || 0
        }
      } catch (error) {
        console.log(error)
      } finally {
        this.isLoading = false
      }
    },
    async submit() {
      try {
        this.isLoading = true
        await editInviteSetting({
          invite_enabled: this.form.invite_enabled,
          invite_reward_coin: this.form.invite_reward_coin,
          invite_reward_diamond: this.form.invite_reward_diamond
        })
        this.$message({ message: this.$t('inviteSetting.saveSuccess'), type: 'success' })
      } catch (error) {
        console.log(error)
      } finally {
        this.isLoading = false
      }
    }
  }
}
</script>
