FROM ghcr.io/mpyw/php-eol-cve-2026-109618-109619:7.0.33-fpm-stretch

ENV TZ=Asia/Shanghai

# Debian 9 stretch 已停止维护，apt 源切到归档站
RUN sed -i -E 's#https?://(deb|security)\.debian\.org#http://archive.debian.org#g' /etc/apt/sources.list \
 && echo 'Acquire::Check-Valid-Until "false";' > /etc/apt/apt.conf.d/99no-valid-until \
 && rm -rf /var/lib/apt/lists/*

# zip 需要 libzip-dev；GD 需要 libpng / libjpeg / freetype；mysqli / pdo_mysql 用源码自带扩展
# PHP 7.0 的 GD 使用 --with-*-dir 参数，configure 必须在 docker-php-ext-install 之前
RUN apt-get update && apt-get install -y --no-install-recommends \
        libzip-dev libpng-dev libjpeg-dev libfreetype6-dev \
        unzip curl ca-certificates build-essential autoconf \
 && docker-php-ext-configure gd \
        --with-png-dir=/usr \
        --with-jpeg-dir=/usr \
        --with-freetype-dir=/usr \
 && docker-php-ext-install -j"$(nproc)" zip mysqli pdo_mysql opcache gd \
 && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install bcmath

# redis：5.3.7 是最后一个支持 PHP 7.0 的 phpredis
RUN pecl install redis-5.3.7 \
 && docker-php-ext-enable redis \
 && rm -rf /tmp/pear ~/.pearrc

# sg11 = SourceGuardian Loader（仅 amd64 + NTS，FPM 用 ixed.7.0.lin）
RUN curl -fsSL -X POST -d "terms=on" -o /tmp/sg11.tar.gz \
        https://www.sourceguardian.com/loaders/download/loaders.linux-x86_64.tar.gz \
 && tar -xzf /tmp/sg11.tar.gz -C /tmp \
 && cp /tmp/ixed.7.0.lin "$(php-config --extension-dir)/" \
 && printf 'zend_extension=%s/ixed.7.0.lin\n' "$(php-config --extension-dir)" \
      > /usr/local/etc/php/conf.d/zz-sg11.ini \
 && rm -f /tmp/sg11.tar.gz /tmp/ixed.*

# fileinfo 自 PHP 5.3 起内置且默认启用，无需安装
WORKDIR /var/www/html
