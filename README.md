# Typecho Moments Plugin 🗨️

[![License](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![Typecho](https://img.shields.io/badge/Typecho-1.3.0+-green.svg)](https://typecho.org)

一个为 Typecho 博客系统提供动态（说说）功能的插件，支持后台管理、API 远程提交、Markdown 内容、图片上传及前端展示。

## 功能特性

- **动态管理**：在 Typecho 后台发布、编辑、删除和管理动态。
- **API 支持**：通过 REST 风格接口远程发布、编辑、删除和获取动态。
- **访问权限**：支持公开和隐藏动态，管理员及有效 API Token 可以访问隐藏动态。
- **Markdown**：支持 Markdown 内容和图片链接。
- **话题标签**：自动识别动态中的 `#话题`，支持按话题筛选。
- **图片上传**：支持连续上传多张图片，并将图片与动态关联。
- **图片存储**：通过 Typecho 原生上传接口保存图片，兼容本地存储及 ImageKitUploader 等接管 Typecho 上传流程的存储插件。
- **附件管理**：支持图片插入正文、单独删除及随动态删除。
- **多媒体内容**：支持网易云音乐、Bilibili 视频和豆瓣内容卡片。
- **主题适配**：提供前端初始化接口，支持自定义 CSS 和 JavaScript。
- **明暗模式**：支持浅色和深色显示。

## 环境要求

- Typecho 1.3.0
- PHP 环境及 Typecho 正常运行所需的扩展
- 支持 Typecho 使用的数据库

图片上传限制：单张图片最大 10 MiB。服务器 PHP 上传限制需要相应留出余量。

## 安装

1. 前往 [Releases](https://github.com/shingchi/Typecho-Plugin-Moments/releases) 下载最新版本。
2. 解压插件压缩包，将 `Moments` 目录上传至 Typecho 的 `/usr/plugins/` 目录。
3. 登录 Typecho 后台，进入「控制台 → 插件」。
4. 找到 Moments，点击启用。
5. 进入插件设置，根据需要配置相关选项。

安装完成后，插件会自动创建所需的数据表，并注册动态 API 路由及后台管理入口。

## 插件配置

启用插件后，可以在 Moments 设置页面配置以下选项。

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| API 远程提交 | 关闭 | 是否开放远程 API 写入功能 |
| API 访问令牌 | 空 | 用于远程 API 身份验证 |
| 每页动态数目 | 10 | 前端默认每页显示的动态数量 |
| 缩略图宽度 | 500 | 图片缩略图宽度，单位 px |
| 豆瓣图片代理地址 | `https://douban-proxy.deno.dev/?url=` | 用于加载豆瓣图书、音乐和电影封面 |
| 清空数据 | 否 | 禁用插件时是否删除插件产生的数据 |

### API 访问令牌

如果需要通过 API 远程提交动态：

1. 开启「API 远程提交」。
2. 生成或填写 API 访问令牌。
3. 保存配置。
4. 调用写入 API 时携带 Token。

建议使用至少 32 位的随机字符串，并妥善保管，不要将 Token 暴露在公开网页或前端 JavaScript 中。

API Token 不仅用于写入操作，也用于验证隐藏动态的访问权限。API 开启且 Token 有效时，可以通过 GET 接口读取隐藏动态。

### 图片存储

Moments 通过 Typecho 1.3.0 的统一上传入口 `Widget\Upload::uploadHandle()` 处理图片上传。

- **本地存储**：没有其他上传插件接管时，使用 Typecho 原生上传逻辑保存图片。
- **ImageKit**：安装并配置 ImageKitUploader 后，由其上传钩子接管 Typecho 上传流程。

Moments 自身负责记录图片元数据及其与动态的关联，不另行实现一套独立的图床上传流程。

删除图片时，也通过 Typecho 原生附件删除入口处理实际文件。

## 使用方法

### 后台管理

启用插件后，Typecho 后台会出现「动态」管理入口。

在这里可以：

- 发布和编辑动态。
- 管理动态内容及话题。
- 上传和管理图片附件。
- 将图片插入动态正文。
- 删除单张图片或删除动态。
- 设置动态公开或隐藏。

### 前端页面接入

在需要显示动态的 Typecho 页面模板中，添加：

```php
<?php \TypechoPlugin\Moments\Plugin::output('#moments', 10); ?>
```

参数说明：

| 参数 | 类型 | 默认值 | 说明 |
| --- | --- | --- | --- |
| `$dom` | string | `#moments` | 动态列表挂载的 CSS 选择器 |
| `$pageSize` | int/null | 后台配置的每页数量 | 前端每页显示的动态数量 |
| `$config` | array | `[]` | 前端初始化配置 |

例如：

```php
<?php \TypechoPlugin\Moments\Plugin::output(); ?>
```

使用默认容器 `#moments` 和后台设置的每页数量。

### 自定义 CSS 和 JavaScript

如果需要使用自己的 CSS 或 JavaScript，可以通过第三个参数指定资源地址：

```php
<?php \TypechoPlugin\Moments\Plugin::output('#moments', 10, [
    'css' => 'https://example.com/moments.css',
    'js'  => 'https://example.com/moments.js'
]); ?>
```

说明：

- 不传 `css` 和 `js` 时，自动加载插件自带的样式和脚本。
- 指定自定义地址后，将使用指定资源，不再加载对应的默认资源。
- 如果只需要替换 CSS，可以只传入 `css`，JavaScript 仍使用默认文件。
- 如果只需要替换 JavaScript，可以只传入 `js`，CSS 仍使用默认文件。

豆瓣图片代理地址由插件设置自动传入前端，不需要在调用 `output()` 时重复配置。

## API 文档

### 基本信息

API 基础地址：

```text
https://你的域名/api/moments
```

API 远程提交功能默认关闭。需要先在插件设置中开启，并配置有效的访问令牌。

### 身份验证

动态读取接口（GET `/api/moments` 和 GET `/api/moments/{mid}`）不强制要求 Token，但有效 API Token 可以获得隐藏动态的访问权限。

所有媒体管理接口（包括 GET）以及 POST、PUT、DELETE 动态写入操作，都必须携带有效 API Token。API 远程提交功能关闭时，所有需要 Token 的接口均不可用。

推荐使用 HTTP `Authorization` 请求头：

```http
Authorization: Bearer YOUR_API_TOKEN
```

也支持通过 `access_token` 查询参数传递 Token，但不建议使用查询参数，因为它可能被记录在服务器访问日志中。

### 动态访问权限

动态分为公开和隐藏两种状态，访问权限如下：

| 访问者 | 公开动态 | 隐藏动态 |
| --- | --- | --- |
| 匿名访客 | 允许 | 拒绝 |
| 普通用户 | 允许 | 拒绝 |
| 管理员 | 允许 | 允许 |
| 有效 API Token | 允许 | 允许 |
| 无效 API Token | 允许 | 拒绝 |

说明：

- 普通访客和普通登录用户只能读取公开动态。
- 管理员可以读取公开和隐藏动态。
- 当 API 远程提交功能开启时，携带有效 Token 的请求可以读取公开和隐藏动态。
- 无效 Token 不会获得隐藏动态的访问权限，但不会影响公开动态的读取。
- 当 API 远程提交功能关闭时，API Token 不具备访问隐藏动态的权限。

### 接口列表

| 请求方法 | 接口 | 功能 | 身份验证 |
| --- | --- | --- | --- |
| GET | `/api/moments` | 获取动态列表 | 可选 |
| GET | `/api/moments/{mid}` | 获取单条动态 | 可选 |
| POST | `/api/moments` | 发布动态 | 必须 |
| PUT | `/api/moments/{mid}` | 更新动态 | 必须 |
| DELETE | `/api/moments/{mid}` | 删除动态 | 必须 |
| POST | `/api/moments/media` | 上传图片 | 必须 |
| GET | `/api/moments/{mid}/media` | 获取动态关联图片 | 必须 |
| DELETE | `/api/moments/media/{media_id}` | 删除图片 | 必须 |

### 1. 获取动态列表

```http
GET /api/moments?page=1&pageSize=10
```

参数：

| 参数 | 类型 | 说明 |
| --- | --- | --- |
| `page` | int | 页码，默认 1 |
| `pageSize` | int | 每页数量，默认使用插件配置 |
| `topic` | string | 按话题筛选 |

成功响应：

```json
{
  "code": 200,
  "message": "Success",
  "data": {
    "moments": [],
    "pagination": {
      "page": 1,
      "pageSize": 10,
      "total": 0,
      "pages": 0
    }
  }
}
```

匿名访客和普通用户只能获取公开动态。管理员或携带有效 API Token 的请求可以获取公开及隐藏动态。

### 2. 获取单条动态

```http
GET /api/moments/123
```

将 `123` 替换为动态 ID。

成功时返回：

```json
{
  "code": 200,
  "message": "Success",
  "data": {
    "mid": 123,
    "content": "动态内容",
    "created": 1790000000
  }
}
```

访问隐藏动态需要管理员身份或有效 API Token。无权限访问隐藏动态时，接口按动态不存在处理。

### 3. 发布动态

```http
POST /api/moments
Content-Type: application/json
Authorization: Bearer YOUR_API_TOKEN
```

请求体：

```json
{
  "content": "这是一条通过 API 发布的动态。\n\n#生活 #记录",
  "media_ids": []
}
```

参数：

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `content` | string | 是 | 动态正文 |
| `media_ids` | array | 否 | 已上传图片的媒体 ID 列表 |

成功时返回新创建的动态数据。

### 4. 更新动态

```http
PUT /api/moments/123
Content-Type: application/json
Authorization: Bearer YOUR_API_TOKEN
```

请求体：

```json
{
  "content": "更新后的动态内容",
  "media_ids": [1, 2]
}
```

`media_ids` 用于同步动态关联的图片。如果不提交该字段，则不会修改现有图片关联。

### 5. 删除动态

```http
DELETE /api/moments/123
Authorization: Bearer YOUR_API_TOKEN
```

删除动态时，会同时处理该动态关联的图片文件、媒体关联记录和媒体记录。

如果图片文件删除失败，会保留相关记录和当前动态，避免丢失后续处理所需的信息。

### API 响应说明

常见响应字段：

| 字段 | 说明 |
| --- | --- |
| `code` | 业务状态码 |
| `status` | 操作状态，通常 `1` 为成功、`0` 为失败 |
| `message` | 响应说明 |
| `data` | 返回数据 |

常见错误：

| 状态码 | 说明 |
| --- | --- |
| 400 | 请求参数错误或操作失败 |
| 401 | Token 缺失或无效 |
| 404 | 接口未开放、请求的数据不存在或无权访问隐藏动态 |
| 200 | 请求成功 |

### 6. 上传图片

```http
POST /api/moments/media
Authorization: Bearer YOUR_API_TOKEN
Content-Type: multipart/form-data
```

使用 `multipart/form-data` 上传文件，文件字段名为 `file`。

可选参数：

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `mid` | int | 否 | 动态 ID。提供时，上传成功后立即将图片关联到该动态；不提供时，仅上传并登记媒体，之后可通过动态接口的 `media_ids` 关联 |

单张图片最大 10 MiB。文件类型仍由 Typecho 上传流程及已启用的上传存储插件进行校验。

成功响应：

```json
{
  "code": 200,
  "status": 1,
  "message": "图片上传成功",
  "data": {
    "id": 12,
    "type": "image",
    "name": "photo.jpg",
    "url": "https://example.com/usr/uploads/photo.jpg",
    "mime": "image/jpeg",
    "size": 123456,
    "created": 1790000000
  }
}
```

返回的 `data.id` 是媒体 ID，可用于发布或更新动态时的 `media_ids`。

### 7. 获取动态关联图片

```http
GET /api/moments/123/media
Authorization: Bearer YOUR_API_TOKEN
```

将 `123` 替换为动态 ID。

成功响应：

```json
{
  "code": 200,
  "status": 1,
  "message": "Success",
  "data": [
    {
      "id": 12,
      "type": "image",
      "name": "photo.jpg",
      "file_id": null,
      "url": "https://example.com/usr/uploads/photo.jpg",
      "mime": "image/jpeg",
      "size": 123456,
      "created": 1790000000
    }
  ]
}
```

`data` 是媒体数组；动态没有关联图片时返回空数组。

### 8. 删除图片

```http
DELETE /api/moments/media/12
Authorization: Bearer YOUR_API_TOKEN
```

将 `12` 替换为媒体 ID。

删除操作会删除实际图片文件，并清理该媒体的所有动态关联记录及媒体记录。若实际文件删除失败，会保留相关数据库记录，便于后续排查和处理。

### 媒体 API 认证说明

所有媒体 API 都必须携带有效 API Token，包括获取动态关联图片的 GET 请求。API 远程提交功能关闭时，媒体 API 不开放。

后台管理页面仍使用 Typecho 后台 Action，由管理员登录及 Typecho 安全验证保护；开放媒体 API 与后台 Action 是两套独立入口，但复用相同的媒体上传、查询和删除处理逻辑。

## 内容格式

动态正文支持 Markdown。

此外，还支持以下特殊内容：

### 话题标签

```text
今天记录一下生活。#日常 #阅读
```

插件会识别话题标签，并支持通过话题筛选动态。

话题由字母、数字、下划线及 Unicode 字符组成，长度为 2–30 个字符。

### Bilibili 视频

直接粘贴 Bilibili 视频链接即可：

```text
https://www.bilibili.com/video/BV1u1jsz2E6f
```

### 网易云音乐

直接粘贴网易云音乐链接即可。

### 豆瓣内容卡片

支持以下格式：

```markdown
[标题|评分|简介|封面图(可选)|作者(可选)](豆瓣链接)
```

例如：

```markdown
[七日世界|5.2|一本值得记录的书|https://img1.doubanio.com/lpic/s36104107.jpg](https://book.douban.com/subject/36104107)
```

豆瓣封面通过插件设置中的图片代理地址加载。

## 常见问题

### 1. API 提交提示 Token 错误

检查以下内容：

- 是否开启了「API 远程提交」。
- 是否已经填写并保存 API 访问令牌。
- 请求头中的 Token 是否与插件设置一致。
- 是否使用了正确的 Bearer 格式。

### 2. 图片上传失败

检查：

- PHP 的 `upload_max_filesize` 和 `post_max_size` 设置。
- Typecho 附件类型设置是否允许该图片格式。
- 上传目录是否具有写入权限。
- ImageKitUploader 等存储插件是否配置正常。
- 图片是否超过 Moments 的 10 MiB 单张限制。

### 3. 豆瓣封面无法显示

检查插件设置中的豆瓣图片代理地址是否有效，以及代理服务是否可以正常访问。

### 4. 前端动态列表无法显示

检查：

- 页面模板是否正确调用 `Plugin::output()`。
- 页面中是否存在对应的挂载容器。
- 插件的 CSS 和 JavaScript 是否成功加载。
- 浏览器开发者工具中是否存在 JavaScript 或网络请求错误。

## 更新日志

### 2.1.0

- 完善动态管理及 API 功能。
- 支持动态公开和隐藏状态管理。
- 完善 API 认证及隐藏动态访问权限。
- 支持 Markdown 正文和话题筛选。
- 支持多图片上传、附件管理及图片插入正文。
- 兼容本地存储和 ImageKit 等 Typecho 上传接管方案。
- 完善前端样式及明暗模式。

## 特别感谢

[猫东东](https://github.com/xa1st)

## 许可证

本项目采用 [MIT License](LICENSE) 开源协议。
