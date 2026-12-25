<template>
  <div class="app-container">
    <el-card shadow="never">
      <div slot="header" class="clearfix">
        <span>{{ $t('cardLock.title') }}</span>
      </div>
      <el-alert :title="$t('cardLock.tip')" type="info" :closable="false" show-icon style="margin-bottom:20px" />
      <el-form ref="form" :model="form" label-width="200px" style="max-width:720px">
        <el-form-item :label="$t('cardLock.lockPoolEnabled')">
          <el-switch v-model="form.lock_pool_enabled" :active-value="1" :inactive-value="0" />
        </el-form-item>
        <el-form-item :label="$t('cardLock.rankingEnabled')">
          <el-switch v-model="form.ranking_enabled" :active-value="1" :inactive-value="0" />
        </el-form-item>
        <el-form-item :label="$t('cardLock.threshold')">
          <el-input-number v-model="form.lock_pool_threshold" :min="0" :step="100" controls-position="right" />
        </el-form-item>
        <el-form-item :label="$t('cardLock.windowMinutes')">
          <el-input-number v-model="form.lock_pool_window_minutes" :min="1" :step="1" controls-position="right" />
        </el-form-item>
        <el-form-item :label="$t('cardLock.unlockMinutes')">
          <el-input-number v-model="form.lock_pool_unlock_minutes" :min="1" :step="1" controls-position="right" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :loading="isLoading" @click="submit">{{ $t('cardLock.save') }}</el-button>
          <el-button @click="getCurrentLocks">{{ $t('cardLock.refreshLocks') }}</el-button>
        </el-form-item>
      </el-form>
    </el-card>

    <el-card shadow="never" style="margin-top:20px">
      <div slot="header" class="clearfix">
        <span>{{ $t('cardLock.currentLocks') }}</span>
      </div>
      <el-table :data="lockList" border v-loading="isLoadList">
        <el-table-column prop="card_sort_name" :label="$t('cardLock.sortName')" min-width="160" />
        <el-table-column prop="locked_nickname" :label="$t('cardLock.lockedUser')" min-width="140" />
        <el-table-column prop="locked_user_id" :label="$t('cardLock.userId')" width="120" />
        <el-table-column prop="locked_at" :label="$t('cardLock.lockedAt')" min-width="180" />
        <el-table-column prop="unlock_at" :label="$t('cardLock.unlockAt')" min-width="180" />
        <el-table-column prop="remain_minutes" :label="$t('cardLock.remainMinutes')" width="130" />
      </el-table>
    </el-card>
  </div>
</template>

<script>
import { getCardLockSetting, editCardLockSetting, getCardLockList } from '@/api'
export default {
  name: 'CardLockSetting',
  data() {
    return {
      isLoading: false,
      isLoadList: false,
      form: {
        lock_pool_enabled: 0,
        ranking_enabled: 0,
        lock_pool_threshold: 8000,
        lock_pool_window_minutes: 30,
        lock_pool_unlock_minutes: 30
      },
      lockList: []
    }
  },
  created() {
    this.getSetting()
    this.getCurrentLocks()
  },
  methods: {
    async getSetting() {
      try {
        this.isLoading = true
        const { results } = await getCardLockSetting()
        if (results) {
          this.form.lock_pool_enabled = Number(results.lock_pool_enabled) === 1 ? 1 : 0
          this.form.ranking_enabled = Number(results.ranking_enabled) === 1 ? 1 : 0
          this.form.lock_pool_threshold = Number(results.lock_pool_threshold) || 0
          this.form.lock_pool_window_minutes = Number(results.lock_pool_window_minutes) || 30
          this.form.lock_pool_unlock_minutes = Number(results.lock_pool_unlock_minutes) || 30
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
        await editCardLockSetting({
          lock_pool_enabled: this.form.lock_pool_enabled,
          ranking_enabled: this.form.ranking_enabled,
          lock_pool_threshold: this.form.lock_pool_threshold,
          lock_pool_window_minutes: this.form.lock_pool_window_minutes,
          lock_pool_unlock_minutes: this.form.lock_pool_unlock_minutes
        })
        this.$message({ message: this.$t('cardLock.saveSuccess'), type: 'success' })
        this.getSetting()
      } catch (error) {
        console.log(error)
      } finally {
        this.isLoading = false
      }
    },
    async getCurrentLocks() {
      try {
        this.isLoadList = true
        const { results } = await getCardLockList()
        this.lockList = Array.isArray(results) ? results : []
      } catch (error) {
        console.log(error)
      } finally {
        this.isLoadList = false
      }
    }
  }
}
</script>
