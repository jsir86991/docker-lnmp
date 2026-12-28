# Docker LNMP + Redis

面向 **2 核 2G 小内存 VPS** 的 Docker Compose 一键 LNMP 环境，重点兼容 **PHP 7.0 时代的老程序**（如 MACCMS v10），默认包含 Nginx、PHP-FPM、MySQL 5.7、Redis 7.2 四个容器。

## 组件版本

| 服务 | 镜像 / 版本 | 说明 |
| --- | --- | --- |
| Nginx | `nginx:1.30.9` | 配置分层，公共策略与站点配置分离 |
| PHP | 基于 `ghcr.io/mpyw/php-eol-cve-2026-109618-109619:7.0.33-fpm-stretch` 构建 | PHP 7.0.33 FPM，含 gd / zip / mysqli / pdo_mysql / opcache / redis 5.3.7 / sg11 |
| MySQL | `mysql:5.7.44` | 2G 内存调优，兼容老 SQL 模式 |
| Redis | `redis:7.2` | 192MB 内存上限 + allkeys-lru，密码由 Compose 注入 |

> PHP 7.0 与 Debian 9 stretch 均已 EOL，仅建议在隔离环境运行存量老程序，新项目请选用受支持的 PHP 版本。

## 目录结构

```
.
├── docker-compose.yml             # 四容器编排（网络 lnmp，MySQL/Redis 仅绑定 127.0.0.1）
├── .env                           # 密码配置
├── .gitignore
├── nginx/
│   ├── conf.d/
│   │   ├── 00-global.conf         # http{} 级公共策略：超时、open_file_cache、日志格式、WebSocket map
│   │   ├── default.conf           # 用户站点配置：只写 server{} 与自己的 location
│   │   └── snippets/              # 可复用的 server 级策略
│   │       ├── compression.conf   # gzip
│   │       ├── cache.conf         # 静态资源 / HTML 缓存
│   │       ├── security.conf      # 安全头、隐藏文件、上传目录禁 PHP
│   │       ├── php-fpm.conf       # PHP-FPM 转发（含 PATH_INFO）
│   │       └── websocket.conf.example  # WebSocket 反代模板，按需启用
│   ├── certs/                     # SSL 证书目录（挂载为 /etc/nginx/certs:ro，）
│   └── logs/                      # Nginx 日志
├── php/
│   ├── Dockerfile                 # PHP 7.0 镜像与扩展构建
│   └── php.ini                    # PHP 7.0 / FPM / OPcache 2G 调优
├── mysql/
│   ├── conf.d/custom.cnf          # MySQL 5.7 2G 调优
│   ├── data/                      # 数据库持久化数据
│   └── init/                      # 首次初始化 SQL 脚本
├── redis/
│   ├── redis.conf                 # Redis 7.2 2G 调优
│   └── data/                      # Redis 持久化数据
└── www/
    └── index.php                  # 连通性测试页（扩展 / MySQL / Redis 探针）
```

## 快速开始

1. 在项目根目录创建 `.env`，按下方「环境变量」表配置 5 个变量并填入自己的强密码。

密码建议**只用字母和数字**，避免 `$` `#` `` ` `` `"` 等字符引起 Compose 插值或 healthcheck 解析问题。

2. 构建并启动：

```bash
docker compose up -d --build
```

3. 查看状态与日志：

```bash
docker compose ps
docker compose logs -f php mysql redis
```

4. 访问测试页：

```
http://服务器IP:180/
```

页面会显示 PHP 版本、扩展加载情况，以及 MySQL / Redis 连通结果。扩展全部 `OK`、MySQL 显示版本号、Redis 返回 `PONG` 即部署成功。

## 端口与访问

| 服务 | 宿主机端口 | 监听地址 | 说明 |
| --- | --- | --- | --- |
| Nginx HTTP | `180` | 0.0.0.0 | 站点入口，按需改为 `80` |
| Nginx HTTPS | `1443` | 0.0.0.0 | 配置证书后启用，按需改为 `443` |
| MySQL | `3306` | `127.0.0.1` | 仅本机可连，安全 |
| Redis | `6379` | `127.0.0.1` | 仅本机可连，安全 |

**容器内互联请使用服务名**：PHP 连接 MySQL 用 `mysql:3306`，连接 Redis 用 `redis:6379`。填 `127.0.0.1` 会指向 PHP 容器自身，导致连接失败。

## 环境变量

在 `.env` 中配置以下变量（`docker-compose.yml` 通过 `${VAR}` 注入）：

| 变量名 | 用途 |
| --- | --- |
| `MYSQL_ROOT_PASSWORD` | MySQL root 密码 |
| `MYSQL_DATABASE` | 首次初始化自动创建的数据库名 |
| `MYSQL_USER` | 首次初始化自动创建的应用用户 |
| `MYSQL_PASSWORD` | 应用用户密码，同时注入 PHP 容器的 `DB_PASSWORD` |
| `REDIS_PASSWORD` | Redis 密码，由 Compose 命令行 `--requirepass` 注入，同时注入 PHP 容器 |

> **重要**：MySQL 的账号密码只在 `mysql/data` 首次初始化时生效。已经初始化后再改 `.env` 不会修改数据库内已有密码，需要进入容器 `ALTER USER` 或删除数据目录重建（会丢数据）。

## 常用命令

```bash
# 停止 / 启动 / 重启
docker compose down
docker compose start
docker compose restart

# 仅重建 PHP 镜像（改 Dockerfile 后）
docker compose up -d --build php

# 进入容器
docker compose exec php sh
docker compose exec mysql bash
docker compose exec redis sh

# 检查配置语法
docker compose exec nginx nginx -t

# 查看 PHP 扩展
docker compose exec php php -m

# 重载 Nginx
docker compose exec nginx nginx -s reload
```

## Nginx 配置分层说明

遵循「**公共策略集中放、conf.d 只写用户站点**」的原则：

1. `nginx/conf.d/00-global.conf` 按文件名排序最先加载，只放必须位于 `http{}` 层的指令：`server_tokens`、`client_max_body_size`、`open_file_cache`、`limit_conn_zone`、`log_format lnmp_main`、WebSocket 的 `map $http_upgrade $connection_upgrade`。**不要在这里写 `server{}`**。
2. `nginx/conf.d/default.conf` 只写站点自身的 `listen / server_name / root / index / logs` 和特殊 `location`，公共策略全部通过 include 引入。新增站点复制此文件、改 `server_name` 与日志名即可。
3. `nginx/conf.d/snippets/` 存放可复用的 `server` 级策略，include 顺序为：

```
compression.conf → cache.conf → security.conf → php-fpm.conf
```

Nginx 正则 location **按出现顺序先匹配先生效**，因此 `security.conf` 必须在 `php-fpm.conf` 之前，确保上传目录禁 PHP 的规则优先生效。

4. PATH_INFO 路由支持：`php-fpm.conf` 使用 `location ~ \.php(/|$)` 配合 `fastcgi_split_path_info`，兼容 MACCMS 等依赖 PATH_INFO 的老程序；同时 `php.ini` 设置 `cgi.fix_pathinfo = 0`，配合 `try_files` 防任意代码执行。
5. WebSocket：取消 `default.conf` 中 `websocket.conf.example` 的 include 注释并按实际后端修改。该模板使用 `proxy_http_version 1.1`、`$connection_upgrade`、`proxy_read_timeout 3600s`、`proxy_buffering off`、`proxy_ssl_server_name on`，普通请求的 `Connection` 置空以保留 upstream keepalive 复用。

### 启用 HTTPS

`./nginx/certs` 已挂载为 `/etc/nginx/certs:ro`。把 `fullchain.pem` 和 `privkey.pem` 放进去后，取消 `default.conf` 中 443 站点示例的注释并改好 `server_name`，再 `nginx -t && nginx -s reload`。

HTTP-01 校验路径 `/.well-known/acme-challenge/` 已预留且优先级高于 PHP 转发，可配合 certbot / acme.sh 使用。上线绑定正式域名后，建议启用文件末尾的 `return 444` 默认拒绝块（同时把主站点的 `listen 80 default_server` 改为 `listen 80`）。

## PHP 镜像构建说明（`php/Dockerfile`）

- 基础镜像为社区维护的 PHP 7.0.33 FPM stretch 变体；stretch 已归档，apt 源切换到 `archive.debian.org` 并关闭 `Check-Valid-Until`。
- 已安装扩展：`zip`（`libzip-dev`）、`gd`（`libpng-dev` + `libjpeg-dev` + `libfreetype6-dev`，支持 PNG/JPEG/FreeType 字体）、`mysqli`、`pdo_mysql`、`opcache`、`redis-5.3.7`（phpredis 最后一个支持 PHP 7.0 的版本）、SourceGuardian Loader（sg11，`ixed.7.0.lin`，仅 amd64 + NTS）。
- `fileinfo` 自 PHP 5.3 起内置且默认启用，无需安装。
- PHP 7.0 的 GD 使用 `--with-png-dir` / `--with-jpeg-dir` / `--with-freetype-dir` 参数（PHP 7.4+ 才改为 `--with-freetype`），不可混用。
- 若调整 `build.image` 名称，建议加 `pull_policy: never`，避免误从 Docker Hub 拉取不兼容的 Schema1 老镜像。

## 2G 内存调优要点

| 组件 | 关键参数 | 值 |
| --- | --- | --- |
| MySQL | `innodb_buffer_pool_size` / `max_connections` | `192M` / `60` |
| Redis | `maxmemory` / `maxmemory-policy` | `192mb` / `allkeys-lru` |
| PHP | `memory_limit` / OPcache | `128M` / `64M` |
| 系统 | swap | 建议 2G |

配置注意事项：

- **MySQL 与 Redis 配置只认整行 `#` 注释，不支持行尾注释**，说明请单独成行，否则会导致启动失败。
- Redis 配置文件中**不要写 `requirepass`**，密码由 Compose 的 `--requirepass` 注入；也不要 `rename-command PING/AUTH`，否则 healthcheck 会失败。
- Redis 当前关闭持久化（`save ""` + `appendonly no`），如需持久化改为 `appendonly yes` + `appendfsync everysec`。Redis 8.x 写出的 RDB 格式版本 17 无法被 7.2 读取，请勿跨版本混用数据目录。
- `protected-mode yes` 请保持开启，不要为了连通性关闭它；先检查 `REDIS_PASSWORD` 是否正确配置并重建 redis/php 容器。


## License

MIT
