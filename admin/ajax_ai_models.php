<?php
/*
 * QScms (Qsiscms) - Multi-language Lightweight Content Management System
 *
 * Copyright (C) 2016-2026 Qiao Shuo (isherqiao) <qiaoshuo@gmail.com>
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * This file is part of QScms.
 */

/**
 * QsCms 项目文件
 *
 * @Project      QsCms
 * @Author       Qiaoshuo 乔硕 (isher，isherqiao) <qiaoshuo@gmail.com>
 * @Site         https://qsis.cn
 * @File         ajax_ai_models.php
 * @CreatedTime  01/12/26 10:20:00
 * @Description  AI 服务商模型列表拉取（后台设置页「拉取模型」按钮调用，GET /v1/models）。
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=UTF-8');

if (empty($_SESSION['Qsis_adminname']) && empty($_SESSION['Qsis_user_name'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'err' => '请先登录后台'], JSON_UNESCAPED_UNICODE);
    exit;
}

$base = trim((string) ($_POST['base'] ?? ''));
$key  = trim((string) ($_POST['key'] ?? ''));
$kind = trim((string) ($_POST['kind'] ?? 'openai'));

if ($base === '' || $key === '') {
    echo json_encode(['ok' => false, 'err' => '接口地址和 API Key 都要填'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!preg_match('#^https?://#i', $base)) {
    echo json_encode(['ok' => false, 'err' => '接口地址必须以 http:// 或 https:// 开头'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 归一化：地址已带 /v1 时只补 /models，否则补 /v1/models
$base = rtrim($base, '/');
if (preg_match('#/v1$#i', $base)) {
    $modelsUrl = $base . '/models';
} else {
    $modelsUrl = $base . '/v1/models';
}

$ch = curl_init($modelsUrl);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Accept: application/json',
    'Authorization: Bearer ' . $key,
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
$resp = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$cerr = curl_error($ch);
if (PHP_VERSION_ID < 80000) {
    // PHP < 8.0 才执行 curl_close（8.0 起为空操作，8.5 起弃用告警）
     if (PHP_VERSION_ID < 80000) { curl_close($ch); }
}

if ($resp === false || $resp === '') {
    echo json_encode(['ok' => false, 'err' => '请求失败：' . ($cerr !== '' ? $cerr : '无响应'), 'url' => $modelsUrl], JSON_UNESCAPED_UNICODE);
    exit;
}

$j = json_decode((string) $resp, true);
$raw = is_array($j) ? ($j['data'] ?? null) : null;
if (!is_array($raw)) {
    $msg = '';
    if (is_array($j)) {
        $msg = (string) ($j['error']['message'] ?? $j['message'] ?? $j['msg'] ?? '');
    }
    echo json_encode([
        'ok'  => false,
        'err' => '拉取失败(HTTP ' . $code . ')' . ($msg !== '' ? '：' . $msg : '') . '　返回片段：' . mb_substr(preg_replace('/\s+/', ' ', (string) $resp), 0, 120),
        'url' => $modelsUrl,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$models = [];
foreach ($raw as $item) {
    if (is_array($item)) {
        $id = (string) ($item['id'] ?? ($item['model'] ?? ''));
        if ($id === '') {
            continue;
        }
        $models[] = [
            'id'    => $id,
            'owner' => (string) ($item['owned_by'] ?? ($item['organization'] ?? '')),
            'type'  => (string) ($item['type'] ?? ($item['task'] ?? '')),
        ];
    } elseif (is_string($item) && $item !== '') {
        $models[] = ['id' => $item, 'owner' => '', 'type' => ''];
    }
}
usort($models, function ($a, $b) {
    return strcasecmp($a['id'], $b['id']);
});

echo json_encode([
    'ok'     => true,
    'url'    => $modelsUrl,
    'count'  => count($models),
    'models' => $models,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
