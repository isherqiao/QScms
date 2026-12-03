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
 * @File         setimageup.php
 * @CreatedTime  05/11/26 21:16:59
 * @LastEditTime 05/11/26 21:16:59
 * @Description  Settings image upload handler: stores the site logo and the default post image.
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

$upMsgs = [];
require_once __DIR__ . '/image_opt.php';   //图片压缩/转码
$upErr = false;
$baseAllowedImgTypes = ["jpg", "png", "apng", "jpeg", "gif", "webp", "ico", "avif", "svg"];
// 标志位（LOGO）白名单不含 SVG：getimagesize() 无法校验 SVG，标志只是普通 <img> 展示位
$logoAllowedImgTypes = ["jpg", "png", "apng", "jpeg", "gif", "webp", "ico", "avif"];

//文章默认图片
if (($_FILES['image']['size'] ?? 0) > 0)
{
    $targetDir = "../upload/images/";
    $srcPath = $_FILES["image"]["tmp_name"];
    $srcBytes = (int)$_FILES["image"]["size"];
    if (function_exists('qs_image_optimize')) {
        $optRes = qs_image_optimize($srcPath, null, strtolower(pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION)));
        if (!empty($optRes['changed'])) {
            $srcPath = $optRes['path'];
            $srcBytes = (int)$optRes['after'];
            $_FILES["image"]["name"] = pathinfo($_FILES["image"]["name"], PATHINFO_FILENAME) . '.' . $optRes['ext'];
        }
    }
    $oriName = basename($_FILES["image"]["name"]);
    $imageFileType = strtolower(pathinfo($oriName, PATHINFO_EXTENSION));
    $baseName = pathinfo($oriName, PATHINFO_FILENAME);
    $idx = 0;
    do {
        if($idx === 0){
            $tryFilename = $oriName;
        }else{
            $tryFilename = "{$baseName}_{$idx}.{$imageFileType}";
        }
        $targetFile = $targetDir . $tryFilename;
        $idx++;
    } while (file_exists($targetFile));

    $uploadOk = 1;
    if (isset($_POST["save"])) {
        $check = getimagesize($_FILES["image"]["tmp_name"]);
        if ($check === false) {
            $uploadOk = 0;
            $upMsgs[] = L('Image_Not_Valid_File');
            $upErr = true;
        }
    }
    if ($srcBytes > 1024000) {
        $uploadOk = 0;
        $upMsgs[] = L('Image_Exceeds_1MB');
        $upErr = true;
    }
    if (!in_array(strtolower($imageFileType), $baseAllowedImgTypes)) {
        $uploadOk = 0;
        $upMsgs[] = L('Image_Unsupported_Format');
        $upErr = true;
    }
    if ($uploadOk != 0) {
        if (@move_uploaded_file($srcPath, $targetFile)) {
            $qs_config['defaultpostimage'] = "upload/images/".$tryFilename;
            $upMsgs[] = sprintf(L('Image_Uploaded_Successfully'), $tryFilename);
        }else{
            $upMsgs[] = L('Image_Write_Server_Failed');
            $upErr = true;
        }
    }
}

//网站Logo图片
if (($_FILES['logo']['size'] ?? 0) > 0)
{
    $targetDir = "../upload/images/";
    $srcPath = $_FILES["logo"]["tmp_name"];
    $srcBytes = (int)$_FILES["logo"]["size"];
    if (function_exists('qs_image_optimize')) {
        $optRes = qs_image_optimize($srcPath, null, strtolower(pathinfo($_FILES["logo"]["name"], PATHINFO_EXTENSION)));
        if (!empty($optRes['changed'])) {
            $srcPath = $optRes['path'];
            $srcBytes = (int)$optRes['after'];
            $_FILES["logo"]["name"] = pathinfo($_FILES["logo"]["name"], PATHINFO_FILENAME) . '.' . $optRes['ext'];
        }
    }
    $oriName = basename($_FILES["logo"]["name"]);
    $imageFileType = strtolower(pathinfo($oriName, PATHINFO_EXTENSION));
    $baseName = pathinfo($oriName, PATHINFO_FILENAME);
    $idx = 0;
    do {
        if($idx === 0){
            $tryFilename = $oriName;
        }else{
            $tryFilename = "{$baseName}_{$idx}.{$imageFileType}";
        }
        $targetFile = $targetDir . $tryFilename;
        $idx++;
    } while (file_exists($targetFile));

    $uploadOk = 1;
    if (isset($_POST["save"])) {
        $check = getimagesize($_FILES["logo"]["tmp_name"]);
        if ($check === false) {
            $uploadOk = 0;
            $upMsgs[] = L('Logo_Not_Valid_File');
            $upErr = true;
        }
    }
    if ($srcBytes > 1024000) {
        $uploadOk = 0;
        $upMsgs[] = L('Logo_Exceeds_1MB');
        $upErr = true;
    }
    if (!in_array(strtolower($imageFileType), $logoAllowedImgTypes)) {
        $uploadOk = 0;
        $upMsgs[] = L('Logo_Unsupported_Format');
        $upErr = true;
    }
    if ($uploadOk != 0) {
        if (@move_uploaded_file($srcPath, $targetFile)) {
            $qs_config['sitelogo'] = "upload/images/".$tryFilename;
            $upMsgs[] = sprintf(L('Logo_Uploaded_Successfully'), $tryFilename);
        }else{
            $upMsgs[] = L('Logo_Write_Server_Failed');
            $upErr = true;
        }
    }
}

//网站icon图片
//网站icon图片
if (($_FILES['ico']['size'] ?? 0) > 0)
{
    $targetDir = "../upload/images/";
    $oriName = basename($_FILES["ico"]["name"]);
    $imageFileType = strtolower(pathinfo($oriName, PATHINFO_EXTENSION));
    $baseName = pathinfo($oriName, PATHINFO_FILENAME);
    $idx = 0;
    do {
        if($idx === 0){
            $tryFilename = $oriName;
        }else{
            $tryFilename = "{$baseName}_{$idx}.{$imageFileType}";
        }
        $targetFile = $targetDir . $tryFilename;
        $idx++;
    } while (file_exists($targetFile));
    $uploadOk = 1;
    if (isset($_POST["save"])) {
        if($imageFileType !== 'svg'){
            $check = getimagesize($_FILES["ico"]["tmp_name"]);
            if ($check === false) {
                $uploadOk = 0;
                $upMsgs[] = L('Ico_Not_Valid_File');
                $upErr = true;
            }
        }
    }
    if ($_FILES["ico"]["size"] > 1024000) {
        $uploadOk = 0;
        $upMsgs[] = L('Ico_Exceeds_1MB');
        $upErr = true;
    }
    if (!in_array(strtolower($imageFileType), $baseAllowedImgTypes)) {
        $uploadOk = 0;
        $upMsgs[] = L('Ico_Unsupported_Format');
        $upErr = true;
    }
    if ($uploadOk != 0) {
        if (@move_uploaded_file($_FILES["ico"]["tmp_name"], $targetFile)) {
            $qs_config['ico'] = "upload/images/".$tryFilename;
            $upMsgs[] = sprintf(L('Ico_Uploaded_Successfully'), $tryFilename);

            // 上传的是 SVG 且服务器有 Imagick、且开启了自动生成：导出 32×32 PNG 作兼容图标
            $autoGen = ($_POST['ico_autogen'] ?? ($qs_config['ico_autogen'] ?? 'on')) !== 'off';
            if ($imageFileType === 'svg' && $autoGen && class_exists('Imagick')) {
                $bakBase = pathinfo($tryFilename, PATHINFO_FILENAME) . '_32';
                $bakIdx = 0;
                do {
                    $bakFilename = ($bakIdx === 0 ? $bakBase : "{$bakBase}_{$bakIdx}") . '.png';
                    $bakFile = $targetDir . $bakFilename;
                    $bakIdx++;
                } while (file_exists($bakFile));

                $pngOk = false;
                try {
                    $im = new Imagick($targetFile);
                    if (method_exists($im, 'setIteratorIndex')) {
                        @$im->setIteratorIndex(0);
                    }
                    $im->setBackgroundColor('transparent');
                    $im->setImageBackgroundColor('transparent');
                    $im->resizeImage(32, 32, Imagick::FILTER_LANCZOS, 1);
                    $im->setImageFormat('png32');
                    $im->writeImage($bakFile);
                    $im->clear();
                    $im->destroy();
                    $pngOk = is_file($bakFile);
                } catch (Throwable $e) {
                    $pngOk = false;
                }

                if ($pngOk) {
                    $qs_config['ico_bak'] = "upload/images/" . $bakFilename;
                    $upMsgs[] = sprintf(L('Favicon_Auto_Png_Created'), $bakFilename);
                } else {
                    $upMsgs[] = L('Favicon_Auto_Png_Failed');
                }
            }
        }else{
            $upMsgs[] = L('Ico_Write_Server_Failed');
            $upErr = true;
        }
    }
}

//网站 icon 兼容图标（只收引擎认的位图：PNG / ICO / GIF；不接受 SVG / JPG / WEBP / APNG）
if (($_FILES['ico_bak']['size'] ?? 0) > 0)
{
    $targetDir = "../upload/images/";
    $oriName = basename($_FILES["ico_bak"]["name"]);
    $imageFileType = strtolower(pathinfo($oriName, PATHINFO_EXTENSION));
    $baseName = pathinfo($oriName, PATHINFO_FILENAME);
    $bakAllowed = ["png", "ico", "gif"];
    $idx = 0;
    do {
        if($idx === 0){
            $tryFilename = $oriName;
        }else{
            $tryFilename = "{$baseName}_{$idx}.{$imageFileType}";
        }
        $targetFile = $targetDir . $tryFilename;
        $idx++;
    } while (file_exists($targetFile));

    $uploadOk = 1;
    if (isset($_POST["save"])) {
        $check = getimagesize($_FILES["ico_bak"]["tmp_name"]);
        if ($check === false) {
            $uploadOk = 0;
            $upMsgs[] = L('Ico_Not_Valid_File');
            $upErr = true;
        }
    }
    if ($_FILES["ico_bak"]["size"] > 1024000) {
        $uploadOk = 0;
        $upMsgs[] = L('Ico_Exceeds_1MB');
        $upErr = true;
    }
    if (!in_array(strtolower($imageFileType), $bakAllowed)) {
        $uploadOk = 0;
        $upMsgs[] = L('Favicon_Bak_Only_Bitmap');
        $upErr = true;
    }
    if ($uploadOk != 0) {
        if (@move_uploaded_file($_FILES["ico_bak"]["tmp_name"], $targetFile)) {
            $qs_config['ico_bak'] = "upload/images/".$tryFilename;
            $upMsgs[] = sprintf(L('Ico_Uploaded_Successfully'), $tryFilename);
        }else{
            $upMsgs[] = L('Ico_Write_Server_Failed');
            $upErr = true;
        }
    }
}

//收款码图片 - 支付宝
if (($_FILES['payment_alipay_qr']['size'] ?? 0) > 0)
{
    $targetDir = "../upload/images/";
    $oriName = basename($_FILES["payment_alipay_qr"]["name"]);
    $imageFileType = strtolower(pathinfo($oriName, PATHINFO_EXTENSION));
    $baseName = "alipay_qr";
    $idx = 0;
    do {
        if($idx === 0){
            $tryFilename = "{$baseName}.{$imageFileType}";
        }else{
            $tryFilename = "{$baseName}_{$idx}.{$imageFileType}";
        }
        $targetFile = $targetDir . $tryFilename;
        $idx++;
    } while (file_exists($targetFile));

    $uploadOk = 1;
    if (isset($_POST["save"])) {
        $check = getimagesize($_FILES["payment_alipay_qr"]["tmp_name"]);
        if ($check === false) {
            $uploadOk = 0;
            $upMsgs[] = L('Image_Not_Valid_File');
            $upErr = true;
        }
    }
    if ($_FILES["payment_alipay_qr"]["size"] > 2097152) {
        $uploadOk = 0;
        $upMsgs[] = L('Image_Exceeds_1MB');
        $upErr = true;
    }
    if (!in_array(strtolower($imageFileType), $baseAllowedImgTypes)) {
        $uploadOk = 0;
        $upMsgs[] = L('Image_Unsupported_Format');
        $upErr = true;
    }
    if ($uploadOk != 0) {
        if (@move_uploaded_file($_FILES["payment_alipay_qr"]["tmp_name"], $targetFile)) {
            $qs_config['payment_alipay_qr'] = "upload/images/".$tryFilename;
            $upMsgs[] = L('Payment_Alipay_QR_Uploaded');
        }else{
            $upMsgs[] = L('Image_Write_Server_Failed');
            $upErr = true;
        }
    }
}

//收款码图片 - 微信
if (($_FILES['payment_wechat_qr']['size'] ?? 0) > 0)
{
    $targetDir = "../upload/images/";
    $oriName = basename($_FILES["payment_wechat_qr"]["name"]);
    $imageFileType = strtolower(pathinfo($oriName, PATHINFO_EXTENSION));
    $baseName = "wechat_qr";
    $idx = 0;
    do {
        if($idx === 0){
            $tryFilename = "{$baseName}.{$imageFileType}";
        }else{
            $tryFilename = "{$baseName}_{$idx}.{$imageFileType}";
        }
        $targetFile = $targetDir . $tryFilename;
        $idx++;
    } while (file_exists($targetFile));

    $uploadOk = 1;
    if (isset($_POST["save"])) {
        $check = getimagesize($_FILES["payment_wechat_qr"]["tmp_name"]);
        if ($check === false) {
            $uploadOk = 0;
            $upMsgs[] = L('Image_Not_Valid_File');
            $upErr = true;
        }
    }
    if ($_FILES["payment_wechat_qr"]["size"] > 2097152) {
        $uploadOk = 0;
        $upMsgs[] = L('Image_Exceeds_1MB');
        $upErr = true;
    }
    if (!in_array(strtolower($imageFileType), $baseAllowedImgTypes)) {
        $uploadOk = 0;
        $upMsgs[] = L('Image_Unsupported_Format');
        $upErr = true;
    }
    if ($uploadOk != 0) {
        if (@move_uploaded_file($_FILES["payment_wechat_qr"]["tmp_name"], $targetFile)) {
            $qs_config['payment_wechat_qr'] = "upload/images/".$tryFilename;
            $upMsgs[] = L('Payment_WeChat_QR_Uploaded');
        }else{
            $upMsgs[] = L('Image_Write_Server_Failed');
            $upErr = true;
        }
    }
}
?>
