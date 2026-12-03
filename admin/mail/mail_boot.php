<?php
/*
 * QScms (Qsiscms) - Multi-language Lightweight Content Management System
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * @File         mail_boot.php
 * @Description  SMTP 配置装载器：配置文件统一定位到 control/data/mail/smtp_config.php
 *               （站点私有数据目录，含邮箱账号与授权码，不入版本库、不进发行包、不部署到服务器源码目录）。
 *               老部署若仍把文件放在 admin/mail/smtp_config.php，首次加载会自动迁移到新位置并删除旧文件；
 *               两处都没有时降级为空账号列表，不发致命错误。
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

if (!function_exists('qs_mail_config_path')) {
    function qs_mail_config_path() {
        if (defined('SITE_ROOT') && SITE_ROOT !== '') {
            $root = SITE_ROOT;
        } else {
            // admin/mail/ 往上两级就是站点根目录
            $root = dirname(dirname(__DIR__));
        }
        return rtrim($root, '/\\') . DIRECTORY_SEPARATOR . 'control' . DIRECTORY_SEPARATOR . 'data'
            . DIRECTORY_SEPARATOR . 'mail' . DIRECTORY_SEPARATOR . 'smtp_config.php';
    }
}

if (!function_exists('qs_mail_config_write')) {
    function qs_mail_config_write($content) {
        $file = qs_mail_config_path();
        $dir  = dirname($file);
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $ok = @file_put_contents($file, $content, LOCK_EX);
        if ($ok !== false) { @chmod($file, 0600); }
        return $ok !== false;
    }
}

$qs_mail_smtp_file = qs_mail_config_path();
$qs_mail_smtp_legacy = __DIR__ . '/smtp_config.php';

if (!is_file($qs_mail_smtp_file) && is_file($qs_mail_smtp_legacy)) {
    $qs_mail_dir = dirname($qs_mail_smtp_file);
    if (!is_dir($qs_mail_dir)) { @mkdir($qs_mail_dir, 0755, true); }
    if (@copy($qs_mail_smtp_legacy, $qs_mail_smtp_file)) {
        @chmod($qs_mail_smtp_file, 0600);
        @unlink($qs_mail_smtp_legacy);
    }
}

$smtp_accounts = array();
if (is_file($qs_mail_smtp_file)) {
    require $qs_mail_smtp_file;
}
if (!is_array($smtp_accounts)) {
    $smtp_accounts = array();
}
unset($qs_mail_smtp_file, $qs_mail_smtp_legacy, $qs_mail_dir);