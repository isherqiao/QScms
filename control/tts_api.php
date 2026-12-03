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
 * @File         tts_api.php
 * @CreatedTime  05/11/26 21:16:59
 * @LastEditTime 05/11/26 21:16:59
 * @Description  TTS endpoint: public synthesis used by the front-end reader, plus an admin-only test action.
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

/**
 * QsCms 语音朗读公开代理端点
 * -------------------------------------------------------------
 * 供前台 JS 调用（同源，密钥留在服务端，不暴露给浏览器）：
 *   action=synth : 按句合成音频并返回（带本地缓存）
 *   action=test  : 后台「测试合成」按钮调用，返回 JSON 结果
 *
 * 用法：
 *   POST ?action=synth  key=... text=... rate=...  => 音频流
 *   POST ?action=test   key=... text=... rate=...  => {ok,error,size,mime}
 */

// 跨域与来源白名单：静态站（如 GitHub Pages 上的 SSG 产物）与本站不同域名，
// 浏览器需 CORS 头才能读到合成音频。只放行本站及 *.qsis.cn 站点，不开放给任意第三方。
$qs_tts_origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$qs_tts_referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
$qs_tts_host_ok = static function (string $url): bool {
    $h = strtolower((string)parse_url($url, PHP_URL_HOST));
    if ($h === '') { return false; }
    if ($h === 'localhost' || $h === '127.0.0.1' || $h === '::1') { return true; }
    return $h === 'qsis.cn' || substr($h, -8) === '.qsis.cn';
};
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    if ($qs_tts_host_ok($qs_tts_origin)) {
        header('Access-Control-Allow-Origin: ' . $qs_tts_origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 86400');
        http_response_code(204);
    } else {
        http_response_code(403);
    }
    exit;
}
$qs_tts_source = $qs_tts_origin !== '' ? $qs_tts_origin : $qs_tts_referer;
if (!$qs_tts_host_ok($qs_tts_source)) {
    // 浏览器端调用一定带 Origin 或 Referer；缺失或非本站来源直接拒绝，避免被外部站点/脚本白用额度
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => '来源不被允许']);
    exit;
}
header('Access-Control-Allow-Origin: ' . $qs_tts_source);
header('Vary: Origin');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/core.php';

// 频控：同一 IP 每分钟最多 40 次合成请求，单句文本上限 400 字，防止被当成免费语音接口刷额度
$qs_tts_ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
$qs_tts_rl_dir = __DIR__ . '/data/tts_ratelimit';
if (!is_dir($qs_tts_rl_dir)) { @mkdir($qs_tts_rl_dir, 0755, true); }
$qs_tts_rl_file = $qs_tts_rl_dir . '/' . md5($qs_tts_ip) . '.txt';
$qs_tts_window = (int)floor(time() / 60);
$qs_tts_hit = 0;
if (is_file($qs_tts_rl_file)) {
    $qs_tts_raw = @file_get_contents($qs_tts_rl_file);
    $qs_tts_parts = explode('|', (string)$qs_tts_raw);
    if ((int)($qs_tts_parts[0] ?? 0) === $qs_tts_window) {
        $qs_tts_hit = (int)($qs_tts_parts[1] ?? 0);
    }
}
if ($qs_tts_hit >= 40) {
    http_response_code(429);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => '请求过于频繁，请稍后再试']);
    exit;
}
@file_put_contents($qs_tts_rl_file, $qs_tts_window . '|' . ($qs_tts_hit + 1));
$qs_tts_text = trim((string)($_POST['text'] ?? $_GET['text'] ?? ''));
if (mb_strlen($qs_tts_text, 'UTF-8') > 400) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => '文本过长，单次不超过 400 字']);
    exit;
}

// 前台朗读合成（action=synth）不强制登录：前端需要调用，且仅允许启用的 TTS key。
// inline=1 是后台「未保存配置测试」用的路径，可带任意 api_url/api_key，必须限管理员，避免被当 SSRF 跳板。
$qs_tts_inline = (($_POST['inline'] ?? $_GET['inline'] ?? '') === '1');
if ($qs_tts_inline && !(qs_Pass() || qs_UserPass())) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => '无权限提交未保存的 TTS 配置']);
    exit;
}
// 后台「测试合成」（action=test）只允许管理员，防止公开接口被利用做 SSRF/信息探测。
$isTest = (($_POST['action'] ?? $_GET['action'] ?? '') === 'test');
if ($isTest) {
    if (!(qs_Pass() || qs_UserPass())) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => '无权执行测试（需管理员登录）']);
        exit;
    }
}
qs_tts_handle_api();
