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
 * @File         sync_api.php
 * @Description  站点互联端点：子站申请接入（apply / status）、向主站推送文章（push）、连通检测（ping）。
 *               只在此站点启用「接收站」或已完成握手后才有意义；未启用时对所有请求一律返回 not found。
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

require_once __DIR__ . '/control/core.php';
require_once __DIR__ . '/control/sync_lib.php';

date_default_timezone_set('Asia/Shanghai');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function qs_sync_out(int $code, string $msg, array $data = []): void
{
    echo json_encode(['code' => $code, 'msg' => $msg, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$action = isset($_GET['action']) ? strtolower(trim((string)$_GET['action'])) : '';
$raw    = (string)file_get_contents('php://input');
if (strlen($raw) > QS_SYNC_MAX_BODY) { qs_sync_out(413, '请求体过大'); }
$in = $raw === '' ? [] : json_decode($raw, true);
if (!is_array($in)) { $in = []; }

$d = qs_sync_boot();

/* 高级维护里的「站点互联」总开关关掉时，接口同入口一起熄火 */
if (!qs_sync_adv_on()) { qs_sync_out(404, 'not found'); }

/* 已握手的子站也回主站的签名 ping：只回执探活，不暴露任何推送/接收能力 */
if ($action === 'ping' && !qs_sync_master_on()) {
    [$ok, $childOrMsg] = qs_sync_verify_child_ping($raw);
    if (!$ok) { qs_sync_out(404, 'not found'); }
    $ob = qs_sync_outbox_summary();
    qs_sync_out(200, 'ok', [
        'site_name' => (string)($d['site_name'] ?? ''),
        'wait'      => (int)($ob['wait'] ?? 0),
        'time'      => date('Y-m-d H:i:s'),
    ]);
}

/* ---- 跨站免密进后台：验票通过后在本站建会话，跳转后台（不读 master_on，靠票据本身把关） ---- */
if ($action === 'sso') {
    header('Content-Type: text/html; charset=utf-8');
    [$ok, $infoOrMsg] = qs_sync_sso_consume(
        trim((string)($_GET['sid'] ?? '')),
        trim((string)($_GET['u'] ?? '')),
        trim((string)($_GET['ts'] ?? '')),
        trim((string)($_GET['n'] ?? '')),
        trim((string)($_GET['sig'] ?? ''))
    );
    if (!$ok) {
        http_response_code(403);
        echo '<!doctype html><meta charset="utf-8"><title>无法免密登录</title><div style="font-family:sans-serif;padding:40px;line-height:1.9">'
            . '<h2 style="margin:0 0 12px">无法免密进入后台</h2><p style="color:#b00">' . htmlspecialchars((string)$infoOrMsg, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p><a href="/">回站点首页</a></p></div>';
        exit;
    }
    require_once __DIR__ . '/control/verify.php';
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    session_regenerate_id(true);
    /* 只登记“待完成登录”，真正的会话变量与 token 由下一次后台请求按当时的来源 IP 生成，
       避免 Cloudflare 多出口导致 token 里的 IP 与后续请求不一致而立刻掉登录 */
    $_SESSION['sso_pending'] = (string)$infoOrMsg['user'];
    $_SESSION['sso_from']    = (string)($infoOrMsg['pair']['name'] ?? '');
    @session_write_close();
    $qsAdminDir = isset($qs_admin_dir) && $qs_admin_dir !== '' ? $qs_admin_dir : 'admin';
    header('Location: ' . qs_admin_base() . WEB_BASE . $qsAdminDir . '/set.php');
    exit;
}

/* ---- 文章配图预上传：图片落到本站 files/upload/sync/，回本站地址 ---- */
if ($action === 'attach') {
    [$ok, $pairOrMsg] = qs_sync_verify_attach();
    if (!$ok) { qs_sync_out(403, (string)$pairOrMsg); }
    $res = qs_sync_attach_receive((array)$pairOrMsg);
    if (empty($res['ok'])) { qs_sync_out(400, (string)($res['msg'] ?? '接收失败')); }
    qs_sync_out(200, '已接收', ['url' => $res['url'], 'rel' => $res['rel'], 'width' => $res['width'], 'height' => $res['height'], 'bytes' => $res['bytes']]);
}

/* ---- 接收站未启用：一律 not found，不暴露任何功能 ---- */
if (!qs_sync_master_on()) {
    qs_sync_out(404, 'not found');
}

switch ($action) {
    case 'ping':
        [$ok, $pairOrMsg] = qs_sync_verify_request($raw);
        if (!$ok) { qs_sync_out(403, (string)$pairOrMsg); }
        qs_sync_touch_pair((string)($_SERVER['HTTP_X_QSIS_SITE'] ?? ''));
        qs_sync_out(200, 'ok', ['master_name' => (string)($qs_config['site_name'] ?? ''), 'master_id' => (string)($d['site_id'] ?? '')]);

    case 'apply':
        $sid    = trim((string)($in['site_id'] ?? ''));
        $token  = trim((string)($in['token'] ?? ''));
        $name   = trim((string)($in['site_name'] ?? ''));
        $url    = rtrim(trim((string)($in['site_url'] ?? '')), '/');
        if ($sid === '' || $token === '' || $url === '' || !preg_match('#^https?://#i', $url)) {
            qs_sync_out(400, '参数不完整');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{4,64}$/', $sid) || !preg_match('/^[a-f0-9]{16,64}$/', $token)) {
            qs_sync_out(400, '参数格式不正确');
        }
        $key = substr(sha1($sid . '|' . $token), 0, 20);
        $exists = $d['pairs'][$sid] ?? null;
        if ($exists && !empty($exists['secret'])) {
            /* 已接入站点再次申请：不再卡住，直接换发新密钥并自动批准（重连免人工再批） */
            $now = date('Y-m-d H:i:s');
            $d['pairs'][$sid]['secret'] = bin2hex(random_bytes(32));
            $d['pairs'][$sid]['allow']  = 1;
            $d['pairs'][$sid]['base']   = qs_sync_norm_base($in['base'] ?? '/');
            $d['pairs'][$sid]['rebind'] = $now;
            $d['pairs'][$sid]['last']   = $now;
            $d['applies'][$key] = [
                'site_id' => $sid,
                'name'    => mb_substr($name !== '' ? $name : $url, 0, 60),
                'url'     => mb_substr($url, 0, 200),
                'token'   => $token,
                'time'    => $now,
                'state'   => 'approved',
                'ip'      => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            ];
            qs_sync_save($d);
            qs_sync_out(200, '已重新接通（换发新密钥）', [
                'state'       => 'approved',
                'secret'      => (string)$d['pairs'][$sid]['secret'],
                'master_name' => (string)($qs_config['site_name'] ?? ''),
                'master_id'   => (string)($d['site_id'] ?? ''),
                'rebind'      => 1,
            ]);
        }
        $now = date('Y-m-d H:i:s');
        $d['applies'][$key] = [
            'site_id' => $sid,
            'name'    => mb_substr($name !== '' ? $name : $url, 0, 60),
            'url'     => mb_substr($url, 0, 200),
            'token'   => $token,
            'time'    => $now,
            'state'   => $d['applies'][$key]['state'] ?? 'pending',
            'ip'      => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        ];
        qs_sync_save($d);
        qs_sync_out(200, '申请已收到，等待主站批准', ['master_name' => (string)($qs_config['site_name'] ?? ''), 'master_id' => (string)($d['site_id'] ?? ''), 'apply_at' => $now]);

    case 'status':
        $token = trim((string)($in['token'] ?? ''));
        if ($token === '') { qs_sync_out(400, '缺少参数'); }
        foreach ((array)$d['applies'] as $k => $a) {
            if (!hash_equals((string)($a['token'] ?? ''), $token)) { continue; }
            if (($a['state'] ?? '') === 'approved') {
                $pair = $d['pairs'][$a['site_id']] ?? null;
                if (!$pair) { qs_sync_out(410, '连接已被撤销'); }
                qs_sync_out(200, '已批准', [
                    'state'       => 'approved',
                    'secret'      => (string)$pair['secret'],
                    'allow'       => (int)($pair['allow'] ?? 1),
                    'master_name' => (string)($qs_config['site_name'] ?? ''),
                    'master_id'   => (string)($d['site_id'] ?? ''),
                ]);
            }
            if (($a['state'] ?? '') === 'rejected') {
                qs_sync_out(200, '已拒绝', ['state' => 'rejected']);
            }
            qs_sync_out(200, '处理中', ['state' => 'pending']);
        }
        qs_sync_out(404, '申请不存在');

    case 'push':
        [$ok, $pairOrMsg] = qs_sync_verify_request($raw);
        if (!$ok) { qs_sync_out(403, (string)$pairOrMsg); }
        $pair = $pairOrMsg;
        [$code, $msg] = qs_sync_receive($in, $pair);
        if ($code !== 200) { qs_sync_out($code, $msg); }
        qs_sync_out(200, $msg);

    default:
        qs_sync_out(400, '不支持的动作');
}
