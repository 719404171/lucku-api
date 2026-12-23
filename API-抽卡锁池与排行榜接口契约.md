# 抽卡锁池与排行榜接口契约

> 适用：APP 端卡池列表、卡池详情展示「私人鎖池狀態」与「30 分鐘消費排行榜 Top2」，以及抽卡时鎖池攔截。
> 后台管理员可配置：锁池开关、排行榜开关、门槛金额、窗口分钟数、解锁分钟数。
> 锁池 / 排行榜各自独立开关，**默认关闭**；关闭时接口返回固定空结构，APP 按无锁 / 无榜处理。

---

## 0. 通用约定

- 全部为 `POST`，请求体 `application/json` 或 `form-data` 均可。
- 需要登录态的接口在 Header 带 `Authorization: Bearer {access_token}`。
- 统一响应结构（字段名是 `status` / `msg` / `results`）：

```json
{
  "status": 200,
  "msg": "获取列表成功 ！！",
  "results": { }
}
```

- 状态码：`200` 成功、`500` 业务失败、`501` 参数错误、`405` 未登录、`400` 无操作权限。
- 金额字段单位为「金幣」，保留两位小数。
- 滚动窗口按服务器时间计算：`created_at >= now - window_minutes`，不按自然日 / 自然整点对齐。

---

## 1. 规则说明

### 1.1 私人鎖池

- 同一卡池、同一用户，在滚动窗口（默认 30 分钟）内该卡池消费金额累计 ≥ 门槛（默认 8000）→ **自动锁池**。
- 锁池生效后，**只有锁主可以抽该卡池**；其他用户抽卡会被拦截。
- 锁池到期时间 = 触发时间 + 解锁分钟数（后台全局统一配置），到期后按 `unlock_at` 自然失效，无需手动解锁。
- 已存在未过期锁时不重复触发（不会给锁主重置计时）。
- 多人同时达到门槛时，**先写入锁记录者命中**（数据库唯一索引 + 事务保证）。
- 锁池检查在扣款前执行；**锁主自己仍要满足每日 / 会员 / 签到等原有抽取限制**。
- 消费口径：`card_draw_tasks.total_cost`，扣款成功即计入。

### 1.2 排行榜

- 每个卡池展示滚动窗口（默认 30 分钟）内该卡池消费金额 Top2。
- 按用户汇总窗口内 `sum(total_cost)`，金额降序取前 2 名；没有消费记录返回空数组 `[]`。
- 展示内容：名次、用户名、头像、金额。

---

## 2. 接口总览

| 接口 | 用途 | 本次变化 |
|---|---|---|
| `POST /api/getCardSort` | 卡池列表 | 每条新增 `lock_status`、`ranking` |
| `POST /api/getCardSortByBrand` | 按品牌 / 标签筛选卡池 | 同上 |
| `POST /api/getCardsBySort` | 卡池详情 | `results` 顶层新增 `lock_status`、`ranking` |
| `POST /api/confirmDrawOrder` | 抽卡 | 被他人锁中时返回 `status=500`；扣款成功达门槛自动写锁 |

> 本次**没有新增必传参数**，APP 原有请求参数保持不变。

---

## 3. 卡池列表

### 3.1 `POST /api/getCardSort`

**请求参数（不变）**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| page | int | 是 | 页码，从 1 开始 |
| limit | int | 是 | 每页数量 |
| tag | string | 否 | 按卡池标签筛选 |

**响应中新增字段（`results.data[]` 每一项）**

| 字段 | 类型 | 说明 |
|---|---|---|
| lock_status | object | 锁池状态，结构见第 6 节；开关关闭时为固定空结构（`locked=false`） |
| ranking | array | 排行榜 Top2，结构见第 6 节；开关关闭或无数据时为 `[]` |

> 当卡池被**其他用户**锁中时，该卡池的 `max_draw_count` 会被置为 `0`；锁主自己不受影响。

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
        "max_draw_count": 0,
        "unlock_ok": 1,
        "unlock_msg": "",
        "unlock_conditions": [],
        "lock_status": {
          "locked": true,
          "is_owner": false,
          "locked_user_id": 1001,
          "locked_nickname": "用户A",
          "remain_minutes": 18
        },
        "ranking": [
          { "rank": 1, "user_id": 1001, "nickname": "用户A", "avatar": "uploads/avatar/xxx.png", "amount": 8200.5 },
          { "rank": 2, "user_id": 1002, "nickname": "用户B", "avatar": "uploads/avatar/yyy.png", "amount": 5000 }
        ]
      }
    ]
  }
}
```

### 3.2 `POST /api/getCardSortByBrand`

**请求参数（不变）**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| page | int | 是 | 页码，从 1 开始 |
| limit | int | 是 | 每页数量 |
| brand | string | 否 | 品牌；为空时返回全部卡池 |
| tag | string | 否 | 标签，优先级高于 brand |

响应字段与 `getCardSort` 一致，同样包含 `lock_status`、`ranking`。

---

## 4. 卡池详情

`POST /api/getCardsBySort`

**请求参数（不变）**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| card_sort_id | int | 是 | 卡池 ID |
| page | int | 是 | 页码，从 1 开始 |
| limit | int | 是 | 每页数量 |

**响应中新增字段（`results` 顶层）**

| 字段 | 类型 | 说明 |
|---|---|---|
| lock_status | object | 锁池状态，结构见第 6 节；开关关闭时为固定空结构 |
| ranking | array | 排行榜 Top2；开关关闭或无数据时为 `[]` |

**响应示例**

```json
{
  "status": 200,
  "msg": "获取列表成功 ！！",
  "results": {
    "card_draw_price": 100,
    "max_draw_count": 0,
    "unlock_ok": 1,
    "unlock_msg": "",
    "unlock_conditions": [],
    "lock_status": {
      "locked": true,
      "is_owner": false,
      "locked_user_id": 1001,
      "locked_nickname": "用户A",
      "remain_minutes": 18
    },
    "ranking": [
      { "rank": 1, "user_id": 1001, "nickname": "用户A", "avatar": "uploads/avatar/xxx.png", "amount": 8200.5 }
    ],
    "data": { }
  }
}
```

---

## 5. 抽卡

`POST /api/confirmDrawOrder`

**请求参数（不变）**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| card_sort_id | int | 是 | 卡池 ID |
| count | int | 是 | 本次抽取张数 N |

> 需要登录；接口有 3 秒防重复提交。
> 扣款前会校验锁池、解锁条件、每日 / 会员限制等，不会只依赖 APP 端置灰。

### 5.1 被他人锁中时的失败响应

```json
{
  "status": 500,
  "msg": "用户A 正在抽取中，剩 18 分鐘！！"
}
```

> `msg` 可直接展示；`{nickname}` 为锁主昵称，`{remain}` 为剩余分钟（向上取整，最小 1）。
> 锁主自己抽卡时不会触发该拦截，仍按每日 / 会员 / 签到等原有规则校验。

### 5.2 锁池触发时机

- 锁池开关开启 + 本次扣款成功（`card_draw_tasks` 已写入）+ 该用户该卡池滚动窗口内 `sum(total_cost)` ≥ 门槛 + 该卡池当前无未过期锁 → 自动写入锁记录。
- 用户本次抽卡正常成功返回，锁池在扣款事务内完成写入。

---

## 6. 字段结构定义

### 6.1 `lock_status`

| 字段 | 类型 | 说明 |
|---|---|---|
| locked | bool | 当前是否被锁（未过期锁存在） |
| is_owner | bool | 当前登录用户是否为锁主；`locked=true && is_owner=false` 表示被他人锁中，APP 应置灰抽卡按钮 |
| locked_user_id | int | 锁主用户 ID；未锁时为 `0` |
| locked_nickname | string | 锁主昵称；未锁时为空字符串 |
| remain_minutes | int | 剩余分钟（向上取整，最小 1）；未锁时为 `0` |

**开关关闭 / 未锁时的固定空结构**

```json
{
  "locked": false,
  "is_owner": false,
  "locked_user_id": 0,
  "locked_nickname": "",
  "remain_minutes": 0
}
```

**APP 展示建议**

- `locked=true && is_owner=true`：正常可抽，可展示「你正在抽取中，剩 X 分钟」。
- `locked=true && is_owner=false`：置灰抽卡按钮，提示「{locked_nickname} 正在抽取中，剩 {remain_minutes} 分钟」。
- `locked=false`：不展示锁提示。

### 6.2 `ranking` 数组项

| 字段 | 类型 | 说明 |
|---|---|---|
| rank | int | 名次，`1` 或 `2` |
| user_id | int | 用户 ID |
| nickname | string | 用户昵称（`users.user_name`） |
| avatar | string | 用户头像原值（`users.user_avatar`），前端按需拼接域名 |
| amount | number | 窗口内该卡池消费金额合计，保留两位小数 |

- 最多返回 2 条；无消费记录或排行榜开关关闭时返回 `[]`。
- 排序：按 `amount` 降序。

---

## 7. 后台接口（需登录后台）

后台接口同样为 `POST`，返回统一结构 `status` / `msg` / `results`。

### 7.1 `POST /api/getCardLockSettingWeb` 获取配置

请求参数：无。

响应示例：

```json
{
  "status": 200,
  "msg": "获取成功",
  "results": {
    "lock_pool_enabled": 0,
    "ranking_enabled": 0,
    "lock_pool_threshold": 8000,
    "lock_pool_window_minutes": 30,
    "lock_pool_unlock_minutes": 30
  }
}
```

| 字段 | 类型 | 说明 |
|---|---|---|
| lock_pool_enabled | int | 锁池开关：`1` 开启、`0` 关闭（默认 0） |
| ranking_enabled | int | 排行榜开关：`1` 开启、`0` 关闭（默认 0） |
| lock_pool_threshold | number | 触发门槛金额（默认 8000） |
| lock_pool_window_minutes | int | 滚动窗口分钟数（默认 30） |
| lock_pool_unlock_minutes | int | 锁池解锁时长分钟数（默认 30） |

### 7.2 `POST /api/editCardLockSettingWeb` 保存配置

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| lock_pool_enabled | int | 是 | `0` / `1` |
| ranking_enabled | int | 是 | `0` / `1` |
| lock_pool_threshold | number | 是 | ≥ 0 |
| lock_pool_window_minutes | int | 是 | ≥ 1 |
| lock_pool_unlock_minutes | int | 是 | ≥ 1 |

响应同 `getCardLockSettingWeb`（返回保存后的配置）。参数非法返回 `501`。

### 7.3 `POST /api/getCardLockListWeb` 当前被锁卡池列表

请求参数：无。

响应示例：

```json
{
  "status": 200,
  "msg": "获取成功",
  "results": [
    {
      "card_sort_id": 57,
      "card_sort_name": "每日限定卡池",
      "locked_user_id": 1001,
      "locked_nickname": "用户A",
      "locked_at": "2026-12-23 10:00:00",
      "unlock_at": "2026-12-23 10:30:00",
      "remain_minutes": 18
    }
  ]
}
```

| 字段 | 类型 | 说明 |
|---|---|---|
| card_sort_id | int | 卡池 ID |
| card_sort_name | string | 卡池名称 |
| locked_user_id | int | 锁主用户 ID |
| locked_nickname | string | 锁主昵称 |
| locked_at | string | 触发锁池时间 `Y-m-d H:i:s` |
| unlock_at | string | 到期时间 `Y-m-d H:i:s` |
| remain_minutes | int | 剩余分钟（向上取整，最小 1） |

> 仅返回 `unlock_at > now` 的当前有效锁，按到期时间升序。

---

## 8. 需要后台 / 运维配合的事

1. 执行数据库迁移：`php artisan migrate`（创建 `card_sort_lock` 表）。
2. 后台「抽卡锁池与排行榜」设置区接入 7.1 / 7.2 / 7.3 三个接口；配置项保存在 `app_settings`。
3. 开关默认关闭，开启后 `lock_status` / `ranking` 才会按实际数据返回；未开启时返回空结构。
