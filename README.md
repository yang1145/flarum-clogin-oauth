# Flarum Clogin OAuth

为 **Flarum 2.x** 提供 Clogin（中文名：彩虹聚合登录系统）对接：QQ、微信、支付宝、微博、抖音、哔哩哔哩、Gitee、GitHub、Google、Microsoft 一键登录。Clogin 是一套通用的聚合登录系统，任何部署了该接口的站点都可以接入。

需求与设计见 [docs/PRD.md](docs/PRD.md)。

## 特性

- 登录弹窗 / 注册弹窗底部自动追加已启用的第三方登录按钮
- 首次登录自动注册并直接进入论坛（Clogin 不返回邮箱，会生成占位邮箱）
- 已登录用户可在「设置 → 第三方账号」绑定 / 解绑
- APPKEY 只在服务器端使用，不会出现在任何浏览器可见内容中
- 一次性 `state` 校验、同源重定向限制、15 分钟超时
- 后台可配置服务地址、APPID/APPKEY、10 种登录方式开关等
- 简体中文 / English 文案

## 环境要求

- Flarum `^2.0`（PHP `^8.3`）
- 一个 Clogin 应用：能拿到 APPID、APPKEY
- 若修改设置后前台没有立即变化，执行 `php flarum cache:clear` 再刷新页面

## 安装

### 从本仓库安装（path 仓库）

把本仓库放到 Flarum 根目录的 `packages/flarum-clogin-oauth`（或任意位置），在 Flarum 根目录的 `composer.json` 里加入 path 仓库：

```json
{
  "repositories": [
    { "type": "path", "url": "packages/flarum-clogin-oauth", "options": { "symlink": true } }
  ]
}
```

然后：

```bash
composer require yang1145/flarum-clogin-oauth:@dev
php flarum cache:clear
```

### 从 Packagist / VCS

```bash
composer require yang1145/flarum-clogin-oauth
php flarum cache:clear
```

安装后在 **管理后台 → 扩展** 中启用 **Clogin OAuth**。

> 仓库已提交构建好的 `js/dist/forum.js`、`js/dist/admin.js`，安装时不需要 Node 环境。

## 配置

1. 在彩虹聚合登录系统（Clogin）中创建应用，记下接口地址、APPID、APPKEY。
2. Flarum 后台 → 扩展 → **Clogin OAuth**：
   - **聚合登录接口地址**：填你的 Clogin 部署根地址（不带 `/connect.php`），默认留空；留空时前台不会显示第三方登录按钮。
   - **APPID** / **APPKEY**：填入上一步的值。
   - 在十个登录方式开关里保留需要的方式（Google / Microsoft 默认关闭）。
   - **首次登录时自动注册**：默认开启。
   - **登录后保持登录状态**：默认开启。
   - **占位邮箱域名**：默认 `clogin.local`，可按需修改。
3. 保存。地址与凭据齐全后，打开论坛登录框即可看到按钮。

### 彩虹聚合登录系统（Clogin）侧

插件在每次登录时把回调地址生成为：

```
https://你的论坛域名/clogin/callback/<64位随机state>
```

如果控制台需要登记回调域名/回调地址，请填写论坛域名，并允许 `/clogin/callback/*` 路径。文档中的 `redirect_uri` 是每次请求传入的参数，因此通常不需要逐条登记。

## 使用

- **游客**：点登录弹窗里的「QQ / 微信 / …」→ 在第三方完成授权 → 自动回到论坛并已登录。
- **首次登录**：自动创建 Flarum 账号：
  - 用户名：取昵称中 Flarum 允许的字符，重名自动加后缀
  - 显示名：原昵称
  - 邮箱：`clogin-<type>-<hash>@<占位邮箱域名>`（仅用于满足 Flarum 的唯一邮箱约束，**不可收信**）
  - 头像：直接把 Clogin 返回的 `faceimg` 写入头像 URL
- **已有用户**：设置 → 第三方账号 → 绑定 / 解绑。
  - 如果账号没有设置密码且这是唯一的登录方式，解绑会被拒绝，避免锁死账号。
  - 一个第三方身份只能绑定一个 Flarum 账号；已绑定他人的身份会被拒绝。

## 常见问题

**点按钮后出现「登录会话已失效 / 登录校验失败」**
说明回调回来时没有找到发起登录时写入的会话 `state`。常见原因：登录过程中换了域名（http/www）、浏览器禁用了 Cookie、会话被清理，或者回调 URL 被二次跳转/代理改写。请从同一个域名重新发起登录。

**登录框里没有第三方登录按钮**
后台的地址、APPID、APPKEY 至少有一项为空，或地址不是以 `http://` / `https://` 开头。填齐三项并保存后按钮才会出现；此时直接访问 `/clogin/login/{type}` 会得到「聚合登录尚未配置完成」提示页。

**APPKEY 输入框里显示圆点**
这是密码型输入框的正常表现，保存的值就是所填的明文，不会丢失。

**用户收不到邮件 / 不能用邮箱找回密码**
自动注册生成的占位邮箱不可收信，这是 Clogin 不返回邮箱导致的固有限制。可在后台文案中说明，或关闭「首次登录时自动注册」，让用户先注册再绑定。

**微信 / 支付宝登录显示二维码**
插件把浏览器跳到 Clogin 返回的 `url`，由第三方授权页展示二维码，这是预期行为。

## 开发

仓库自带 dist，只有修改前端源码时才需要 Node：

```bash
cd js
npm install
npm run build     # 生产构建 -> js/dist
npm run dev       # 监听开发
```

前端源码在 `js/src`，PHP 在 `src`，入口与扩展器在 `extend.php`。

## 目录结构

```
extend.php                    路由、设置、前端资源、语言包注册
src/CloginClient.php          调用 connect.php（login/callback/query）
src/CloginException.php       可展示给访客的错误
src/Providers.php             登录方式白名单、开关、文案 label
src/Support/UserRegistrar.php 首次登录建号、绑定记录、事件
src/Controllers/              login / callback / status / unlink 控制器
js/                           Flarum 2.x 前端源码与 webpack 构建
less/forum.less               登录按钮与账号卡片样式
locale/                       简体中文与 English
docs/PRD.md                   产品需求文档
```

## 许可

[MIT](LICENSE)。本项目基于 [netcccyun/flarum-clogin-oauth](https://github.com/netcccyun/flarum-clogin-oauth) 的 1.x 思路为 Flarum 2.x 重写。
