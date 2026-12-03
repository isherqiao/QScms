<?php
/*
 * QScms (Qsiscms) - Multi-language Lightweight Content Management System
 *
 * Copyright (C) 2016-2026 Qiao Shuo (isherqiao) <qiaoshuo@gmail.com>
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * This file is part of QScms.
 *
 * QScms is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * QScms is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with QScms. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * QsCms 项目文件
 *
 * @Project      QsCms
 * @Author       Qiaoshuo 乔硕 (isher，isherqiao) <qiaoshuo@gmail.com>
 * @Site         https://qsis.cn
 * @File         deploy_lib.php
 * @CreatedTime  25/11/26 16:00:00
 * @LastEditTime 25/11/26 16:00:00
 * @Description  Static site deployment library: push the generated static output to Cloudflare Pages (direct upload), FTP (FTPS) and SFTP.
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

/**
 * 三个推送目标共用这一套实现，页面只负责收集参数和打印日志。
 * 目录扫描、内容哈希、本地"已上传"缓存也都在这里。
 */

/** 扫描静态目录，返回 [相对路径 => 绝对路径] */
function qs_deploy_scan($dir)
{
    $dir = rtrim(str_replace('\\', '/', (string)$dir), '/');
    if ($dir === '' || !is_dir($dir)) {
        return [];
    }
    $files = [];
    try {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $abs = str_replace('\\', '/', $f->getPathname());
            $rel = ltrim(substr($abs, strlen($dir)), '/');
            // 生成器内部缓存与系统垃圾文件不进发行/部署
            if (qs_deploy_is_ignored($rel)) {
                continue;
            }
            $files[$rel] = $abs;
        }
    } catch (Throwable $e) {
        return [];
    }
    ksort($files, SORT_STRING);
    return $files;
}

/** 是否跳过该文件（相对路径） */
function qs_deploy_is_ignored($rel)
{
    $name = basename($rel);
    if ($name === 'build_cache.json' || $name === '.DS_Store' || $name === 'Thumbs.db') {
        return true;
    }
    if (str_starts_with($rel, '.git/') || str_contains($rel, '/.git/')) {
        return true;
    }
    return false;
}

/** 按扩展名给 Content-Type（CF 直传必须带） */
function qs_deploy_mime($rel)
{
    static $map = [
        'html' => 'text/html; charset=utf-8',
        'htm'  => 'text/html; charset=utf-8',
        'css'  => 'text/css; charset=utf-8',
        'js'   => 'application/javascript; charset=utf-8',
        'mjs'  => 'application/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'xml'  => 'application/xml; charset=utf-8',
        'txt'  => 'text/plain; charset=utf-8',
        'map'  => 'application/json; charset=utf-8',
        'svg'  => 'image/svg+xml',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'ico'  => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf'  => 'font/ttf',
        'otf'  => 'font/otf',
        'eot'  => 'application/vnd.ms-fontobject',
        'pdf'  => 'application/pdf',
        'zip'  => 'application/zip',
        'gz'   => 'application/gzip',
        'mp4'  => 'video/mp4',
        'webm' => 'video/webm',
        'mp3'  => 'audio/mpeg',
        'ogg'  => 'audio/ogg',
    ];
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    return $map[$ext] ?? 'application/octet-stream';
}

/**
 * CF 资产 key：内容 sha256 取前 32 位。
 * 与 wrangler 的 direct upload 一致（32 位 hex），CF 用它做内容寻址去重。
 */
function qs_deploy_asset_key($abs)
{
    return substr(hash_file('sha256', $abs), 0, 32);
}

/* ============================================================
 * 本地"已上传资产"缓存（PHP 文件，避免每次重复上传整站）
 * ============================================================ */

function qs_deploy_cache_file()
{
    return __DIR__ . '/data/deploy_cache.php';
}

function qs_deploy_cache_load()
{
    $file = qs_deploy_cache_file();
    if (!is_file($file)) {
        return [];
    }
    $data = include $file;
    return is_array($data) ? $data : [];
}

function qs_deploy_cache_save(array $data)
{
    $file = qs_deploy_cache_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    $php = "<?php\n// 静态站部署缓存（自动生成，可删除；删除后下次为全量上传）\n\$qs_deploy_cache = "
        . var_export($data, true) . ";\n?>";
    @file_put_contents($file, $php);
}

/* ============================================================
 * Cloudflare Pages 直传
 * ============================================================ */

function qs_deploy_cf_url($path)
{
    return 'https://api.cloudflare.com/client/v4' . $path;
}

/** 统一发一个 CF API 请求，返回解析后的 JSON 数组 */
function qs_deploy_cf_request($method, $url, $token, $body, $contentType, &$httpCode, &$raw)
{
    $ch = curl_init($url);
    $headers = ['Authorization: Bearer ' . $token, 'Accept: application/json'];
    if ($contentType !== '') {
        $headers[] = 'Content-Type: ' . $contentType;
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_TIMEOUT, 600);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    if ($method !== 'GET' && $body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    if (PHP_VERSION_ID < 80000) {
        // PHP < 8.0 才执行 curl_close（8.0 起为空操作，8.5 起弃用告警）
         if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    }
    if ($raw === false) {
        throw new Exception('CF 请求失败：' . $err);
    }
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        $json = [];
    }
    return $json;
}

/** 取 CF 错误串 */
function qs_deploy_cf_error(array $json, $httpCode)
{
    $msg = [];
    foreach (($json['errors'] ?? []) as $e) {
        $msg[] = ($e['code'] ?? '') . ' ' . ($e['message'] ?? '');
    }
    return trim(implode(' | ', $msg)) !== '' ? implode(' | ', $msg) : ('HTTP ' . $httpCode);
}

/**
 * 推送到 Cloudflare Pages
 * $opt: account / project / token / branch / dir / msg
 */
function qs_deploy_cf_push(array $opt, callable $log)
{
    $acc    = trim($opt['account'] ?? '');
    $proj   = trim($opt['project'] ?? '');
    $token  = trim($opt['token'] ?? '');
    $branch = trim($opt['branch'] ?? '') ?: 'main';
    $dir    = $opt['dir'] ?? '';
    $msg    = trim($opt['msg'] ?? '') ?: 'QScms direct upload';

    if ($acc === '' || $proj === '' || $token === '') {
        throw new Exception('请先填写 Cloudflare 账户 ID、项目名与 API Token。');
    }
    $files = qs_deploy_scan($dir);
    if (!$files) {
        throw new Exception('源目录为空或不存在：' . $dir);
    }
    $log(sprintf('源目录共 %d 个文件', count($files)));

    // 1. 计算内容哈希，建立 manifest（路径 => key）
    $manifest = [];
    $hashToAbs = [];
    $relByHash = [];
    foreach ($files as $rel => $abs) {
        $key = qs_deploy_asset_key($abs);
        $manifest[$rel] = $key;
        if (!isset($hashToAbs[$key])) {
            $hashToAbs[$key] = $abs;
            $relByHash[$key] = $rel;
        }
    }
    $log(sprintf('去重后 %d 个内容哈希', count($hashToAbs)));

    // 2. 找出本地缓存里没有的资产，分批上传
    $cache = qs_deploy_cache_load();
    $cacheKeyPrefix = 'cf:' . $acc . ':' . $proj . ':';
    $pending = [];
    foreach ($hashToAbs as $key => $abs) {
        if (isset($cache[$cacheKeyPrefix . $key])) {
            continue;
        }
        $pending[$key] = $abs;
    }
    $log(sprintf('需上传 %d 个新资产，%d 个已在上次缓存中', count($pending), count($hashToAbs) - count($pending)));

    $uploaded = 0;
    $batch = [];
    $batchBytes = 0;
    $flush = function () use (&$batch, &$batchBytes, &$uploaded, &$cache, $cacheKeyPrefix, $acc, $proj, $token, $relByHash, $log) {
        if (!$batch) {
            return;
        }
        $payload = [];
        foreach ($batch as $key => $abs) {
            $content = @file_get_contents($abs);
            if ($content === false) {
                continue;
            }
            $payload[] = [
                'key' => $key,
                'value' => base64_encode($content),
                'metadata' => ['contentType' => qs_deploy_mime($relByHash[$key] ?? $abs)],
                'base64' => true,
            ];
        }
        if (!$payload) {
            $batch = [];
            $batchBytes = 0;
            return;
        }
        $httpCode = 0;
        $raw = '';
        $json = qs_deploy_cf_request(
            'POST',
            qs_deploy_cf_url('/pages/assets/upload'),
            $token,
            json_encode($payload, JSON_UNESCAPED_SLASHES),
            'application/json',
            $httpCode,
            $raw
        );
        if (empty($json['success'])) {
            throw new Exception('上传资产失败：' . qs_deploy_cf_error($json, $httpCode));
        }
        foreach ($batch as $key => $abs) {
            $cache[$cacheKeyPrefix . $key] = 1;
        }
        $uploaded += count($batch);
        $log(sprintf('已上传 %d 个资产（本批 %d）', $uploaded, count($batch)));
        $batch = [];
        $batchBytes = 0;
    };

    foreach ($pending as $key => $abs) {
        $size = (int)@filesize($abs);
        // CF 单请求体积有限，按 20 个文件 / 约 12MB 原始内容分批
        if ($batch && (count($batch) >= 20 || $batchBytes + $size > 12 * 1024 * 1024)) {
            $flush();
        }
        $batch[$key] = $abs;
        $batchBytes += $size;
    }
    $flush();

    // 3. 创建部署，提交完整 manifest（缺文件会 404）
    $form = [
        'branch' => $branch,
        'commit_dirty' => 'false',
        'commit_hash' => substr(hash('sha256', $msg . microtime(true)), 0, 40),
        'commit_message' => $msg,
        'manifest' => json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    ];
    $httpCode = 0;
    $raw = '';
    $json = qs_deploy_cf_request(
        'POST',
        qs_deploy_cf_url('/accounts/' . rawurlencode($acc) . '/pages/projects/' . rawurlencode($proj) . '/deployments'),
        $token,
        $form,
        'multipart/form-data',
        $httpCode,
        $raw
    );
    if (empty($json['success'])) {
        throw new Exception('创建部署失败：' . qs_deploy_cf_error($json, $httpCode));
    }

    $result = $json['result'] ?? [];
    $log('部署已提交：' . ($result['url'] ?? ($result['id'] ?? '')));

    // 4. 清理缓存里本次不再使用的旧哈希，避免文件膨胀
    $alive = [];
    foreach ($hashToAbs as $key => $abs) {
        $alive[$cacheKeyPrefix . $key] = 1;
    }
    $newCache = [];
    foreach ($cache as $k => $v) {
        if ($k === $cacheKeyPrefix || $alive[$k] ?? false) {
            $newCache[$k] = 1;
        } elseif (!str_starts_with($k, $cacheKeyPrefix)) {
            $newCache[$k] = 1; // 其它目标/项目的缓存保留
        }
    }
    qs_deploy_cache_save($newCache);

    return [
        'files' => count($files),
        'uploaded' => $uploaded,
        'url' => $result['url'] ?? '',
        'id' => $result['id'] ?? '',
    ];
}

/* ============================================================
 * FTP / FTPS
 * ============================================================ */

function qs_deploy_ftp_mkdirs($conn, $absDir)
{
    $absDir = rtrim(str_replace('\\', '/', $absDir), '/');
    if ($absDir === '' || $absDir === '/') {
        return true;
    }
    $parts = array_filter(explode('/', $absDir), 'strlen');
    $cur = '';
    foreach ($parts as $p) {
        $cur .= '/' . $p;
        // 已存在（ftp_chdir 成功）就继续；否则建
        if (@ftp_chdir($conn, $cur)) {
            continue;
        }
        if (!@ftp_mkdir($conn, $cur)) {
            return false;
        }
    }
    return true;
}

/**
 * 推送到 FTP / FTPS
 * $opt: host / port / user / pass / root / ssl(none|ftps) / pasv(bool) / dir
 */
function qs_deploy_ftp_push(array $opt, callable $log)
{
    if (!function_exists('ftp_connect')) {
        throw new Exception('PHP 未启用 ftp 扩展，无法使用 FTP 同步。');
    }
    $host = trim($opt['host'] ?? '');
    $port = (int)($opt['port'] ?? 21) ?: 21;
    $user = (string)($opt['user'] ?? '');
    $pass = (string)($opt['pass'] ?? '');
    $root = trim((string)($opt['root'] ?? ''));
    $ssl  = ($opt['ssl'] ?? 'none') === 'ftps';
    $pasv = !empty($opt['pasv']);
    $dir  = $opt['dir'] ?? '';

    if ($host === '') {
        throw new Exception('请先填写 FTP 主机地址。');
    }
    $files = qs_deploy_scan($dir);
    if (!$files) {
        throw new Exception('源目录为空或不存在：' . $dir);
    }

    $conn = $ssl ? @ftp_ssl_connect($host, $port, 20) : @ftp_connect($host, $port, 20);
    if (!$conn) {
        throw new Exception('无法连接 FTP：' . $host . ':' . $port);
    }
    if (!@ftp_login($conn, $user, $pass)) {
        @ftp_close($conn);
        throw new Exception('FTP 登录失败，请检查账号或密码。');
    }
    @ftp_set_option($conn, FTP_TIMEOUT_SEC, 30);
    if ($pasv) {
        @ftp_pasv($conn, true);
    }
    $log('已连接 ' . $host . ':' . $port . ($ssl ? '（FTPS）' : ''));

    if ($root !== '') {
        if (!@ftp_chdir($conn, $root)) {
            @ftp_close($conn);
            throw new Exception('无法进入远端目录：' . $root);
        }
    }
    $base = rtrim((string)@ftp_pwd($conn), '/');
    $log('远端根目录：' . ($base === '' ? '/' : $base));

    $done = 0;
    $failed = [];
    foreach ($files as $rel => $abs) {
        $remote = $base . '/' . str_replace('\\', '/', $rel);
        $remoteDir = dirname($remote);
        if (!qs_deploy_ftp_mkdirs($conn, $remoteDir)) {
            $failed[] = $rel . '（目录创建失败）';
            continue;
        }
        if (@ftp_put($conn, $remote, $abs, FTP_BINARY)) {
            $done++;
        } else {
            $failed[] = $rel;
        }
    }
    @ftp_close($conn);

    $log(sprintf('FTP 上传完成：成功 %d 个，失败 %d 个', $done, count($failed)));
    if ($failed) {
        $log('失败文件：' . implode('、', array_slice($failed, 0, 10)) . (count($failed) > 10 ? ' …' : ''), false);
    }
    return ['files' => count($files), 'uploaded' => $done, 'failed' => count($failed)];
}

/* ============================================================
 * SFTP（纯 PHP：phpseclib 4，放在 control/lib/phpseclib）
 * ============================================================ */

function qs_deploy_sftp_autoload()
{
    static $registered = false;
    if ($registered) {
        return;
    }
    $registered = true;
    spl_autoload_register(function ($class) {
        // 两套依赖的 PSR-4 前缀映射（都用 __DIR__ 相对定位，随程序目录走）
        static $map = [
            'phpseclib4\\'                => '/lib/phpseclib/',
            'ParagonIE\\ConstantTime\\'   => '/lib/paragonie/constant_time_encoding/src/',
        ];
        foreach ($map as $prefix => $baseDir) {
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = __DIR__ . $baseDir . $rel . '.php';
            if (is_file($file)) {
                require_once $file;
            }
            return;
        }
    });
}

function qs_deploy_sftp_available()
{
    qs_deploy_sftp_autoload();
    return class_exists('\\phpseclib4\\Net\\SFTP');
}

/**
 * 推送到 SFTP
 * $opt: host / port / user / pass / key(私钥文本) / keypass / root / dir
 */
function qs_deploy_sftp_push(array $opt, callable $log)
{
    qs_deploy_sftp_autoload();
    if (!class_exists('\\phpseclib4\\Net\\SFTP')) {
        throw new Exception('找不到 SFTP 组件（control/lib/phpseclib），请重新安装完整程序包。');
    }
    $host = trim($opt['host'] ?? '');
    $port = (int)($opt['port'] ?? 22) ?: 22;
    $user = (string)($opt['user'] ?? '');
    $pass = (string)($opt['pass'] ?? '');
    $key  = (string)($opt['key'] ?? '');
    $keypass = (string)($opt['keypass'] ?? '');
    $root = trim((string)($opt['root'] ?? ''));
    $dir  = $opt['dir'] ?? '';

    if ($host === '') {
        throw new Exception('请先填写 SFTP 主机地址。');
    }
    $files = qs_deploy_scan($dir);
    if (!$files) {
        throw new Exception('源目录为空或不存在：' . $dir);
    }

    $sftp = new \phpseclib4\Net\SFTP($host, $port, 30);
    $ok = false;
    if ($key !== '') {
        $keyObj = \phpseclib4\Crypt\PublicKeyLoader::load($key, $keypass !== '' ? $keypass : false);
        $ok = $sftp->login($user, $keyObj);
        if (!$ok) {
            throw new Exception('SFTP 私钥登录失败，请检查用户名与私钥。');
        }
        $log('已用私钥登录 ' . $host . ':' . $port);
    } else {
        $ok = $sftp->login($user, $pass);
        if (!$ok) {
            throw new Exception('SFTP 登录失败，请检查账号或密码。');
        }
        $log('已连接 ' . $host . ':' . $port);
    }

    // 从用户主目录开始，root 为相对主目录的路径或绝对路径
    $base = $root === '' ? $sftp->pwd() : rtrim($root, '/');
    if ($base === '') {
        $base = $sftp->pwd();
    }
    if (!$sftp->is_dir($base)) {
        $sftp->mkdir($base, -1, true);
    }
    $log('远端根目录：' . $base);

    $done = 0;
    $failed = [];
    foreach ($files as $rel => $abs) {
        $remote = rtrim($base, '/') . '/' . str_replace('\\', '/', $rel);
        $remoteDir = dirname($remote);
        if (!$sftp->is_dir($remoteDir)) {
            $sftp->mkdir($remoteDir, -1, true);
        }
        if ($sftp->put($remote, $abs, \phpseclib4\Net\SFTP::SOURCE_LOCAL_FILE)) {
            $done++;
        } else {
            $failed[] = $rel;
            if (count($failed) <= 3) {
                $log('写入失败：' . $rel . ' — ' . $sftp->getLastSFTPError(), false);
            }
        }
    }

    $log(sprintf('SFTP 上传完成：成功 %d 个，失败 %d 个', $done, count($failed)));
    if ($failed) {
        $log('失败文件：' . implode('、', array_slice($failed, 0, 10)) . (count($failed) > 10 ? ' …' : ''), false);
    }
    return ['files' => count($files), 'uploaded' => $done, 'failed' => count($failed)];
}

