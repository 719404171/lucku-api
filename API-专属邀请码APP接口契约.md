# API-专属邀请码APP接口契约

> 适用：APP 端注册页邀请码预填/校验、个人中心「我的邀请」、邀请记录列表。
> 后端提交：`38c4765`（`feat: 新增个人专属邀请码与邀请奖励系统`）。
> 原有后台通用/活动邀请码接口（`/api/invitationCodeVerify`、`/api/useInvitationCode`）保持不变，与本契约无关。

---

## 0. 通用约定

- 全部为 `POST`，请求体 `application/json` 或 `form-data` 均可。
- 需要登录态的接口在 Header 带 `Authorization: Bearer {access_token}`。
- 统一响应结构：

```json
{
  "status": 200,
  "msg": "獲取列表成功 ！！",
  "results": { }
}
```

- 业务状态码：`200` 成功、`500` 业务失败、`501` 参数错误、`405` 未登录。
- 业务状态码在响应体 `status` 字段中，HTTP 状态码通常为 200；触发限流时 HTTP 可能返回 429，APP 需统一兜底提示。
- `msg` 当前为繁体中文，APP 可直接展示 `msg`；建议不要按 `msg` 文案做逻辑判断，只按 `status` 判断成功/失败。
- 用户身份从 Token 解析，不需要传 `user_id`。
- 专属邀请码格式：`U` + 7 位大写字母/数字，字符集为 `ABCDEFGHJKLMNPQRSTUVWXYZ23456789`（不含易混淆的 `I`、`O`、`0`、`1`），例如 `UAB3K9XYZ`。后端校验时会自动 `trim + 转大写`。

---

## 1. 接口总览

| 接口 | 登录态 | 用途 | 本次变化 |
|---|---|---|---|
| `POST /api/verifyInviteCode` | 否 | 注册页即时校验邀请码 | 新增 |
| `POST /api/registerEmail` | 否 | 邮箱注册（新增可选 `invite_code`） | 新增参数 |
| `GET /api/verifyEmail` | 否 | 邮箱验证链接（浏览器/WebView 打开） | 验证通过后触发邀请奖励 |
| `POST /api/getMyInviteInfo` | 是 | 我的邀请码、邀请链接、邀请统计 | 新增 |
| `POST /api/getMyInviteList` | 是 | 我的邀请记录（分页） | 新增 |

> 手机号注册 `POST /api/register`、`AppleLogin`、`GoogleLogin` **不支持**传入 `invite_code`，这些方式注册的用户不会绑定邀请人，但注册成功后同样拥有自己的专属邀请码，可正常分享邀请他人。

---

## 2. 注册页：校验专属邀请码

### 2.1 `POST /api/verifyInviteCode`

**请求参数**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| invite_code | string | 是 | 专属邀请码；兼容传 `code`；空字符串返回参数错误 |

**请求示例**

```json
{
  "invite_code": "UAB3K9XYZ"
}
```

**成功响应**

```json
{
  "status": 200,
  "msg": "邀請碼有效",
  "results": {
    "valid": true,
    "invite_code": "UAB3K9XYZ"
  }
}
```

**失败响应**

| status | msg | 触发场景 |
|---|---|---|
| 501 | `參數錯誤 ！！` | 未传/传空 `invite_code` |
| 500 | `邀請碼無效` | 邀请码不存在、邀请人被封禁/非正常状态 |
| 500 | `邀請功能暫未開啟` | 后台关闭邀请功能（`invite_enabled = 0`） |

```json
{
  "status": 500,
  "msg": "邀請碼無效"
}
```

**APP 使用建议**

- 注册页读取启动参数 / 深链 / 剪贴板中的 `invite` 参数（来自邀请链接 `https://www.luckutcg.com/#/auth?invite=CODE`）后，自动填入邀请码输入框。
- 邀请码输入框失焦或停止输入 300~500ms 后调用本接口校验，校验中可展示 loading，失败时在输入框下方展示 `msg`。
- 限频：每 IP 约 60 次/分钟；不要每次按键都请求。
- 本接口不传邮箱/手机，所以不会返回 `不能使用自己的邀请码`；该错误只会在 `registerEmail` 提交时出现。

---

## 3. 邮箱注册：绑定邀请关系

### 3.1 `POST /api/registerEmail`

在原有邮箱注册参数基础上，**新增可选参数 `invite_code`**。其余参数、真人验证、邮箱域名限制、限频等保持现有逻辑不变。

**请求参数**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| user_email | string | 是 | 邮箱，沿用现有允许域名限制 |
| user_password | string | 是 | 密码 |
| user_name | string | 否 | 昵称；不传则后端自动生成 |
| user_phone | string | 否 | 手机号；如果传了会参与同手机号查重及「不能使用自己的邀请码」校验 |
| area_code | string | 否 | 区号，默认 `852` |
| invite_code | string | 否 | 专属邀请码；仅邮箱注册支持；为空/不传表示不绑定邀请人 |
| recaptcha_token | string | 条件必填 | 后台启用 reCAPTCHA 时必传 |
| captcha_token | string | 条件必填 | 未启用 reCAPTCHA 时必传，来自 `GET /api/captcha/generate` |
| captcha_answer | string | 条件必填 | 未启用 reCAPTCHA 时必传，算术验证码答案 |

**请求示例（带邀请码）**

```json
{
  "user_email": "newuser@gmail.com",
  "user_password": "******",
  "user_name": "NewUser",
  "invite_code": "UAB3K9XYZ",
  "captcha_token": "xxxxxx",
  "captcha_answer": "12"
}
```

**成功响应**

```json
{
  "status": 200,
  "msg": "註冊成功 ！！",
  "results": ""
}
```

> 注意：`registerEmail` 成功时 `results` 为空字符串，不返回 token；注册后按现有流程登录（邮箱验证开启时需先点击验证邮件里的链接）。

**与邀请码相关的失败响应**

| status | msg | 触发场景 |
|---|---|---|
| 500 | `邀請碼無效` | 邀请码不存在或邀请人不可用 |
| 500 | `邀請功能暫未開啟` | 后台关闭邀请功能 |
| 500 | `不能使用自己的邀請碼` | 填写的邮箱或手机号与邀请人本人的邮箱/手机号相同 |

**已存在邮箱的处理（与现有逻辑一致，补充邀请码行为）**

| 场景 | 返回 | 邀请码处理 |
|---|---|---|
| 邮箱已验证 / 被封禁 | `status=500`，`msg` 为 `電郵已存在 ！！` 或封禁提示 | 不绑定、不发奖 |
| 邮箱已注册但未验证，且之前未绑定过邀请人，本次带了有效 `invite_code` | `status=500`，提示已重新发送验证邮件 / 60 秒后再试 | 会补绑定邀请人，写入待发放记录；验证通过后发奖 |
| 邮箱已注册但未验证，之前已绑定过邀请人 | 同上（重发验证邮件提示） | 保持原绑定，不重复绑定、不换绑 |

**绑定与发奖时机（由后端统一控制）**

- 后台 `email_verify_required = 1`（开启邮箱验证）：
  - `registerEmail` 成功后生成待发放邀请记录（`status = 0`），并发送验证邮件；
  - 被邀请人点击邮件里的 `GET /api/verifyEmail?email=...&token=...` 验证通过后，后端自动给邀请人发放奖励，记录变为 `status = 1`；
  - 同一邀请记录幂等，重复点验证链接不会重复发奖。
- 后台 `email_verify_required = 0`（关闭邮箱验证）：
  - `registerEmail` 成功后立即发放奖励，记录直接为 `status = 1`。
- 奖励只发给**邀请人**，被邀请人不会收到奖励；奖励金额以绑定成功时后台配置为准，并记录在每条邀请记录中。
- 奖励发放到邀请人的金币/钻石余额，并写入钱包流水（`user_wallet_record`）：
  - 金币流水说明：`邀請好友獎勵金幣`
  - 钻石流水说明：`邀請好友獎勵鑽石`

**APP 注册页建议流程**

1. 仅邮箱注册页展示邀请码输入框（可选填），手机号注册、Apple、Google 登录注册页不要展示/提交 `invite_code`。
2. 从邀请链接读取 `invite` 参数并自动填入；可调用 `verifyInviteCode` 做即时校验。
3. 提交 `registerEmail` 时，仅当用户输入了非空邀请码才带上 `invite_code`；未填写不要传该字段（或传空字符串，后端等同未填）。
4. 注册成功（`status=200`）后：
   - 若当前需要邮箱验证：提示去邮箱点击验证链接；
   - 若不需要邮箱验证：直接进入登录页；
   - 不需要 APP 再调用任何「领取奖励」接口，发奖由后端在注册或邮箱验证时自动完成。

---

## 4. 个人中心：我的邀请信息

### 4.1 `POST /api/getMyInviteInfo`

**请求参数**

无（用户身份从 Token 解析）。

**成功响应**

```json
{
  "status": 200,
  "msg": "獲取列表成功 ！！",
  "results": {
    "invite_code": "UAB3K9XYZ",
    "invite_link": "https://www.luckutcg.com/#/auth?invite=UAB3K9XYZ",
    "invited_count": 3,
    "rewarded_count": 2,
    "pending_count": 1,
    "total_reward_coin": 50,
    "total_reward_diamond": 0,
    "invite_enabled": 1,
    "reward_coin": 25,
    "reward_diamond": 0
  }
}
```

**字段说明**

| 字段 | 类型 | 说明 |
|---|---|---|
| invite_code | string | 当前用户自己的专属邀请码；仅本人通过本接口可见 |
| invite_link | string | 完整邀请链接，格式为 `{邀请域名}/#/auth?invite={invite_code}`，默认 `https://www.luckutcg.com/#/auth?invite=CODE`；实际域名由后端配置决定，APP 不要硬编码域名 |
| invited_count | int | 累计邀请人数（不含已撤销记录） |
| rewarded_count | int | 已发放奖励的邀请人数（`status = 1`） |
| pending_count | int | 待发放奖励人数（`status = 0`，等待被邀请人完成邮箱验证） |
| total_reward_coin | int | 已发放的奖励金币合计 |
| total_reward_diamond | int | 已发放的奖励钻石合计 |
| invite_enabled | int | 邀请功能开关：`1` 开启、`0` 关闭；关闭时 APP 可隐藏邀请入口或展示「邀請功能暫未開啟」 |
| reward_coin | int | 当前后台配置的每成功邀请 1 人奖励金币数 |
| reward_diamond | int | 当前后台配置的每成功邀请 1 人奖励钻石数 |

**失败响应**

```json
{
  "status": 405,
  "msg": "用戶未登錄 ！！"
}
```

**APP 展示建议**

- 展示「我的邀请码」+ 复制按钮、「邀请链接」+ 复制/系统分享按钮；分享内容直接使用 `invite_link`。
- 展示邀请统计：累计邀请 `invited_count`、已奖励 `rewarded_count`、待发放 `pending_count`，以及累计奖励金币/钻石。
- 展示当前奖励规则：每邀请 1 人可得 `reward_coin` 金币 + `reward_diamond` 钻石（为 0 的项可不展示）。
- 如果邀请码为空字符串（极少数异常情况），可提示稍后重试或联系客服；正常用户（包括老用户）均已生成专属码。
- 如果 `invite_enabled = 0`，建议隐藏分享/邀请码区域，或显示功能未开启。

---

## 5. 个人中心：我的邀请记录

### 5.1 `POST /api/getMyInviteList`

**请求参数**

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| page | int | 否 | 页码，默认 `1` |
| limit | int | 否 | 每页数量，默认 `10`，最大 `100`（超出按 100 处理） |

**请求示例**

```json
{
  "page": 1,
  "limit": 10
}
```

**成功响应**

```json
{
  "status": 200,
  "msg": "獲取列表成功 ！！",
  "results": {
    "list": [
      {
        "log_id": 1024,
        "invitee_id": 3188,
        "user_name": "小明",
        "user_email": "ab***@gmail.com",
        "user_phone": "13******89",
        "status": 1,
        "reward_coin": 25,
        "reward_diamond": 0,
        "created_at": "2026-12-22 10:30:00",
        "rewarded_at": "2026-12-22 10:32:15"
      },
      {
        "log_id": 1023,
        "invitee_id": 3187,
        "user_name": "Lucku_123",
        "user_email": "lu***@outlook.com",
        "user_phone": "",
        "status": 0,
        "reward_coin": 25,
        "reward_diamond": 0,
        "created_at": "2026-12-22 09:10:00",
        "rewarded_at": ""
      }
    ],
    "total": 2,
    "page": 1,
    "limit": 10
  }
}
```

**列表字段说明**

| 字段 | 类型 | 说明 |
|---|---|---|
| log_id | int | 邀请记录 ID |
| invitee_id | int | 被邀请人用户 ID |
| user_name | string | 被邀请人昵称 |
| user_email | string | 被邀请人邮箱（后端已脱敏） |
| user_phone | string | 被邀请人手机号（后端已脱敏；未绑定手机为空字符串） |
| status | int | `0` 待发放（等待邮箱验证）；`1` 已发放；已撤销记录不会返回给 APP |
| reward_coin | int | 本条邀请记录的奖励金币数 |
| reward_diamond | int | 本条邀请记录的奖励钻石数 |
| created_at | string | 邀请绑定时间，格式 `Y-m-d H:i:s` |
| rewarded_at | string | 奖励发放时间，格式 `Y-m-d H:i:s`；未发放时为空字符串 |

**分页字段**

| 字段 | 类型 | 说明 |
|---|---|---|
| total | int | 总记录数 |
| page | int | 当前页码 |
| limit | int | 当前每页数量 |

**APP 展示建议**

- 状态文案：`0` →「待发放 / 等待好友验证邮箱」；`1` →「已发放」。
- 奖励展示：`+{reward_coin} 金币`、`+{reward_diamond} 钻石`，为 0 的项不展示。
- 邮箱/手机已脱敏，直接展示即可，不要再尝试还原。
- 列表按 `log_id` 倒序，新邀请在最前；支持下拉刷新/上拉加载更多。
- 如果列表为空，展示空状态「还没有邀请记录，快去分享邀请链接吧」。

---

## 6. 邀请链接与前端联动

### 6.1 链接格式

后端返回的 `invite_link`：

```
https://www.luckutcg.com/#/auth?invite=UAB3K9XYZ
```

- 默认域名为 `https://www.luckutcg.com/#/auth`，可由后端环境变量 `INVITE_BASE_URL` 调整，APP 必须使用接口返回的 `invite_link`，不要自己拼接域名。
- 邀请链接会直接打开网站注册页（`#/auth`），而非网站首页；网站前端会读取 `invite` 查询参数并自动填入邀请码。
- 如果 APP 也需要支持通过邀请链接/分享参数进入注册页，请同样读取 `invite` 参数并预填到邮箱注册页的 `invite_code` 输入框。

### 6.2 端到端流程

```
邀请人 APP 个人中心
  → POST /api/getMyInviteInfo 获取 invite_code / invite_link
  → 复制或分享 invite_link
  → 被邀请人打开链接（或 APP 注册页带入 invite 参数）
  → 注册页预填 invite_code
  → POST /api/verifyInviteCode 即时校验（可选）
  → 被邀请人使用邮箱注册：POST /api/registerEmail 带 invite_code
  → 后台绑定邀请关系，写入 user_invitation_logs（status=0）
  → 若开启邮箱验证：被邀请人点击邮件验证链接 GET /api/verifyEmail
  → 验证通过，后台自动给邀请人发放奖励（status=1）
  → 若关闭邮箱验证：注册成功时立即发奖（status=1）
  → 邀请人 APP 刷新 getMyInviteInfo / getMyInviteList 看到奖励
```

---

## 7. 业务规则与限制（APP 需知）

1. **仅邮箱注册可绑定邀请码**：手机号注册、Apple 登录、Google 登录不支持填写/绑定邀请码；但通过这些方式注册的用户仍拥有自己的专属邀请码，可邀请他人。
2. **奖励只发给邀请人**：每成功邀请 1 人，按后台配置发放金币/钻石给邀请人；被邀请人没有奖励。
3. **邮箱验证后发奖**：开启邮箱验证时，被邀请人完成邮箱验证后才发放；关闭邮箱验证时注册成功立即发放。
4. **每个被邀请人只能绑定一个邀请人**：绑定后不能修改/换绑；已验证邮箱再次注册会提示邮箱已存在，不能补绑。
5. **老用户不可补绑邀请人**：老用户已有自己的专属邀请码，但不能通过注册接口补绑邀请关系。
6. **邀请功能可开关**：后台关闭后，`verifyInviteCode` / 带邀请码的 `registerEmail` 会返回 `邀請功能暫未開啟`；`getMyInviteInfo` 返回 `invite_enabled = 0`。
7. **奖励配置可调整**：后台可配置 `invite_reward_coin`、`invite_reward_diamond`（默认 25 金币 / 0 钻石）；已绑定记录按绑定时的配置快照发放。
8. **限频**：
   - `verifyInviteCode`：60 次/分钟；
   - `registerEmail`：10 次/分钟 + 防重复提交（5 秒）；
   - 触发限流时请提示用户稍后再试。

---

## 8. 错误码速查

| HTTP/业务 status | msg | 接口 | 说明 |
|---|---|---|---|
| 200 | `邀請碼有效` | verifyInviteCode | 校验通过 |
| 200 | `註冊成功 ！！` | registerEmail | 注册成功（注意 `results` 为空） |
| 200 | `獲取列表成功 ！！` | getMyInviteInfo / getMyInviteList | 获取成功 |
| 501 | `參數錯誤 ！！` | verifyInviteCode | 邀请码参数为空 |
| 500 | `邀請碼無效` | verifyInviteCode / registerEmail | 邀请码不存在或邀请人不可用 |
| 500 | `邀請功能暫未開啟` | verifyInviteCode / registerEmail | 后台关闭邀请功能 |
| 500 | `不能使用自己的邀請碼` | registerEmail | 新邮箱/手机号与邀请人本人相同 |
| 405 | `用戶未登錄 ！！` | getMyInviteInfo / getMyInviteList | Token 缺失/失效 |
| 429 | 限流提示 | verifyInviteCode / registerEmail | 请求过于频繁 |

---

## 9. 联调检查清单

- [ ] 邮箱注册页能读取 `invite` 参数并自动填入邀请码。
- [ ] 邀请码输入后调用 `verifyInviteCode`，成功/失败提示正常。
- [ ] 不填邀请码时，`registerEmail` 不传 `invite_code`，注册流程不受影响。
- [ ] 填写有效邀请码并完成邮箱验证后，邀请人 `getMyInviteInfo` 的 `rewarded_count`、`total_reward_coin`/`total_reward_diamond` 增加，`getMyInviteList` 对应记录变为 `status=1` 且有 `rewarded_at`。
- [ ] 被邀请人未验证邮箱前，邀请人看到 `status=0`、`pending_count` 增加。
- [ ] 被邀请人打开邀请链接后，邀请码自动填入；重复点击验证链接不会重复发奖。
- [ ] 邀请链接使用接口返回的 `invite_link`，未在 APP 内硬编码域名。
- [ ] 邀请功能关闭时，APP 能根据 `invite_enabled=0` 或接口错误文案做对应展示。
- [ ] 个人中心/邀请记录页在 Token 失效时能按 `status=405` 跳转登录。
