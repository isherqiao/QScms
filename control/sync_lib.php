<?php
/*
 * QScms (Qsiscms) - Multi-language Lightweight Content Management System
 *
 * Copyright (C) 2016-2026 Qiao Shuo (isherqiao) <qiaoshuo@gmail.com>
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * QsCms 项目文件
 *
 * @Project      QsCms
 * @File         sync_lib.php
 * @Description  站点互联中心：子站向主站受控推送文章（握手 / 白名单 / 待审队列 / 幂等覆盖）。
 *               同一次部署既可当主站（接收端），也可当子站（发布端）。
 *               未握手、未授权时本模块对后台完全不可见（单机形态）。
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

if (!defined('SITE_ROOT')) { exit; }

define('QS_SYNC_FILE', SITE_ROOT . '/control/data/sync.php');
define('QS_SYNC_INBOX_DIR', SITE_ROOT . '/control/data/sync_inbox');
define('QS_SYNC_TS_WINDOW', 300);
define('QS_SYNC_MAX_BODY', 4 * 1024 * 1024);

/* ---------------- 数据层（文件版走 control/data，MySQL 版走 qs_config 元信息） ---------------- */

function qs_sync_db_mode(): bool
{
    return function_exists('qs_meta_get') && function_exists('qs_meta_set');
}

function qs_sync_defaults(): array
{
    return [
        'site_id'    => '',
        'site_name'  => '',
        'site_url'   => '',
        'master_on'  => 0,
        'pairs'      => [],
        'applies'    => [],
        'child'      => ['master' => '', 'secret' => '', 'token' => '', 'state' => 'none', 'bound_at' => '', 'peer_name' => '', 'peer_id' => '', 'last_ping' => '', 'last_ok' => 0, 'last_ms' => 0, 'last_msg' => ''],
        'inbox'      => [],
        'imported'   => [],
        'outbox'     => [],
    ];
}

function qs_sync_load(bool $reload = false): array
{
    global $qs_sync_cache;
    if (is_array($qs_sync_cache) && !$reload) { return $qs_sync_cache; }
    $d = qs_sync_defaults();
    $stored = null;
    if (qs_sync_db_mode()) {
        $stored = qs_meta_get('sync_center');
    } elseif (is_file(QS_SYNC_FILE)) {
        $raw = @file_get_contents(QS_SYNC_FILE);
        if ($raw !== false && preg_match('/return\s+(array\s*\(|\[)/', $raw)) {
            $arr = @include QS_SYNC_FILE;
            if (is_array($arr)) { $stored = $arr; }
        }
    }
    if (is_array($stored)) { $d = array_replace_recursive($d, $stored); }
    $qs_sync_cache = $d;
    return $qs_sync_cache;
}

function qs_sync_save(array $d): bool
{
    global $qs_sync_cache;
    $qs_sync_cache = $d;
    if (qs_sync_db_mode()) {
        return (bool)qs_meta_set('sync_center', $d);
    }
    $body = "<?php\n// 站点互联中心数据（含密钥，勿入库、勿公开）\nreturn " . var_export($d, true) . ";\n";
    $tmp = QS_SYNC_FILE . '.tmp';
    if (@file_put_contents($tmp, $body, LOCK_EX) === false) { return false; }
    @chmod($tmp, 0640);
    return @rename($tmp, QS_SYNC_FILE);
}

function qs_sync_boot(): array
{
    $d = qs_sync_load();
    if (empty($d['site_id'])) {
        $d['site_id']   = 's' . bin2hex(random_bytes(8));
        $d['site_name'] = (string)($GLOBALS['qs_config']['site_name'] ?? '');
        $d['site_url']  = qs_sync_site_url();
        qs_sync_save($d);
    }
    return $d;
}

function qs_sync_site_url(): string
{
    $u = (string)($GLOBALS['qs_config']['site_link'] ?? '');
    return rtrim($u, '/');
}

/* ---------------- 状态判定（隐身开关） ---------------- */

function qs_sync_child_ready(): bool
{
    $d = qs_sync_load();
    return ($d['child']['state'] ?? 'none') === 'bound' && !empty($d['child']['secret']) && !empty($d['child']['master']);
}

function qs_sync_master_on(): bool
{
    $d = qs_sync_load();
    return !empty($d['master_on']);
}

/* 高级维护里的「站点互联」总开关：显式配置优先；未配置时只有真正建连过的站才默认开，
   全新站点保持关闭，不占菜单、不开口子。 */
function qs_sync_adv_on(): bool
{
    $cfg = (isset($GLOBALS['qs_adv_config']) && is_array($GLOBALS['qs_adv_config'])) ? $GLOBALS['qs_adv_config'] : [];
    $v = (string)($cfg['site_sync'] ?? '');
    if ($v === 'open') { return true; }
    if ($v === 'close') { return false; }
    if (qs_sync_master_on() || qs_sync_child_ready()) { return true; }
    $d = qs_sync_load();
    if (($d['child']['state'] ?? 'none') === 'pending') { return true; }
    foreach ((array)($d['pairs'] ?? []) as $p) { if (!empty($p['secret'])) { return true; } }
    return false;
}

// 隐藏门：入口已对超级管理员常开，?sync_setup=1 保留兼容旧链接。
function qs_sync_setup_door(): bool
{
    return isset($_GET['sync_setup']) && function_exists('qs_Pass') && qs_Pass();
}

function qs_sync_visible(): bool
{
    // 只跟随高级维护里的总开关：开就露出（菜单、管理页），关就彻底熄火（菜单、入口、sync_api 一起）
    return qs_sync_adv_on();
}

/* ---------------- HTTP ---------------- */

function qs_sync_endpoint(string $base, string $sub = '/'): string
{
    $sub = '/' . trim($sub, '/');
    if ($sub === '/') { $sub = ''; }
    return rtrim($base, '/') . $sub . '/sync_api.php';
}

/* 统一子目录写法：'/' 或 '/qscms/' */
function qs_sync_norm_base($b): string
{
    $b = '/' . trim((string)$b, '/');
    return $b === '/' ? '/' : $b . '/';
}

/* 按连接记录拼端点：网站地址 + 子站自报的子目录 */
function qs_sync_pair_endpoint(array $pair): string
{
    return qs_sync_endpoint((string)($pair['url'] ?? ''), qs_sync_norm_base($pair['base'] ?? '/'));
}

function qs_sync_sign(string $secret, string $ts, string $raw): string
{
    return hash_hmac('sha256', $ts . "\n" . $raw, $secret);
}

function qs_sync_post_json(string $url, array $payload, string $secret = '', string $siteId = '', int $connectTimeout = 20, int $timeout = 30): array
{
    $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($raw === false) { return ['ok' => false, 'code' => 0, 'msg' => 'payload 编码失败']; }
    $ts = (string)time();
    $headers = ['Content-Type: application/json; charset=utf-8', 'Expect:'];
    if ($secret !== '') {
        $headers[] = 'X-QSIS-Site: ' . $siteId;
        $headers[] = 'X-QSIS-Ts: ' . $ts;
        $headers[] = 'X-QSIS-Sign: ' . qs_sync_sign($secret, $ts, $raw);
    }
    $ret = qs_sync_curl($url, $raw, $headers, false, $connectTimeout, $timeout);
    if (!$ret['ok'] && ($ret['errno'] ?? 0) === 60) {
        $ret = qs_sync_curl($url, $raw, $headers, true, $connectTimeout, $timeout);
        if ($ret['ok']) { $ret['insecure'] = 1; }
    }
    return $ret;
}

function qs_sync_curl(string $url, string $raw, array $headers, bool $insecure = false, int $connectTimeout = 20, int $timeout = 30): array
{
    if (!function_exists('curl_init')) { return ['ok' => false, 'code' => 0, 'msg' => '服务器未安装 curl', 'errno' => 0]; }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $raw,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => $connectTimeout,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => !$insecure,
        CURLOPT_SSL_VERIFYHOST => $insecure ? 0 : 2,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $out  = curl_exec($ch);
    $err  = curl_errno($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    // PHP < 8.0 才执行 curl_close（8.0 起为空操作，8.5 起弃用告警）
     if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    if ($out === false || $err) {
        return ['ok' => false, 'code' => $code, 'msg' => '连不上对端（' . $err . '）', 'errno' => $err];
    }
    $j = json_decode((string)$out, true);
    if (!is_array($j)) { return ['ok' => false, 'code' => $code, 'msg' => '对端返回非 JSON（HTTP ' . $code . '）', 'errno' => 0]; }
    $j['ok'] = true;
    $j['http'] = $code;
    return $j;
}

/* ---------------- 子站：申请 / 轮询 / 推送 ---------------- */

/* 本站子目录：WEB_BASE 优先；CLI 下退回用站点地址与安装路径推断 */
function qs_sync_local_base(): string
{
    if (defined('WEB_BASE')) { return qs_sync_norm_base(WEB_BASE); }
    $sn = (string)($_SERVER['SCRIPT_NAME'] ?? '');
    $df = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($sn !== '' && defined('SITE_ROOT') && $df !== '') {
        $dir = rtrim(str_replace('\\', '/', realpath(SITE_ROOT) ?: SITE_ROOT), '/');
        $doc = rtrim(str_replace('\\', '/', realpath($df) ?: $df), '/');
        if ($dir !== '' && strpos($dir, $doc) === 0) {
            $base = substr($dir, strlen($doc));
            if ($base !== '') { return qs_sync_norm_base($base); }
        }
    }
    return '/';
}

function qs_sync_child_apply(string $masterUrl): array
{
    $d = qs_sync_boot();
    $masterUrl = rtrim(trim($masterUrl), '/');
    if ($masterUrl === '' || !preg_match('#^https?://#i', $masterUrl)) {
        return ['ok' => false, 'msg' => '主站地址要以 http:// 或 https:// 开头'];
    }
    $token = bin2hex(random_bytes(16));
    $res = qs_sync_post_json(qs_sync_endpoint($masterUrl) . '?action=apply', [
        'site_id'   => $d['site_id'],
        'site_name' => $d['site_name'] !== '' ? $d['site_name'] : $d['site_url'],
        'site_url'  => $d['site_url'],
        'token'     => $token,
        'base'      => qs_sync_local_base(),
    ]);
    if (!$res['ok']) { return ['ok' => false, 'msg' => $res['msg']]; }
    if ((int)($res['code'] ?? 0) !== 200) { return ['ok' => false, 'msg' => (string)($res['msg'] ?? '对方未接受申请')]; }
    /* 主站若因“此前已接入”直接换发密钥并批准，这里一步到位，无需再等审批 */
    if ((string)($res['data']['state'] ?? '') === 'approved' && !empty($res['data']['secret'])) {
        $d['child'] = [
            'master'    => $masterUrl,
            'secret'    => (string)$res['data']['secret'],
            'token'     => $token,
            'state'     => 'bound',
            'bound_at'  => date('Y-m-d H:i:s'),
            'peer_name' => (string)($res['data']['master_name'] ?? ''),
            'peer_id'   => (string)($res['data']['master_id'] ?? ''),
        ];
        qs_sync_save($d);
        return ['ok' => true, 'msg' => '已重新接通（本站此前接入过该主站，已换发新密钥）'];
    }
    $d['child'] = ['master' => $masterUrl, 'secret' => '', 'token' => $token, 'state' => 'pending', 'bound_at' => '', 'peer_name' => (string)($res['data']['master_name'] ?? ''), 'peer_id' => (string)($res['data']['master_id'] ?? '')];
    qs_sync_save($d);
    return ['ok' => true, 'msg' => '申请已送达，等主站批准后自动接通'];
}

function qs_sync_child_check(): array
{
    $d = qs_sync_boot();
    $c = $d['child'];
    if (($c['state'] ?? '') !== 'pending' || empty($c['token']) || empty($c['master'])) {
        return ['ok' => false, 'msg' => '当前没有待批准的申请'];
    }
    $res = qs_sync_post_json(qs_sync_endpoint($c['master']) . '?action=status', ['token' => $c['token']]);
    if (!$res['ok']) { return ['ok' => false, 'msg' => $res['msg']]; }
    $state = (string)($res['data']['state'] ?? 'pending');
    if ($state === 'approved' && !empty($res['data']['secret'])) {
        $d['child']['secret']   = (string)$res['data']['secret'];
        $d['child']['state']    = 'bound';
        $d['child']['bound_at'] = date('Y-m-d H:i:s');
        $d['child']['peer_name'] = (string)($res['data']['master_name'] ?? '');
        $d['child']['peer_id']   = (string)($res['data']['master_id'] ?? '');
        qs_sync_save($d);
        return ['ok' => true, 'msg' => '已接通，可以开始向主站推送'];
    }
    if ($state === 'rejected') {
        $d['child'] = ['master' => '', 'secret' => '', 'token' => '', 'state' => 'none', 'bound_at' => '', 'peer_name' => ''];
        qs_sync_save($d);
        return ['ok' => false, 'msg' => '主站拒绝了接入申请'];
    }
    return ['ok' => false, 'msg' => '还在等主站批准'];
}

function qs_sync_child_unbind(): void
{
    $d = qs_sync_boot();
    $d['child'] = ['master' => '', 'secret' => '', 'token' => '', 'state' => 'none', 'bound_at' => '', 'peer_name' => '', 'peer_id' => '', 'last_ping' => '', 'last_ok' => 0, 'last_ms' => 0, 'last_msg' => ''];
    $d['outbox'] = [];
    qs_sync_save($d);
}

/* 子站向主站发一次签名的 ping，结果写回 child，供后台状态灯使用（$throttle>0 时成功结果缓存若干秒） */
function qs_sync_child_ping(int $throttle = 30): array
{
    $d = qs_sync_load();
    $c = (array)($d['child'] ?? []);
    if (($c['state'] ?? 'none') !== 'bound' || empty($c['secret']) || empty($c['master'])) {
        return ['ok' => false, 'msg' => '未接通', 'ms' => 0, 'at' => '', 'http' => 0, 'cached' => 0];
    }
    $lastAt = (string)($c['last_ping'] ?? '');
    if ($throttle > 0 && !empty($c['last_ok']) && $lastAt !== '' && (time() - (int)strtotime($lastAt)) < $throttle) {
        return ['ok' => true, 'msg' => (string)($c['last_msg'] ?? '正常'), 'ms' => (int)($c['last_ms'] ?? 0), 'at' => $lastAt, 'http' => 200, 'cached' => 1];
    }
    $t0  = microtime(true);
    $res = qs_sync_post_json(
        qs_sync_endpoint((string)$c['master']) . '?action=ping',
        ['ts' => time()],
        (string)$c['secret'],
        (string)($d['site_id'] ?? '')
    );
    $ms  = (int)round((microtime(true) - $t0) * 1000);
    $http = (int)($res['http'] ?? ($res['code'] ?? 0));
    $ok  = !empty($res['ok']) && (int)($res['code'] ?? 0) === 200;
    if ($ok) {
        $msg = '正常';
    } elseif (empty($res['ok'])) {
        $msg = (string)($res['msg'] ?? '连不上主站');
    } elseif ($http === 404) {
        $msg = '主站未开启接收（HTTP 404）';
    } elseif ($http === 403) {
        $msg = '主站拒绝校验：密钥不一致或服务器时间偏差';
    } else {
        $msg = 'HTTP ' . $http . '：' . (string)($res['msg'] ?? '未知');
    }
    $d['child']['last_ping'] = date('Y-m-d H:i:s');
    $d['child']['last_ok']   = $ok ? 1 : 0;
    $d['child']['last_ms']   = $ms;
    $d['child']['last_msg']  = mb_substr($msg, 0, 80);
    if ($ok && !empty($res['data']['master_name'])) {
        $d['child']['peer_name'] = (string)$res['data']['master_name'];
    }
    if ($ok && !empty($res['data']['master_id'])) {
        $d['child']['peer_id'] = (string)$res['data']['master_id'];
    }
    qs_sync_save($d);
    return ['ok' => $ok, 'msg' => $msg, 'ms' => $ms, 'at' => $d['child']['last_ping'], 'http' => $http, 'cached' => 0];
}

/* 主站侧：按已握手的连接地址打一次签名 ping（走 sync_api.php，不探站点首页） */
function qs_sync_probe_pair(array $pair, string $siteId): array
{
    $url    = rtrim((string)($pair['url'] ?? ''), '/');
    $secret = (string)($pair['secret'] ?? '');
    if ($url === '' || $secret === '') { return ['ok' => false, 'ms' => 0, 'http' => 0, 'msg' => '尚未握手']; }
    $t0  = microtime(true);
    $res = qs_sync_post_json(qs_sync_pair_endpoint($pair) . '?action=ping', ['ts' => time()], $secret, $siteId, 10, 25);
    $ms  = (int)round((microtime(true) - $t0) * 1000);
    $http = (int)($res['http'] ?? ($res['code'] ?? 0));
    $ok  = !empty($res['ok']) && (int)($res['code'] ?? 0) === 200;
    if ($ok) {
        $msg = '在线';
    } elseif (empty($res['ok'])) {
        $msg = (string)($res['msg'] ?? '连不上子站');
    } elseif ($http === 404) {
        $msg = '子站未运行站点互联（HTTP 404）';
    } elseif ($http === 403) {
        $msg = '子站拒绝校验（密钥不一致或时间偏差）';
    } else {
        $msg = 'HTTP ' . $http;
    }
    return ['ok' => $ok, 'ms' => $ms, 'http' => $http, 'msg' => $msg];
}

/* 主站侧：批量探所有已接入子站，结果缓存在 pairs[*].probe，$throttle 秒内不重复探 */
function qs_sync_master_probe(int $throttle = 60): array
{
    $d = qs_sync_load();
    $out = [];
    $changed = false;
    foreach ((array)($d['pairs'] ?? []) as $sid => $p) {
        $cache = (array)($p['probe'] ?? []);
        $at = (string)($cache['at'] ?? '');
        if ($throttle > 0 && $at !== '' && (time() - (int)strtotime($at)) < $throttle) {
            $row = $cache;
        } else {
            $r = qs_sync_probe_pair((array)$p, (string)($d['site_id'] ?? ''));
            $row = [
                'ok'   => !empty($r['ok']),
                'ms'   => (int)$r['ms'],
                'http' => (int)$r['http'],
                'msg'  => (string)$r['msg'],
                'at'   => date('Y-m-d H:i:s'),
            ];
            $d['pairs'][$sid]['probe'] = $row;
            $changed = true;
        }
        $out[] = [
            'id'    => (string)$sid,
            'name'  => (string)($p['name'] ?? ''),
            'url'   => (string)($p['url'] ?? ''),
            'allow' => !empty($p['allow']),
            'last'  => (string)($p['last'] ?? ''),
            'ok'    => !empty($row['ok']),
            'ms'    => (int)($row['ms'] ?? 0),
            'http'  => (int)($row['http'] ?? 0),
            'msg'   => (string)($row['msg'] ?? ''),
            'at'    => (string)($row['at'] ?? ''),
        ];
    }
    if ($changed) { qs_sync_save($d); }
    return $out;
}

/* 后台状态灯数据：子站侧实测 ping，主站侧实测各子站首页 */
function qs_sync_status_light(): array
{
    $d = qs_sync_load();
    $c = (array)($d['child'] ?? []);
    $child = [
        'state'  => (string)($c['state'] ?? 'none'),
        'bound'  => qs_sync_child_ready(),
        'master' => (string)($c['master'] ?? ''),
        'peer'   => (string)($c['peer_name'] ?? ''),
        'at'     => (string)($c['last_ping'] ?? ''),
        'ms'     => (int)($c['last_ms'] ?? 0),
        'msg'    => (string)($c['last_msg'] ?? ''),
        'ok'     => false,
    ];
    if ($child['bound']) {
        $p = qs_sync_child_ping(30);
        $child['ok'] = !empty($p['ok']);
        $child['msg'] = (string)$p['msg'];
        $child['ms']  = (int)$p['ms'];
        $child['at']  = (string)$p['at'];
        $child['peer'] = (string)($d['child']['peer_name'] ?? '');
    }
    $on = qs_sync_master_on();
    $active = 0;
    $last = '';
    foreach ((array)($d['pairs'] ?? []) as $p) {
        if (!empty($p['allow'])) { $active++; }
        $t = (string)($p['last'] ?? '');
        if ($t !== '' && ($last === '' || strtotime($t) > strtotime($last))) { $last = $t; }
    }
    $sites = $on ? qs_sync_master_probe(60) : [];
    $online = 0;
    foreach ($sites as $s) { if (!empty($s['ok'])) { $online++; } }
    return [
        'child'  => $child,
        'master' => ['on' => $on, 'pairs' => count($sites), 'active' => $active, 'online' => $online, 'last' => $last, 'sites' => $sites],
        'server_time' => date('Y-m-d H:i:s'),
    ];
}

/* 把本地文章放进待发队列（按 id 幂等，重复只保留一条） */
function qs_sync_queue_post(string $postId): bool
{
    if (!qs_sync_child_ready() || $postId === '') { return false; }
    $d = qs_sync_boot();
    $d['outbox'][$postId] = ['ts' => time(), 'tries' => 0, 'state' => 'wait', 'msg' => ''];
    qs_sync_save($d);
    return true;
}

function qs_sync_read_post(string $postId): ?array
{
    $root = rtrim(SITE_ROOT . '/' . ($GLOBALS['qs_config']['qs_post_dir'] ?? 'data/posts/'), '/') . '/';
    $f = $root . 'data/' . $postId . '.php';
    if (!is_file($f)) { return null; }
    $raw = (string)file_get_contents($f);
    $raw = preg_replace('/^<\?php\s*\/\/\s*/', '', $raw);
    $raw = preg_replace('/\?>\s*$/', '', $raw);
    $data = @unserialize($raw);
    return is_array($data) ? $data : null;
}

function qs_sync_payload(string $postId, string $state = 'publish'): ?array
{
    $data = qs_sync_read_post($postId);
    if (!$data) { return null; }
    $d = qs_sync_boot();
    $content = (string)($data['content'] ?? '');
    if (!empty($data['post_passwd'])) {
        $content = base64_decode($content, true) ?: $content;
    }
    $canonical = '';
    if (!empty($data['id'])) {
        $canonical = rtrim((string)($GLOBALS['qs_config']['site_link'] ?? ''), '/')
            . '/' . trim((string)($GLOBALS['qs_config']['qs_post_dir'] ?? 'data/posts/'), '/')
            . '/' . $data['id'] . '.html';
    }
    return [
        'source_site_id'   => $d['site_id'],
        'source_site_name' => $d['site_name'],
        'source_site_url'  => $d['site_url'],
        'source_id'        => (string)($data['id'] ?? $postId),
        'state'            => $state,
        'title'            => (string)($data['title'] ?? ''),
        'title_2nd'        => (string)($data['title_2nd'] ?? ''),
        'tags'             => array_values((array)($data['tags'] ?? [])),
        'date'             => (string)($data['date'] ?? date('Y-m-d')),
        'time'             => (string)($data['time'] ?? date('H:i:s')),
        'user'             => (string)($data['user'] ?? ''),
        'summary'          => (string)($data['summary'] ?? ''),
        'content'          => $content,
        'content_2nd'      => (string)($data['content_2nd'] ?? ''),
        'canonical'        => $canonical,
        'sent_at'          => date('c'),
    ];
}

/* 推送队列：本次最多处理 $limit 条 */
function qs_sync_flush(int $limit = 3): array
{
    $done = 0; $failed = 0; $msgs = [];
    if (!qs_sync_child_ready()) { return ['done' => 0, 'failed' => 0, 'msgs' => []]; }
    $d = qs_sync_boot();
    foreach ($d['outbox'] as $pid => $row) {
        if ($done >= $limit) { break; }
        if (($row['state'] ?? '') === 'ok') { continue; }
        $payload = qs_sync_payload($pid);
        if ($payload === null) {
            unset($d['outbox'][$pid]);
            continue;
        }
        $res = qs_sync_post_json(
            qs_sync_endpoint($d['child']['master']) . '?action=push',
            $payload,
            (string)$d['child']['secret'],
            (string)$d['site_id']
        );
        $row['tries'] = (int)($row['tries'] ?? 0) + 1;
        $row['ts']    = time();
        if ($res['ok'] && (int)($res['code'] ?? 0) === 200) {
            $row['state'] = 'ok';
            $row['msg']   = (string)($res['msg'] ?? '已送达');
            $done++;
        } else {
            $row['state'] = $row['tries'] >= 5 ? 'fail' : 'wait';
            $row['msg']   = (string)($res['msg'] ?? '发送失败');
            $failed++;
            $msgs[] = $pid . '：' . $row['msg'];
        }
        $d['outbox'][$pid] = $row;
    }
    qs_sync_save($d);
    return ['done' => $done, 'failed' => $failed, 'msgs' => $msgs];
}

function qs_sync_outbox_summary(): array
{
    $d = qs_sync_load();
    $s = ['wait' => 0, 'ok' => 0, 'fail' => 0];
    foreach ((array)($d['outbox'] ?? []) as $row) {
        $st = $row['state'] ?? 'wait';
        $s[$st] = ($s[$st] ?? 0) + 1;
    }
    return $s;
}

/* ---------------- 主站：签收 ---------------- */

function qs_sync_verify_request(string $raw): array
{
    $site = trim((string)($_SERVER['HTTP_X_QSIS_SITE'] ?? ''));
    $ts   = trim((string)($_SERVER['HTTP_X_QSIS_TS'] ?? ''));
    $sign = trim((string)($_SERVER['HTTP_X_QSIS_SIGN'] ?? ''));
    if ($site === '' || $ts === '' || $sign === '') { return [false, '缺少签名头']; }
    if (!ctype_digit($ts) || abs(time() - (int)$ts) > QS_SYNC_TS_WINDOW) { return [false, '时间戳超出窗口']; }
    $d = qs_sync_load();
    $pair = $d['pairs'][$site] ?? null;
    if (!$pair || empty($pair['secret'])) { return [false, '对端未登记']; }
    $calc = qs_sync_sign((string)$pair['secret'], $ts, $raw);
    if (!hash_equals($calc, $sign)) { return [false, '签名不正确']; }
    if (empty($pair['allow'])) { return [false, '未授权推送']; }
    return [true, $pair];
}

/* 反向探活校验：子站按自己与主站共享的密钥校验主站发来的 ping（只回应 200/404，不暴露细节） */
function qs_sync_verify_child_ping(string $raw): array
{
    $site = trim((string)($_SERVER['HTTP_X_QSIS_SITE'] ?? ''));
    $ts   = trim((string)($_SERVER['HTTP_X_QSIS_TS'] ?? ''));
    $sign = trim((string)($_SERVER['HTTP_X_QSIS_SIGN'] ?? ''));
    if ($site === '' || $ts === '' || $sign === '') { return [false, '缺少签名头']; }
    if (!ctype_digit($ts) || abs(time() - (int)$ts) > QS_SYNC_TS_WINDOW) { return [false, '时间戳超出窗口']; }
    $d = qs_sync_load();
    $c = (array)($d['child'] ?? []);
    if (($c['state'] ?? '') !== 'bound' || empty($c['secret'])) { return [false, '未接通']; }
    /* 主站用自己的 site_id 签名：这里比对对端主站编号，peer_id 未知时退回收下任意已绑定密钥的签名 */
    $peer = (string)($c['peer_id'] ?? '');
    if ($peer !== '' && $site !== $peer) { return [false, '站点编号不匹配']; }
    if (!hash_equals(qs_sync_sign((string)$c['secret'], $ts, $raw), $sign)) { return [false, '签名不正确']; }
    return [true, $c];
}

function qs_sync_touch_pair(string $siteId): void
{
    $d = qs_sync_boot();
    if (isset($d['pairs'][$siteId])) {
        $d['pairs'][$siteId]['last'] = date('Y-m-d H:i:s');
        qs_sync_save($d);
    }
}

/* 接收一条来稿：只落待审队列，不入库 */
function qs_sync_receive(array $payload, array $pair): array
{
    $sid = (string)($payload['source_site_id'] ?? '');
    $srcId = (string)($payload['source_id'] ?? '');
    if ($srcId === '') { return [400, '缺少 source_id']; }
    if (empty($payload['title'])) { return [400, '缺少标题']; }

    $key = substr(sha1($sid . '|' . $srcId), 0, 20);
    $d = qs_sync_boot();

    $row = [
        'key'        => $key,
        'site_id'    => $sid,
        'site_name'  => (string)($pair['name'] ?? ($payload['source_site_name'] ?? '')),
        'site_url'   => (string)($pair['url'] ?? ($payload['source_site_url'] ?? '')),
        'source_id'  => $srcId,
        'title'      => (string)$payload['title'],
        'summary'    => mb_substr(strip_tags((string)($payload['summary'] ?? '')) , 0, 200),
        'canonical'  => (string)($payload['canonical'] ?? ''),
        'date'       => (string)($payload['date'] ?? ''),
        'received'   => date('Y-m-d H:i:s'),
        'state'      => 'pending',
        'local_id'   => $d['imported'][$sid . ':' . $srcId] ?? '',
    ];

    if (!qs_sync_inbox_put($key, $payload)) { return [500, '写入来稿失败']; }

    $d['inbox'][$key] = $row;
    qs_sync_save($d);
    qs_sync_touch_pair($sid);
    return [200, '已进入主站待审队列'];
}

function qs_sync_inbox_put(string $key, array $payload): bool
{
    $key = preg_replace('/[^a-f0-9]/', '', $key);
    if (qs_sync_db_mode()) { return (bool)qs_meta_set('sync_inbox_' . $key, $payload); }
    if (!is_dir(QS_SYNC_INBOX_DIR)) { @mkdir(QS_SYNC_INBOX_DIR, 0750, true); }
    $file = QS_SYNC_INBOX_DIR . '/' . $key . '.php';
    $body = "<?php\n// 远端来稿（待审）\nreturn " . var_export($payload, true) . ";\n";
    if (@file_put_contents($file . '.tmp', $body, LOCK_EX) === false) { return false; }
    @chmod($file . '.tmp', 0640);
    return @rename($file . '.tmp', $file);
}

function qs_sync_inbox_payload(string $key): ?array
{
    $key = preg_replace('/[^a-f0-9]/', '', $key);
    if ($key === '') { return null; }
    if (qs_sync_db_mode()) {
        $v = qs_meta_get('sync_inbox_' . $key);
        return is_array($v) ? $v : null;
    }
    $f = QS_SYNC_INBOX_DIR . '/' . $key . '.php';
    if (!is_file($f)) { return null; }
    $arr = @include $f;
    return is_array($arr) ? $arr : null;
}

function qs_sync_inbox_drop(string $key): void
{
    $key = preg_replace('/[^a-f0-9]/', '', $key);
    if (qs_sync_db_mode()) { qs_meta_set('sync_inbox_' . $key, []); return; }
    $f = QS_SYNC_INBOX_DIR . '/' . $key . '.php';
    if (is_file($f)) { @unlink($f); }
}

/* 主站采纳来稿：写入本地文章库，同源同 id 覆盖 */
function qs_sync_import(string $key): array
{
    $d = qs_sync_boot();
    $row = $d['inbox'][$key] ?? null;
    if (!$row) { return [false, '来稿不存在']; }
    $payload = qs_sync_inbox_payload($key);
    if (!$payload) { return [false, '来稿正文丢失']; }

    $root = rtrim(SITE_ROOT . '/' . ($GLOBALS['qs_config']['qs_post_dir'] ?? 'data/posts/'), '/') . '/';
    $mapKey = (string)$row['site_id'] . ':' . (string)$row['source_id'];
    $dbMode = function_exists('qs_db_post_save');

    $postExists = function (string $id) use ($root, $dbMode): bool {
        if ($id === '') { return false; }
        if ($dbMode) { return function_exists('qs_db_post_get') && qs_db_post_get($id) !== null; }
        return is_file($root . 'data/' . $id . '.php');
    };

    $postId = (string)($d['imported'][$mapKey] ?? '');
    if ($postId === '' || !$postExists($postId)) {
        $postId = '';
        foreach (shorturl((string)$payload['title']) as $cand) {
            if (!$postExists($cand)) { $postId = $cand; break; }
        }
        if ($postId === '') { $postId = 'x' . substr(sha1($mapKey . microtime()), 0, 7); }
    }

    $state = 'publish';
    $data = [
        'id'          => $postId,
        'state'       => $state,
        'title'       => (string)$payload['title'],
        'title_2nd'   => (string)($payload['title_2nd'] ?? ''),
        'tags'        => array_values((array)($payload['tags'] ?? [])),
        'tags_2nd'    => [],
        'date'        => (string)($payload['date'] ?? date('Y-m-d')),
        'time'        => (string)($payload['time'] ?? date('H:i:s')),
        'user'        => (string)($payload['user'] ?? ''),
        'can_comment' => '1',
        'video'       => '',
        'summary'     => (string)($payload['summary'] ?? ''),
        'content'     => (string)($payload['content'] ?? ''),
        'content_2nd' => (string)($payload['content_2nd'] ?? ''),
        'download_size' => '',
        'download'    => '',
        'post_passwd' => '',
        'sync_source_id'   => (string)$row['site_id'],
        'sync_source_url'  => (string)$row['site_url'],
        'sync_canonical'   => (string)$row['canonical'],
        'sync_imported_at' => date('Y-m-d H:i:s'),
    ];

    if ($dbMode) {
        try {
            qs_db_post_save($data);
        } catch (Throwable $e) {
            return [false, '写库失败：' . $e->getMessage()];
        }
    } else {
        if (!is_dir($root . 'data')) { return [false, '文章目录不存在']; }
        $fileData = $root . 'data/' . $postId . '.php';
        if (@file_put_contents($fileData, "<?php //" . serialize($data) . "?>", LOCK_EX) === false) {
            return [false, '写入文章文件失败'];
        }

        $indexFile = $root . 'index/publish.php';
        $qs_posts = [];
        if (is_file($indexFile)) {
            include $indexFile;
            if (!is_array($qs_posts)) { $qs_posts = []; }
        }
        $qs_posts[$postId] = [
            'id'    => $postId,
            'state' => $state,
            'title' => $data['title'],
            'tags'  => $data['tags'],
            'date'  => $data['date'],
            'time'  => $data['time'],
            'user'  => $data['user'],
            'summary' => $data['summary'],
        ];
        if (function_exists('post_sort')) { @uasort($qs_posts, 'post_sort'); }
        if (@file_put_contents($indexFile, "<?php\n\$qs_posts=" . var_export($qs_posts, true) . "\n?>", LOCK_EX) === false) {
            return [false, '写入索引失败'];
        }
    }

    $d['imported'][$mapKey] = $postId;
    $d['inbox'][$key]['state']   = 'imported';
    $d['inbox'][$key]['local_id'] = $postId;
    $d['inbox'][$key]['done_at']  = date('Y-m-d H:i:s');
    qs_sync_save($d);
    return [true, $postId];
}

function qs_sync_reject(string $key): bool
{
    $d = qs_sync_boot();
    if (!isset($d['inbox'][$key])) { return false; }
    $d['inbox'][$key]['state']  = 'rejected';
    $d['inbox'][$key]['done_at'] = date('Y-m-d H:i:s');
    qs_sync_save($d);
    qs_sync_inbox_drop($key);
    return true;
}

/* ---------------- 主站：白名单 ---------------- */

function qs_sync_pair_set_allow(string $siteId, int $allow): bool
{
    $d = qs_sync_boot();
    if (!isset($d['pairs'][$siteId])) { return false; }
    $d['pairs'][$siteId]['allow'] = $allow ? 1 : 0;
    qs_sync_save($d);
    return true;
}

function qs_sync_pair_delete(string $siteId): bool
{
    $d = qs_sync_boot();
    if (!isset($d['pairs'][$siteId])) { return false; }
    unset($d['pairs'][$siteId]);
    qs_sync_save($d);
    return true;
}

/* 批准接入申请：生成密钥并交给对方轮询取走 */
function qs_sync_apply_approve(string $applyKey): array
{
    $d = qs_sync_boot();
    $a = $d['applies'][$applyKey] ?? null;
    if (!$a) { return [false, '申请不存在']; }
    $secret = bin2hex(random_bytes(24));
    $d['pairs'][$a['site_id']] = [
        'name'    => (string)$a['name'],
        'url'     => (string)$a['url'],
        'base'    => (string)($a['base'] ?? '/'),
        'secret'  => $secret,
        'allow'   => 1,
        'created' => date('Y-m-d H:i:s'),
        'last'    => '',
    ];
    $d['applies'][$applyKey]['state'] = 'approved';
    qs_sync_save($d);
    return [true, '已批准'];
}

function qs_sync_apply_reject(string $applyKey): bool
{
    $d = qs_sync_boot();
    if (!isset($d['applies'][$applyKey])) { return false; }
    $d['applies'][$applyKey]['state'] = 'rejected';
    qs_sync_save($d);
    return true;
}

/* ================= 一、跨站免密进后台（一次性票据，不共用 cookie） =================
 * 发起站用与目标站共享的 secret 签票据，目标站验签后在本站建立自己的后台会话；
 * 票据 120 秒有效、只能点一次（nonce 记在 sync.php 的 sso_used 里，15 分钟后自动清）。
 */

function qs_sync_nonce_ok(string $nonce): bool
{
    if (!preg_match('/^[a-f0-9]{16,64}$/', $nonce)) { return false; }
    $d    = qs_sync_load();
    $used = (array)($d['sso_used'] ?? []);
    $now  = time();
    foreach ($used as $k => $t) { if (($now - (int)$t) > 900) { unset($used[$k]); } }
    if (isset($used[$nonce])) {
        return false;
    }
    $used[$nonce] = $now;
    $d['sso_used'] = $used;
    qs_sync_save($d);
    return true;
}

function qs_sync_sso_sign(string $secret, string $sid, string $user, string $ts, string $nonce): string
{
    return hash_hmac('sha256', 'sso|' . $sid . '|' . $user . '|' . $ts . '|' . $nonce, $secret);
}

/* 目标站一侧找对端凭据：既可能是本站接入的多个主站（pairs），也可能是本站作为子站接入的那个主站（child） */
function qs_sync_peer_lookup(string $sid): ?array
{
    $d = qs_sync_load();
    if (!empty($d['pairs'][$sid]['secret'])) {
        $p = $d['pairs'][$sid];
        return ['url' => (string)($p['url'] ?? ''), 'secret' => (string)$p['secret'], 'allow' => (int)($p['allow'] ?? 0), 'name' => (string)($p['name'] ?? ''), 'kind' => 'pair'];
    }
    $c = (array)($d['child'] ?? []);
    if (($c['state'] ?? '') === 'bound' && !empty($c['secret']) && !empty($c['peer_id']) && hash_equals((string)$c['peer_id'], $sid)) {
        return ['url' => (string)($c['master'] ?? ''), 'secret' => (string)$c['secret'], 'allow' => 1, 'name' => (string)($c['peer_name'] ?? ''), 'kind' => 'child'];
    }
    return null;
}

/* 发起站：生成一次性的跳转地址（只给已接通且 allow=1 的对端） */
function qs_sync_sso_url(array $pair, string $user): string
{
    $base   = rtrim((string)($pair['url'] ?? ''), '/');
    $secret = (string)($pair['secret'] ?? '');
    if ($base === '' || $secret === '' || empty($pair['allow'])) { return ''; }
    $sid   = (string)qs_sync_load()['site_id'];
    $ts    = (string)time();
    $nonce = bin2hex(random_bytes(16));
    $sig   = qs_sync_sso_sign($secret, $sid, $user, $ts, $nonce);
    return qs_sync_pair_endpoint($pair) . '?action=sso&sid=' . rawurlencode($sid) . '&u=' . rawurlencode($user)
        . '&ts=' . $ts . '&n=' . $nonce . '&sig=' . $sig;
}

/* 目标站：验票，通过则返回用户与对端信息，由调用方建会话 */
function qs_sync_sso_consume(string $sid, string $user, string $ts, string $nonce, string $sig): array
{
    if ($sid === '' || $user === '' || $ts === '' || $nonce === '' || $sig === '') {
        return [false, '票据参数不完整'];
    }
    if (!ctype_digit($ts) || abs(time() - (int)$ts) > 120) {
        return [false, '票据已过期，请回原站重新点击'];
    }
    $d    = qs_sync_load();
    $pair = qs_sync_peer_lookup($sid);
    if (!$pair || empty($pair['secret'])) { return [false, '本站未与该站点建立连接']; }
    if (empty($pair['allow'])) { return [false, '本站已暂停该站点的授权']; }
    if (!hash_equals(qs_sync_sso_sign((string)$pair['secret'], $sid, $user, $ts, $nonce), $sig)) {
        return [false, '票据签名不正确'];
    }
    if (!qs_sync_nonce_ok($nonce)) { return [false, '票据已被使用过']; }
    return [true, ['user' => $user, 'pair' => $pair]];
}

/* ================= 二、文章配图预上传 =================
 * 发送站把图片投到目标站 sync_api.php?action=attach，目标站存进自己的 files/upload/sync/，
 * 回传本站地址；正文里的图换成这个地址，各站图片各自留存，源站删图不影响已同步文章。
 */

define('QS_SYNC_ATTACH_DIR', SITE_ROOT . '/files/upload/sync');
define('QS_SYNC_ATTACH_MAX', 10 * 1024 * 1024);

function qs_sync_attach_allow_ext(): array
{
    return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
}

/* 本站可访问地址：站点地址 + WEB_BASE + 相对路径 */
function qs_sync_public_url(string $rel): string
{
    $wb = defined('WEB_BASE') ? WEB_BASE : '/';
    return rtrim(qs_sync_site_url(), '/') . rtrim($wb, '/') . '/' . ltrim($rel, '/');
}

/* 目标站：收一个文件 */
function qs_sync_attach_receive(array $pair): array
{
    if (empty($_FILES['file']) || !is_array($_FILES['file'])) { return ['ok' => false, 'msg' => '没有收到文件']; }
    $f = $_FILES['file'];
    if ((int)($f['error'] ?? 1) !== UPLOAD_ERR_OK) { return ['ok' => false, 'msg' => '上传失败（错误码 ' . (int)$f['error'] . '）']; }
    if (($f['size'] ?? 0) <= 0 || $f['size'] > QS_SYNC_ATTACH_MAX) { return ['ok' => false, 'msg' => '单张图片不能超过 10MB']; }
    $ext = strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, qs_sync_attach_allow_ext(), true)) { return ['ok' => false, 'msg' => '不支持的图片类型']; }
    $info = @getimagesize((string)$f['tmp_name']);
    if (!$info || empty($info[0])) { return ['ok' => false, 'msg' => '不是有效的图片']; }
    $sha = hash_file('sha256', (string)$f['tmp_name']);
    $sub = date('Ym');
    $dir = QS_SYNC_ATTACH_DIR . '/' . $sub;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) { return ['ok' => false, 'msg' => '站点目录不可写']; }
    $name = substr($sha, 0, 24) . '.' . $ext;
    $path = $dir . '/' . $name;
    if (!is_file($path)) {
        if (!@move_uploaded_file((string)$f['tmp_name'], $path)) { return ['ok' => false, 'msg' => '写入失败']; }
        @chmod($path, 0644);
    }
    $rel = 'files/upload/sync/' . $sub . '/' . $name;
    return ['ok' => true, 'url' => qs_sync_public_url($rel), 'rel' => $rel, 'width' => (int)$info[0], 'height' => (int)$info[1], 'bytes' => (int)$f['size']];
}

/* 目标站：校验附件请求签名头 */
function qs_sync_verify_attach(): array
{
    $site  = trim((string)($_SERVER['HTTP_X_QSIS_SITE'] ?? ''));
    $ts    = trim((string)($_SERVER['HTTP_X_QSIS_TS'] ?? ''));
    $nonce = trim((string)($_SERVER['HTTP_X_QSIS_NONCE'] ?? ''));
    $sign  = trim((string)($_SERVER['HTTP_X_QSIS_SIGN'] ?? ''));
    if ($site === '' || $ts === '' || $nonce === '' || $sign === '') { return [false, '缺少签名头']; }
    if (!ctype_digit($ts) || abs(time() - (int)$ts) > QS_SYNC_TS_WINDOW) { return [false, '时间戳超出窗口']; }
    $pair = qs_sync_peer_lookup($site);
    if (!$pair || empty($pair['secret']) || empty($pair['allow'])) { return [false, '对端未授权']; }
    $calc = hash_hmac('sha256', 'attach|' . $site . '|' . $ts . '|' . $nonce, (string)$pair['secret']);
    if (!hash_equals($calc, $sign)) { return [false, '签名不正确']; }
    if (!qs_sync_nonce_ok($nonce)) { return [false, '请求重复']; }
    return [true, $pair];
}

/* 发送站：把本地一张图投到对端，拿回对端地址 */
function qs_sync_attach_send(array $pair, string $localFile, ?string $asName = null): array
{
    $base   = rtrim((string)($pair['url'] ?? ''), '/');
    $secret = (string)($pair['secret'] ?? '');
    if ($base === '' || $secret === '') { return ['ok' => false, 'msg' => '对端未接通']; }
    if (!is_file($localFile)) { return ['ok' => false, 'msg' => '本地图片不存在']; }
    if (!function_exists('curl_init')) { return ['ok' => false, 'msg' => '服务器未安装 curl']; }
    $sid   = (string)qs_sync_load()['site_id'];
    $ts    = (string)time();
    $nonce = bin2hex(random_bytes(16));
    $sig   = hash_hmac('sha256', 'attach|' . $sid . '|' . $ts . '|' . $nonce, $secret);
    $name  = ($asName !== null && $asName !== '') ? $asName : basename($localFile);
    $mime  = function_exists('mime_content_type') ? (mime_content_type($localFile) ?: 'application/octet-stream') : 'application/octet-stream';
    $ch = curl_init(qs_sync_endpoint($base) . '?action=attach');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => ['file' => new CURLFile($localFile, $mime, $name)],
        CURLOPT_HTTPHEADER     => [
            'X-QSIS-Site: ' . $sid,
            'X-QSIS-Ts: ' . $ts,
            'X-QSIS-Nonce: ' . $nonce,
            'X-QSIS-Sign: ' . $sig,
            'Expect:',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $out  = curl_exec($ch);
    $err  = curl_errno($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    if ($out === false || $err) { return ['ok' => false, 'msg' => '连不上对端（' . $err . '）']; }
    $j = json_decode((string)$out, true);
    if (!is_array($j)) { return ['ok' => false, 'msg' => '对端返回非 JSON（HTTP ' . $code . '）']; }
    if ((int)($j['code'] ?? 0) !== 200) { return ['ok' => false, 'msg' => (string)($j['msg'] ?? '对端拒收图片')]; }
    return ['ok' => true, 'url' => (string)($j['data']['url'] ?? ''), 'rel' => (string)($j['data']['rel'] ?? '')];
}
