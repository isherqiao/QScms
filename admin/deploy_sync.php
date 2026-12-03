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
 * @File         deploy_sync.php
 * @CreatedTime  25/11/26 16:30:00
 * @LastEditTime 25/11/26 16:30:00
 * @Description  Static site deploy runner: streams live log lines while pushing the SSG output to Cloudflare Pages, FTP or SFTP.
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

opcache_reset();
set_time_limit(0);
ini_set('max_execution_time', 0);
ini_set('default_socket_timeout', 3600);
ignore_user_abort(false);

$deployTarget = $_POST['target'] ?? $_GET['target'] ?? 'cf';
$deployTarget = in_array($deployTarget, ['cf', 'ftp', 'sftp'], true) ? $deployTarget : 'cf';
$lockFile = 'deploy_sync_' . $deployTarget . '.lock';

if (isset($_POST['action']) && $_POST['action'] === 'start_deploy') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');
    while (ob_get_level()) ob_end_clean();
    ob_implicit_flush(true);
    require 'head.php';
    require_once __DIR__ . '/../control/deploy_lib.php';

    $log = function ($msg, $ok = true) {
        // 系统级错误串（如 Windows 的解析失败提示）可能是 GBK，先统一成 UTF-8，否则 json_encode 会返回 false 导致前端收不到内容
        $msg = (string)$msg;
        if (!mb_check_encoding($msg, 'UTF-8')) {
            $msg = mb_convert_encoding($msg, 'UTF-8', 'GBK,ISO-8859-1');
        }
        echo json_encode(['type' => 'log', 'msg' => $msg, 'isSuccess' => $ok], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        flush();
        if (connection_aborted()) {
            @unlink($GLOBALS['lockFile']);
            exit;
        }
    };

    try {
        // 同一目标同时只允许一个任务（60 秒超时可抢占，防进程残留卡死）
        if (file_exists($lockFile) && time() - (int)@file_get_contents($lockFile) < 60) {
            throw new Exception(L('Task_Running_Please_Wait'));
        }
        file_put_contents($lockFile, time());
        register_shutdown_function(function () use ($lockFile) { @unlink($lockFile); });

        // 源目录：优先 deploy_src，其次 SSG 的 static_output
        $src = trim($qs_config['deploy_src'] ?? '');
        if ($src === '') {
            $src = trim($static_config['static_output'] ?? '');
        }
        if ($src === '') {
            $src = '../static_site';
        }
        $srcAbs = realpath($src);
        if (!$srcAbs || !is_dir($srcAbs)) {
            throw new Exception(sprintf(L('Directory_Not_Exist'), $src));
        }
        $log(L('Deploy_Source') . '：' . $srcAbs);

        if ($deployTarget === 'cf') {
            if (($qs_config['deploy_cf_on'] ?? 'off') !== 'on') {
                throw new Exception(L('Deploy_Not_Enabled'));
            }
            $cfToken = !empty($qs_config['deploy_cf_token']) ? (string)Crypto::decrypt($qs_config['deploy_cf_token']) : '';
            $log(L('Deploy_Remote') . '：Cloudflare Pages / ' . ($qs_config['deploy_cf_project'] ?? ''));
            $res = qs_deploy_cf_push([
                'account' => $qs_config['deploy_cf_account'] ?? '',
                'project' => $qs_config['deploy_cf_project'] ?? '',
                'token'   => $cfToken,
                'branch'  => $qs_config['deploy_cf_branch'] ?? '',
                'msg'     => $qs_config['deploy_cf_msg'] ?? '',
                'dir'     => $srcAbs,
            ], $log);
            $log(sprintf(L('Deploy_Result_Line'), $res['files'], $res['uploaded']));
            if (!empty($res['url'])) {
                $log(L('Deploy_Visit_Url') . '：' . $res['url']);
            }
            write_operate_log(qs_get_current_admin_name(), L('Log_Deploy_CF'), L('Log_Target_Deploy_Msg'), 'deploy_sync.php');
        } elseif ($deployTarget === 'ftp') {
            if (($qs_config['deploy_ftp_on'] ?? 'off') !== 'on') {
                throw new Exception(L('Deploy_Not_Enabled'));
            }
            $ftpPass = !empty($qs_config['deploy_ftp_pass']) ? (string)Crypto::decrypt($qs_config['deploy_ftp_pass']) : '';
            $log(L('Deploy_Remote') . '：FTP / ' . ($qs_config['deploy_ftp_host'] ?? ''));
            $res = qs_deploy_ftp_push([
                'host' => $qs_config['deploy_ftp_host'] ?? '',
                'port' => $qs_config['deploy_ftp_port'] ?? 21,
                'user' => $qs_config['deploy_ftp_user'] ?? '',
                'pass' => $ftpPass,
                'root' => $qs_config['deploy_ftp_root'] ?? '',
                'ssl'  => $qs_config['deploy_ftp_ssl'] ?? 'none',
                'pasv' => ($qs_config['deploy_ftp_pasv'] ?? 'on') === 'on',
                'dir'  => $srcAbs,
            ], $log);
            $log(sprintf(L('Deploy_Result_Line'), $res['files'], $res['uploaded']));
            write_operate_log(qs_get_current_admin_name(), L('Log_Deploy_FTP'), L('Log_Target_Deploy_Msg'), 'deploy_sync.php');
        } else {
            if (($qs_config['deploy_sftp_on'] ?? 'off') !== 'on') {
                throw new Exception(L('Deploy_Not_Enabled'));
            }
            $sftpPass = !empty($qs_config['deploy_sftp_pass']) ? (string)Crypto::decrypt($qs_config['deploy_sftp_pass']) : '';
            $sftpKey  = !empty($qs_config['deploy_sftp_key']) ? (string)Crypto::decrypt($qs_config['deploy_sftp_key']) : '';
            $sftpKeypass = !empty($qs_config['deploy_sftp_keypass']) ? (string)Crypto::decrypt($qs_config['deploy_sftp_keypass']) : '';
            $log(L('Deploy_Remote') . '：SFTP / ' . ($qs_config['deploy_sftp_host'] ?? ''));
            $res = qs_deploy_sftp_push([
                'host'  => $qs_config['deploy_sftp_host'] ?? '',
                'port'  => $qs_config['deploy_sftp_port'] ?? 22,
                'user'  => $qs_config['deploy_sftp_user'] ?? '',
                'pass'  => $sftpPass,
                'key'   => $sftpKey,
                'keypass' => $sftpKeypass,
                'root'  => $qs_config['deploy_sftp_root'] ?? '',
                'dir'   => $srcAbs,
            ], $log);
            $log(sprintf(L('Deploy_Result_Line'), $res['files'], $res['uploaded']));
            write_operate_log(qs_get_current_admin_name(), L('Log_Deploy_SFTP'), L('Log_Target_Deploy_Msg'), 'deploy_sync.php');
        }
        $log(L('Sync_Completed'));
    } catch (Throwable $e) {
        // 异常正文里可能混入 Windows 的 GBK 错误串，先单独转码再接上 UTF-8 前缀，避免整串乱码
        $errMsg = (string)$e->getMessage();
        if (!mb_check_encoding($errMsg, 'UTF-8')) {
            $errMsg = mb_convert_encoding($errMsg, 'UTF-8', 'GBK');
        }
        $log(sprintf(L('Error_Prefix'), $errMsg), false);
    }
    @unlink($lockFile);
    $log(L('Progress_Finished'));
    exit;
}

require 'head.php';

// 概览：把当前目标的配置摘要显示出来，方便确认再点同步
$srcView = trim($qs_config['deploy_src'] ?? '');
if ($srcView === '') {
    $srcView = trim($static_config['static_output'] ?? '');
}
if ($srcView === '') {
    $srcView = '../static_site';
}
if ($deployTarget === 'cf') {
    $title  = 'Cloudflare Pages';
    $enabled = ($qs_config['deploy_cf_on'] ?? 'off') === 'on';
    $remote = ($qs_config['deploy_cf_account'] ?? '') . ' / ' . ($qs_config['deploy_cf_project'] ?? '') . ' @' . (($qs_config['deploy_cf_branch'] ?? '') ?: 'main');
} elseif ($deployTarget === 'ftp') {
    $title  = ($qs_config['deploy_ftp_ssl'] ?? 'none') === 'ftps' ? 'FTP (FTPS)' : 'FTP';
    $enabled = ($qs_config['deploy_ftp_on'] ?? 'off') === 'on';
    $remote = ($qs_config['deploy_ftp_host'] ?? '') . ':' . (($qs_config['deploy_ftp_port'] ?? '') ?: '21') . ($qs_config['deploy_ftp_root'] ?? '');
} else {
    $title  = 'SFTP';
    $enabled = ($qs_config['deploy_sftp_on'] ?? 'off') === 'on';
    $remote = ($qs_config['deploy_sftp_host'] ?? '') . ':' . (($qs_config['deploy_sftp_port'] ?? '') ?: '22') . ($qs_config['deploy_sftp_root'] ?? '');
}
?>
<style>
.sync-container{max-width:1000px;margin:20px auto;padding:20px;background:#f8f9fa;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,0.1);}
.log-container{max-height:500px;overflow-y:auto;border:1px solid #333;padding:15px;background:#1e1e1e;color:#d4d4d4;margin:15px 0;font-family:Consolas, monospace;font-size:12px;line-height:1.6;}
.log-item{padding:3px 0;border-bottom:1px solid #2d2d2d;}
.log-success{color:#75beff;}
.log-fail{color:#f48771;font-weight:bold;}
.start-btn{padding:12px 30px;background:#007cba;color:white;border:0;border-radius:6px;cursor:pointer;font-weight:bold;}
.start-btn:disabled{background:#666;cursor:not-allowed;}
.check-line{margin:10px 0;font-size:14px;}
</style>
<div class="sync-container">
    <h2><?= L('Deploy_Sync_Title'); ?> · <?= htmlspecialchars($title, ENT_QUOTES); ?></h2>
    <div class="check-line"><?= L('Deploy_Source'); ?>：<?= htmlspecialchars($srcView, ENT_QUOTES); ?></div>
    <div class="check-line"><?= L('Deploy_Remote'); ?>：<?= htmlspecialchars($remote, ENT_QUOTES); ?></div>
    <?php if (!$enabled): ?>
        <div class="check-line" style="color:#c0392b;"><?= L('Deploy_Not_Enabled'); ?></div>
    <?php else: ?>
        <button class="start-btn" id="startBtn" onclick="startSync()"><?= L('Deploy_Start_Sync'); ?></button>
    <?php endif; ?>
    <div class="log-container" id="log"></div>
</div>
<script>
var logBox = document.getElementById('log');
var btn = document.getElementById('startBtn');
function addLog(msg, ok){
    if(!logBox) return;
    var d = document.createElement('div');
    d.className = 'log-item ' + (ok ? 'log-success' : 'log-fail');
    d.textContent = '[' + new Date().toLocaleTimeString() + '] ' + msg;
    logBox.appendChild(d);
    logBox.scrollTop = logBox.scrollHeight;
}
function startSync(){
    if(!btn) return;
    btn.disabled = true;
    logBox.innerHTML = '';
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.timeout = 0;
    var offset = 0;
    xhr.onprogress = function(){
        var newData = xhr.responseText.substring(offset);
        newData.split('\n').forEach(function(line){
            if(!line.trim()) return;
            try {
                var j = JSON.parse(line);
                if(j.type === 'log') addLog(j.msg, j.isSuccess);
            } catch(e) {}
        });
        offset = xhr.responseText.length;
    };
    xhr.onload = function(){
        btn.disabled = false;
        addLog(<?= json_encode(L('Deploy_Sync_Ended')); ?>, true);
    };
    xhr.send('action=start_deploy&target=' + <?= json_encode($deployTarget); ?>);
}
</script>
<?php require 'foot.php'; ?>
