# Flarum Clogin（彩虹聚合登录系统）插件 PRD

| 项目 | 内容 |
| --- | --- |
| 文档版本 | v1.0 |
| 日期 | 2026-12-23 |
| 状态 | 已确认，开发中 |
| 目标平台 | Flarum 2.x（最低 2.0，PHP 8.3+） |
| 参考文档 | Clogin 开发文档：`{base_url}/doc.php`（`{base_url}` 由站点自行部署，可以是任意 Clogin 地址） |

---

## 1. 背景与问题

Clogin（中文名：彩虹聚合登录系统）是一套通用的聚合登录系统：站点只需对接它的一组 `connect.php` 接口，就能支持 QQ、微信、支付宝、微博、抖音、哔哩哔哩、Gitee、GitHub、Google、Microsoft 等第三方登录。

Flarum 2.x 原生只提供账号密码登录，没有与 Clogin 对接的官方插件；社区现有的 `cccyun/flarum-clogin-oauth` 只支持 Flarum 1.x，且：

- 在新的 Clogin 文档中 `callback` 需要携带 `type`，旧实现未传；
- 旧实现把 `state` 当作 `connect.php` 的参数，而当前文档并未承诺该参数会原样回传；
- 旧实现让浏览器走 `/api/oauth/login`，把聚合接口地址当 API 路由使用，不符合 2.x 的 JSON:API 分层；
- 旧实现 `curl` 关闭了 SSL 校验，存在中间人风险；
- 没有处理 Flarum 2.x 前端模块懒加载（LogInModal 等变成异步 chunk）与新的 `Admin` 扩展器。

因此需要为 Flarum 2.x 重写一套行为清晰、可配置、可维护的 Clogin 登录插件。

## 2. 产品目标与成功指标

**目标**：Flarum 2.x 站点管理员在后台填写 Clogin 的地址、APPID、APPKEY 并勾选要开放的登录方式后，前台登录框出现对应登录按钮；游客点击后可完成第三方授权，返回论坛时自动登录；已有账号可在设置页绑定/解绑第三方身份。

| 指标 | 目标 |
| --- | --- |
| 配置成本 | 管理员只需 3 个必填项（地址、APPID、APPKEY），其余有合理默认值 |
| 首次登录 | 无需二次填写表单，授权返回即成为已登录用户（自动注册开启时） |
| 已有用户 | 绑定的第三方身份再次登录时直接进入原账号，不重复建号 |
| 失败可理解 | 每种失败都有明确的中文提示，不出现白屏或英文异常栈 |
| 密钥安全 | APPKEY 不出现于任何浏览器可见的 URL、HTML、JS 或 JSON |

## 3. 范围

### 3.1 本期范围

1. 后台设置：服务地址、APPID、APPKEY、10 种登录方式开关、自动注册开关、保持登录开关、占位邮箱域名。
2. 前台入口：登录弹窗（LogInModal）与注册弹窗（SignUpModal）中的第三方登录按钮。
3. 登录流程：发起 → 跳转 Clogin → 回调 → 换取资料 → 登录/自动注册。
4. 账号设置页「第三方账号」卡片：查看启用方式、显示已绑定状态、绑定、解绑。
5. 错误页面（服务端渲染，不依赖前端 JS）。
6. 简体中文 / English 两套文案。
7. 可选调用 `act=query` 的客户端方法（供二次开发使用，本期不暴露界面）。

### 3.2 不在本期范围

- 邮箱获取或真实邮箱验证（Clogin 文档不返回 email 字段）。
- 头像下载并转存到 Flarum 本地存储：本期把 `faceimg` 直接写入 `users.avatar_url`，由浏览器加载第三方图片。
- 微信/支付宝扫码中间页：`login` 接口返回的 `qrcode` 仅记录在返回数组中，不单独渲染；浏览器跳转到 `url` 后由第三方页面自行展示二维码/授权界面。
- 与 `fof/oauth` 集成；本插件独立实现。
- 管理员手动解绑、合并账号、注册审核流。
- 登录频率限制、风控与验证码。

## 4. 用户与典型场景

### 4.1 角色

| 角色 | 说明 |
| --- | --- |
| 游客 | 未登录，看到登录/注册弹窗 |
| 普通用户 | 已登录，可在设置页管理绑定 |
| 管理员 | 在后台扩展设置页配置插件 |
| 彩虹聚合登录系统 | 提供 `connect.php` 的聚合登录服务 |

### 4.2 场景

**S1 游客首次用 QQ 登录**

1. 游客点击「登录」，弹窗底部出现「或使用第三方账号登录」及已启用的按钮。
2. 点击 QQ → 浏览器离开 SPA，请求 `/clogin/login/qq`。
3. 服务端生成一次性 `state`、写入会话，携带 APPID/APPKEY 调 Clogin `act=login`，得到 `url` 后 302。
4. 完成 QQ 授权后，Clogin 重定向到 `/clogin/callback/{state}?type=qq&code=...`。
5. 服务端校验 `state`（存在、一致、未过期、只能使用一次、type 一致），调 `act=callback` 换取资料。
6. 该 `social_uid` 没有绑定记录，且开启自动注册 → 用昵称生成用户名、生成占位邮箱、写入头像 URL，建立账号与绑定记录。
7. 建立登录会话（可选 remember cookie），302 回到发起登录时的页面（默认 `/`）。

**S2 老用户再次用微信登录** → 步骤 1–5 相同，第 6 步找到 `login_providers` 记录，直接登录原账号；不新建账号、不改用户名。

**S3 已登录用户绑定 GitHub**

1. 打开「设置」→「第三方账号」卡片列出已启用方式。
2. 点 GitHub 的「绑定」→ `/clogin/login/github?redirect=/settings`；因当前已登录，服务端把本次 `state` 的 intent 记为 `bind`。
3. 回调时把 `social_uid` 写入当前用户的 `login_providers`，回到 `/settings?clogin_link=github`。
4. 同一第三方身份若已绑定其他用户，拒绝并提示。

**S4 已登录用户解绑** → 卡片点击「解绑」→ `POST /clogin/unlink`。若该账号没有密码且只剩这一种登录方式，则拒绝，避免把自己锁在外面。

**S5 管理员配置**

1. 进入 管理后台 › 扩展 › Clogin OAuth。
2. 填写「聚合登录接口地址」（默认留空）、APPID、APPKEY，保存。
3. 在「登录方式」里只保留需要的开关。

## 5. 功能需求

### 5.1 后台配置（FR-ADM）

| 编号 | 需求 | 优先级 |
| --- | --- | --- |
| FR-ADM-01 | 后台扩展设置页提供 `base_url`、`appid`、`appkey` 三个文本输入；`appkey` 以密码型输入框展示；均带说明文字。 | P0 |
| FR-ADM-02 | 为 10 种登录方式各提供一个布尔开关，默认开启 qq/wx/alipay/sina/douyin/bilibili/gitee/github，关闭 google/microsoft。 | P0 |
| FR-ADM-03 | 提供「首次登录时自动注册」开关，默认开启。关闭后无绑定记录的第三方身份被拒绝登录并提示先注册并绑定。 | P0 |
| FR-ADM-04 | 提供「登录后保持登录状态」开关，默认开启。 | P1 |
| FR-ADM-05 | 提供「占位邮箱域名」文本输入，默认 `clogin.local`，仅允许 `a-z0-9.-`。 | P1 |
| FR-ADM-06 | 所有设置带默认值：`base_url` 默认留空（未配置状态），其余见 §9。 | P0 |
| FR-ADM-09 | 未配置时前台不展示第三方登录按钮（`cloginProviders` 为空数组），避免按钮必然报错。 | P0 |
| FR-ADM-07 | 设置项登记在 Flarum 2.x 的 `Admin` 扩展器中，使其可被后台搜索索引到并支持重置。 | P1 |
| FR-ADM-08 | 必填项缺失时，不产生未捕获异常：前台隐藏第三方登录入口，直接访问路由则显示「尚未配置完成」提示页。 | P0 |

### 5.2 前台登录入口（FR-UI）

| 编号 | 需求 | 优先级 |
| --- | --- | --- |
| FR-UI-01 | LogInModal 的字段列表末尾追加分隔线与第三方登录按钮；在某登录方式被关闭或没有启用项时，不渲染该区域。 | P0 |
| FR-UI-02 | SignUpModal 同样展示第三方登录按钮。 | P1 |
| FR-UI-03 | 按钮由服务端下发的启用清单渲染（`app.forum.attribute('cloginProviders')`），顺序与 `Providers::TYPES` 一致。 | P0 |
| FR-UI-04 | 按钮跳转到 `{forumBaseUrl}/clogin/login/{type}?redirect={当前路径+查询串}`。 | P0 |
| FR-UI-05 | 每个登录方式使用品牌色样式，按钮为 Flarum 原生 `.Button` 视觉。 | P2 |

> Flarum 2.x 中 LogInModal / SignUpModal / SettingsPage 属于按需加载的模块，前端必须用 `import()` 取得类后再 extend，而不是顶层静态 import。

### 5.3 发起登录（FR-LOGIN）

| 编号 | 需求 | 优先级 |
| --- | --- | --- |
| FR-LOGIN-01 | `GET /clogin/login/{type}` 校验：type 在白名单内且已启用；否则返回错误页。 | P0 |
| FR-LOGIN-02 | 生成 32 字节随机 `state`（64 位十六进制），把 `state`、`type`、`intent`（访客=login / 已登录=bind）、发起路径、时间戳写入会话键 `clogin.auth`。 | P0 |
| FR-LOGIN-03 | 回调地址为 `{forumBaseUrl}/clogin/callback/{state}`：`state` 放在路径中，避免 Clogin 在 `redirect_uri` 后再拼 `?type=&code=` 时与已有查询串冲突。 | P0 |
| FR-LOGIN-04 | 由服务端请求 `connect.php?act=login`，携带 `appid`、`appkey`、`type`、`redirect_uri`；解析 JSON，要求 `code == 0` 且返回 `url` 为 http/https，才 302 跳转。 | P0 |
| FR-LOGIN-05 | `redirect` 参数只接受同源相对路径（以单个 `/` 开头），`//host`、`\\`、绝对 URL 一律丢弃并回退到 `/`。 | P0 |
| FR-LOGIN-06 | 上游请求超时 15 秒、连接超时 8 秒、不跟随重定向、校验证书。 | P0 |
| FR-LOGIN-07 | 上游非 0 状态、响应非 JSON、网络异常分别映射到不同错误文案（见 §14）。 | P0 |

### 5.4 回调处理（FR-CALLBACK）

| 编号 | 需求 | 优先级 |
| --- | --- | --- |
| FR-CALLBACK-01 | 读取会话中的 `clogin.auth` 并立即**移除**（一次性），缺失则提示「登录会话已失效」。 | P0 |
| FR-CALLBACK-02 | 校验 `state` 常量时间比较（`hash_equals`）一致；不一致提示校验失败。 | P0 |
| FR-CALLBACK-03 | `state` 超过 15 分钟提示超时。 | P1 |
| FR-CALLBACK-04 | 若 Clogin 回传了 `type`，必须与会话里发起时的 type 相同。 | P0 |
| FR-CALLBACK-05 | `code` 必须为非空字符串。 | P0 |
| FR-CALLBACK-06 | 调 `connect.php?act=callback&appid=…&appkey=…&type=…&code=…`，要求 `code == 0` 且 `social_uid` 非空。 | P0 |
| FR-CALLBACK-07 | 按 `(provider=type, identifier=social_uid)` 查找 `login_providers`，找到即视为已绑定用户。 | P0 |
| FR-CALLBACK-08 | 新用户：用户名取自昵称（保留 Unicode 字母/数字/`_`/`-`，截断 24 字符、重名追加 `-1`、`-2`…）；`display_name` 保留原昵称（≤255 字符）；邮箱为确定性占位地址 `clogin-{type}-{sha256前16位}@{email_domain}`，重名追加计数；`is_email_confirmed=true`；`joined_at=now`；`faceimg` 为 http/https 时写入 `avatar_url`。 | P0 |
| FR-CALLBACK-09 | 自动注册关闭且没有绑定记录 → 错误页提示先注册并绑定。 | P1 |
| FR-CALLBACK-10 | 新账号依次触发 `RegisteringFromProvider`（保存前，可让扩展改档案）、保存、写绑定、`Registered` 事件。 | P1 |
| FR-CALLBACK-11 | 已有用户登录时，如果 `avatar_url` 为空且 `faceimg` 合法，补齐头像；不覆盖已上传头像。 | P2 |

### 5.5 会话建立（FR-SESSION）

| 编号 | 需求 | 优先级 |
| --- | --- | --- |
| FR-SESSION-01 | `RememberAccessToken::generate(userId)` 生成令牌，调用 `Flarum\Http\SessionAuthenticator::logIn($session, $token)` 建立会话。 | P0 |
| FR-SESSION-02 | `clogin.remember` 开启时，再用 `Rememberer::remember($response, $token)` 写入记住登录 cookie。 | P1 |
| FR-SESSION-03 | 成功后 302 回到发起登录时记录的路径（`bind` 场景回到带 `clogin_link=<type>` 的设置页）。 | P0 |

### 5.6 账号绑定与解绑（FR-ACCOUNT）

| 编号 | 需求 | 优先级 |
| --- | --- | --- |
| FR-ACCOUNT-01 | 设置页 `accountItems` 末尾加入「第三方账号」卡片；仅登录用户可见（由 SettingsPage 本身保证）。 | P0 |
| FR-ACCOUNT-02 | `GET /clogin/status` 需登录，返回已启用方式列表（type、label、linked）与 `hasPassword`；未配置时返回空列表。 | P0 |
| FR-ACCOUNT-03 | 未绑定的方式显示「绑定」链接；已绑定的显示「解绑」按钮。 | P0 |
| FR-ACCOUNT-04 | `bind` 流程：已登录用户的发起被标记为 bind；回调时若该 `(type, social_uid)` 已属于当前用户则提示已绑定，属于他人则拒绝，否则写入 `login_providers`。 | P0 |
| FR-ACCOUNT-05 | `POST /clogin/unlink`：仅允许当前登录用户操作；删除自己的该方式绑定；未绑定返回 404 `not_linked`；未知方式 422 `unknown_provider`；若用户无密码且只有这一种登录方式则返回 409 `last_login_method`。 | P0 |
| FR-ACCOUNT-06 | 前端解绑失败时用 Flarum 警告条显示对应文案。 | P1 |

### 5.7 错误提示（FR-ERR）

| 编号 | 需求 | 优先级 |
| --- | --- | --- |
| FR-ERR-01 | 服务端登录失败渲染统一风格 HTML 页：错误文案、可选的上游 `msg` 详情、「返回论坛」链接（指向论坛根地址）。 | P0 |
| FR-ERR-02 | 错误页带 `Cache-Control: no-store` 与 `noindex`。 | P1 |
| FR-ERR-03 | 错误文案按 `yang1145-clogin-oauth.forum.errors.*` 国际化；找不到时回退到通用文案，不显示裸 key。 | P0 |

## 6. 主流程

```
游客                        Flarum 插件                        Clogin                  第三方
 | 点 QQ 登录                    |                                  |                       |
 |--- GET /clogin/login/qq ---->|                                  |                       |
 |                              |-- 写 session(clogin.auth) -------|                      |
 |                              |-- GET connect.php?act=login ---->|                       |
 |                              |<-- {code:0,url} -----------------|                       |
 |<-- 302 url ------------------|                                  |                       |
 |---------------------------- 浏览器跟随 url ---------------------->|-- 授权 --------------->|
 |<------------------- 302 /clogin/callback/{state}?type=qq&code=…-|                       |
 |--- 回调 --->|               |                                  |                       |
 |             | 校验 state/type/code，pull session              |                       |
 |             |-- GET connect.php?act=callback ---->|                                  |
 |             |<-- {code:0, social_uid, nickname, faceimg…} ----|                       |
 |             | 查/建用户 + login_providers 绑定 + 建立会话     |                       |
 |<-- 302 回到 redirect 路径 ---|                                  |                       |
```

## 7. 接口设计

### 7.1 对 Clogin 的调用（全部服务端发起）

| 用途 | 方法 | 参数 | 说明 |
| --- | --- | --- | --- |
| 取登录地址 | GET `{base_url}/connect.php` | `act=login&appid&appkey&type&redirect_uri` | `redirect_uri` 为插件生成的回调 URL。成功判断 `code == 0`，使用 `url`；`qrcode` 可空。 |
| 用 code 换资料 | GET `{base_url}/connect.php` | `act=callback&appid&appkey&type&code` | 成功判断 `code == 0` 且 `social_uid` 非空；使用 `social_uid`、`nickname`、`faceimg`、`gender`、`location`、`ip`、`access_token`。 |
| 再次查询资料 | GET `{base_url}/connect.php` | `act=query&appid&appkey&type&social_uid` | 客户端提供 `queryProfile()`，本期不暴露 UI。 |

说明：文档中 `code=2` 表示「未完成登录」，本插件将其归入上游错误（非 0 即失败）。

### 7.2 插件对浏览器暴露的路由（forum 集合）

| 方法与路径 | 路由名 | 鉴权 | 说明 |
| --- | --- | --- | --- |
| `GET /clogin/login/{type}` | `clogin.login` | 游客或登录用户 | 发起登录；已登录时进入绑定模式 |
| `GET /clogin/callback/{state}` | `clogin.callback` | 游客 | Clogin 回调；校验一次性 state |
| `GET /clogin/status` | `clogin.status` | 登录用户 | 账号设置页读取绑定状态 |
| `POST /clogin/unlink` | `clogin.unlink` | 登录用户 | 解绑；请求体 `{"type":"qq"}` |

`GET /clogin/status` 响应示例：

```json
{
  "providers": [
    { "type": "qq", "label": "QQ", "linked": true },
    { "type": "wx", "label": "微信", "linked": false }
  ],
  "hasPassword": true
}
```

未配置（地址/APPID/APPKEY 有缺）时返回 `{"providers":[],"hasPassword":…}`。

`POST /clogin/unlink` 响应示例：成功 `200 {"ok":true,"type":"qq"}`；失败 `4xx {"ok":false,"reason":"not_linked"}`。

## 8. 数据模型

**不新增数据表**，完全复用 Flarum 核心的 `login_providers`：

| 列 | 值 |
| --- | --- |
| `user_id` | Flarum `users.id` |
| `provider` | Clogin `type`（qq/wx/…） |
| `identifier` | Clogin `social_uid` |
| `last_login_at` | 写入/登录时的时间 |

约束：`(provider, identifier)` 唯一，保证一个第三方身份只对一个 Flarum 用户。`users` 新增列（2.x 已有）：`display_name`、`avatar_url`。

不持久化 `access_token`、`ip`、`location`、`gender`：文档未说明 token 有效期及用途，先不落库；`access_token` 也不会传给事件监听器。

## 9. 设置项清单

| 设置键 | 后台标签 | 类型 | 默认值 |
| --- | --- | --- | --- |
| `clogin.base_url` | 聚合登录接口地址 | url | 空（未配置，留空时前台隐藏按钮） |
| `clogin.appid` | APPID | text | 空 |
| `clogin.appkey` | APPKEY | password | 空 |
| `clogin.auto_register` | 首次登录时自动注册 | boolean | 开 |
| `clogin.remember` | 登录后保持登录状态 | boolean | 开 |
| `clogin.email_domain` | 占位邮箱域名 | text | `clogin.local` |
| `clogin.provider.qq` | QQ 登录 | boolean | 开 |
| `clogin.provider.wx` | 微信登录 | boolean | 开 |
| `clogin.provider.alipay` | 支付宝登录 | boolean | 开 |
| `clogin.provider.sina` | 微博登录 | boolean | 开 |
| `clogin.provider.douyin` | 抖音登录 | boolean | 开 |
| `clogin.provider.bilibili` | 哔哩哔哩登录 | boolean | 开 |
| `clogin.provider.google` | 谷歌登录 | boolean | 关 |
| `clogin.provider.microsoft` | 微软登录 | boolean | 关 |
| `clogin.provider.gitee` | Gitee 登录 | boolean | 开 |
| `clogin.provider.github` | GitHub 登录 | boolean | 开 |

前端通过 `serializeToForum('cloginProviders', …)` 只拿到「已启用的 {type,label} 列表」，拿不到 APPID/APPKEY 等敏感设置。

## 10. 安全与隐私

| 风险 | 措施 |
| --- | --- |
| APPKEY 泄露 | APPKEY 仅出现在服务端向 Clogin 发起的请求中；前端只拿启用列表；不写入日志、不返回给浏览器。 |
| CSRF / 授权码注入（state 缺失） | 一次性随机 256-bit `state`，存会话，常量时间比较，回调即删除；绑定 type；15 分钟过期。 |
| 第三方身份被重放 | 授权码只能换取一次资料；绑定表 `(provider, identifier)` 唯一。 |
| 开放重定向 | `redirect` 仅允许单 `/` 开头的同源路径；Clogin 返回的 `url` 必须是 http/https。 |
| 传输安全 | 服务端 HTTP 客户端校验证书（不设置 `verify=false`），不自动跟随重定向。 |
| 账号被锁死 | 无密码且只剩一个登录方式时拒绝解绑。 |
| 误用已存在账号 | 不按昵称或占位邮箱做账号合并；只有 `(provider, social_uid)` 能定位已有账号。 |
| 占位邮箱伪造 | 域名可由管理员配置；文档与后台说明均为「占位、不可收信」，提醒管理员不要依赖邮件找回。 |
| 事件泄露 token | 传给 `RegisteringFromProvider` 的 payload 已剔除 `access_token`。 |

## 11. 非功能需求

- **兼容性**：Flarum 2.x（`flarum/core ^2.0`），PHP 8.3+；只使用 Eloquent / 查询构造器，兼容 MySQL、MariaDB、PostgreSQL、SQLite。
- **依赖**：不要求额外 Composer 包；HTTP 侧优先 `GuzzleHttp\Client`，其次 cURL，最后 `file_get_contents` 流封装。
- **国际化**：`locale/zh-Hans.yml` 与 `locale/en.yml`，命名空间 `yang1145-clogin-oauth`。
- **性能**：登录流程共 2 次对 Clogin 的 HTTP 请求；设置页进入时 1 次轻量 GET；无额外数据库表。
- **可维护性**：控制器拆分为 login/callback/status/unlink；公共逻辑在抽象控制器与 `UserRegistrar`；错误码集中翻译。
- **前端构建**：`flarum-webpack-config ^3.1.2`，产物 `js/dist/forum.js`、`js/dist/admin.js`（含 sourcemap）随仓库提交。

## 12. 验收标准

1. 后台可保存并在刷新后正确回显 16 个设置项，且默认值符合 §9。
2. 仅启用 QQ 时，登录/注册弹窗只出现 QQ 按钮；全部关闭时弹窗不出现该区域。
3. 点击按钮 → 浏览器先后经过 Clogin 与第三方授权页 → 返回 `/clogin/callback/{state}`；旧插件式 `state` 查询参数不再依赖。
4. 首次授权后库中新增 `users` 记录（`is_email_confirmed=1`、`display_name=昵称`、`avatar_url=faceimg`）与一条 `login_providers` 记录，用户进入论坛时已是登录态。
5. 同一 QQ 再次登录只命中 `/clogin/providers` 的记录，不新增用户。
6. 重放已用过的回调链接 → 「登录会话已失效」；篡改 state → 「登录校验失败」。
7. `auto_register` 关闭且访客未绑定 → 提示先注册并绑定，不创建用户。
8. 已登录用户绑定后，`/settings` 卡片即时显示已绑定；再次绑定同一方式 → 已绑定；绑定他人已有身份 → 拒绝。
9. 解绑成功后该方式可以重新绑定；唯一登录方式且无密码时拒绝解绑。
10. 任意浏览器开发者工具中的网络响应、HTML、JS、forum payload 均不含 APPKEY。
11. 关闭某方式后，直接访问 `/clogin/login/{type}` 被拒绝。
12. 未配置（地址/APPID/APPKEY 有缺）时：登录弹窗与设置页都不出现第三方登录区域；直接访问 `/clogin/login/{type}` 得到「尚未配置完成」错误页而不是 500。

## 13. 风险、假设与待确认项

| 项 | 说明 | 处理 |
| --- | --- | --- |
| Clogin 是否把 `redirect_uri` 的路径原样回跳 | 文档示例为 `redirect_uri` + `?type&code`，未说明是否保留路径与是否支持已带查询串的地址。 | 本插件把 state 放进路径，不需要 Clogin 回传 state；若某部署不支持带路径的 `redirect_uri`，需平台确认。 |
| Clogin 是否校验回调来源域名白名单 | 文档未说明控制台是否需要登记回调域名。 | 在 README 中说明「如控制台要求填写域名，请填写论坛域名并允许 `/clogin/callback/*`」。 |
| 占位邮箱能否收信 | 占位邮箱不可收信，用户无法通过邮箱找回密码。 | 后台与文档明确提示；用户仍可正常设置密码（需要管理员开启对应流程）。 |
| Clogin 返回的用户资料是否可信 | `social_uid` 由 Clogin 背书；昵称等仅作展示。 | 不把 `email`、`ip` 等资料用于权限判断。 |
| Flarum 2.x 后续小版本 API 变化 | 本实现基于 2.x 文档（v2.1 时代），使用 `Forum\Auth`、`Rememberer`、`SessionAuthenticator`、`Extend\*` 等公开类。 | 依赖约束 `^2.0`；升级后跑 §12 回归。 |
| 微信/支付宝 PC 扫码 | Clogin 可能返回 `qrcode` 字段，但 `url` 一般为带二维码的授权页。 | 本版直接跳转 `url`；如需自绘二维码可留待二期。 |

## 14. 错误码表（`yang1145-clogin-oauth.forum.errors.*`）

| key | 含义 | 触发点 |
| --- | --- | --- |
| `unknown_provider` | 登录方式不在白名单 | login/callback |
| `provider_disabled` | 方式被管理员关闭 | login/callback |
| `not_configured` | 地址/APPID/APPKEY 缺失或不合法 | 任意需调用 Clogin 的路由 |
| `session_unavailable` | 当前请求没有可写会话 | login/callback |
| `state_missing` | 没有发起中的登录或重复回调 | callback |
| `state_mismatch` | state 不一致 | callback |
| `state_expired` | 超过 15 分钟 | callback |
| `missing_code` | 无 code | callback |
| `type_mismatch` | 回传 type 与发起的 type 不同 | callback |
| `upstream_error` | Clogin 返回非 0（附 `msg`） | login/callback |
| `invalid_response` | 非 JSON / `url` 不是 http(s) | login/callback |
| `missing_uid` | 缺少 `social_uid` | callback |
| `network_error` | 连接/超时失败 | 任意请求 Clogin |
| `signup_disabled` | 自动注册关闭且未绑定 | callback（login 意图） |
| `not_logged_in` | bind 意图但会话用户已退出 | callback（bind 意图） |
| `already_bound_other` | 该第三方身份已被他人绑定 | callback（bind 意图） |

## 15. 里程碑

| 阶段 | 内容 | 状态 |
| --- | --- | --- |
| M1 | 文档调研、需求确认（Flarum 2.x、自动注册） | 完成 |
| M2 | 后端接口、注册与绑定逻辑 | 完成 |
| M3 | 前端扩展、后台设置、构建 dist | 完成 |
| M4 | 语言包、PRD、README | 完成 |
| M5 | 在 Flarum 2.x 实机上联调与回归 | 待用户环境执行 |
