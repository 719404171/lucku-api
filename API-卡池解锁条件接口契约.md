# 卡池解锁条件 APP 接口契约

> 适用：APP 端卡池列表、卡池详情、抽卡、签到页面展示与处理「每日充值 / 每日消费 / 钱包余额 / 连续签到 / 每日时间段」解锁条件。
> 多条件同时配置时需**全部满足（AND）**才可抽卡。
> 本次已取消「连续签到达标奖励金币」，签到只解锁卡池，不再发放金币。

---

## 0. 通用约定

- 全部为 `POST`，请求体 `application/json` 或 `form-data` 均可。
- 需要登录态的接口在 Header 带 `Authorization: Bearer {access_token}`。
- 统一响应结构：

```json
{
  "status": 200,
  "msg": "获取列表成功 ！！",
  "results": { }
}
```

- 状态码：`200` 成功、`500` 业务失败、`501` 参数错误、`405` 未登录、`400` 无操作权限。
- 列表/详情接口未登录也可访问；未登录时用户进度按 0 计算，需要用户进度的卡池会返回 `unlock_ok = 0`。
- 每日类条件按服务器时区 `Asia/Shanghai` 的当天 `00:00 ~ 23:59:59` 统计，每日 0 点自动重置。

---

## 1. 接口总览

| 接口 | 用途 | 本次变化 |
|---|---|---|
| `POST /api/getCardSort` | 卡池列表 | 新增 `unlock_ok`、`unlock_msg`、`unlock_conditions`，并在未解锁时把 `max_draw_count` 置 0 |
| `POST /api/getCardSortByBrand` | 按品牌/标签筛选卡池 | 同上 |
| `POST /api/getCardsBySort` | 卡池详情 | 新增 `unlock_ok`、`unlock_msg`、`unlock_conditions`，并在未解锁时把 `max_draw_count` 置 0 |
| `POST /api/confirmDrawOrder` | 抽卡 | 未解锁时返回 `status=500`，`results.unlock_conditions` 带进度 |
| `POST /api/userCheckIn` | 每日签到 | 签到达标会自动写入卡池解锁记录；不再发放金币 |

> 本次**没有新增必传参数**，APP 原有请求参数保持不变。

---

## 2. 卡池列表

### 2.1 `POST /api/getCardSort`

**请求参数**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| page | int | 是 | 页码，从 1 开始 |
| limit | int | 是 | 每页数量 |
| tag | string | 否 | 按卡池标签筛选 |

> 用户身份从 Token 解析，无需传 `user_id`。

**响应中与解锁条件相关的字段（`results.data[]` 每一项）**

| 字段 | 类型 | 说明 |
|---|---|---|
| unlock_ok | int | `1` 已解锁可抽；`0` 未解锁，APP 应置灰抽卡按钮 |
| unlock_msg | string | 未解锁时可直接展示的提示文案；已解锁为空字符串 |
| unlock_conditions | array | 已配置的解锁条件及当前进度，结构见第 6 节；空数组表示无解锁限制 |
| max_draw_count | int | 本次可选最大张数；未解锁、会员等级不符、无库存等情况下为 `0` |

**响应示例**

```json
{
  "status": 200,
  "msg": "获取列表成功 ！！",
  "results": {
    "AllCount": 1,
    "count": 1,
    "currentPage": 1,
    "limit": 10,
    "lastPage": 1,
    "data": [
      {
        "card_sort_id": 57,
        "card_sort_name": "每日限定卡池",
        "card_draw_price": "100.00",
        "draw_limit_per_user": 0,
        "daily_draw_limit": 10,
        "member_level_limits": [],
        "member_level_ok": 1,
        "draw_remaining": -1,
        "draw_today_remaining": 8,
        "max_draw_count": 0,
        "unlock_ok": 0,
        "unlock_msg": "該卡池需當日充值滿 500.00 才可抽取，今日已充值 100.00！",
        "unlock_conditions": [
          { "type": "daily_recharge", "required": 500, "current": 100, "ok": false },
          { "type": "checkin", "required": 10, "current": 10, "ok": true }
        ]
      }
    ]
  }
}
```

### 2.2 `POST /api/getCardSortByBrand`

**请求参数**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| page | int | 是 | 页码，从 1 开始 |
| limit | int | 是 | 每页数量 |
| brand | string | 否 | 品牌；为空时返回全部卡池 |
| tag | string | 否 | 标签，优先级高于 brand |

响应字段与 `getCardSort` 一致，同样包含 `unlock_ok`、`unlock_msg`、`unlock_conditions`、`max_draw_count`。

---

## 3. 卡池详情

`POST /api/getCardsBySort`

**请求参数**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| card_sort_id | int | 是 | 卡池 ID |
| page | int | 是 | 页码，从 1 开始 |
| limit | int | 是 | 每页数量 |

**响应中新增/相关字段（`results` 内）**

| 字段 | 类型 | 说明 |
|---|---|---|
| unlock_ok | int | `1` 已解锁；`0` 未解锁 |
| unlock_msg | string | 未解锁提示文案；已解锁为空字符串 |
| unlock_conditions | array | 解锁条件及当前进度，结构见第 6 节 |
| max_draw_count | int | 本次可选最大张数；`unlock_ok = 0` 时为 `0` |

**响应示例**

```json
{
  "status": 200,
  "msg": "获取列表成功 ！！",
  "results": {
    "card_draw_price": 100,
    "max_draw_count": 0,
    "unlock_ok": 0,
    "unlock_msg": "該卡池需錢包餘額達到 1000.00 才可抽取，當前餘額 300.00！",
    "unlock_conditions": [
      { "type": "wallet_balance", "required": 1000, "current": 300, "ok": false }
    ],
    "data": { }
  }
}
```

---

## 4. 抽卡

`POST /api/confirmDrawOrder`

**请求参数（不变）**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| card_sort_id | int | 是 | 卡池 ID |
| count | int | 是 | 本次抽取张数 N |

> 需要登录；接口有 3 秒防重复提交。
> 抽卡前后端会再次校验全部解锁条件，不会只依赖 APP 端置灰。

**未解锁失败响应示例**

```json
{
  "status": 500,
  "msg": "該卡池需當日消費滿 200.00 才可抽取，今日已消費 50.00！",
  "results": {
    "unlock_conditions": [
      { "type": "daily_consume", "required": 200, "current": 50, "ok": false },
      { "type": "time", "required": "18:00-23:00", "current": "14:25", "ok": false }
    ]
  }
}
```

**常见未解锁 `msg`**

| 条件 | msg |
|---|---|
| 每日充值 | 該卡池需當日充值滿 {amount} 才可抽取，今日已充值 {current}！ |
| 每日消费 | 該卡池需當日消費滿 {amount} 才可抽取，今日已消費 {current}！ |
| 钱包余额 | 該卡池需錢包餘額達到 {amount} 才可抽取，當前餘額 {current}！ |
| 连续签到 | 該卡池需連續簽到 {days} 天解鎖，當前已連續 {current} 天！ |
| 每日时间段 | 該卡池僅可在每日 {time} 時段內抽取！ |

> `status=500` 时如果需要展示进度，读取 `results.unlock_conditions`；旧版 APP 直接展示 `msg` 即可。

---

## 5. 每日签到

`POST /api/userCheckIn`

**请求参数**

无（用户身份从 Token 解析）。

**处理说明**

- 签到成功后会按 `check_in` 记录计算连续签到天数，**从该卡池抽卡入口开启当天起算**（开启当天签到即第 1 天，历史签到不计入）。
- 达到卡池配置的连续签到天数后，后端会写入 `card_sort_unlock_log`，该卡池对当前用户**永久解锁**；中途断签需重新连续签到。后台重新开启该卡池抽卡入口时，会清除该卡池的永久解锁记录，所有用户需从重新开启当天起重新连续签到。
- **签到达标解锁不再额外发放金币**；签到奖励按会员等级配置的「每日签到送金币/钻石」发放。
- 登录/注册**不再自动发放**每日金币或钻石，必须通过本签到接口领取。
- 本次签到实际获得的金币/钻石通过 `results` 返回。
- 签到成功后 APP 应刷新卡池列表/详情，重新读取 `unlock_ok`。

**成功响应**

```json
{
  "status": 200,
  "msg": "簽到成功！！獲得金幣 100、鑽石 5",
  "results": {
    "bonus_coin": 100,
    "bonus_diamond": 5
  }
}
```

`msg` 会根据实际奖励自动变化：

- 只有金币：`簽到成功！！獲得金幣 100`
- 只有钻石：`簽到成功！！獲得鑽石 5`
- 金币+钻石：`簽到成功！！獲得金幣 100、鑽石 5`
- 本次为 0：`簽到成功！！`

**`results` 字段**

| 字段 | 类型 | 说明 |
|---|---|---|
| bonus_coin | int | 本次签到实际获得的金币数量；未定级或已领取时为 `0` |
| bonus_diamond | int | 本次签到实际获得的钻石数量；未定级或已领取时为 `0` |

**失败响应**

| 场景 | status | msg |
|---|---|---|
| 今日已签到 | 500 | 簽到失敗，今天已簽到！！ |
| 未登录 | 405 | 用戶未登錄 ！！ |

> 当天已通过登录/注册领取过每日金币时，签到仍会成功并累计连续天数，`results.bonus_coin / bonus_diamond` 返回 0，不重复发放。

---

## 6. `unlock_conditions` 结构

数组元素结构：

```json
{
  "type": "daily_recharge",
  "required": 500,
  "current": 100,
  "ok": false
}
```

| 字段 | 类型 | 说明 |
|---|---|---|
| type | string | 条件类型，见下表 |
| required | number\|string | 达标要求；金额/天数为数字，时间段为 `HH:MM-HH:MM` 字符串 |
| current | number\|string | 当前进度；金额/天数为数字，时间段为当前时间 `HH:MM` |
| ok | bool | 该条件是否已满足 |

**type 取值**

| type | 含义 | required | current |
|---|---|---|---|
| daily_recharge | 每日充值限定 | 要求金额（元） | 今日已充值金额 |
| daily_consume | 每日消费限定 | 要求金额（元） | 今日已消费金额 |
| wallet_balance | 钱包余额限定 | 要求金额（元） | 当前钱包余额 |
| checkin | 连续签到解锁（从卡池抽卡入口开启当天起算） | 要求连续天数 | 当前连续天数（封顶为 required） |
| time | 每日可抽时间段 | 如 `10:00-12:00,18:00-20:00` | 当前时间 `HH:MM` |

说明：

- 只返回后台**已配置**的条件；数组为空表示该卡池没有解锁限制。
- 多个条件同时存在时必须全部 `ok = true` 才可抽。
- `time` 支持多个时间段与跨午夜（如 `22:00-02:00`）。
- `checkin` 从卡池抽卡入口开启当天起算连续签到，达标后永久解锁；后续即使中断签到也不会重新上锁。但后台重新开启抽卡入口（关闭再开启）时，会清除该卡池已有的永久解锁记录，所有用户需从重新开启当天起重新连续签到。

---

## 7. APP 端改造要点

1. **卡池列表**
   - 读取每项 `unlock_ok`：
     - `1`：正常展示抽卡入口。
     - `0`：抽卡按钮置灰，显示 `unlock_msg` 或锁图标；可点击查看 `unlock_conditions` 进度。
   - 不要只根据 `unlock_msg` 是否为空判断，统一用 `unlock_ok`。

2. **卡池详情**
   - `unlock_ok = 0` 时禁用「抽卡/自选张数」按钮。
   - 用 `unlock_conditions` 展示进度，例如：
     - 每日充值：`今日已充值 100.00 / 500.00`
     - 每日消费：`今日已消费 50.00 / 200.00`
     - 钱包余额：`当前余额 300.00 / 1000.00`
     - 连续签到：`已连续 7 / 10 天`
     - 时间段：`可抽时间 18:00-23:00`
   - `max_draw_count` 直接作为可选张数上限，`0` 时禁止输入。

3. **抽卡失败**
   - 捕获 `status = 500` 且 `results.unlock_conditions` 存在的情况，展示 `msg`，并用 `unlock_conditions` 刷新进度。
   - 不要自动重试同一笔抽卡请求。

4. **签到**
   - 签到成功后刷新卡池列表/详情。
   - 本次更新后签到不再弹金币奖励；不要继续调用/展示「签到达标奖励金币」。

5. **时间段**
   - 页面停留跨过时间段边界时，建议在下一次进入页面或下拉刷新时重新请求接口；后端抽卡时会再次校验。

6. **后台关闭/重新开启抽卡入口**
   - 后台「卡池管理」关闭 `draw_enable = 0` 后，该卡池不会出现在 APP 列表/详情中，抽卡接口也会拦截。
   - 后台重新开启（从关闭变为开启）时，会更新 `draw_enable_time` 为当天，并清除该卡池所有用户的连续签到永久解锁记录；APP 端这些用户需从开启当天起重新连续签到。

---

## 8. 兼容性说明

- `unlock_ok`、`unlock_msg`、`unlock_conditions` 为**增量字段**，旧版 APP 忽略即可。
- 原有请求参数不变，不需要新增必传参数。
- 旧版 APP 若未处理 `unlock_ok`，未解锁时抽卡仍会被后端拦截，并返回第 4 节的错误文案。
- 后台关闭抽卡入口（`draw_enable = 0`）的卡池仍不会出现在列表/详情中，与本次解锁条件互不影响。
