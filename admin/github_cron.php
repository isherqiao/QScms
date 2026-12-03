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
 * @File         github_cron.php
 * @CreatedTime  05/11/26 21:16:59
 * @LastEditTime 05/11/26 21:16:59
 * @Description  Cron entry for the automatic Git sync: builds the shell script, writes the temporary config and triggers the push.
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

require 'head.php';

// 定时同步脚本、日志、crontab 临时文件统一放在站点可写目录（/tmp 在部分环境不可写）
$syncDir  = __DIR__ . '/../control/data/git_sync';
if (!is_dir($syncDir)) { @mkdir($syncDir, 0755, true); }
$syncDir  = realpath($syncDir) ?: $syncDir;
$shFile   = $syncDir . '/auto-sync.sh';
$logFile  = $syncDir . '/sync.log';
$cronMark = '# qscms-git-sync';

$owner    = $qs_config['github_owner'] ?? '';
$repo     = $qs_config['github_repo'] ?? '';
$token    = Crypto::decrypt($qs_config['github_token'] ?? '', $sp_config['user_pass']);
$branch   = $qs_config['github_branch'] ?: 'main';
$repoDir  = realpath(rtrim((string)$qs_config['github_sync_dir'], '/'));

// 频率 → crontab 表达式
function qs_cron_expr(string $freq, string $dailyTime = '03:30'): array
{
    if ($freq === 'daily') {
        $parts = explode(':', $dailyTime);
        $h = max(0, min(23, (int)($parts[0] ?? 3)));
        $m = max(0, min(59, (int)($parts[1] ?? 30)));
        return [$m . ' ' . $h . ' * * *', '每天 ' . sprintf('%02d:%02d', $h, $m)];
    }
    $n = (int)$freq;
    if ($n < 5)  { $n = 60; }
    if ($n < 60) {
        return ['*/' . $n . ' * * * *', '每 ' . $n . ' 分钟'];
    }
    $h = (int)round($n / 60);
    if ($h < 1)  { $h = 1; }
    if ($h > 23) { $h = 23; }
    return ['0 */' . $h . ' * * *', '每 ' . $h . ' 小时'];
}

// 生成同步脚本（不含 pull，服务器目录为准，避免与手动上传互相覆盖）
// 生成同步脚本：脚本本身不含 Token，运行时由 CLI 助手从配置解密并仅通过环境变量传入
function qs_write_sync_script(string $shFile, string $owner, string $repo, string $branch, string $repoDir, string $logFile, string $dataDir): bool
{
    $askFile = $dataDir . '/askpass.sh';
    $tokFile = $dataDir . '/token_cli.php';

    file_put_contents($askFile, "#!/bin/sh\ncase \"\$1\" in\n  Username*) echo \"\$GIT_PUSH_USER\" ;;\n  *) echo \"\$GIT_PUSH_TOKEN\" ;;\nesac\n");
    @chmod($askFile, 0700);

    $tokPhp = <<<'PHP'
<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('forbidden'); }
ob_start();
require __DIR__ . '/../../core.php';
ob_end_clean();
echo Crypto::decrypt($qs_config['github_token'] ?? '', $sp_config['user_pass']);
PHP;
    file_put_contents($tokFile, $tokPhp);
    @chmod($tokFile, 0600);

    $sh = "#!/bin/bash\n"
        . 'OWNER=' . escapeshellarg($owner) . "\n"
        . 'REPO=' . escapeshellarg($repo) . "\n"
        . 'BRANCH=' . escapeshellarg($branch) . "\n"
        . 'DIR=' . escapeshellarg($repoDir) . "\n"
        . 'LOG=' . escapeshellarg($logFile) . "\n"
        . 'ASK=' . escapeshellarg($askFile) . "\n"
        . 'TOKPHP=' . escapeshellarg($tokFile) . "\n"
        . <<<'BASH'

export GIT_TERMINAL_PROMPT=0
exec >>"$LOG" 2>&1
echo "[$(date '+%F %T')] auto sync start"
cd "$DIR" || { echo "sync dir missing: $DIR"; exit 1; }
if [ -d "$DIR/control" ] && [ -f "$DIR/control/data/conf.php" ]; then
    echo "blocked: sync dir is the program root"
    exit 1
fi
cat > .gitignore <<'IGNORE'
# 自动生成：静态仓库只收录 SSG 产出的页面与媒体
*.php
*.php.*
*.bak
*.bak_*
*.sample
*.sql
*.env
*.log
*.lock
*.key
*.pem
*.crt
*.sh
control/
data/
install/
scripts/
tools/
scc/
admin/
qscms/
backups/
upload/backups/
files/language/
files/theme/*/*.php
files/theme/*/*.bak
IGNORE
BAD='^(control|data|install|scripts|tools|scc|admin|qscms|backups)/|\.(php|phtml|phar|sql|env|key|pem|crt|lock|log|sh|bak|sample|ini|conf)$|^files/theme/[^/]+/[^/]+\.php|^files/theme/[^/]+/[^/]+\.bak'
git ls-files | grep -E "$BAD" | while read -r f; do git rm --cached --ignore-unmatch -- "$f" >/dev/null; done
git add -A
if git diff --cached --name-only | grep -qE "$BAD"; then
    echo "blocked: forbidden file staged"
    git reset -q
    exit 1
fi
if git diff --cached --quiet; then
    echo "no changes"
    exit 0
fi
git commit -m "Auto sync $(date '+%F %T')" >/dev/null
TOKEN="$(php "$TOKPHP" 2>/dev/null)"
if [ -z "$TOKEN" ]; then
    echo "token unavailable, skip push"
    exit 1
fi
GIT_PUSH_USER="$OWNER" GIT_PUSH_TOKEN="$TOKEN" GIT_ASKPASS="$ASK" \
    git -c credential.helper= push origin "HEAD:$BRANCH" 2>&1
echo "[$(date '+%F %T')] auto sync done"
BASH;
    file_put_contents($shFile, $sh);
    @chmod($shFile, 0700);
    return is_file($shFile);
}

// 读取当前 crontab（本站相关行）
function qs_current_cron(): array
{
    $raw = shell_exec('crontab -l 2>/dev/null') ?: '';
    $lines = qs_cron_own_lines($raw);
    return ['raw' => $raw, 'own' => $lines];
}

function qs_cron_own_lines(string $raw): array
{
    $out = [];
    foreach (preg_split('/\r?\n/', $raw) as $line) {
        if (str_contains($line, 'qscms-git-sync') || str_contains($line, 'auto-sync.sh')) {
            $out[] = $line;
        }
    }
    return $out;
}

$msg = '';
$msgOk = true;
$action = $_POST['action'] ?? '';

if ($action === 'install') {
    if ($owner === '' || $repo === '' || $token === '' || $repoDir === false) {
        $msg = '配置不完整：仓库所有者/仓库名/Token/同步目录必须齐全';
        $msgOk = false;
    } else {
        [$expr, $label] = qs_cron_expr($_POST['freq'] ?? '60', $_POST['daily_time'] ?? '03:30');
        qs_write_sync_script($shFile, $owner, $repo, $branch, $repoDir, $logFile, $syncDir);
        $raw = shell_exec('crontab -l 2>/dev/null') ?: '';
        $keep = [];
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            if (trim($line) === '') { continue; }
            if (str_contains($line, 'qscms-git-sync') || str_contains($line, 'auto-sync.sh')) { continue; }
            $keep[] = $line;
        }
        $keep[] = $cronMark . ' ' . $label;
        $keep[] = $expr . ' ' . $shFile;
        $tmp = $syncDir . '/cron.txt';
        file_put_contents($tmp, implode("\n", $keep) . "\n");
        $ret = null;
        @exec('crontab ' . escapeshellarg($tmp) . ' 2>&1', $out, $ret);
        @unlink($tmp);
        if ($ret === 0) {
            $msg = '已安装定时同步：' . $label;
        } else {
            $msg = '安装失败：' . implode(' ', (array)$out) . '（当前 PHP 运行用户可能无 crontab 权限）';
            $msgOk = false;
        }
    }
}

if ($action === 'remove') {
    $raw = shell_exec('crontab -l 2>/dev/null') ?: '';
    $keep = [];
    foreach (preg_split('/\r?\n/', $raw) as $line) {
        if (trim($line) === '') { continue; }
        if (str_contains($line, 'qscms-git-sync') || str_contains($line, 'auto-sync.sh')) { continue; }
        $keep[] = $line;
    }
    $tmp = $syncDir . '/cron.txt';
    if ($keep) {
        file_put_contents($tmp, implode("\n", $keep) . "\n");
        @exec('crontab ' . escapeshellarg($tmp) . ' 2>&1');
    } else {
        @exec('crontab -r 2>&1');
    }
    @unlink($tmp);
    $msg = '已移除本站定时同步任务';
}

if ($action === 'runnow') {
    if (!is_file($shFile)) {
        $msg = '尚未生成同步脚本，请先保存并安装';
        $msgOk = false;
    } else {
        @exec('bash ' . escapeshellarg($shFile) . ' >/dev/null 2>&1');
        $msg = '已手动执行一次同步，结果见下方日志';
    }
}

$status = qs_current_cron();
$cronLine = '';
foreach ($status['own'] as $line) {
    if (preg_match('/(\S+\s+\S+\s+\S+\s+\S+\s+\S+)\s+' . preg_quote($shFile, '/') . '/', $line, $m)) {
        $cronLine = $m[1];
    }
}
$logTail = is_file($logFile) ? trim((string)shell_exec('tail -n 20 ' . escapeshellarg($logFile) . ' 2>/dev/null')) : '';
$phpUser = function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? 'unknown') : 'unknown';
?>
<style>
.cron-wrap{max-width:1000px;margin:20px auto;padding:20px;background:#f8f9fa;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,.1);}
.cron-wrap h2{margin:0 0 12px;font-size:18px;color:#2980b9;}
.cron-box{background:#fff;border:1px solid #dee2e6;border-radius:6px;padding:14px;margin-bottom:16px;}
.cron-box .row{margin:10px 0;display:flex;align-items:center;gap:10px;flex-wrap:wrap;}
.cron-box label{min-width:90px;color:#495057;font-size:14px;}
.cron-box select,.cron-box input[type=time]{padding:6px 10px;border:1px solid #ced4da;border-radius:4px;font-size:14px;background:#fff;}
.cron-btn{padding:8px 18px;border:0;border-radius:4px;background:#2980b9;color:#fff;cursor:pointer;font-size:14px;}
.cron-btn.danger{background:#dc3545;}
.cron-btn.ghost{background:#6c757d;}
.cron-warn{padding:10px;background:#fff3cd;border:1px solid #ffeaa7;border-radius:4px;color:#856404;font-size:13px;margin:10px 0;}
.cron-ok{padding:10px;background:#d4edda;border:1px solid #c3e6cb;border-radius:4px;color:#155724;font-size:14px;margin:10px 0;}
.cron-err{padding:10px;background:#f8d7da;border:1px solid #f5c6cb;border-radius:4px;color:#721c24;font-size:14px;margin:10px 0;}
.cron-code{font-family:Consolas,monospace;background:#212529;color:#f8f9fa;padding:10px;border-radius:4px;font-size:12px;max-height:260px;overflow:auto;white-space:pre-wrap;}
</style>
<div class="cron-wrap">
<h2>GitHub Pages 定时同步（crontab）</h2>

<?php if ($msg): ?>
<div class="<?php echo $msgOk ? 'cron-ok' : 'cron-err'; ?>"><?php echo htmlspecialchars($msg); ?></div>
<?php endif; ?>

<div class="cron-box">
<div class="row"><label>仓库</label><span><?php echo htmlspecialchars($owner . '/' . $repo . ' · ' . $branch); ?></span></div>
<div class="row"><label>同步目录</label><span><?php echo htmlspecialchars($repoDir === false ? '目录不存在：' . (string)$qs_config['github_sync_dir'] : $repoDir); ?></span></div>
<div class="row"><label>PHP 用户</label><span><?php echo htmlspecialchars($phpUser); ?></span></div>
<div class="row"><label>当前任务</label><span><?php echo $cronLine !== '' ? '✅ 已安装：' . htmlspecialchars($cronLine) : '（未安装）'; ?></span></div>
<div class="row"><label>脚本</label><span><?php echo is_file($shFile) ? '已生成 · ' . htmlspecialchars($shFile) : '（尚未生成）'; ?></span></div>
</div>

<form method="post" class="cron-box">
<div class="row">
<label>同步频率</label>
<select name="freq">
<option value="60">每 1 小时</option>
<option value="120">每 2 小时</option>
<option value="360">每 6 小时</option>
<option value="720">每 12 小时</option>
<option value="daily">每天定时</option>
<option value="30">每 30 分钟</option>
<option value="15">每 15 分钟</option>
</select>
<span>每天定时时间</span><input type="time" name="daily_time" value="03:30">
</div>
<div class="cron-warn">频率越高越占服务器资源，建议 1 小时或每天一次；本脚本只做 add/commit/push，不执行 pull，避免与手动上传冲突。若推送被拒（远端有新提交），日志里会显示，需要先手动处理一次。</div>
<div class="row">
<button class="cron-btn" type="submit" name="action" value="install" onclick="return confirm('将生成/覆盖同步脚本并写入 crontab，继续？')">保存并安装</button>
<button class="cron-btn ghost" type="submit" name="action" value="runnow">立即执行一次</button>
<button class="cron-btn danger" type="submit" name="action" value="remove" onclick="return confirm('确认删除本站在服务器上的定时同步任务？')">删除定时任务</button>
</div>
</form>

<div class="cron-box">
<div class="row"><label>最近日志</label></div>
<div class="cron-code"><?php echo $logTail !== '' ? htmlspecialchars($logTail) : '（暂无日志）'; ?></div>
</div>
</div>
<?php require 'foot.php'; ?>
