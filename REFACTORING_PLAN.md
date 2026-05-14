# KIFTD 重构方案

## 一、技术选型建议

### 方案一：PHP 生态（推荐，适合宝塔部署）

| 层级 | 技术选择 | 理由 |
|------|----------|------|
| **后端框架** | Laravel 10+ | 成熟、稳定、生态丰富、宝塔面板完美支持 |
| **前端框架** | Vue 3 + Element Plus / Naive UI | 现代化、组件丰富、开发效率高 |
| **数据库** | MySQL 5.7+ / MariaDB | 宝塔标配，性能优秀 |
| **缓存** | Redis | 会话存储、缓存支持 |
| **队列** | Laravel Queue | 异步处理大文件上传、转码等任务 |
| **文件系统** | Laravel Filesystem | 支持本地、OSS、COS等多种存储驱动 |

### 方案二：Node.js 生态

| 层级 | 技术选择 | 理由 |
|------|----------|------|
| **后端框架** | NestJS | TypeScript 支持，架构优雅 |
| **前端框架** | React + Ant Design | 生态强大 |
| **数据库** | MySQL + Prisma ORM | 类型安全 |
| **缓存** | Redis | 同方案一 |

---

## 二、架构设计（推荐 PHP + Laravel 方案）

### 2.1 总体架构

```
┌─────────────────────────────────────────────────────────┐
│                         前端层                           │
│  ┌─────────────────┐          ┌─────────────────┐      │
│  │  用户网盘界面   │          │  后台管理界面   │      │
│  │  (Vue 3 SPA)   │          │  (Vue 3 SPA)    │      │
│  └────────┬────────┘          └────────┬────────┘      │
└───────────┼────────────────────────────┼───────────────┘
            │                            │
┌───────────▼────────────────────────────▼───────────────┐
│                      反向代理 (Nginx)                   │
│  ┌─────────────────┐          ┌─────────────────┐     │
│  │  pan.example.com│          │  admin.example.com│    │
│  └────────┬────────┘          └────────┬────────┘     │
└───────────┼────────────────────────────┼───────────────┘
            │                            │
┌───────────▼────────────────────────────▼───────────────┐
│                     Laravel 后端 API                    │
│  ┌─────────────────────────────────────────────────┐  │
│  │  ┌──────────────┐  ┌──────────────┐            │  │
│  │  │  用户认证    │  │  文件管理    │            │  │
│  │  │  & OAuth    │  │  & 存储驱动   │            │  │
│  │  └──────────────┘  └──────────────┘            │  │
│  │  ┌──────────────┐  ┌──────────────┐            │  │
│  │  │  后台管理    │  │  WebDAV 支持 │            │  │
│  │  └──────────────┘  └──────────────┘            │  │
│  └─────────────────────────────────────────────────┘  │
└────────────────────────────────────────────────────────┘
```

### 2.2 双域名/路径部署方案

| 方案 | 说明 | 优势 |
|------|------|------|
| **双域名** | pan.example.com (用户端) + admin.example.com (管理端) | 完全分离、安全隔离 |
| **路径分离** | example.com/ (用户端) + example.com/admin (管理端) | 部署简单、省域名 |

---

## 三、数据库设计（改进版）

### 3.1 用户表 (users)

```sql
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL COMMENT '用户名',
    email VARCHAR(100) UNIQUE COMMENT '邮箱',
    phone VARCHAR(20) UNIQUE COMMENT '手机号',
    password VARCHAR(255) NOT NULL COMMENT '密码',
    avatar VARCHAR(255) COMMENT '头像',
    status TINYINT DEFAULT 1 COMMENT '状态 0禁用 1正常',
    role VARCHAR(20) DEFAULT 'user' COMMENT '角色 user/admin',
    storage_quota BIGINT DEFAULT 10737418240 COMMENT '存储配额 默认10G',
    storage_used BIGINT DEFAULT 0 COMMENT '已用存储',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户表';
```

### 3.2 OAuth 关联表 (oauth_accounts)

```sql
CREATE TABLE oauth_accounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL COMMENT '用户ID',
    provider VARCHAR(20) NOT NULL COMMENT '提供商 qq/wechat/weibo/github',
    provider_user_id VARCHAR(100) NOT NULL COMMENT '第三方用户ID',
    nickname VARCHAR(100) COMMENT '昵称',
    avatar VARCHAR(255) COMMENT '头像',
    access_token TEXT COMMENT '访问令牌',
    refresh_token TEXT COMMENT '刷新令牌',
    expires_at TIMESTAMP NULL COMMENT '过期时间',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_provider_user (provider, provider_user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='OAuth账号关联表';
```

### 3.3 文件表 (files - 改进自 Node)

```sql
CREATE TABLE files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(36) UNIQUE NOT NULL COMMENT '文件UUID',
    name VARCHAR(255) NOT NULL COMMENT '文件名',
    original_name VARCHAR(255) COMMENT '原始文件名',
    mime_type VARCHAR(100) COMMENT 'MIME类型',
    size BIGINT NOT NULL COMMENT '文件大小(字节)',
    extension VARCHAR(20) COMMENT '扩展名',
    hash VARCHAR(64) COMMENT '文件哈希值',
    parent_id BIGINT UNSIGNED DEFAULT 0 COMMENT '父文件夹ID 0为根目录',
    user_id BIGINT UNSIGNED NOT NULL COMMENT '创建者用户ID',
    storage_driver VARCHAR(50) DEFAULT 'local' COMMENT '存储驱动 local/oss/cos',
    storage_path VARCHAR(500) COMMENT '存储路径',
    is_folder TINYINT DEFAULT 0 COMMENT '是否文件夹 0否 1是',
    constraint_level TINYINT DEFAULT 0 COMMENT '访问权限级别',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_parent (parent_id),
    INDEX idx_user (user_id),
    INDEX idx_hash (hash),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='文件表';
```

### 3.4 存储驱动配置表 (storage_configs)

```sql
CREATE TABLE storage_configs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL COMMENT '配置名称',
    driver VARCHAR(50) NOT NULL COMMENT '驱动类型 local/oss/cos/qiniu/s3',
    config JSON NOT NULL COMMENT '配置JSON',
    is_default TINYINT DEFAULT 0 COMMENT '是否默认',
    status TINYINT DEFAULT 1 COMMENT '状态 0禁用 1启用',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='存储驱动配置表';
```

---

## 四、核心模块设计

### 4.1 存储驱动接口设计

```php
// app/Contracts/StorageDriver.php
interface StorageDriver
{
    /**
     * 上传文件
     */
    public function upload(string $path, $file): array;
    
    /**
     * 删除文件
     */
    public function delete(string $path): bool;
    
    /**
     * 获取文件访问URL
     */
    public function getUrl(string $path, int $expires = 3600): string;
    
    /**
     * 获取文件内容
     */
    public function get(string $path);
    
    /**
     * 检查文件是否存在
     */
    public function exists(string $path): bool;
    
    /**
     * 获取文件大小
     */
    public function size(string $path): int;
}
```

### 4.2 驱动实现示例 - 本地存储

```php
// app/Services/Storage/LocalStorageDriver.php
class LocalStorageDriver implements StorageDriver
{
    protected $basePath;
    
    public function __construct(array $config)
    {
        $this->basePath = $config['base_path'] ?? storage_path('app/public');
    }
    
    public function upload(string $path, $file): array
    {
        $fullPath = $this->basePath . '/' . $path;
        File::ensureDirectoryExists(dirname($fullPath));
        $file->move(dirname($fullPath), basename($fullPath));
        
        return [
            'path' => $path,
            'size' => filesize($fullPath),
            'hash' => hash_file('sha256', $fullPath)
        ];
    }
    
    // ... 其他方法实现
}
```

### 4.3 存储工厂

```php
// app/Services/Storage/StorageFactory.php
class StorageFactory
{
    public static function make(string $driver, array $config): StorageDriver
    {
        return match($driver) {
            'local' => new LocalStorageDriver($config),
            'oss' => new OssStorageDriver($config),
            'cos' => new CosStorageDriver($config),
            'qiniu' => new QiniuStorageDriver($config),
            default => throw new \InvalidArgumentException("Unsupported driver: {$driver}")
        };
    }
}
```

---

## 五、宝塔面板一键部署方案

### 5.1 目录结构

```
/www/wwwroot/your-domain/
├── app/                    # Laravel 应用目录
├── public/                 # Web 入口
│   ├── index.php          # API 入口
│   ├── pan/               # 用户端 SPA
│   └── admin/             # 管理端 SPA
├── storage/               # 本地存储目录
│   ├── app/
│   │   └── public/        # 文件存储
│   ├── logs/
│   └── framework/
├── database/
│   └── migrations/
├── .env                   # 配置文件
└── bt-panel.json          # 宝塔面板配置
```

### 5.2 宝塔一键部署脚本

```bash
#!/bin/bash
# kiftd-install.sh

DOMAIN=$1
DB_NAME=$2
DB_USER=$3
DB_PASS=$4

# 1. 创建站点
echo "正在创建站点..."

# 2. 下载源码
git clone https://github.com/your-repo/kiftd.git /www/wwwroot/$DOMAIN

# 3. 安装依赖
cd /www/wwwroot/$DOMAIN
composer install --no-dev --optimize-autoloader

# 4. 配置环境
cp .env.example .env
php artisan key:generate

# 5. 设置数据库
sed -i "s/DB_DATABASE=.*/DB_DATABASE=$DB_NAME/" .env
sed -i "s/DB_USERNAME=.*/DB_USERNAME=$DB_USER/" .env
sed -i "s/DB_PASSWORD=.*/DB_PASSWORD=$DB_PASS/" .env

# 6. 数据库迁移
php artisan migrate --force

# 7. 设置目录权限
chown -R www:www /www/wwwroot/$DOMAIN
chmod -R 755 /www/wwwroot/$DOMAIN
chmod -R 775 /www/wwwroot/$DOMAIN/storage
chmod -R 775 /www/wwwroot/$DOMAIN/bootstrap/cache

# 8. 配置伪静态
cat > /www/server/panel/vhost/nginx/$DOMAIN.conf << 'EOF'
server {
    listen 80;
    server_name $DOMAIN;
    root /www/wwwroot/$DOMAIN/public;
    index index.php index.html;
    
    # 用户端
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    
    # 管理端
    location /admin {
        try_files $uri $uri/ /admin/index.html;
    }
    
    # API
    location ~ \.php$ {
        fastcgi_pass unix:/tmp/php-cgi.sock;
        fastcgi_index index.php;
        include fastcgi.conf;
    }
    
    # 大文件上传
    client_max_body_size 10G;
    client_body_timeout 300s;
}
EOF

# 9. 重启服务
/etc/init.d/nginx reload

echo "✅ 安装完成！"
```

### 5.3 宝塔面板插件配置

创建 `bt-panel.json` 配置文件：

```json
{
    "name": "KIFTD 网盘系统",
    "version": "2.0.0",
    "description": "开源个人/团队网盘系统",
    "author": "Your Name",
    "homepage": "https://github.com/your-repo/kiftd",
    "install": {
        "php_version": "8.1",
        "extensions": ["redis", "fileinfo", "mbstring"],
        "functions": [
            "putenv",
            "proc_open",
            "passthru"
        ],
        "disable_functions": []
    },
    "databases": [
        {
            "type": "mysql",
            "version": "5.7"
        }
    ],
    "commands": {
        "install": "bash kiftd-install.sh",
        "update": "git pull && composer install && php artisan migrate",
        "uninstall": "rm -rf /www/wwwroot/{domain}"
    }
}
```

---

## 六、API 设计

### 6.1 认证模块

| 接口 | 方法 | 说明 |
|------|------|------|
| `/api/auth/login` | POST | 账号密码登录 |
| `/api/auth/register` | POST | 注册账号 |
| `/api/auth/oauth/{provider}` | GET | 第三方登录跳转 |
| `/api/auth/oauth/{provider}/callback` | GET | 第三方回调 |
| `/api/auth/sms/send` | POST | 发送验证码 |
| `/api/auth/sms/login` | POST | 手机验证码登录 |
| `/api/auth/logout` | POST | 退出登录 |
| `/api/auth/user` | GET | 获取当前用户信息 |

### 6.2 文件管理模块

| 接口 | 方法 | 说明 |
|------|------|------|
| `/api/files/list` | GET | 获取文件列表 |
| `/api/files/upload` | POST | 上传文件 |
| `/api/files/upload/chunk` | POST | 分片上传 |
| `/api/files/download/{id}` | GET | 下载文件 |
| `/api/files/delete` | POST | 删除文件 |
| `/api/files/move` | POST | 移动文件 |
| `/api/files/copy` | POST | 复制文件 |
| `/api/files/rename` | POST | 重命名 |
| `/api/files/folder/create` | POST | 创建文件夹 |
| `/api/files/search` | GET | 搜索文件 |

### 6.3 后台管理模块（需鉴权）

| 接口 | 方法 | 说明 |
|------|------|------|
| `/api/admin/users` | GET | 用户列表 |
| `/api/admin/users/{id}` | GET/PUT/DELETE | 用户管理 |
| `/api/admin/storage/configs` | GET/POST | 存储驱动配置 |
| `/api/admin/storage/configs/{id}` | GET/PUT/DELETE | 存储配置管理 |
| `/api/admin/system/settings` | GET/PUT | 系统设置 |
| `/api/admin/system/info` | GET | 系统信息 |

---

## 七、前端架构

### 7.1 用户端技术栈

- **框架**: Vue 3 + Vite
- **UI 组件**: Element Plus / Naive UI
- **状态管理**: Pinia
- **路由**: Vue Router
- **HTTP 客户端**: Axios
- **文件上传**: vue-simple-uploader / custom
- **预览组件**:
  - 图片: viewerjs
  - 视频: video.js / dplayer
  - 音频: aplayer
  - PDF: pdf.js
  - Office: 可接入 xdocview 等在线预览

### 7.2 管理端技术栈

同用户端，但使用更专业的 Pro 组件库，如 Naive UI Pro。

---

## 八、OAuth 登录实现

### 8.1 QQ 登录流程

1. 申请 QQ 互联应用
2. 配置回调地址
3. 实现 OAuth 授权流程

```php
// app/Http/Controllers/Auth/OAuthController.php
public function redirectToProvider($provider)
{
    $providerConfig = config("oauth.{$provider}");
    $state = Str::random(40);
    session(['oauth_state' => $state]);
    
    $authUrl = match($provider) {
        'qq' => 'https://graph.qq.com/oauth2.0/authorize',
        'wechat' => 'https://open.weixin.qq.com/connect/qrconnect',
        // ...
    };
    
    $params = [
        'client_id' => $providerConfig['client_id'],
        'redirect_uri' => $providerConfig['redirect_uri'],
        'response_type' => 'code',
        'state' => $state,
        'scope' => $providerConfig['scope'] ?? '',
    ];
    
    return redirect()->away($authUrl . '?' . http_build_query($params));
}

public function handleProviderCallback($provider, Request $request)
{
    // 验证 state
    if ($request->state !== session('oauth_state')) {
        abort(403, 'Invalid state');
    }
    
    // 获取 access_token
    // 获取用户信息
    // 查找或创建用户
    // 登录
}
```

---

## 九、分阶段实施计划

### 第一阶段：基础框架搭建（2-3 周）

- [ ] 初始化 Laravel 项目
- [ ] 数据库设计与迁移
- [ ] 用户认证系统（账号密码）
- [ ] 基础文件管理（本地存储）
- [ ] 用户端基础界面

### 第二阶段：核心功能完善（2-3 周）

- [ ] 分片上传
- [ ] 文件预览（图片、视频、音频）
- [ ] 文件夹管理
- [ ] 文件搜索
- [ ] WebDAV 支持

### 第三阶段：存储驱动扩展（1-2 周）

- [ ] 存储驱动接口设计
- [ ] 本地存储实现
- [ ] 阿里云 OSS 实现
- [ ] 腾讯云 COS 实现
- [ ] 七牛云实现
- [ ] 后台存储配置界面

### 第四阶段：OAuth 与高级功能（2-3 周）

- [ ] QQ 登录
- [ ] 微信登录
- [ ] 手机号验证码登录
- [ ] 邮箱验证
- [ ] 用户配额管理

### 第五阶段：后台管理系统（2 周）

- [ ] 用户管理
- [ ] 文件管理
- [ ] 系统设置
- [ ] 存储配置
- [ ] 日志查看

### 第六阶段：部署与优化（1-2 周）

- [ ] 宝塔面板部署脚本
- [ ] 性能优化
- [ ] 安全加固
- [ ] 文档编写

---

## 十、现有功能迁移清单

| Java 功能 | PHP 对应实现 | 状态 |
|-----------|-------------|------|
| 文件上传/下载 | FilesController | ⏳ |
| 文件夹管理 | FolderService | ⏳ |
| 用户认证 | Laravel Sanctum | ⏳ |
| 文件预览 | 前端组件 + 后端流 | ⏳ |
| WebDAV | sabre/dav 包 | ⏳ |
| 权限控制 | Policy + Gate | ⏳ |

---

## 十一、优势总结

相比原 Java 版本：

1. **部署更简单**: 宝塔面板一键部署，无需配置 Java 环境
2. **维护成本低**: PHP 生态成熟，开发人员更容易招
3. **扩展性强**: Laravel 生态丰富，各种功能都有现成方案
4. **性能优秀**: OPcache + Swoole 可选，性能不逊于 Java
5. **成本更低**: 低配服务器即可流畅运行

---

*本文档为重构规划，具体实施时可根据实际情况调整。*
