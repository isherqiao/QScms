<?php
/*
 * QScms (Qsiscms) - SMTP 配置示例
 *
 * 用法：复制本文件为同目录下的 smtp_config.php，再按真实账号填写。
 * smtp_config.php 含邮箱用户名与授权码，已写入 .gitignore：不入版本库、不进发行包、不上传服务器源码目录。
 * 后台「邮件设置」保存时会自动生成该文件，通常无需手工复制。
 */

$smtp_accounts = array(
    'gmail' => array(
        'host' => 'smtp.gmail.com',
        'port' => 587,
        'user' => 'your_account@gmail.com',
        'pass' => 'YOUR_APP_PASSWORD',
        'mail_default' => true,
    ),
    'zoho' => array(
        'host' => 'smtp.zoho.com',
        'port' => 587,
        'user' => 'your_account@yourdomain.com',
        'pass' => 'YOUR_APP_PASSWORD',
    ),
);