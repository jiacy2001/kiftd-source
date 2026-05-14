#!/bin/bash

# KIFTD 自动安装脚本 (宝塔面板专用)
# 版本: 2.0.0

set -e

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

log_success() {
    echo -e "${GREEN}[✓] $1${NC}"
}

log_warning() {
    echo -e "${YELLOW}[!] $1${NC}"
}

log_error() {
    echo -e "${RED}[×] $1${NC}"
}

log_info() {
    echo -e "[*] $1"
}

# 检查是否为root用户
if [ "$EUID" -ne 0 ]; then
    log_error "请使用root用户运行此脚本"
    exit 1
fi

# 检测操作系统
if [ -f /etc/redhat-release ]; then
    OS="CentOS"
elif [ -f /etc/debian_version ]; then
    OS="Debian"
elif [ -f /etc/lsb-release ]; then
    OS="Ubuntu"
else
    log_error "不支持的操作系统"
    exit 1
fi

log_info "检测到操作系统: $OS"

# 检查宝塔面板是否安装
if [ ! -d "/www/server/panel" ]; then
    log_warning "未检测到宝塔面板，建议先安装宝塔面板"
    log_info "宝塔安装命令: wget -O install.sh http://download.bt.cn/install/install-ubuntu_6.0.sh && bash install.sh"
    read -p "是否继续安装? (y/n): " -n 1 -r
    echo
    if [[ ! $REPLY =~ ^[Yy]$ ]]; then
        log_info "安装已取消"
        exit 1
    fi
fi

# 项目配置
DOMAIN=${1:-"kiftd.example.com"}
DB_NAME=${2:-"kiftd"}
DB_USER=${3:-"kiftd"}
DB_PASS=${4:-$(openssl rand -base64 16 | tr -d '/+=' | cut -c1-16)}
INSTALL_DIR="/www/wwwroot/$DOMAIN"

log_info "配置信息:"
log_info "  域名: $DOMAIN"
log_info "  数据库: $DB_NAME"
log_info "  数据库用户: $DB_USER"

# 创建网站目录
log_info "创建网站目录..."
mkdir -p $INSTALL_DIR
log_success "目录创建完成"

# 下载项目
log_info "下载项目..."
cd $INSTALL_DIR
git clone https://github.com/your-repo/kiftd.git . 2>/dev/null || {
    log_warning "git clone失败，请手动上传项目文件"
    log_info "当前目录: $INSTALL_DIR"
}

# 检查Composer
if ! command -v composer &> /dev/null; then
    log_warning "Composer未安装，正在安装..."
    curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
    log_success "Composer安装完成"
fi

# 安装PHP依赖
log_info "安装PHP依赖..."
cd $INSTALL_DIR
composer install --no-dev --optimize-autoloader
log_success "PHP依赖安装完成"

# 配置环境变量
log_info "配置环境变量..."
cp .env.example .env
php artisan key:generate --force

# 配置数据库
sed -i "s/DB_DATABASE=.*/DB_DATABASE=$DB_NAME/" .env
sed -i "s/DB_USERNAME=.*/DB_USERNAME=$DB_USER/" .env
sed -i "s/DB_PASSWORD=.*/DB_PASSWORD=$DB_PASS/" .env

# 检查MySQL
if command -v mysql &> /dev/null; then
    log_info "配置数据库..."
    mysql -u root -p <<MYSQL_SCRIPT
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
MYSQL_SCRIPT
    log_success "数据库配置完成"
else
    log_warning "未检测到MySQL，请手动配置数据库"
    log_info "数据库信息:"
    log_info "  数据库名: $DB_NAME"
    log_info "  用户名: $DB_USER"
    log_info "  密码: $DB_PASS"
fi

# 运行数据库迁移
log_info "运行数据库迁移..."
php artisan migrate --force
log_success "数据库迁移完成"

# 设置目录权限
log_info "设置目录权限..."
chown -R www:www $INSTALL_DIR
chmod -R 755 $INSTALL_DIR
chmod -R 775 $INSTALL_DIR/storage
chmod -R 775 $INSTALL_DIR/bootstrap/cache
log_success "目录权限设置完成"

# 创建存储链接
log_info "创建存储链接..."
php artisan storage:link
log_success "存储链接创建完成"

# 配置Nginx
NGINX_CONF="/www/server/panel/vhost/nginx/$DOMAIN.conf"
log_info "配置Nginx..."
cat > $NGINX_CONF <<EOF
server {
    listen 80;
    listen 443 ssl http2;
    server_name $DOMAIN;
    
    # SSL配置 - 请在宝塔面板中申请SSL证书后启用
    # ssl_certificate /path/to/cert.pem;
    # ssl_certificate_key /path/to/key.pem;
    
    root $INSTALL_DIR/public;
    index index.php index.html;
    
    # 大文件上传支持
    client_max_body_size 10G;
    client_body_timeout 300s;
    fastcgi_connect_timeout 300s;
    fastcgi_send_timeout 300s;
    fastcgi_read_timeout 300s;
    
    # 安全头部
    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    
    # 前端路由
    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }
    
    # 管理后台路由
    location /admin {
        try_files \$uri \$uri/ /admin/index.html;
    }
    
    # API路由
    location ~ \.php$ {
        fastcgi_pass unix:/tmp/php-cgi.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        include fastcgi.conf;
    }
    
    # 静态资源缓存
    location ~* \.(js|css|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }
    
    # 禁止访问敏感文件
    location ~ /\. {
        deny all;
        access_log off;
        log_not_found off;
    }
    
    location ~ ^/(storage|public) {
        # 允许访问存储文件
    }
}
EOF

log_success "Nginx配置完成"

# 重载Nginx
log_info "重载Nginx..."
if command -v nginx &> /dev/null; then
    nginx -t && nginx -s reload
    log_success "Nginx重载完成"
else
    log_warning "请在宝塔面板中手动重载Nginx"
fi

# 配置定时任务
log_info "配置定时任务..."
(crontab -l 2>/dev/null; echo "* * * * * cd $INSTALL_DIR && php artisan schedule:run >> /dev/null 2>&1") | crontab -
log_success "定时任务配置完成"

# 完成
log_success "=============================================="
log_success "  KIFTD 安装完成！"
log_success "=============================================="
log_success "  访问地址: http://$DOMAIN"
log_success "  管理后台: http://$DOMAIN/admin"
log_success "  数据库名: $DB_NAME"
log_success "  数据库用户: $DB_USER"
log_success "  数据库密码: $DB_PASS"
log_success ""
log_success "  请在宝塔面板中完成以下操作:"
log_success "  1. 申请并配置SSL证书"
log_success "  2. 配置伪静态规则"
log_success "  3. 设置PHP版本 >= 8.1"
log_success "  4. 禁用不必要的PHP函数"
log_success "=============================================="

# 保存安装信息
cat > $INSTALL_DIR/install_info.txt <<EOF
KIFTD 安装信息
================
安装时间: $(date)
域名: $DOMAIN
数据库名: $DB_NAME
数据库用户: $DB_USER
数据库密码: $DB_PASS
安装目录: $INSTALL_DIR
EOF

log_success "安装信息已保存至: $INSTALL_DIR/install_info.txt"
