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
 * @File         githubdel.php
 * @CreatedTime  05/11/26 21:16:59
 * @LastEditTime 05/11/26 21:16:59
 * @Description  GitHub cleanup tool: keeps the files of the previous year and earlier, deletes the rest from the synced repository.
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

// github_clean_old_files.php
// 功能：保留去年及更早的文件，删除其他所有文件

// 开启错误报告用于调试
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(0);
ini_set('memory_limit', '-1');

// 检查是否为 AJAX 清理/预览请求
if (isset($_POST['action']) && in_array($_POST['action'], ['start_clean', 'preview'], true)) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');
    header('Connection: keep-alive');
    
    while (ob_get_level()) {
        ob_end_clean();
    }
    ob_implicit_flush(true);
    
    ob_start(); require 'head.php'; ob_end_clean();
    
    // 验证配置
    $required = ['github_token', 'github_owner', 'github_repo', 'github_branch', 'github_sync_dir'];
    foreach ($required as $key) {
        if (empty($qs_config[$key])) {
            echo json_encode(['type'=>'log','msg'=>sprintf(L('Error_Missing_Config'), $key),'isSuccess'=>false])."\n";
            echo json_encode(['type'=>'summary','total'=>0,'kept'=>0,'deleted'=>0,'fail'=>1])."\n";
            flush();
            exit;
        }
    }

    $encryptedToken = $qs_config['github_token'];
    $key = $sp_config['user_pass'];
    $token = Crypto::decrypt($encryptedToken, $key);
    $owner = $qs_config['github_owner'];
    $repo = $qs_config['github_repo'];
    $branch = $qs_config['github_branch'];
    $syncDir = $qs_config['github_sync_dir'];
    $commitMsg = !empty($qs_config['github_commit_msg']) ? $qs_config['github_commit_msg'] : 'Clean up old files';
    $commitMsg .= ' · ' . date('Y-m-d H:i:s');
    
    // 检查同步目录
    if (!is_dir($syncDir)) {
        echo json_encode(['type'=>'log','msg'=>sprintf(L('Error_Sync_Dir_Not_Exist'), $syncDir),'isSuccess'=>false])."\n";
        echo json_encode(['type'=>'summary','total'=>0,'kept'=>0,'deleted'=>0,'fail'=>1])."\n";
        flush();
        exit;
    }

    // 清理参数：保留最近 N 个年份（含今年），可限定目录前缀
    $keepYears  = max(1, min(10, (int)($_POST['keep_years'] ?? 3)));
    $pathPrefix = trim((string)($_POST['path_prefix'] ?? ''), " /");
    $currentYear = (int)date('Y');
    $cutYear     = $currentYear - $keepYears; // 小于等于该年份的文件才删除

    // 预扫描所有文件
    $allFiles = [];
    if ($handle = opendir($syncDir)) {
        closedir($handle);
        $dirIterator = new RecursiveDirectoryIterator($syncDir, RecursiveDirectoryIterator::SKIP_DOTS);
        $iterator = new RecursiveIteratorIterator($dirIterator, RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $filePath = $file->getPathname();
                $relativePath = str_replace($syncDir . DIRECTORY_SEPARATOR, '', $filePath);
                $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
                if ($pathPrefix !== '' && !str_starts_with($relativePath, $pathPrefix . '/')) { continue; }
                $fileMtime = $file->getMTime();
                $allFiles[] = [
                    'full_path' => $filePath, 
                    'relative_path' => $relativePath,
                    'mtime' => $fileMtime
                ];
            }
        }
    }
    $totalFiles = count($allFiles);

    // 预览：只统计，不删除
    if (($_POST['action'] ?? '') === 'preview') {
        $willDelete = 0;
        $samples = [];
        foreach ($allFiles as $f) {
            if ((int)date('Y', $f['mtime']) <= $cutYear) {
                $willDelete++;
                if (count($samples) < 30) { $samples[] = $f['relative_path'] . '  (' . date('Y-m-d', $f['mtime']) . ')'; }
            }
        }
        echo json_encode(['type' => 'preview', 'total' => $totalFiles, 'delete' => $willDelete, 'keep' => $totalFiles - $willDelete, 'cut' => $cutYear, 'samples' => $samples], JSON_UNESCAPED_UNICODE) . "\n";
        exit;
    }

    // 定义内部函数
    function initCurl($url, $token, $method = 'GET', $postData = []) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: token {$token}",
            "User-Agent: QSIS-SSG-Clean",
            "Content-Type: application/json"
        ]);
        if ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        }
        curl_setopt($ch, CURLOPT_BUFFERSIZE, 128);
        return $ch;
    }

    function deleteFile($relativePath, $owner, $repo, $branch, $token, $commitMsg) {
        $apiUrl = "https://api.github.com/repos/{$owner}/{$repo}/contents/{$relativePath}";

        // 1. 检查文件是否存在并获取 SHA
        $ch = initCurl($apiUrl, $token);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        // PHP < 8.0 才执行 curl_close（8.0 起为空操作，8.5 起弃用告警）
         if (PHP_VERSION_ID < 80000) { curl_close($ch); }

        if ($curlError) {
            return ['status' => 'fail', 'msg' => sprintf(L('Curl_Error_Path'), $relativePath, $curlError)];
        }

        $sha = null;
        if ($code == 200) {
            $data = json_decode($res, true);
            $sha = $data['sha'] ?? null;
        } elseif ($code == 404) {
            return ['status' => 'success', 'msg' => sprintf(L('File_Not_Exist_No_Delete'), $relativePath)];
        } else {
            return ['status' => 'fail', 'msg' => sprintf(L('Query_Failed_Http'), $relativePath, $code)];
        }

        if (!$sha) {
            return ['status' => 'fail', 'msg' => sprintf(L('Get_SHA_Failed'), $relativePath)];
        }

        // 2. 删除文件
        $post = ['message'=>$commitMsg, 'sha'=>$sha, 'branch'=>$branch];
        $ch = initCurl($apiUrl, $token, 'DELETE', $post);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        // PHP < 8.0 才执行 curl_close（8.0 起为空操作，8.5 起弃用告警）
         if (PHP_VERSION_ID < 80000) { curl_close($ch); }

        if ($curlError) {
            return ['status'=>'fail','msg'=>sprintf(L('Delete_Curl_Error'), $relativePath, $curlError)];
        }
        
        if($code == 200) {
            return ['status'=>'success', 'msg'=>sprintf(L('Delete_Success_Path'), $relativePath)];
        }
        
        $errData = json_decode($res, true);
        $err = $errData['message'] ?? L('Unknown_Error');
        return ['status'=>'fail', 'msg'=>sprintf(L('Delete_Failed_Http'), $relativePath, $err, $code)];
    }

    // 开始执行清理
    $kept = $deleted = $fail = $current = 0;

    echo json_encode(['type'=>'progress','current'=>0,'total'=>$totalFiles,'msg'=>'开始清理：删除 ' . $cutYear . ' 年及更早的文件，共 ' . $totalFiles . ' 个待扫描'])."\n";
    flush();
    ob_flush();

    foreach ($allFiles as $f) {
        $current++;
        $relPath = $f['relative_path'];
        $fileYear = (int)date('Y', $f['mtime']);
        $needDelete = ($fileYear <= $cutYear);

        $statusText = $needDelete ? L('Delete') : L('Keep');
        $progressData = json_encode(['type'=>'progress','current'=>$current,'total'=>$totalFiles,'msg'=>sprintf(L('Status_Path_Mtime'), $statusText, $relPath, date('Y-m-d H:i:s', $f['mtime']))])."\n";
        echo $progressData;
        flush();
        ob_flush();

        if (!$needDelete) {
            $kept++;
            $logData = json_encode(['type'=>'log','msg'=>sprintf(L('Kept_Path_Mtime'), $relPath, date('Y-m-d H:i:s', $f['mtime'])),'isSuccess'=>true])."\n";
            echo $logData;
            flush();
            ob_flush();
            continue;
        }

        // 执行删除
        $startTime = time();
        $res = deleteFile($relPath, $owner, $repo, $branch, $token, $commitMsg);
        
        if (time() - $startTime > 30) {
            $res = ['status'=>'fail', 'msg'=>sprintf(L('Delete_Timeout'), $relPath)];
        }
        
        if($res['status'] == 'success') {
            $deleted++;
        } else {
            $fail++;
        }

        $logData = json_encode(['type'=>'log','msg'=>$res['msg'],'isSuccess'=>$res['status']=='success'])."\n";
        echo $logData;
        flush();
        ob_flush();
        
        usleep(50000); // 50ms 避免API限流
    }
    
    $summaryData = json_encode(['type'=>'summary','total'=>$totalFiles,'kept'=>$kept,'deleted'=>$deleted,'fail'=>$fail])."\n";
    echo $summaryData;
    flush();
    ob_flush();
    
    exit;
}

// --- 以下为普通访问 (显示界面) ---

require 'head.php';

if (empty($qs_config)) {
    die("<div style='color:red;'>".L('Error_Config_Not_Loaded')."</div>");
}

$required = ['github_token', 'github_owner', 'github_repo', 'github_branch', 'github_sync_dir'];
foreach ($required as $key) {
    if (empty($qs_config[$key])) {
        echo "<div style='color:red;padding:20px;'>".sprintf(L('Error_Missing_Config_Set_Settings'), $key)."</div>";
        require 'foot.php';
        exit;
    }
}

$syncDir = $qs_config['github_sync_dir'];
$owner = $qs_config['github_owner'];
$repo = $qs_config['github_repo'];
$branch = $qs_config['github_branch'];
$lastYear = date('Y') - 1;

// 检查同步目录
if (!is_dir($syncDir)) {
    echo "<div style='color:red;padding:20px;'>".sprintf(L('Error_Sync_Dir_Not_Exist'), $syncDir)."</div>";
    require 'foot.php';
    exit;
}

// 预扫描：按年份统计文件数
$defaultKeepYears = 3;
$currentYear = (int)date('Y');
$cutYear = $currentYear - $defaultKeepYears;
$totalFiles = 0;
$willDelete = 0;
$byYear = [];
if (is_dir($syncDir)) {
    $dirIterator = new RecursiveDirectoryIterator($syncDir, RecursiveDirectoryIterator::SKIP_DOTS);
    $iterator = new RecursiveIteratorIterator($dirIterator, RecursiveIteratorIterator::SELF_FIRST);
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $totalFiles++;
            $fy = (int)date('Y', $file->getMTime());
            $byYear[$fy] = ($byYear[$fy] ?? 0) + 1;
            if ($fy <= $cutYear) { $willDelete++; }
        }
    }
}
ksort($byYear);
$yearRows = [];
foreach ($byYear as $y => $c) {
    $yearRows[] = $y . ' 年：' . $c . ' 个' . ($y <= $cutYear ? '（将被删除）' : '（保留）');
}
?>

<style>
    .clean-container{max-width:1000px;margin:20px auto;padding:20px;background:#f8f9fa;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,0.1);}
    .clean-header{margin-bottom:20px;padding-bottom:10px;border-bottom:1px solid #dee2e6;}
    .clean-header h2{color:#dc3545;margin-bottom:10px;}
    .info-row{margin:8px 0;color:#495057;font-size:14px;}
    .warning-box{padding:12px;background:#fff3cd;border:1px solid #ffeaa7;border-radius:4px;color:#856404;margin:15px 0;}
    .progress-container{width:100%;height:24px;background:#e9ecef;border-radius:12px;margin:20px 0;overflow:hidden;position:relative;}
    .progress-bar{height:100%;background:linear-gradient(90deg,#dc3545,#ff7f7f);border-radius:12px;width:0%;transition:width 0.3s ease;}
    .progress-text{position:absolute;top:0;left:0;width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:bold;color:#333;}
    .log-container{max-height:400px;overflow-y:auto;border:1px solid #dee2e6;border-radius:4px;padding:10px;background:#fff;margin:15px 0;}
    .log-item{padding:4px 0;font-size:13px;border-bottom:1px solid #f1f3f5;}
    .log-success{color:#28a745;}.log-fail{color:#dc3545;}
    .summary{margin-top:20px;padding:15px;background:#e9f5e9;border-radius:6px;font-size:14px;}
    .summary.fail{background:#fdf2f2;}.summary strong{font-size:16px;}
    .waiting{padding:20px;text-align:center;color:#6c757d;font-size:16px;}
    .waiting span{color:#dc3545;font-weight:bold;}
    .cfg-box{background:#fff;border:1px solid #dee2e6;border-radius:6px;padding:14px;margin:14px 0;}
    .cfg-row{margin:12px 0;display:flex;align-items:center;gap:10px;flex-wrap:wrap;}
    .cfg-row label{min-width:80px;color:#495057;font-size:14px;}
    .cfg-row select,.cfg-row input[type=text]{padding:6px 10px;border:1px solid #ced4da;border-radius:4px;font-size:14px;min-width:220px;}
    .cfg-tip{color:#6c757d;font-size:13px;}
    .cfg-btn{padding:8px 18px;border:0;border-radius:4px;background:#2980b9;color:#fff;cursor:pointer;font-size:14px;}
    .cfg-btn.danger{background:#dc3545;}
    .cfg-btn[disabled]{background:#adb5bd;cursor:not-allowed;}
    .cfg-check{font-size:14px;color:#495057;}
    .preview-box{margin:14px 0;padding:12px;background:#fff;border:1px solid #dee2e6;border-radius:6px;font-size:14px;}
    .preview-box .fail{color:#dc3545;}
    .preview-box .samples{margin-top:6px;max-height:220px;overflow:auto;font-family:Consolas,monospace;font-size:12px;color:#495057;}
</style>

<div class="clean-container">
    <div class="clean-header">
        <h2><?= L('GitHub_Pages_Old_File_Cleanup'); ?></h2>
        <div class="info-row">同步目录：<?php echo htmlspecialchars($syncDir); ?></div>
        <div class="info-row">目标仓库：<?php echo htmlspecialchars($owner.'/'.$repo.' ('.$branch.')'); ?></div>
        <div class="info-row">文件总数：<strong><?php echo $totalFiles; ?></strong> 个</div>
        <div class="info-row">年份分布：<?php echo htmlspecialchars(implode('；', $yearRows)); ?></div>

        <div class="warning-box">
            <strong>不可恢复：</strong>本工具直接调用 GitHub API 删除远端仓库中的文件，删除前请先「预览」，确认数量与路径无误后再执行。
        </div>
    </div>

    <div class="cfg-box">
        <div class="cfg-row">
            <label>保留最近</label>
            <select id="keepYears">
                <?php for ($i = 1; $i <= 10; $i++): ?>
                <option value="<?php echo $i; ?>"<?php echo $i === $defaultKeepYears ? ' selected' : ''; ?>><?php echo $i; ?> 年（含今年）</option>
                <?php endfor; ?>
            </select>
            <span class="cfg-tip">默认保留 3 年，即只删除 <?php echo $cutYear; ?> 年及更早的文件</span>
        </div>
        <div class="cfg-row">
            <label>限定目录</label>
        <input type="text" id="pathPrefix" placeholder="留空=整个仓库；填 article 表示只清理 article 目录">
        </div>
        <div class="cfg-row">
            <button class="cfg-btn" type="button" onclick="doPreview()">预览将删除的文件</button>
            <label class="cfg-check"><input type="checkbox" id="confirmChk" onchange="toggleRun()"> 我已核对预览结果，确认删除</label>
            <button class="cfg-btn danger" type="button" id="runBtn" onclick="startClean()" disabled>执行删除</button>
        </div>
    </div>

    <div class="preview-box" id="previewBox" style="display:none"></div>

    <div class="progress-container" id="progressContainer" style="display:none">
        <div class="progress-bar" id="progressBar"></div>
        <div class="progress-text" id="progressText">0% (0/0)</div>
    </div>

    <div class="log-container" id="log" style="display:none"></div>

    <div class="summary" id="summary" style="display:none">
        <div id="sumCon"></div>
    </div>
</div>

<script>
function updatePro(c,t){
    let p = t > 0 ? Math.round(c/t*100) : 0;
    document.getElementById('progressBar').style.width = p + '%';
    document.getElementById('progressText').innerText = p + '% (' + c + '/' + t + ')';
}
function addLog(m, s){
    let d = document.getElementById('log');
    let i = document.createElement('div');
    i.className = 'log-item ' + (s ? 'log-success' : 'log-fail');
    i.innerText = m;
    d.appendChild(i);
    d.scrollTop = d.scrollHeight;
}
function showSum(t, k, d, f){
    let e = document.getElementById('summary');
    let c = document.getElementById('sumCon');
    let h = '<strong>清理完成</strong><br><br>共扫描 ' + t + ' 个文件，保留 ' + k + ' 个，删除 ' + d + ' 个，失败 ' + f + ' 个。';
    if (f > 0) { e.classList.add('fail'); h += '<br><small>有失败项，请查看日志。</small>'; }
    c.innerHTML = h;
    e.style.display = 'block';
}
function toggleRun(){
    document.getElementById('runBtn').disabled = !document.getElementById('confirmChk').checked;
}
function params(){
    return 'keep_years=' + encodeURIComponent(document.getElementById('keepYears').value)
        + '&path_prefix=' + encodeURIComponent(document.getElementById('pathPrefix').value);
}
function doPreview(){
    let box = document.getElementById('previewBox');
    box.style.display = 'block';
    box.innerHTML = '正在统计…';
    let x = new XMLHttpRequest();
    x.open('POST', location.href, true);
    x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    x.onload = function(){
        let d = null;
        try { d = JSON.parse(x.responseText.trim().split('\n').pop()); } catch(e) {}
        if (!d || d.type !== 'preview') { box.innerHTML = '<span class="fail">预览失败：' + x.responseText + '</span>'; return; }
        let h = '<strong>预览结果</strong>：共 ' + d.total + ' 个文件，将删除 <strong class="fail">' + d.delete + '</strong> 个（' + d.cut + ' 年及更早），保留 ' + d.keep + ' 个。';
        if (d.samples && d.samples.length) {
            h += '<br><small>示例（最多 30 条）：</small><div class="samples">' + d.samples.map(function(s){ return '<div>' + s + '</div>'; }).join('') + '</div>';
        } else {
            h += '<br><small>没有符合条件、需要删除的文件。</small>';
        }
        box.innerHTML = h;
    };
    x.onerror = function(){ box.innerHTML = '<span class="fail">请求失败</span>'; };
    x.send('action=preview&' + params());
}
function startClean(){
    if (!document.getElementById('confirmChk').checked) { alert('请先勾选确认'); return; }
    if (!confirm('将调用 GitHub API 删除远端仓库中的文件，删除不可恢复，确认继续？')) return;
    document.getElementById('progressContainer').style.display = 'block';
    document.getElementById('log').style.display = 'block';
    let x = new XMLHttpRequest();
    let received = '';
    x.open('POST', location.href, true);
    x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    x.responseType = 'text';
    x.onreadystatechange = function() {
        if (x.readyState === 3 || x.readyState === 4) {
            let newData = x.responseText.substring(received.length);
            if (newData) { received += newData; processData(received); }
        }
        if (x.readyState === 4 && x.status !== 200) { addLog('请求失败 HTTP ' + x.status, false); }
    };
    function processData(data) {
        let lines = data.split('\n');
        let incomplete = '';
        for (let i = 0; i < lines.length; i++) {
            let line = lines[i].trim();
            if (i === lines.length - 1 && !line.endsWith('}')) { incomplete = line; continue; }
            if (!line) continue;
            try {
                let d = JSON.parse(line);
                if (d.type === 'progress') updatePro(d.current, d.total);
                else if (d.type === 'log') addLog(d.msg, d.isSuccess);
                else if (d.type === 'summary') showSum(d.total, d.kept, d.deleted, d.fail);
            } catch(e) {}
        }
        received = incomplete;
    }
    x.onerror = function(){ addLog('网络错误，清理中断', false); };
    x.timeout = 300000;
    x.send('action=start_clean&' + params());
}
</script>

<?php require 'foot.php'; ?>
