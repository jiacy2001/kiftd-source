# KIFTD 重构方案总结

## 📋 概述

本文档总结了将 KIFTD 从 Java 架构重构为 PHP + Laravel 架构的完整方案，旨在更好地适配宝塔面板一键部署，实现前后端分离，并支持更丰富的功能。

---

## 🎯 核心目标

1. **技术栈现代化** - 从 Java + Spring Boot 迁移到 PHP + Laravel
2. **宝塔面板适配** - 提供一键部署脚本和宝塔面板插件
3. **前后端分离** - 用户界面和管理后台独立部署
4. **功能增强** - 添加 OAuth 登录、多存储驱动、用户配额等功能
5. **易于维护** - 降低部署和维护门槛

---

## 🏗️ 架构设计

### 技术栈选择

| 层级 | 技术方案 | 说明 |
|------|----------|------|
| **后端框架** | Laravel 10+ | 成熟稳定、生态丰富、宝塔完美支持 |
| **前端框架** | Vue 3 + Vite | 现代前端、开发效率高 |
| **UI组件库** | Element Plus / Naive UI | 组件丰富、文档完善 |
| **数据库** | MySQL 5.7+ / MariaDB | 宝塔标配、性能优秀 |
| **缓存** | Redis | 会话存储、数据缓存 |
| **Web服务器** | Nginx | 高性能、宝塔集成 |

### 项目结构

```
kiftd/
├── app/                          # Laravel 应用
│   ├── Contracts/              # 接口定义
│   │   └── StorageDriver.php
│   ├── Services/               # 业务服务
│   │   └── Storage/
│   │       ├── StorageManager.php
│   │       ├── LocalStorageDriver.php
│   │       ├── OssStorageDriver.php
│   │       └── ...
│   ├── Models/                 # 数据模型
│   │   ├── File.php
│   │   ├── User.php
│   │   └── StorageConfig.php
│   └── Http/
│       └── Controllers/
│           └── Api/
│               └── FileController.php
├── public/                       # Web根目录
│   ├── index.php               # API入口
│   ├── pan/                    # 用户端SPA
│   └── admin/                  # 管理后台SPA
├── storage/                     # 本地存储
│   ├── app/public/             # 用户文件
│   ├── logs/                   # 日志
│   └── ...
├── examples/                    # 示例代码
│   ├── deploy/                 # 部署脚本
│   │   ├── install.sh
│   │   └── bt_plugin.json
│   ├── Controllers/
│   └── Models/
└── REFACTORING_PLAN.md          # 详细重构方案
```

---

## 🚀 核心功能实现

### 1. 存储驱动系统

**设计思路**：通过接口定义统一的存储操作，支持多种存储后端无缝切换。

**关键文件**：
- `app/Contracts/StorageDriver.php` - 存储驱动接口
- `app/Services/Storage/LocalStorageDriver.php` - 本地存储实现
- `app/Services/Storage/StorageManager.php` - 存储管理器

**支持的存储**：
- ✅ 本地存储
- 🔄 阿里云 OSS
- 🔄 腾讯云 COS
- 🔄 七牛云
- 🔄 AWS S3

### 2. 用户认证系统

**功能特性**：
- 账号密码登录/注册
- 邮箱验证码
- 手机验证码
- QQ 授权登录
- 微信授权登录
- JWT / Sanctum API认证

**数据模型**：
- `users` - 用户表
- `oauth_accounts` - OAuth关联表

### 3. 文件管理系统

**功能特性**：
- 文件上传/下载
- 分片上传（大文件支持）
- 文件预览（图片、音视频、PDF）
- 文件夹管理
- 文件搜索
- 存储配额管理

**数据模型**：
- `files` - 文件/文件夹表（统一设计）

### 4. WebDAV 支持

通过 `sabre/dav` 库实现完整的 WebDAV 协议支持。

---

## 🐳 宝塔面板部署方案

### 一键安装脚本

```bash
# 下载安装脚本
wget https://raw.githubusercontent.com/your-repo/kiftd/main/examples/deploy/install.sh

# 执行安装（参数：域名 数据库名 数据库用户 数据库密码）
chmod +x install.sh
./install.sh pan.example.com kiftd kiftd your_password
```

### 宝塔面板插件

提供完整的宝塔面板插件，支持：
- 一键安装/卸载
- 可视化配置
- 性能监控
- 日志查看
- 在线更新

插件配置文件：`examples/deploy/bt_plugin.json`

### 部署架构

**双域名方案（推荐）**：
```
pan.example.com     → 用户网盘界面
admin.example.com   → 管理后台界面
api.example.com     → API服务（可选）
```

**单域名方案**：
```
pan.example.com/     → 用户网盘界面
pan.example.com/admin → 管理后台
pan.example.com/api/* → API接口
```

---

## 📊 数据库设计（改进版）

### users 表
```sql
- id, username, email, phone, password
- avatar, status, role
- storage_quota, storage_used
- created_at, updated_at
```

### files 表
```sql
- id, uuid, name, original_name
- mime_type, size, extension, hash
- parent_id, user_id
- storage_driver, storage_config_id, storage_path
- is_folder, constraint_level
- created_at, updated_at, deleted_at
```

### storage_configs 表
```sql
- id, name, driver, config(JSON)
- is_default, status
- created_at, updated_at
```

### oauth_accounts 表
```sql
- id, user_id, provider, provider_user_id
- nickname, avatar
- access_token, refresh_token, expires_at
- created_at, updated_at
```

---

## 🔌 API 接口设计

### 认证模块
```
POST   /api/auth/login          # 账号登录
POST   /api/auth/register       # 用户注册
GET    /api/auth/oauth/{provider} # OAuth跳转
POST   /api/auth/sms/send       # 发送短信验证码
POST   /api/auth/sms/login      # 短信登录
POST   /api/auth/logout         # 退出登录
GET    /api/auth/user           # 获取用户信息
```

### 文件模块
```
GET    /api/files               # 文件列表
POST   /api/files/upload        # 上传文件
POST   /api/files/upload/chunk  # 分片上传
GET    /api/files/{id}/download # 下载文件
GET    /api/files/{id}/stream   # 流媒体播放
POST   /api/files/delete        # 删除文件
POST   /api/files/folder        # 创建文件夹
GET    /api/files/search        # 搜索文件
```

### 管理模块
```
GET    /api/admin/users         # 用户列表
POST   /api/admin/users         # 创建用户
PUT    /api/admin/users/{id}    # 更新用户
DELETE /api/admin/users/{id}    # 删除用户
GET    /api/admin/storage       # 存储配置
POST   /api/admin/storage       # 添加存储配置
GET    /api/admin/system        # 系统信息
PUT    /api/admin/system        # 系统设置
```

---

## 📅 开发计划

### 第一阶段：基础搭建（2-3周）
- [ ] Laravel 项目初始化
- [ ] 数据库设计与迁移
- [ ] 用户认证系统
- [ ] 基础文件管理
- [ ] 用户端基础界面

### 第二阶段：核心功能（2-3周）
- [ ] 分片上传
- [ ] 文件预览
- [ ] 文件夹管理
- [ ] WebDAV 支持

### 第三阶段：存储扩展（1-2周）
- [ ] 存储驱动接口
- [ ] 本地存储实现
- [ ] 云存储实现（OSS/COS等）
- [ ] 后台存储配置

### 第四阶段：OAuth与高级功能（2-3周）
- [ ] QQ登录
- [ ] 微信登录
- [ ] 手机验证码
- [ ] 用户配额管理

### 第五阶段：管理后台（2周）
- [ ] 用户管理
- [ ] 文件管理
- [ ] 系统设置
- [ ] 存储配置

### 第六阶段：部署优化（1-2周）
- [ ] 宝塔部署脚本
- [ ] 性能优化
- [ ] 安全加固
- [ ] 文档编写

---

## 📈 优势对比

| 对比项 | 原Java版本 | 重构后PHP版本 |
|--------|-----------|-------------|
| 部署难度 | 需要Java环境，配置复杂 | 宝塔一键安装，简单快捷 |
| 服务器要求 | 内存占用较高 | 配置要求低，节省资源 |
| 开发效率 | Java生态重，开发较慢 | Laravel生态丰富，快速开发 |
| 维护成本 | Java开发人员稀缺 | PHP开发人员充足 |
| 扩展能力 | 需要自行实现各功能 | Laravel生态现成解决方案 |
| 成本 | 较高 | 更低 |

---

## 📁 相关文件

- [REFACTORING_PLAN.md](REFACTORING_PLAN.md) - 详细重构方案
- [examples/StorageDriver.php](examples/StorageDriver.php) - 存储驱动接口
- [examples/LocalStorageDriver.php](examples/LocalStorageDriver.php) - 本地存储实现
- [examples/StorageManager.php](examples/StorageManager.php) - 存储管理器
- [examples/Models/File.php](examples/Models/File.php) - 文件模型
- [examples/Controllers/FileController.php](examples/Controllers/FileController.php) - 文件控制器
- [examples/deploy/install.sh](examples/deploy/install.sh) - 宝塔安装脚本
- [examples/deploy/bt_plugin.json](examples/deploy/bt_plugin.json) - 宝塔插件配置

---

## 🤝 贡献指南

我们欢迎任何形式的贡献！

1. Fork 本仓库
2. 创建特性分支 (`git checkout -b feature/AmazingFeature`)
3. 提交更改 (`git commit -m 'Add some AmazingFeature'`)
4. 推送到分支 (`git push origin feature/AmazingFeature`)
5. 创建 Pull Request

---

## 📄 许可证

本项目使用与原 KIFTD 相同的许可证。

---

**祝您重构顺利！** 🎉
