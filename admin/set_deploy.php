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
 * @File         set_deploy.php
 * @CreatedTime  25/11/26 16:20:00
 * @LastEditTime 25/11/26 18:45:00
 * @Description  Static site deploy settings: GitHub Pages / Cloudflare Pages direct upload / FTP / SFTP.
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

// set_deploy.php - 静态站同步设置（GitHub Pages / CF Pages 直传 / FTP / SFTP），每块一个卡片方框

$deploySrc      = $qs_config['deploy_src'] ?? '';
if ($deploySrc === '') {
    $deploySrc = $static_config['static_output'] ?? '';
}
if ($deploySrc === '') {
    $deploySrc = '../static_site';
}

$deployCfOn     = ($qs_config['deploy_cf_on'] ?? 'off') === 'on';
$deployFtpOn    = ($qs_config['deploy_ftp_on'] ?? 'off') === 'on';
$deploySftpOn   = ($qs_config['deploy_sftp_on'] ?? 'off') === 'on';

$deployCfAccount = $qs_config['deploy_cf_account'] ?? '';
$deployCfProject = $qs_config['deploy_cf_project'] ?? '';
$deployCfBranch  = $qs_config['deploy_cf_branch'] ?? '';
$deployCfMsg     = $qs_config['deploy_cf_msg'] ?? '';
$deployCfTokenSet = !empty($qs_config['deploy_cf_token']);

$deployFtpHost  = $qs_config['deploy_ftp_host'] ?? '';
$deployFtpPort  = $qs_config['deploy_ftp_port'] ?? '';
$deployFtpUser  = $qs_config['deploy_ftp_user'] ?? '';
$deployFtpRoot  = $qs_config['deploy_ftp_root'] ?? '';
$deployFtpSsl   = $qs_config['deploy_ftp_ssl'] ?? 'none';
$deployFtpPasv  = ($qs_config['deploy_ftp_pasv'] ?? 'on') === 'on';
$deployFtpPassSet = !empty($qs_config['deploy_ftp_pass']);

$deploySftpHost = $qs_config['deploy_sftp_host'] ?? '';
$deploySftpPort = $qs_config['deploy_sftp_port'] ?? '';
$deploySftpUser = $qs_config['deploy_sftp_user'] ?? '';
$deploySftpRoot = $qs_config['deploy_sftp_root'] ?? '';
$deploySftpPassSet = !empty($qs_config['deploy_sftp_pass']);
$deploySftpKeySet  = !empty($qs_config['deploy_sftp_key']);

$githubEnabled   = ($qs_adv_config['github'] ?? 'close') === 'open';
$githubOwner     = $qs_config['github_owner'] ?? '';
$githubRepo      = $qs_config['github_repo'] ?? '';
$githubBranch    = $qs_config['github_branch'] ?? '';
$githubSyncDir   = $qs_config['github_sync_dir'] ?? '';
$githubCommitMsg = $qs_config['github_commit_msg'] ?? '';
$githubTokenSet  = !empty($qs_config['github_token']);

?>
<style>
/* 静态站同步页：积木式卡片，每块一个方框 */
.deploy-card{clear:both;display:flow-root;border:1px solid #dcdfe6;border-radius:8px;background:#fff;padding:14px 20px 16px;margin:0 0 18px;box-shadow:0 1px 2px rgba(0,0,0,.05);}
.deploy-card > h4{margin:0 0 4px;padding:0 0 10px;border-bottom:1px solid #eef1f5;font-size:16px;font-weight:600;}
.deploy-card .small_form{padding:0;}
.deploy-card .field{display:flex;align-items:flex-start;margin:14px 0;padding:0;}
.deploy-card .field > .clear{display:none;}
.deploy-card .label{float:none;flex:0 0 220px;width:auto;padding:4px 14px 0 0;margin:0;box-sizing:border-box;}
.deploy-card .price{float:none;flex:0 0 400px;width:400px;margin:0;box-sizing:border-box;}
.deploy-card .info{float:none;flex:1 1 0;min-width:0;padding:8px 0 0;font-size:15px;line-height:1.5;}
.deploy-btn-row{clear:both;display:flex;flex-wrap:wrap;gap:10px;margin:6px 0 4px;padding:0 0 0 234px;}
.deploy-btn-row a.button{flex:0 0 auto;white-space:nowrap;display:inline-block;padding:9px 18px;font-size:15px;line-height:22px;margin:0;}
@media (max-width:940px){.deploy-card .field{display:block;}.deploy-card .label{flex:none;width:auto;}.deploy-card .price{flex:none;width:auto;}.deploy-card .info{padding-left:0;}.deploy-btn-row{padding-left:0;}}
</style>

<div class="info" style="margin:0 0 12px;width:auto;float:none;"><?= L('Deploy_Page_Tip'); ?></div>

<!-- ================= 共用：静态源目录 ================= -->
<div class="deploy-card">
<h4><?= L('Deploy_Src_Dir'); ?></h4>
<div class="small_form small_form2">
<div class="field">
<div class="label"><?= L('Deploy_Src_Dir'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_src" value="<?= htmlspecialchars($deploySrc, ENT_QUOTES) ?>" />
</div>
<div class="info"><?= L('Deploy_Src_Dir_Tip'); ?></div>
</div>
</div>
</div>

<!-- ================= GitHub Pages ================= -->
<div class="deploy-card">
<h4>GitHub Pages</h4>
<?php if (!$githubEnabled): ?>
<div class="small_form small_form2">
<div class="field">
<div class="label">&nbsp;</div>
<div class="price"><span style="color:#999;"><?= L('GitHub_Pages_Rsync_Not_Enabled'); ?></span></div>
<div class="info">&nbsp;</div>
</div>
</div>
<?php else: ?>
<div class="small_form small_form2">
<div class="clear"></div>

<div class="field">
<div class="label"><?= L('Deploy_Run_Now'); ?></div>
<div class="info"><?= L('Deploy_Run_Now_Tip'); ?></div>
<div class="clear"></div>
</div>
<div class="deploy-btn-row">
<a class="button" href="github_sync.php" target="_blank">Sync to GitHub Pages</a>
<a class="button" href="github_cron.php" target="_blank">crontab to GitHub Pages</a>
<a class="button" href="githubdel.php" target="_blank">DEL to GitHub Pages</a>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('github_token'); ?></div>
<div class="price">
<input class="input" type="text" name="github_token" autocomplete="off" placeholder="<?= $githubTokenSet ? L('Deploy_Secret_Set') : L('GitHub_Token_Placeholder'); ?>" />
</div>
<div class="info"><?= L('github_token_tip'); ?><?= L('GitHub_Token_Gen_Url_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('github_owner'); ?></div>
<div class="price">
<input class="input" type="text" name="github_owner" value="<?= htmlspecialchars($githubOwner, ENT_QUOTES) ?>" placeholder="<?= L('GitHub_Owner_Placeholder'); ?>" />
</div>
<div class="info">&nbsp;</div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('github_repo'); ?></div>
<div class="price">
<input class="input" type="text" name="github_repo" value="<?= htmlspecialchars($githubRepo, ENT_QUOTES) ?>" placeholder="<?= L('GitHub_Repo_Placeholder'); ?>" />
</div>
<div class="info">&nbsp;</div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('github_branch'); ?></div>
<div class="price">
<input class="input" type="text" name="github_branch" value="<?= htmlspecialchars($githubBranch !== '' ? $githubBranch : 'master', ENT_QUOTES) ?>" placeholder="<?= L('GitHub_Default_Branch_Placeholder'); ?>" />
</div>
<div class="info"><?= L('github_branch_tip'); ?><?= L('GitHub_Pages_Default_Branch_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('sync_directory'); ?></div>
<div class="price">
<input class="input" type="text" name="github_sync_dir" value="<?= htmlspecialchars($githubSyncDir, ENT_QUOTES) ?>" placeholder="<?= L('Sync_Dir_Placeholder'); ?>" />
</div>
<div class="info"><?= L('sync_directory_tip'); ?><?= L('Sync_Dir_Auto_Reuse_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('commit_message'); ?></div>
<div class="price">
<input class="input" type="text" name="github_commit_msg" value="<?= htmlspecialchars($githubCommitMsg, ENT_QUOTES) ?>" placeholder="<?= L('Commit_Msg_Placeholder'); ?>" />
</div>
<div class="info">&nbsp;</div>
</div>
</div>
<?php endif; ?>
</div>

<!-- ================= Cloudflare Pages ================= -->
<div class="deploy-card">
<h4><?= L('Deploy_CF_Title'); ?></h4>
<div class="small_form small_form2">
<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_CF_On'); ?></div>
<div class="price">
<select name="deploy_cf_on">
<option value="on" <?= $deployCfOn ? 'selected' : '' ?>><?= L('Enable'); ?></option>
<option value="off" <?= !$deployCfOn ? 'selected' : '' ?>><?= L('Disable'); ?></option>
</select>
</div>
<div class="info"><?= L('Deploy_CF_On_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_CF_Account'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_cf_account" value="<?= htmlspecialchars($deployCfAccount, ENT_QUOTES) ?>" placeholder="32位账户 ID" />
</div>
<div class="info"><?= L('Deploy_CF_Account_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_CF_Project'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_cf_project" value="<?= htmlspecialchars($deployCfProject, ENT_QUOTES) ?>" placeholder="my-site" />
</div>
<div class="info"><?= L('Deploy_CF_Project_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_CF_Branch'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_cf_branch" value="<?= htmlspecialchars($deployCfBranch, ENT_QUOTES) ?>" placeholder="main" />
</div>
<div class="info">&nbsp;</div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_CF_Token'); ?></div>
<div class="price">
<input class="input" type="password" name="deploy_cf_token" autocomplete="new-password" placeholder="<?= $deployCfTokenSet ? L('Deploy_Secret_Set') : '' ?>" />
</div>
<div class="info"><?= L('Deploy_CF_Token_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_Commit_Msg'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_cf_msg" value="<?= htmlspecialchars($deployCfMsg, ENT_QUOTES) ?>" placeholder="Auto deploy from QScms SSG" />
</div>
<div class="info">&nbsp;</div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_Run_Now'); ?></div>
<div class="info"><?= L('Deploy_Run_Now_Tip'); ?></div>
<div class="clear"></div>
</div>
<div class="deploy-btn-row">
<a class="button" href="deploy_sync.php?target=cf" target="_blank"><?= L('Deploy_CF_Sync_Btn'); ?></a>
</div>
</div>
</div>

<!-- ================= FTP / FTPS ================= -->
<div class="deploy-card">
<h4><?= L('Deploy_FTP_Title'); ?></h4>
<div class="small_form small_form2">
<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_FTP_On'); ?></div>
<div class="price">
<select name="deploy_ftp_on">
<option value="on" <?= $deployFtpOn ? 'selected' : '' ?>><?= L('Enable'); ?></option>
<option value="off" <?= !$deployFtpOn ? 'selected' : '' ?>><?= L('Disable'); ?></option>
</select>
</div>
<div class="info"><?= L('Deploy_FTP_On_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_FTP_Host'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_ftp_host" style="width:170px" value="<?= htmlspecialchars($deployFtpHost, ENT_QUOTES) ?>" placeholder="ftp.example.com" />
<?= L('Deploy_FTP_Port'); ?>
<input class="input" type="text" name="deploy_ftp_port" style="width:60px" value="<?= htmlspecialchars($deployFtpPort, ENT_QUOTES) ?>" placeholder="21" />
</div>
<div class="info">&nbsp;</div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_FTP_User'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_ftp_user" value="<?= htmlspecialchars($deployFtpUser, ENT_QUOTES) ?>" />
</div>
<div class="info">&nbsp;</div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_FTP_Pass'); ?></div>
<div class="price">
<input class="input" type="password" name="deploy_ftp_pass" autocomplete="new-password" placeholder="<?= $deployFtpPassSet ? L('Deploy_Secret_Set') : '' ?>" />
</div>
<div class="info"><?= L('Deploy_Secret_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_FTP_Root'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_ftp_root" value="<?= htmlspecialchars($deployFtpRoot, ENT_QUOTES) ?>" placeholder="/public_html" />
</div>
<div class="info"><?= L('Deploy_FTP_Root_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_FTP_SSL'); ?></div>
<div class="price">
<select name="deploy_ftp_ssl">
<option value="none" <?= $deployFtpSsl === 'none' ? 'selected' : '' ?>><?= L('Deploy_FTP_None'); ?></option>
<option value="ftps" <?= $deployFtpSsl === 'ftps' ? 'selected' : '' ?>><?= L('Deploy_FTP_FTPS'); ?></option>
</select>
<?= L('Deploy_FTP_Pasv'); ?>
<select name="deploy_ftp_pasv">
<option value="on" <?= $deployFtpPasv ? 'selected' : '' ?>><?= L('Enable'); ?></option>
<option value="off" <?= !$deployFtpPasv ? 'selected' : '' ?>><?= L('Disable'); ?></option>
</select>
</div>
<div class="info">&nbsp;</div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_Run_Now'); ?></div>
<div class="info"><?= L('Deploy_Run_Now_Tip'); ?></div>
<div class="clear"></div>
</div>
<div class="deploy-btn-row">
<a class="button" href="deploy_sync.php?target=ftp" target="_blank"><?= L('Deploy_FTP_Sync_Btn'); ?></a>
</div>
</div>
</div>

<!-- ================= SFTP ================= -->
<div class="deploy-card">
<h4><?= L('Deploy_SFTP_Title'); ?></h4>
<div class="small_form small_form2">
<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_SFTP_On'); ?></div>
<div class="price">
<select name="deploy_sftp_on">
<option value="on" <?= $deploySftpOn ? 'selected' : '' ?>><?= L('Enable'); ?></option>
<option value="off" <?= !$deploySftpOn ? 'selected' : '' ?>><?= L('Disable'); ?></option>
</select>
</div>
<div class="info"><?= L('Deploy_SFTP_On_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_SFTP_Host'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_sftp_host" style="width:170px" value="<?= htmlspecialchars($deploySftpHost, ENT_QUOTES) ?>" placeholder="sftp.example.com" />
<?= L('Deploy_FTP_Port'); ?>
<input class="input" type="text" name="deploy_sftp_port" style="width:60px" value="<?= htmlspecialchars($deploySftpPort, ENT_QUOTES) ?>" placeholder="22" />
</div>
<div class="info">&nbsp;</div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_FTP_User'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_sftp_user" value="<?= htmlspecialchars($deploySftpUser, ENT_QUOTES) ?>" />
</div>
<div class="info">&nbsp;</div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_FTP_Pass'); ?></div>
<div class="price">
<input class="input" type="password" name="deploy_sftp_pass" autocomplete="new-password" placeholder="<?= $deploySftpPassSet ? L('Deploy_Secret_Set') : '' ?>" />
</div>
<div class="info"><?= L('Deploy_SFTP_Pass_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_SFTP_Key'); ?></div>
<div class="price">
<textarea class="input" name="deploy_sftp_key" rows="4" style="width:100%;font-family:Consolas,monospace;font-size:13px;" placeholder="<?= $deploySftpKeySet ? L('Deploy_Secret_Set') : '-----BEGIN OPENSSH PRIVATE KEY-----' ?>"></textarea>
</div>
<div class="info"><?= L('Deploy_SFTP_Key_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_SFTP_Keypass'); ?></div>
<div class="price">
<input class="input" type="password" name="deploy_sftp_keypass" autocomplete="new-password" placeholder="<?= !empty($qs_config['deploy_sftp_keypass']) ? L('Deploy_Secret_Set') : '' ?>" />
</div>
<div class="info"><?= L('Deploy_SFTP_Keypass_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_FTP_Root'); ?></div>
<div class="price">
<input class="input" type="text" name="deploy_sftp_root" value="<?= htmlspecialchars($deploySftpRoot, ENT_QUOTES) ?>" placeholder="/wwwroot" />
</div>
<div class="info"><?= L('Deploy_SFTP_Root_Tip'); ?></div>
</div>

<div class="clear"></div>
<div class="field">
<div class="label"><?= L('Deploy_Run_Now'); ?></div>
<div class="info"><?= L('Deploy_Run_Now_Tip'); ?></div>
<div class="clear"></div>
</div>
<div class="deploy-btn-row">
<a class="button" href="deploy_sync.php?target=sftp" target="_blank"><?= L('Deploy_SFTP_Sync_Btn'); ?></a>
</div>
</div>
</div>
