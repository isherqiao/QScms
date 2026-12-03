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
 * @File         sync_center.php
 * @Description  站点互联中心后台：同一页面兼作子站接入端与主站接收端（白名单、待批申请、来稿审核）。
 *               未握手、未启用接收时本页不存在入口，直接访问也只返回页面不存在。
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

ob_start();
require 'head.php';
require_once __DIR__ . '/../control/sync_lib.php';

$qsSync = function_exists('qs_sync_boot') ? qs_sync_boot() : null;

/* 状态灯轮询端点：沿用同一套登录态；输出 JSON 前清掉 head.php 已产生的页面内容 */
if (isset($_GET['ajax']) && strtolower((string)$_GET['ajax']) === 'status') {
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    if (!$qsSync || !qs_sync_visible()) {
        echo json_encode(['ok' => false, 'msg' => 'not found'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(['ok' => true] + qs_sync_status_light(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// 后台每次打开本页，顺手把积压的待发队列推一次（最多 2 篇，不阻塞太久）
if ($qsSync && qs_sync_child_ready()) {
    $qsOut = qs_sync_outbox_summary();
    if (($qsOut['wait'] ?? 0) > 0) { qs_sync_flush(2); $qsSync = qs_sync_boot(); }
}

if (!$qsSync || !qs_sync_visible()) {
    ?><!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><title>404</title>
    <style>body{font-family:system-ui,"Microsoft YaHei",sans-serif;background:#f4f5f7;margin:0;display:flex;align-items:center;justify-content:center;height:100vh;color:#666}</style>
    </head><body><div>页面不存在</div></body></html><?php
    exit;
}

$notice = '';
$noticeType = 'success';
$msg = '';
function sync_h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['act'] ?? '');
    switch ($act) {
        case 'master_on':
            $qsSync['master_on'] = 1;
            qs_sync_save($qsSync);
            $qsSync = qs_sync_boot();
            $notice = '已开启接收：其他 QScms 站可以提交接入申请';
            break;
        case 'master_off':
            $qsSync['master_on'] = 0;
            qs_sync_save($qsSync);
            $qsSync = qs_sync_boot();
            $notice = '已关闭接收';
            break;
        case 'child_apply':
            $res = qs_sync_child_apply((string)($_POST['master_url'] ?? ''));
            $notice = $res['msg'];
            $noticeType = $res['ok'] ? 'success' : 'error';
            $qsSync = qs_sync_boot();
            break;
        case 'child_check':
            $res = qs_sync_child_check();
            $notice = $res['msg'];
            $noticeType = $res['ok'] ? 'success' : 'error';
            $qsSync = qs_sync_boot();
            break;
        case 'child_unbind':
            qs_sync_child_unbind();
            $qsSync = qs_sync_boot();
            $notice = '已断开与主站的连接，恢复单机模式';
            break;
        case 'flush':
            $res = qs_sync_flush(10);
            $notice = '本次发出 ' . $res['done'] . ' 篇，失败 ' . $res['failed'] . ' 篇' . ($res['msgs'] ? '：' . implode('；', $res['msgs']) : '');
            $noticeType = $res['failed'] ? 'error' : 'success';
            $qsSync = qs_sync_boot();
            break;
        case 'pair_allow':
            qs_sync_pair_set_allow((string)($_POST['site_id'] ?? ''), (int)($_POST['allow'] ?? 0));
            $qsSync = qs_sync_boot();
            $notice = '已更新授权';
            break;
        case 'pair_delete':
            qs_sync_pair_delete((string)($_POST['site_id'] ?? ''));
            $qsSync = qs_sync_boot();
            $notice = '已断开该站点，对方再推送一律拒收';
            break;
        case 'apply_approve':
            [$ok, $out] = qs_sync_apply_approve((string)($_POST['key'] ?? ''));
            $notice = $ok ? '已批准，密钥已下发（对方下次校验时自动取走）' : $out;
            $noticeType = $ok ? 'success' : 'error';
            $qsSync = qs_sync_boot();
            break;
        case 'apply_reject':
            qs_sync_apply_reject((string)($_POST['key'] ?? ''));
            $qsSync = qs_sync_boot();
            $notice = '已拒绝该申请';
            break;
        case 'inbox_import':
            [$ok, $out] = qs_sync_import((string)($_POST['key'] ?? ''));
            $notice = $ok ? ('已采纳并写入本站文章：' . $out) : $out;
            $noticeType = $ok ? 'success' : 'error';
            $qsSync = qs_sync_boot();
            break;
        case 'inbox_reject':
            qs_sync_reject((string)($_POST['key'] ?? ''));
            $qsSync = qs_sync_boot();
            $notice = '已拒绝该来稿';
            break;
    }
}

$child = $qsSync['child'];
$childReady = qs_sync_child_ready();
$masterOn = qs_sync_master_on();
$outbox = qs_sync_outbox_summary();
$pairs = (array)($qsSync['pairs'] ?? []);
$applies = [];
foreach ((array)($qsSync['applies'] ?? []) as $k => $a) {
    if (($a['state'] ?? '') === 'pending') { $applies[$k] = $a; }
}
$inboxPend = [];
foreach ((array)($qsSync['inbox'] ?? []) as $k => $row) {
    if (($row['state'] ?? '') === 'pending') { $inboxPend[$k] = $row; }
}
?>
<style>
.qs-sync-wrap{max-width:none;margin:0;padding:0 0 24px;}
.qs-sync-card{background:#fff;border:1px solid #e3e6ea;border-radius:10px;padding:18px 20px;margin-bottom:16px;}
.qs-sync-card h2{font-size:19px;margin:0 0 6px;color:#1f2733;display:flex;align-items:center;gap:8px;}
.qs-sync-card .sub{font-size:14px;color:#7a8594;margin:0 0 14px;line-height:1.7;}
.qs-sync-row{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:10px 0;}
.qs-sync-row input[type=text]{flex:1;min-width:240px;padding:8px 10px;border:1px solid #d7dbe0;border-radius:6px;font-size:14px;}
.qs-sync-btn{display:inline-block;padding:7px 14px;border:0;border-radius:6px;background:#1f6feb;color:#fff;font-size:14px;cursor:pointer;}
.qs-sync-btn.gray{background:#6b7280;}
.qs-sync-btn.green{background:#166534;}
.qs-sync-btn.red{background:#b91c1c;}
.qs-sync-badge{display:inline-block;padding:2px 9px;border-radius:10px;font-size:13px;background:#eef1f5;color:#4b5563;}
.qs-sync-badge.on{background:#dcfce7;color:#166534;}
.qs-sync-badge.off{background:#fde2e2;color:#b91c1c;}
.qs-sync-table{width:100%;border-collapse:collapse;font-size:14px;}
.qs-sync-table th,.qs-sync-table td{border-bottom:1px solid #edeff3;padding:10px 8px;text-align:left;vertical-align:top;}
.qs-sync-table th{color:#7a8594;font-weight:500;font-size:13px;}
.qs-sync-empty{color:#98a2b3;font-size:14px;padding:6px 0;}
.qs-sync-msg{padding:12px 16px;border-radius:8px;margin-bottom:14px;font-size:14px;}
.qs-sync-msg.ok{background:#ecfdf3;color:#166534;border:1px solid #bbf7d0;}
.qs-sync-msg.err{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;}
.qs-sync-tip{font-size:13px;color:#8a94a3;line-height:1.8;margin-top:8px;}
.qs-sync-live{display:inline-flex;align-items:center;gap:8px;font-size:14px;color:#4b5563;}
.qs-dot{width:9px;height:9px;border-radius:50%;display:inline-block;background:#c3c9d1;flex:0 0 auto;transition:background .25s,box-shadow .25s;}
.qs-dot.green{background:#16a34a;box-shadow:0 0 0 3px rgba(22,163,74,.15);}
.qs-dot.amber{background:#d97706;box-shadow:0 0 0 3px rgba(217,119,6,.15);}
.qs-dot.red{background:#dc2626;box-shadow:0 0 0 3px rgba(220,38,38,.15);animation:qsDotPulse 1.6s ease-in-out infinite;}
@keyframes qsDotPulse{0%,100%{opacity:1}50%{opacity:.35}}
.qs-sync-pair{display:flex;gap:16px;align-items:stretch;margin-bottom:16px;}
.qs-sync-pair>.qs-sync-card{flex:1 1 0;min-width:0;margin-bottom:0;display:flex;flex-direction:column;}
.qs-sync-pair>.qs-sync-card>form:last-of-type{margin-top:auto;}
.qs-sync-card.active{border-color:#86d0a0;box-shadow:0 0 0 3px rgba(22,163,74,.08);}
@media (max-width:820px){.qs-sync-pair{flex-direction:column;}}
.qs-sync-kpi{display:flex;gap:20px;margin:4px 0 14px;}
.qs-sync-kpi>div{display:flex;flex-direction:column;}
.qs-sync-kpi b{font-size:24px;line-height:1.2;color:#1f2733;}
.qs-sync-kpi span{font-size:13px;color:#8a94a3;}</style>
<div class="qs-sync-wrap">
<?php if ($notice): ?>
<div class="qs-sync-msg <?= $noticeType === 'error' ? 'err' : 'ok' ?>"><?= sync_h($notice) ?></div>
<?php endif; ?>

<div class="qs-sync-pair">

  <div class="qs-sync-card<?= $masterOn ? ' active' : '' ?>">
    <h2><i class="qs-dot <?= $masterOn ? 'green' : '' ?>" data-qs-dot="master"></i>主站 · 接收子站来稿</h2>
    <p class="sub" data-qs-text="master"><?= $masterOn ? '接收端已开启' : '接收端未开启' ?></p>
    <?php if (!$masterOn): ?>
      <form method="post"><input type="hidden" name="act" value="master_on"><button class="qs-sync-btn" type="submit">开启接收</button></form>
      <div class="qs-sync-tip">开启后其他 QScms 站可提交接入申请；只有你批准并授权过的站点能推送，来稿先入待审队列，采纳后才写入文章库。</div>
    <?php else: ?>
      <div class="qs-sync-kpi">
        <div><b><?= count($applies) ?></b><span>待批申请</span></div>
        <div><b><?= count($pairs) ?></b><span>已接入</span></div>
        <div><b><?= count($inboxPend) ?></b><span>待审来稿</span></div>
      </div>
      <form method="post" onsubmit="return confirm('关闭后所有子站推送都会被拒收，已批准的连接保留，确定？')"><input type="hidden" name="act" value="master_off"><button class="qs-sync-btn gray" type="submit">关闭接收</button></form>
    <?php endif; ?>
  </div>

  <div class="qs-sync-card<?= $childReady ? ' active' : '' ?>">
    <h2><i class="qs-dot <?= $childReady ? 'green' : ($child['state'] === 'pending' ? 'amber' : '') ?>" data-qs-dot="child"></i>子站 · 接入别的主站</h2>
    <?php if ($childReady): ?>
      <p class="sub" data-qs-text="child">已接通主站 <b><?= sync_h($child['master']) ?></b><?= $child['peer_name'] !== '' ? '（' . sync_h($child['peer_name']) . '）' : '' ?>，接通时间 <?= sync_h($child['bound_at']) ?>。</p>
      <div class="qs-sync-kpi">
        <div><b><?= (int)$outbox['wait'] ?></b><span>待发</span></div>
        <div><b><?= (int)$outbox['ok'] ?></b><span>已发</span></div>
        <div><b><?= (int)$outbox['fail'] ?></b><span>失败</span></div>
      </div>
      <div class="qs-sync-row">
        <form method="post" style="display:inline"><input type="hidden" name="act" value="flush"><button class="qs-sync-btn green" type="submit">立即同步队列</button></form>
        <form method="post" style="display:inline" onsubmit="return confirm('断开后本机恢复单机模式，待发队列会清空，确定？')"><input type="hidden" name="act" value="child_unbind"><button class="qs-sync-btn gray" type="submit">断开连接</button></form>
      </div>
      <div class="qs-sync-tip">写文章时勾选「同时发到主站」，保存后进入队列；发送失败自动重试，最多 5 次。</div>
    <?php elseif ($child['state'] === 'pending'): ?>
      <p class="sub" data-qs-text="child">已向 <b><?= sync_h($child['master']) ?></b> 提交接入申请，正在等对方批准。</p>
      <div class="qs-sync-row">
        <form method="post" style="display:inline"><input type="hidden" name="act" value="child_check"><button class="qs-sync-btn" type="submit">检查审批结果</button></form>
        <form method="post" style="display:inline"><input type="hidden" name="act" value="child_unbind"><button class="qs-sync-btn gray" type="submit">撤销申请</button></form>
      </div>
    <?php else: ?>
      <p class="sub" data-qs-text="child">未接入主站</p>
      <form method="post">
        <div class="qs-sync-row">
          <input type="text" name="master_url" placeholder="https://主站域名（不要带 /admin 和文件名）" required>
          <input type="hidden" name="act" value="child_apply">
          <button class="qs-sync-btn" type="submit">提交接入申请</button>
        </div>
      </form>
      <div class="qs-sync-tip">对方批准后自动接通，密钥由主站下发，不用手抄。未接通前后台文章编辑页不会出现「发到主站」选项。</div>
    <?php endif; ?>
  </div>

</div>

<?php if ($masterOn): ?>
<div class="qs-sync-card">
  <h3 style="font-size:16px;margin:0 0 6px">待批准的接入申请（<?= count($applies) ?>）</h3>
  <?php if (!$applies): ?><div class="qs-sync-empty">没有待批申请</div><?php else: ?>
  <table class="qs-sync-table">
    <tr><th>站点</th><th>地址</th><th>申请时间</th><th>操作</th></tr>
    <?php foreach ($applies as $k => $a): ?>
    <tr>
      <td><?= sync_h($a['name']) ?><br><span style="color:#98a2b3;font-size:13px;font-family:monospace"><?= sync_h($a['site_id']) ?></span></td>
      <td><?= sync_h($a['url']) ?></td>
      <td><?= sync_h($a['time']) ?></td>
      <td>
        <form method="post" style="display:inline"><input type="hidden" name="act" value="apply_approve"><input type="hidden" name="key" value="<?= sync_h($k) ?>"><button class="qs-sync-btn green" type="submit">批准</button></form>
        <form method="post" style="display:inline"><input type="hidden" name="act" value="apply_reject"><input type="hidden" name="key" value="<?= sync_h($k) ?>"><button class="qs-sync-btn gray" type="submit">拒绝</button></form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>

  <h3 style="font-size:16px;margin:18px 0 6px">已接入的站点（<?= count($pairs) ?>）</h3>
  <?php if (!$pairs): ?><div class="qs-sync-empty">还没有已接入的站点</div><?php else: ?>
  <table class="qs-sync-table">
    <tr><th>站点</th><th>地址</th><th>授权</th><th>连接</th><th>最后推送</th><th>操作</th></tr>
    <?php foreach ($pairs as $sid => $p): ?>
    <tr>
      <td><?= sync_h($p['name']) ?><br><span style="color:#98a2b3;font-size:13px;font-family:monospace"><?= sync_h($sid) ?></span></td>
      <td><?= sync_h($p['url']) ?></td>
      <td><span class="qs-sync-badge <?= !empty($p['allow']) ? 'on' : 'off' ?>"><?= !empty($p['allow']) ? '允许推送' : '已停用' ?></span></td>
      <td><span class="qs-sync-live"><i class="qs-dot" data-qs-site="<?= sync_h($sid) ?>"></i><span data-qs-site-text="<?= sync_h($sid) ?>">检测中…</span></span></td>
      <td><?= sync_h($p['last'] ?? '') ?: '—' ?></td>
      <td>
        <?php if (!empty($p['allow'])): ?>
        <form method="post" style="display:inline"><input type="hidden" name="act" value="pair_allow"><input type="hidden" name="site_id" value="<?= sync_h($sid) ?>"><input type="hidden" name="allow" value="0"><button class="qs-sync-btn gray" type="submit">停止授权</button></form>
        <?php else: ?>
        <form method="post" style="display:inline"><input type="hidden" name="act" value="pair_allow"><input type="hidden" name="site_id" value="<?= sync_h($sid) ?>"><input type="hidden" name="allow" value="1"><button class="qs-sync-btn green" type="submit">恢复授权</button></form>
        <?php endif; ?>
        <form method="post" style="display:inline" onsubmit="return confirm('彻底删除该连接？对方需重新申请。')"><input type="hidden" name="act" value="pair_delete"><input type="hidden" name="site_id" value="<?= sync_h($sid) ?>"><button class="qs-sync-btn red" type="submit">删除</button></form>
        <?php $qsSsoUrl = !empty($p['allow']) ? qs_sync_sso_url($p, (string)($adminName ?? ($userName ?? ''))) : ''; ?>
        <?php if ($qsSsoUrl !== ''): ?>
        <a class="qs-sync-btn" style="text-decoration:none" href="<?= sync_h($qsSsoUrl) ?>" target="_blank" rel="noopener">以登录态进入</a>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>

  <h3 style="font-size:16px;margin:18px 0 6px">来稿待审（<?= count($inboxPend) ?>）</h3>
  <?php if (!$inboxPend): ?><div class="qs-sync-empty">没有待审来稿</div><?php else: ?>
  <table class="qs-sync-table">
    <tr><th>标题 / 来源</th><th>收到时间</th><th>操作</th></tr>
    <?php foreach ($inboxPend as $k => $row): ?>
    <tr>
      <td><b><?= sync_h($row['title']) ?></b><br><span style="color:#8a94a3;font-size:13px"><?= sync_h($row['site_name']) ?> · <?= sync_h($row['site_url']) ?></span></td>
      <td><?= sync_h($row['received']) ?><?= !empty($row['local_id']) ? '<br><span style="font-size:13px;color:#166534">已导入过：' . sync_h($row['local_id']) . '</span>' : '' ?></td>
      <td>
        <form method="post" style="display:inline"><input type="hidden" name="act" value="inbox_import"><input type="hidden" name="key" value="<?= sync_h($k) ?>"><button class="qs-sync-btn green" type="submit">采纳并发布</button></form>
        <form method="post" style="display:inline"><input type="hidden" name="act" value="inbox_reject"><input type="hidden" name="key" value="<?= sync_h($k) ?>"><button class="qs-sync-btn gray" type="submit">拒绝</button></form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
  <div class="qs-sync-tip">采纳后文章写入本站文章库并进 publish 索引；同源同 id 再次推送会覆盖同一篇，不会产生重复。</div>
</div>
<?php endif; ?>
</div>
<script>
(function () {
  var endpoint = '?ajax=status';
  function setLight(name, color, text) {
    var dot = document.querySelector('[data-qs-dot="' + name + '"]');
    var tip = document.querySelector('[data-qs-text="' + name + '"]');
    if (dot) { dot.className = 'qs-dot ' + color; }
    if (tip) { tip.textContent = text; }
  }
  function render(j) {
    if (!j || !j.ok) { setLight('child', '', '状态不可用'); return; }
    var c = j.child || {}, m = j.master || {};
    if (!c.bound) {
      if (c.state === 'pending') { setLight('child', 'amber', '待主站批准'); }
      else { setLight('child', '', '未接入主站'); }
    } else if (c.ok) {
      setLight('child', 'green', '已连接 · ' + (c.ms || 0) + 'ms' + (c.peer ? ' · ' + c.peer : ''));
    } else {
      setLight('child', 'red', '已断开：' + (c.msg || '主站无响应'));
    }
    if (m.on) {
      setLight('master', 'green', '接收端已开启 · 已接入 ' + (m.active || 0) + ' 站 · ' + (m.online || 0) + ' 在线' + (m.last ? ' · 最近推送 ' + m.last : ''));
    } else {
      setLight('master', '', '接收端未开启');
    }
    (m.sites || []).forEach(function (s) {
      var dot = document.querySelector('[data-qs-site="' + s.id + '"]');
      var tip = document.querySelector('[data-qs-site-text="' + s.id + '"]');
      if (!dot || !tip) { return; }
      dot.className = 'qs-dot ' + (s.ok ? 'green' : 'red');
      tip.textContent = s.ok ? ('已连接 · ' + (s.ms || 0) + 'ms') : ('断开：' + (s.msg || '无响应'));
    });
  }
  var busy = false;
  function done(txt) {
    busy = false;
    try { render(JSON.parse(txt)); } catch (e) { setLight('child', 'red', '状态解析失败'); }
  }
  function fail() {
    busy = false;
    setLight('child', 'red', '已断开：后台请求失败');
  }
  function poll() {
    if (busy || document.hidden) { return; }
    busy = true;
    var u = endpoint + '&_=' + Date.now();
    if (window.fetch) {
      fetch(u, { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.text(); })
        .then(done, fail);
    } else {
      var x = new XMLHttpRequest();
      x.open('GET', u, true);
      x.onload = function () { done(x.responseText); };
      x.onerror = fail;
      x.send();
    }
  }
  poll();
  setInterval(poll, 15000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(); } });
})();
</script>
<?php require 'foot.php'; ?>
