# 次元APi

> **原生 PHP 图床** · 无数据库 · 图片/视频双子系统 · 文件系统 + JSON 索引

原生 PHP 图床，无数据库。图片与视频为两个独立子系统：分组目录、索引文件和 API 参数完全隔离。项目提供后台上传管理、随机图片/视频/诗句接口、分组管理、直链访问，以及浏览器端与服务端图片压缩。

本项目适合部署在共享主机、VPS 或宝塔面板环境。所有状态保存在文件系统中，便于备份和迁移。

| 项目 | 说明 |
|:---|:---|
| 运行环境 | PHP 7.4+，GD 可选，`ffprobe` 可选 |
| 存储方式 | 文件系统 + JSON 索引，无数据库 |
| 子系统 | 图片、视频分组目录与索引完全隔离 |
| 对外接口 | 随机图片、随机视频、随机诗句、管理 API |
| 安全机制 | API Token、后台会话、CSRF、路径边界校验 |

<details open>
<summary><strong>目录</strong></summary>

- [功能](#功能)
- [架构与数据流](#架构与数据流)
- [部署](#部署)
  - [环境要求](#环境要求) · [上传文件](#上传文件) · [修改配置](#修改配置)
  - [配置 Web 服务器](#配置-web-服务器) · [验证安装](#验证安装) · [本地预览](#本地预览)
- [目录结构](#目录结构)
- [配置参考](#配置参考)
- [使用说明](#使用说明)
- [API](#api)
  - [通用约定](#通用约定) · [鉴权](#鉴权) · [接口列表](#接口列表) · [请求示例](#请求示例)
- [代码解释](#代码解释)
- [图片处理规则](#图片处理规则)
- [安全](#安全)
- [常见问题](#常见问题)

</details>

---

## 功能

- 图片与视频双子系统，分组、目录和索引互不混用。
- 后台创建、重命名、删除分组，支持图片/视频模式切换。
- 拖拽、多选、粘贴上传；上传队列并发控制；实时显示进度。
- 图片搜索、分页、复制链接、复制 Markdown、下载与删除。
- 视频搜索、分页、直接播放、复制链接与删除；不转码，保留原文件。
- 随机图片接口：`/api.php?img={分组ID}`，支持排除指定图片。
- 随机视频接口：`/api.php?video={分组ID}`，默认 302 跳转，可返回 JSON。
- 随机诗句接口：`/api.php?action=quote`，数据来自 `ShiJu/*.txt`。
- 浏览器端压缩与服务端 GD 优化；历史图片可批量压缩。
- 支持 API Token 与后台会话鉴权，写操作校验 CSRF。
- 可选 `ffprobe` 读取视频分辨率与时长，未安装不影响上传与播放。

---

## 架构与数据流

```text
浏览器
├─ /              → index.php           → ImageHost::summaries()
│                                       → VideoHost::summaries()
│                                       → ih_random_quote()
├─ /admin/        → admin/index.php     → admin/admin.js → api.php
├─ /compress.php  → 历史图片批量压缩
└─ /api.php       → 鉴权与分发          → ImageHost / VideoHost / 诗句接口
                                           ↓
                         imgs/、videos/ 文件系统 + data/*.json 索引
```

核心设计：

1. **真实目录是唯一事实来源**：分组由 `imgs/*`、`videos/*` 下实际存在的目录决定；`data/*.json` 只保存显示名称、上传记录和运行时状态。
2. **手动放入文件立即生效**：列表、随机接口直接扫描目录，不依赖索引是否重建。
3. **双系统隔离**：`?video=` 只实例化 `VideoHost`，`?img=` 或未指定子系统时走 `ImageHost`，不会返回另一子系统的数据。
4. **公开接口最小化**：随机图片、随机视频和随机诗句公开；其余读取和写操作需要登录态或 Token。
5. **无数据库**：JSON 索引通过 `flock` 加锁读写，避免并发上传写坏文件。

---

## 部署

> **部署前检查：** 默认管理员密码与 API Token 必须修改；`imgs/`、`videos/`、`data/` 必须可写；`data/` 必须禁止公网访问。

### 环境要求

- PHP 7.4+，建议 8.x。
- GD 扩展可选，用于压缩、缩放、BMP 转换和 WebP 处理。
- FFmpeg / `ffprobe` 可选，仅用于读取视频分辨率与时长。
- `imgs/`、`videos/`、`data/` 需要写权限。
- Apache 启用 `mod_rewrite`；Nginx 需自行配置重写、目录保护和 PHP 解析。

### 上传文件

将项目文件复制到站点根目录，注意包含隐藏文件 `.htaccess` 和 `.user.ini`。

Linux 示例（站点目录 `/var/www/imagehost`，Web 用户 `www-data`）：

```bash
sudo mkdir -p /var/www/imagehost
sudo cp -a ./. /var/www/imagehost/
sudo mkdir -p /var/www/imagehost/imgs /var/www/imagehost/videos /var/www/imagehost/data
sudo chown -R www-data:www-data /var/www/imagehost
sudo chmod -R 755 /var/www/imagehost
sudo chmod -R 775 /var/www/imagehost/imgs /var/www/imagehost/videos /var/www/imagehost/data
```

目录不存在时程序会自动创建。若修改 `config.php` 中的 `max_video_size`，需同步调大 `.user.ini` 或 `php.ini` 中的 `upload_max_filesize`、`post_max_size`，以及 Nginx 的 `client_max_body_size`。

`.user.ini` 默认按视频上限设置：

```ini
upload_max_filesize = 200M
post_max_size = 210M
```

Apache `mod_php` 不读取 `.user.ini`，需要直接修改 `php.ini`；PHP-FPM / CGI 环境通常会自动生效。

### 修改配置

编辑 `config.php`，至少完成以下修改：

- `admin_password`：后台密码，默认 `admin12345678`，部署后必须修改。
- `api_token`：API Token，必须替换为长随机字符串。
- `base_url`：独立域名时填写，如 `https://img.example.com`；留空时根据请求自动识别。

生成 Token 示例：

```bash
openssl rand -hex 32
```

### 配置 Web 服务器

Apache：项目自带 `.htaccess` 已处理 `/api` 重写、`data/` 禁止访问，以及图片/视频缓存头。

Nginx 参考配置：

```nginx
server {
    listen 80;
    server_name img.example.com;
    root /var/www/imagehost;
    index index.php;

    client_max_body_size 210m;

    location ^~ /data { deny all; }

    location = /api { rewrite ^ /api.php last; }

    location ~* ^/(imgs|videos)/.*\.php$ { deny all; }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

视频播放依赖 HTTP Range 请求；Nginx 静态文件模块默认支持。Apache 可通过 `.htaccess` 设置缓存头与 `Accept-Ranges`。

建议使用 HTTPS。`ih_base_url()` 会识别 `HTTPS` 和 `X-Forwarded-Proto`，反向代理场景下请正确传递 `X-Forwarded-Proto`。

### 验证安装

- 访问 `/`：显示首页，包含图片、视频、诗句三个 API 视图。
- 访问 `/admin/`：显示登录页。
- 使用修改后的密码登录，创建分组并上传一张图片。
- 打开生成的图片直链，应能正常显示。
- 访问 `/api.php`，应返回 JSON 健康检查。
- 访问 `/api.php?img=default`，应 302 跳转到随机图片。
- 访问 `/api.php?action=quote`，应返回诗句对象；若 `ShiJu/` 为空则返回 404。

宝塔面板：新建 PHP 站点并选择 PHP 7.4+；上传代码到站点根目录；将 `imgs/`、`videos/`、`data/` 设为可写；在站点配置中加入上述 Nginx 规则；修改 `config.php`；最后按本节步骤验证。

### 本地预览

```bash
php -S 127.0.0.1:8000
```

内置服务器不处理 `.htaccess`，仅用于本机预览。生产环境请使用 Apache 或 Nginx。

---

## 目录结构

```text
admin/
  admin.js           后台请求、上传队列、复制/删除等交互
  index.php          管理后台页面与登录态
imgs/                图片目录，自动生成
  {id}/YYYYMM/       分组图片，按年月归档
videos/              视频目录，自动生成
  {id}/YYYYMM/       分组视频，按年月归档
ShiJu/               随机诗句 txt，每个文件一个分类
data/                运行时数据，禁止公网访问
  groups.json        图片分组显示名
  indexes/           图片上传索引：{id}.json
  video_groups.json  视频分组显示名
  video_indexes/     视频上传索引：{id}.json
api.php              API 入口：鉴权、参数解析、接口分发
app.php              核心逻辑：工具函数、ImageHost、VideoHost
compress.php         历史图片批量压缩页面与分批接口
config.php           配置
index.php            首页：画廊、视频预览、随机诗句
.htaccess            Apache 重写、缓存与目录保护
.user.ini            PHP 上传限制
favicon.ico          站点图标，项目未内置，可自行放置
```

### 数据模型

图片记录：

| 字段 | 说明 |
|:---|:---|
| `id` | 接口记录中的标识；上传索引保存生成的文件标识，列表与删除接口使用组内相对路径 |
| `group` | 分组 ID |
| `file` | 组内相对路径，如 `202612/20261212123456789123a1b2c3.jpg` |
| `original` | 原始文件名 |
| `url` | 公开直链 |
| `size` | 文件体积，字节 |
| `width` / `height` | 图片尺寸 |
| `mime` | 图片 MIME |
| `created` | 上传时间戳 |
| `optimized` | 是否经过服务端优化 |

视频记录在图片记录基础上包含 `duration`，且 `id` 与 `file` 都是组内相对路径。无法探测元数据时 `width`、`height`、`duration` 为 `0`。

分组 ID 规则：`^[a-zA-Z0-9][a-zA-Z0-9_-]{0,31}$`，即 1-32 位字母、数字、下划线或短横线，且以字母或数字开头。

---

## 配置参考

`config.php` 返回一个关联数组，由 `app.php` 在启动时加载。

### 站点与路径

| 配置项 | 默认值 | 说明 |
|:---|:---|:---|
| `site_title` | `次元Api` | 站点名称；为空时回退为 `动漫图床` |
| `admin_password` | `admin12345678` | 后台密码，部署后必须修改 |
| `api_token` | `change-this-to-a-long-random-api-token` | API Token，部署后必须修改 |
| `base_url` | 空 | 站点域名，留空自动识别 |
| `upload_dir` | `__DIR__/imgs` | 图片存储目录 |
| `video_dir` | `__DIR__/videos` | 视频存储目录 |
| `data_dir` | `__DIR__/data` | 运行时数据目录 |
| `cors_origins` | `[]` | 允许跨域调用管理接口的 Origin；留空时管理接口仅同源 |

### 上传限制

| 配置项 | 默认值 | 说明 |
|:---|:---|:---|
| `max_upload_size` | `20 * 1024 * 1024` | 单张图片最大体积 |
| `max_video_size` | `200 * 1024 * 1024` | 单个视频最大体积 |
| `max_pixels` | `40000000` | 单图最大像素总量 |
| `upload_parallel` | `3` | 后台并发上传数，建议 2-4 |
| `allowed_mime` | JPG/PNG/GIF/WebP/BMP | 允许的图片 MIME 与扩展名映射 |
| `allowed_video_mime` | MP4/WebM/OGG/MOV/AVI/MKV/FLV/MPEG | 允许的视频 MIME 与扩展名映射 |

应用层限制与 PHP / Web 服务器限制是两个独立层次：PHP 未放宽时，文件在到达应用代码前就会被拒绝。

### 图片处理

| 配置项 | 默认值 | 说明 |
|:---|:---|:---|
| `compress_threshold` | `600 * 1024` | 超过该体积触发压缩 |
| `max_side` | `2560` | 长边超过该值等比缩放 |
| `jpeg_quality` | `82` | JPEG 重编码质量 |
| `webp_quality` | `82` | WebP 重编码质量 |
| `png_compression` | `6` | PNG 压缩级别，0-9 |

### 视频元数据

| 配置项 | 默认值 | 说明 |
|:---|:---|:---|
| `video_ffprobe` | 空 | `ffprobe` 路径；留空使用系统 PATH 中的 `ffprobe` |

`ffprobe` 只读取元数据，不参与转码。路径含空格时，在 `video_ffprobe` 中填写完整路径。

---

## 使用说明

### 后台

访问 `/admin/` 登录后可以：

- 切换图片/视频模式；两种模式分别保留当前分组与页码。
- 创建、重命名、删除分组。
- 拖拽、多选或粘贴文件加入上传队列。
- 搜索文件、分页浏览、复制链接、复制 Markdown、下载和删除。
- 取消“浏览器端压缩”以直接上传原图。

重命名分组会同步重命名存储目录与索引文件，因此旧链接会失效。删除分组会删除该分组目录及索引，操作不可撤销。

### 直链与随机接口

| 类型 | 格式 |
|:---|:---|
| 图片直链 | `/imgs/{id}/YYYYMM/{文件名}` |
| 视频直链 | `/videos/{id}/YYYYMM/{文件名}` |
| 随机图片 | `/api.php?img={id}` |
| 随机图片排除指定项 | `/api.php?img={id}&exclude={组内相对路径}` |
| 随机视频 | `/api.php?video={id}`，默认 302 跳转 |
| 随机视频 JSON | `/api.php?video={id}&redirect=0` |
| 随机视频排除指定项 | `/api.php?video={id}&exclude={组内相对路径}` |
| 随机诗句 | `/api.php?action=quote` 或 `/api.php?hitokoto` |

`exclude` 使用完整组内相对路径，例如 `202612/video.mp4`。随机图片会在扫描时跳过该文件；随机视频在扫描结果中过滤该路径。

已移除的写法：

- `?action=random&group=...`：返回 404。
- `/api.php?{分组ID}`：返回 404。
- `quote`、`hitokoto`、`daily`、`yiyan` 是诗句保留短路径，不建议用作分组 ID。

### 随机诗句数据

随机诗句从根目录 `ShiJu/` 读取，代码不内置诗句。

```text
ShiJu/
  古诗文-动物-写猫.txt
  现代诗.txt
```

每行格式：

```text
题目 | 作者 | 诗句
```

示例：

```text
春晓 | 孟浩然 | 春眠不觉晓，处处闻啼鸟
静夜思 | 李白 | 举头望明月，低头思故乡
```

规则：

- 文件名不含 `.txt` 的部分作为 `category`。
- 空行和以 `#` 开头的行会被忽略。
- 分隔符两侧空格会自动去除。
- BOM 会自动处理。
- 字段不完整或分隔符不足三段的行会被跳过。
- 新增或修改 txt 后无需重启，下次请求自动读取。
- 目录为空时接口返回 404。

---

## API

### 通用约定

统一响应格式：

```json
{ "code": 0, "msg": "ok", "data": {} }
```

`code` 为 `0` 表示成功，非 `0` 表示失败。错误同时带有对应 HTTP 状态码。

**请求方式：** 所有查询接口（`groups`、`list`、`session`、`quote`、随机图片/视频）同时支持 `GET` 与 `POST`；`POST` 时把 `action`、`img`、`video`、`group`、`page`、`per_page`、`q`、`exclude`、`redirect` 等同名字段放在表单体中，URL 查询参数仍按原方式工作。上传、删除、登录、logout 仍只接受 `POST`。两种方式的鉴权、响应结构与字段完全一致。

随机诗句接口直接返回诗句对象：

```json
{
  "content": "诗句内容",
  "origin": "题目",
  "author": "作者",
  "category": "古诗文-动物-写猫"
}
```

常见错误码：

| HTTP | `code` | 含义 |
|:---|:---|:---|
| 401 | 1 | 未登录或 API Token 无效 |
| 404 | 1 | 接口不存在、已移除或诗句目录为空 |
| 405 | 1 | 请求方法错误 |
| 413 | 1 | 超过 PHP 上传限制 |
| 429 | 1 | 登录失败次数过多，请按 `Retry-After` 等待 |
| 419 | 1 | CSRF Token 缺失或过期 |
| 422 | 1 | 参数或文件校验失败 |
| 500 | 1 | 服务器处理失败 |

### 性能与健壮性

- 图片列表、分组、随机接口优先复用 `data/indexes/*.json` 中已探测的宽高与 MIME；仅对新增或变动文件调用 `getimagesize()`。
- 视频列表、分组接口复用 `data/video_indexes/*.json` 中的分辨率与时长，不再对每个视频执行 `ffprobe`；随机视频按随机顺序按需探测，命中即返回。
- 删除图片/视频改为按组内相对路径精确定位，不再先全量扫描整个分组；路径经 `realpath()` 校验，阻止 `..` 越界。
- 随机诗句按文件大小与修改时间签名缓存解析结果，数据变化后自动重建缓存（`data/quote_cache.json`）。
- 公开接口（帮助、随机图片/视频）不启动 PHP 会话；Token 客户端也不会创建会话文件，减少会话锁竞争。
- 查询与表单参数统一按类型读取，`?q[]=x` 等数组型参数不会触发转换告警；`ids` 支持 JSON 数组或已解析数组。
- JSON 响应统一补充 `nosniff`、`Content-Length`，非法 UTF-8 自动替换，编码失败时仍返回可解析的 JSON。

以上优化不改变任何接口路径、鉴权方式、请求字段与响应结构。

### 鉴权

- Token：`X-Token: <api_token>` 或 `Authorization: Bearer <api_token>`。
- Token 只接受请求头，不接受 query 参数。
- 后台会话：通过 `/admin/` 登录；会话写操作需携带 `X-CSRF-Token`。
- 随机图片、随机视频和随机诗句为公开接口。
- 其他读取接口也需要登录态或 Token。

登录响应示例：

```json
{
  "code": 0,
  "msg": "登录成功",
  "data": { "csrf": "随机 CSRF Token" }
}
```

会话响应示例：

```json
{
  "code": 0,
  "msg": "ok",
  "data": {
    "logged_in": true,
    "csrf": "随机 CSRF Token",
    "max_upload_size": 20971520,
    "max_video_size": 209715200,
    "max_side": 2560,
    "parallel": 3
  }
}
```

### 接口列表

#### 公共接口

| 方法 | 路径 | 说明 |
|:---|:---|:---|
| GET/POST | `/api.php` | 健康检查与帮助信息 |
| POST | `/api.php?action=login` | 登录，字段 `password` |
| GET/POST | `/api.php?action=session` | 登录态与上传限制 |
| POST | `/api.php?action=logout` | 退出登录，需 CSRF |
| GET/POST | `/api.php?action=quote` | 随机诗句，别名 `hitokoto` / `daily` / `yiyan` |

#### 图片接口

| 方法 | 路径 | 说明 |
|:---|:---|:---|
| GET/POST | `/api.php?img=&action=groups` | 图片分组列表 |
| GET/POST | `/api.php?img=&action=list&group=...&page=1&per_page=30&q=...` | 图片列表 |
| GET/POST | `/api.php?img={id}` | 随机图片，支持 `exclude`（POST 时放表单） |
| POST | `/api.php?img=&action=create_group` | 创建图片分组：`id`、`name` |
| POST | `/api.php?img=&action=rename_group` | 重命名图片分组：`id`、`new_id`、`name` |
| POST | `/api.php?img=&action=delete_group` | 删除图片分组：`id` |
| POST | `/api.php?img=&action=upload` | 上传图片：`group`、`file` |
| POST | `/api.php?img=&action=delete_images` | 删除图片：`group`、`ids`（JSON 数组） |

#### 视频接口

| 方法 | 路径 | 说明 |
|:---|:---|:---|
| GET/POST | `/api.php?video=&action=groups` | 视频分组列表 |
| GET/POST | `/api.php?video=&action=list&group=...&page=1&per_page=30&q=...` | 视频列表 |
| GET/POST | `/api.php?video={id}` | 随机视频，默认 302 跳转 |
| GET/POST | `/api.php?video={id}&redirect=0` | 随机视频，返回 JSON |
| POST | `/api.php?video=&action=create_group` | 创建视频分组：`id`、`name` |
| POST | `/api.php?video=&action=rename_group` | 重命名视频分组：`id`、`new_id`、`name` |
| POST | `/api.php?video=&action=delete_group` | 删除视频分组：`id` |
| POST | `/api.php?video=&action=upload` | 上传视频：`group`、`file` |
| POST | `/api.php?video=&action=delete` | 删除视频：`group`、`ids`（JSON 数组） |

列表接口返回字段：

```json
{
  "code": 0,
  "msg": "ok",
  "data": {
    "items": [],
    "page": 1,
    "per_page": 30,
    "total": 0,
    "pages": 1
  }
}
```

随机视频 JSON 响应示例：

```json
{
  "code": 0,
  "msg": "ok",
  "data": {
    "id": "202612/20261212123456789123a1b2c3.mp4",
    "group": "default",
    "file": "202612/20261212123456789123a1b2c3.mp4",
    "original": "clip.mp4",
    "url": "https://img.example.com/videos/default/202612/20261212123456789123a1b2c3.mp4",
    "size": 10485760,
    "mime": "video/mp4",
    "width": 1920,
    "height": 1080,
    "duration": 30,
    "created": 1765526400
  }
}
```

### 请求示例

获取图片分组：

```bash
curl -H "X-Token: 你的Token" \
  "https://example.com/api.php?img=&action=groups"
```

同样的查询也可以通过 POST 提交，避免参数出现在 URL 中：

```bash
curl -X POST \
  -H "X-Token: 你的Token" \
  --data-urlencode "img=" \
  --data-urlencode "action=list" \
  --data-urlencode "group=default" \
  --data-urlencode "page=1" \
  --data-urlencode "per_page=30" \
  "https://example.com/api.php"
```

上传图片：

```bash
curl -X POST \
  -H "X-Token: 你的Token" \
  -F "group=default" \
  -F "file=@a.png" \
  "https://example.com/api.php?img=&action=upload"
```

上传视频：

```bash
curl -X POST \
  -H "X-Token: 你的Token" \
  -F "group=default" \
  -F "file=@a.mp4" \
  "https://example.com/api.php?video=&action=upload"
```

获取随机视频 JSON：

```bash
curl "https://example.com/api.php?video=default&redirect=0"
```

删除视频：

```bash
curl -X POST \
  -H "X-Token: 你的Token" \
  --data-urlencode "group=default" \
  --data-urlencode 'ids=["202612/a.mp4"]' \
  "https://example.com/api.php?video=&action=delete"
```

---

## 代码解释

> 以下片段均摘自当前项目源码，注释中的行号对应本版本实现；片段为便于阅读做了省略，完整逻辑请以源文件为准。

### 文件职责

| 文件 | 作用 |
|:---|:---|
| `app.php` | 配置加载、响应函数、鉴权、随机诗句、`ImageHost`、`VideoHost` |
| `api.php` | 解析 `img` / `video` 与 `action`，鉴权并分发接口 |
| `index.php` | 服务端渲染首页，展示图片分组、视频预览和随机诗句 |
| `admin/index.php` | 后台页面、登录态与前端启动参数 |
| `admin/admin.js` | 后台请求封装、上传队列、压缩、复制和删除交互 |
| `compress.php` | 历史图片扫描、分批压缩界面与处理接口 |
| `config.php` | 返回配置数组 |
| `.htaccess` | Apache 重写、缓存与目录保护 |
| `.user.ini` | PHP-FPM / CGI 上传限制 |

### 调用链

```text
首页     index.php → ImageHost::summaries() / VideoHost::summaries() → 扫描真实目录
首页诗句 index.php → ih_random_quote() → 每次页面加载随机展示
后台     admin/index.php + admin.js → api.php → ImageHost / VideoHost
随机图   api.php → ImageHost::randomImage() → 302 跳转
随机视频 api.php → VideoHost::randomVideo() → 302 跳转或 JSON
随机诗句 api.php → ih_random_quote() → 每次请求重新随机
压缩     compress.php → compressLibrary() / compressFiles()
```

### 启动与配置加载

```php
// app.php:3
declare(strict_types=1);

$appConfig = require __DIR__ . '/config.php';

function ih_config(?string $key = null)
{
    global $appConfig;
    return $key === null ? $appConfig : ($appConfig[$key] ?? null);
}
```

`app.php` 使用严格类型并加载 `config.php`。`ih_config()` 是全局配置读取入口：不传参数返回完整配置，传键名返回对应值或 `null`。所有入口文件都先 `require app.php`，因此配置只加载一次。

### 参数读取与接口别名

```php
// api.php:20
function ih_query_string(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}
```

`ih_query_string()` 将查询参数强制按字符串处理，数组型参数如 `?img[]=x` 会被视为空值，避免类型错误与告警。同类工具还有 `ih_post_string()`（表单字段）、`ih_query_int()`（整数分页参数）和 `ih_post_ids()`（删除用的 ID 列表），均对异常类型做了兜底。

```php
// api.php:26
$action = strtolower(ih_query_string('action'));
$quoteActions = ['quote', 'hitokoto', 'daily', 'yiyan'];
```

`action` 统一转为小写。`quote`、`hitokoto`、`daily`、`yiyan` 都会进入随机诗句分支；裸分组短链如果命中合法分组 ID，会进入“已移除接口”的 404 分支。

### 子系统分发

```php
// api.php:45
$videoRequested = array_key_exists('video', $_GET);
$imageRequested = array_key_exists('img', $_GET);

// api.php:301
if ($videoRequested) {
    ih_handle_video($action);
} elseif ($legacyGroup !== '') {
    ih_json(404, 1, '该接口已移除，请使用 /api.php?img={分组ID} 获取随机图片');
} elseif ($action === '' && !$imageRequested) {
    ih_general_help();
} else {
    ih_handle_image($action, $imageRequested);
}
```

`array_key_exists()` 判断参数是否存在，而不是判断值是否非空。因此 `?video=` 也会进入视频子系统。诗句与登录/会话接口在分发前处理，属于两个子系统共用逻辑。

### 响应封装

```php
// app.php
function ih_json(int $http, int $code, string $message, $data = null): void
{
    ih_send_json(ih_json_encode(['code' => $code, 'msg' => $message, 'data' => $data]), $http);
}
```

`ih_json()` 设置 HTTP 状态码、JSON 头、禁止缓存，并统一输出 `code/msg/data`。`ih_send_json()` 统一发送响应并补充 `nosniff` 与 `Content-Length`；`ih_json_encode()` 处理非法 UTF-8 与编码失败。`exit` 确保响应后不再继续执行。`ih_json_raw()` 用于诗句接口，直接输出对象，不套统一包装。

### 会话与 CSRF

```php
// app.php:62
session_name('IMAGEHOST_SESSION');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
```

Cookie 设置了 `HttpOnly`、`SameSite=Lax`，HTTPS 下自动启用 `Secure`。登录后通过 `session_regenerate_id(true)` 重建会话 ID，降低会话固定风险。会话按需启动：公开接口和纯 Token 请求不会创建 session 文件，只有携带后台 Cookie、登录/会话/诗句接口才会启动。

```php
// app.php:85
function ih_csrf_token(): string
{
    if (empty($_SESSION['imagehost_csrf'])) {
        $_SESSION['imagehost_csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['imagehost_csrf'];
}
```

CSRF Token 保存在会话中，后台写请求通过 `X-CSRF-Token` 请求头提交。`ih_check_csrf()` 使用 `hash_equals()` 做恒定时间比较。

### 鉴权流程

```php
// app.php:101
function ih_api_token(): string
{
    if (!empty($_SERVER['HTTP_X_TOKEN'])) {
        return trim((string)$_SERVER['HTTP_X_TOKEN']);
    }
    $authorization = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
        return trim($matches[1]);
    }
    return '';
}

// app.php
function ih_require_auth(bool $write = false): void
{
    if (isset($_COOKIE[ih_session_name()])) ih_start_session();
    if (ih_is_admin()) {
        if ($write) ih_check_csrf();
        return;
    }

    $configured = (string)ih_config('api_token');
    $provided = ih_api_token();
    if ($configured === '' || $provided === '' || !hash_equals($configured, $provided)) {
        ih_json(401, 1, '未登录或 API Token 无效');
    }
}
```

鉴权优先检查后台会话；会话存在时，写操作额外校验 CSRF。否则读取 `X-Token` 或 `Authorization: Bearer`，与 `config.php` 中的 `api_token` 做恒定时间比较。`api.php` 会按 `action` 判断是否为写操作。

### 分组模型

```php
// app.php:362
public function groups(): array
{
    $registry = $this->readJson($this->registryFile, ['groups' => []]);
    $displayNames = [];
    foreach ($registry['groups'] ?? [] as $group) {
        $displayNames[(string)$group['id']] = (string)$group['name'];
    }

    $groups = [];
    foreach (glob($this->uploadDir . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
        $id = basename($directory);
        if (!self::validGroupId($id)) continue;
        $groups[] = ['id' => $id, 'name' => $displayNames[$id] ?? $id, 'created' => filemtime($directory) ?: time()];
    }
    return $groups;
}
```

分组列表来自实际目录，`groups.json` 仅提供显示名称。手动在 `imgs/` 或 `videos/` 下创建合法目录，会自动出现在分组列表中。

创建分组时同时写注册表和创建目录。重命名分组时，代码会：

1. 校验新旧 ID 合法且不冲突。
2. 使用 `realpath()` 确认目录在根目录下，防止路径越界。
3. 重命名存储目录和索引文件。
4. 刷新索引中每条记录的 `group` 字段。
5. 更新注册表；若索引文件重命名失败，回滚目录重命名。

删除分组同样先检查目录边界，再递归删除目录、索引和注册记录。

### JSON 索引并发

```php
// app.php:255
function ih_mutate_json_file(string $file, array $default, callable $callback)
{
    $handle = fopen($file, 'c+');
    flock($handle, LOCK_EX);
    $raw = stream_get_contents($handle);
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) $data = $default;
    $result = $callback($data);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    rewind($handle);
    ftruncate($handle, 0);
    fwrite($handle, $json);
    fflush($handle);
    flock($handle, LOCK_UN);
    return $result;
}
```

读取、修改和写回在同一把排他锁内完成，避免并发上传时多个进程互相覆盖。读取侧 `ih_read_json_file()` 使用共享锁 `LOCK_SH`。JSON 损坏时会回退到默认值，不会导致整个服务不可用。

### 图片上传流程

```php
// app.php:783 ImageHost::upload()
public function upload(string $groupId, array $file): array
{
    $this->requireGroup($groupId);

    $info = @getimagesize($tmp);
    $mime = strtolower((string)$info['mime']);
    $allowed = ih_config('allowed_mime');
    if (!isset($allowed[$mime])) {
        throw new InvalidArgumentException('仅支持 JPG、PNG、GIF、WebP、BMP 图片');
    }

    $optimized = $this->optimizeImage($tmp, $mime, $info, $size);
    $subDirectory = date('Ym');
    $directory = $this->groupDirectory($groupId) . '/' . $subDirectory;
```

完整流程：

1. `api.php` 校验请求方法、鉴权、`POST` 大小限制和 `file` 字段是否存在。
2. `ImageHost::upload()` 校验 PHP 上传错误码、`is_uploaded_file()`、体积、`getimagesize()` 类型和像素总量。
3. 浏览器声明的 MIME 只作辅助检查；真实类型以 `getimagesize()` 为准。
4. `optimizeImage()` 按配置处理和重编码图片。
5. 文件保存到 `imgs/{id}/YYYYMM/`，文件名由时间戳、微秒和随机字节组成。
6. 记录写入 `data/indexes/{id}.json`；写索引失败时删除已保存文件，避免产生孤儿文件。
7. 返回带有公开直链的记录。

### 图片优化策略

```php
// app.php:1104
$mustConvert = $mime === 'image/bmp';
$needsResize = max($width, $height) > (int)ih_config('max_side');
$needsCompression = $size > (int)ih_config('compress_threshold');
if ($mime === 'image/gif' || (!$mustConvert && !$needsResize && !$needsCompression)) {
    return $result;
}
```

- GIF 直接跳过，保留动画。
- BMP 在 GD 可用时转为 PNG。
- 长边超过 `max_side` 时等比缩放。
- 超过 `compress_threshold` 时重编码压缩。
- WebP 会铺白底并关闭 alpha，输出标准 VP8，避免部分面板无法生成缩略图。
- 缩放或格式转换时采用新图；仅重编码时，只有体积变小才替换。
- 未安装 GD 时跳过服务端优化，不影响上传。

### 随机图片

```php
// app.php:661
public function randomImage(string $groupId, string $exclude = ''): array
{
    $this->requireGroup($groupId);
    $exclude = str_replace('\\', '/', trim($exclude));

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );

    while ($files) {
        $key = random_int(0, count($files) - 1);
        $path = $files[$key];
        array_splice($files, $key, 1);
        $info = @getimagesize($path);
        if ($info === false || !isset($allowedMime[$info['mime'] ?? ''])) continue;
        return $this->publicRecord([...]);
    }
}
```

随机图片从真实目录递归扫描，使用 `random_int()` 安全随机。候选文件会被逐个验证，遇到无效图片则移除并继续抽取。`api.php` 拿到结果后发送 `302` 跳转到直链，并设置 `Cache-Control: no-store`。

### 视频校验与上传

```php
// app.php:1463 VideoHost::containerVideoMime()
private function containerVideoMime(string $path): string
{
    $header = fread($handle, 16);
    if (substr($header, 4, 4) === 'ftyp') {
        $brand = substr($header, 8, 4);
        return $brand === 'qt  ' ? 'video/quicktime' : 'video/mp4';
    }
    if (substr($header, 0, 4) === "\x1A\x45\xDF\xA3") {
        // WebM / Matroska
    }
    // OggS、RIFF/AVI、FLV、MPEG ...
}
```

视频类型以容器头为最终依据。`finfo` 和浏览器 MIME 对 MKV、OGG、AVI 的标记经常不一致，因此只作为辅助信息。扩展名也只用于生成记录，不作为放行依据。

```php
// app.php:1712 VideoHost::upload()
$mime = $containerMime !== '' && isset($allowed[$containerMime]) ? $containerMime : '';
if ($mime === '') {
    throw new InvalidArgumentException('无法识别视频格式 ...');
}
```

上传流程校验体积、容器头、扩展名映射和声明 MIME；通过后原样保存到 `videos/{id}/YYYYMM/`，不转码。随后调用 `probeVideo()` 尝试读取元数据，并写入 `data/video_indexes/{id}.json`。

### 视频元数据探测

```php
// app.php:1504 VideoHost::probeVideo()
$command = escapeshellarg($ffprobe) . ' -v quiet -print_format json -show_format -show_streams '
    . escapeshellarg($path);
$lines = @exec($command, $outputLines, $status);
if ($status === 0 && $output !== '') {
    $decoded = json_decode($output, true);
    // 读取 streams[].width/height/duration 与 format.duration
}
if ($meta['width'] < 1 || $meta['height'] < 1) {
    $info = @getimagesize($path);
}
```

`ffprobe` 路径和文件路径都经过 `escapeshellarg()` 处理。命令失败或未安装 `ffprobe` 时，回退到 `getimagesize()` 尝试读取分辨率；仍失败时宽高和时长保持为 `0`。

### 随机视频

```php
// app.php:1693 VideoHost::randomVideo()
public function randomVideo(string $groupId, string $exclude = ''): array
{
    $videos = $this->scanGroupVideos($groupId);
    $candidates = [];
    foreach ($videos as $record) {
        if ($exclude !== '' && (string)$record['file'] === $exclude) continue;
        $candidates[] = $record;
    }
    if (!$candidates) throw new InvalidArgumentException('该分组暂无视频');
    return $candidates[random_int(0, count($candidates) - 1)];
}
```

随机视频基于组内文件选择，`exclude` 与组内相对路径精确匹配。已入库且未变动的视频直接复用索引元数据；未入库文件按随机顺序探测，抽到有效文件即返回，避免为单次请求运行全量 `ffprobe`。默认 302 跳转到直链；`redirect=0` 时返回 JSON 记录，便于前端预览和复制地址。

### 随机诗句

```php
// app.php:156
function ih_quote_candidates(): array
{
    $files = glob(__DIR__ . '/ShiJu/*.txt');
    sort($files, SORT_STRING);
    foreach ($files as $file) {
        $category = pathinfo($file, PATHINFO_FILENAME);
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $parts = array_map('trim', explode('|', $line, 3));
            if (count($parts) !== 3) continue;
            [$origin, $author, $content] = $parts;
            if ($origin === '' || $author === '' || $content === '') continue;
            $records[] = ['content' => $content, 'origin' => $origin, 'author' => $author, 'category' => $category];
        }
    }
    return $records;
}
```

解析结果按文件名、修改时间与体积签名缓存在 `data/quote_cache.json`，数据变化后会自动重建，无需重启。缓存不可写时自动退化为每次重新解析。`ih_random_quote()` 使用 `random_int()` 选取一句，并在会话中记录上次索引，尽量避开连续重复。

### 后台请求封装

```js
// admin/admin.js:37
async function request(action, options = {}) {
  const method = options.method || 'GET';
  const headers = Object.assign({}, options.headers || {});
  if (method === 'POST' && boot.csrf) headers['X-CSRF-Token'] = boot.csrf;
  const prefix = requestMode === 'video' ? 'video=' : 'img=';
  let url = API + '?' + prefix + '&action=' + encodeURIComponent(action);
  if (options.query) url += '&' + new URLSearchParams(options.query).toString();

  const response = await fetch(url, {
    method,
    headers,
    body: options.body || null,
    credentials: 'same-origin'
  });
  const result = JSON.parse(await response.text());
  if (!response.ok || result.code !== 0) throw new Error(result.msg || '请求失败');
  return result.data;
}
```

`request()` 统一处理模式前缀、CSRF 头、会话凭据和错误检查。所有后台写操作都经过这一层，避免遗漏 Token 或错误判断。

```js
// admin/admin.js:198
async function switchMode(mode) {
  if (mode === state.mode) return;
  if (state.running) { toast('请等待当前上传队列完成后再切换', true); return; }
  state.groupByMode[state.mode] = state.group;
  state.pageByMode[state.mode] = state.page;
  state.mode = mode;
  requestMode = mode;
  // 恢复目标模式的分组和页码，再重新加载
}
```

切换模式时会保存当前模式的分组和页码，并阻止上传队列执行中切换，避免文件被上传到错误的子系统。

### 上传队列

```js
// admin/admin.js:562
async function runQueue() {
  if (state.running) return;
  state.running = true;
  const workers = Array.from({length: boot.parallel}, async () => {
    while (true) {
      const item = state.queue.find((entry) => entry.status === 'waiting');
      if (!item) break;
      updateQueueItem(item, 'working', '准备中', 0);
      const prepared = await prepareFile(item);
      await uploadFile(item, prepared);
      updateQueueItem(item, 'done', '上传成功', 100);
    }
  });
  await Promise.all(workers);
}
```

上传队列按 `upload_parallel` 启动多个 worker，每个 worker 从队列中取“等待中”的文件。`prepareFile()` 对非 GIF、大于 300KB 的图片执行浏览器端压缩；`uploadFile()` 使用 `XMLHttpRequest` 上传并报告进度。

```js
// admin/admin.js:605
const context = canvas.getContext('2d', {alpha: false});
context.fillStyle = '#ffffff';
context.fillRect(0, 0, canvas.width, canvas.height);
const outputType = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp';
const blob = await new Promise((resolve) => canvas.toBlob(resolve, outputType, 0.84));
```

浏览器端压缩使用 `alpha: false` 和白底，避免输出带 alpha 的 VP8X WebP；JPEG 原图输出 JPEG，其余输出 WebP。若压缩后反而变大，则使用原文件。

### 批量压缩

```php
// compress.php:24
if ($isAdmin && ($_GET['ajax'] ?? '') === 'process') {
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($token === '' || !hash_equals($csrf, $token)) {
        ih_json(419, 1, '页面已过期，请刷新后重试');
    }
    $files = json_decode((string)($_POST['files'] ?? '[]'), true);
    ih_json(200, 0, 'ok', $store->compressFiles($files));
}
```

`/compress.php` 先用 `compressLibrary(true)` 扫描并统计超限图片，不修改文件。用户确认后，前端分批提交文件列表，`compressFiles()` 逐批处理。

`compressFiles()` 会校验分组 ID、拒绝包含 `..` 的相对路径，并用 `realpath()` 确认目标在分组目录内。GIF、WebP 和像素总量过大的图片会被跳过，避免动画丢失或 GD 内存溢出。每批处理完成后重建受影响分组的索引。

---

## 图片处理规则

- GIF 跳过服务端重编码，保留动画。
- BMP 在 GD 可用时转为 PNG。
- 超过 `compress_threshold` 或长边超过 `max_side` 时触发缩放与重编码。
- 缩放或格式转换时采用新图；仅重编码时，只有体积变小才替换原图。
- WebP 铺白底并转为标准 VP8，避免部分面板无法生成缩略图。
- 批量压缩跳过 GIF 和 WebP：GIF 保留动画，WebP 避免兼容性回退。
- 后台上传默认启用浏览器端压缩，可在上传区取消。
- 浏览器端压缩跳过 GIF 和小于 300KB 的图片；服务端仍可能按配置处理。

---

## 安全

> **安全基线：** 修改默认凭据、禁止 `data/` 公网访问、禁止上传目录执行 PHP、全程 HTTPS。以下条目应作为上线检查清单逐项确认。

- 部署后立即修改 `admin_password` 和 `api_token`。
- 禁止公网访问 `data/`，其中保存分组注册表和上传索引。
- 建议禁止 `imgs/`、`videos/` 执行 PHP，防止上传目录被用作脚本入口。
- 建议全程 HTTPS，并正确传递 `X-Forwarded-Proto`。
- 后台写操作使用 CSRF Token，Token 比较使用 `hash_equals()`。
- 跨域策略：公开接口（帮助、随机图片/视频、诗句）默认允许任意来源；管理接口默认仅同源，需要跨域时配置 `cors_origins` 白名单（`https://域名[:端口]` 精确匹配）。
- 登录接口按客户端 IP 限流：10 分钟内失败 5 次后返回 `429` 与 `Retry-After`，成功登录会清零计数；记录保存在 `data/login_attempts.json`。
- Host 头经过合法性校验后才用于生成直链；`500` 错误只对外返回通用提示，详细信息仅写入日志。
- API 响应附带 `nosniff`、`X-Frame-Options: DENY` 和 `Content-Security-Policy: default-src 'none'`。
- 删除分组、删除文件和批量压缩前都会校验路径边界。
- 视频上传以容器头判定真实类型，拒绝伪装成视频的其他文件。
- 页面引用 `favicon.ico`；项目未内置图标，可自行放置。

---

## 常见问题

- **上传提示超过大小**：检查 `config.php`、`.user.ini` / `php.ini` 和 Nginx `client_max_body_size` 是否一致。注意 `config.php` 中图片上限为 20MB，视频上限为 200MB。
- **Apache 环境上传仍被 20MB 截断**：`mod_php` 不读取 `.user.ini`，请修改 `php.ini` 的 `upload_max_filesize` 和 `post_max_size`。
- **图片不显示**：检查 `imgs/` 权限、文件是否存在、Web 服务器是否允许静态访问。
- **视频无法播放**：确认 Web 服务器支持 HTTP Range；检查视频容器头是否被识别；大文件是否触发上传或代理限制。
- **随机链接返回 401**：`/api.php?img={id}` 和 `/api.php?video={id}` 免鉴权；管理接口需要 Token 或登录态。
- **随机链接返回 404**：旧写法 `?action=random&group=...` 和 `/api.php?{id}` 已移除；也可能分组为空或 ID 非法。
- **手动放入文件不显示**：确认放在 `imgs/{id}/` 或 `videos/{id}/` 下，且扩展名与真实类型在允许列表中。列表和随机接口会实时扫描目录。
- **诗句接口返回 404**：`ShiJu/` 不存在或没有符合格式的 txt 行。
- **重命名分组后链接失效**：这是预期行为。重命名会同步修改目录名和索引中的 `group` 字段，旧 URL 不再指向文件。
