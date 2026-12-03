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
 * @File         image_opt.php
 * @Description  上传/粘贴图片的压缩与转码：超过目标体积的栅格图重采样并重新编码，PNG 大图自动转 JPG（带透明转 WEBP）。
 */

/**
 * 读后台设置，缺省：开启压缩、目标 150KB、最大宽度 1920、自动格式
 */
function qs_image_opt_config(): array
{
    global $qs_config;
    $fmt = strtolower(trim((string)($qs_config['img_format'] ?? 'auto')));
    if (!in_array($fmt, ['auto', 'jpg', 'webp', 'keep'], true)) {
        $fmt = 'auto';
    }
    return [
        'on'        => (string)($qs_config['img_compress'] ?? 'on') !== 'off',
        'max_kb'    => max(20, (int)($qs_config['img_max_kb'] ?? 150)),
        'max_width' => max(200, (int)($qs_config['img_max_width'] ?? 1920)),
        'format'    => $fmt,
    ];
}

/** 动图（APNG / 动态 WEBP / GIF）不做转码，避免丢帧 */
function qs_image_is_animated(string $path): bool
{
    $head = @file_get_contents($path, false, null, 0, 4096);
    if ($head === false) return false;
    return strpos($head, 'acTL') !== false || strpos($head, 'ANIM') !== false;
}

/** 是否带透明通道（抽样检测，避免整图遍历） */
function qs_image_has_alpha($im): bool
{
    if (imageistruecolor($im)) {
        $w = imagesx($im);
        $h = imagesy($im);
        $sx = max(1, (int)($w / 40));
        $sy = max(1, (int)($h / 40));
        for ($x = 0; $x < $w; $x += $sx) {
            for ($y = 0; $y < $h; $y += $sy) {
                $c = imagecolorat($im, $x, $y);
                if ((($c >> 24) & 0x7F) > 0) return true;
            }
        }
        return false;
    }
    // 调色板图片：看是否有透明色
    return imagecolortransparent($im) >= 0;
}

/**
 * 压缩一张已落盘的图片（原地替换或改扩展名）
 *
 * @return array{ok:bool,changed:bool,path:string,ext:string,before:int,after:int,note:string}
 */
function qs_image_optimize(string $absPath, ?array $opt = null, ?string $extHint = null): array
{
    $ext0 = strtolower((string)pathinfo($absPath, PATHINFO_EXTENSION));
    if ($extHint !== null && !isset([
        'jpg' => 1, 'jpeg' => 1, 'png' => 1, 'webp' => 1, 'bmp' => 1, 'avif' => 1, 'gif' => 1,
    ][strtolower($extHint)])) {
        $extHint = null; // 非图片后缀不当作图片处理
    }
    $res = [
        'ok' => false, 'changed' => false, 'path' => $absPath,
        'ext' => $extHint !== null ? strtolower($extHint) : $ext0,
        'before' => is_file($absPath) ? (int)filesize($absPath) : 0, 'after' => 0, 'note' => '',
    ];

    if (!is_file($absPath)) { $res['note'] = 'missing'; return $res; }
    if ($opt === null) { $opt = qs_image_opt_config(); }
    if (!$opt['on']) { $res['note'] = 'off'; return $res; }

    $ext = $res['ext'];
    if ($ext === 'gif') { $res['note'] = 'gif-skip'; return $res; }
    $readers = [
        'jpg'  => 'imagecreatefromjpeg',
        'jpeg' => 'imagecreatefromjpeg',
        'png'  => 'imagecreatefrompng',
        'webp' => 'imagecreatefromwebp',
        'bmp'  => 'imagecreatefrombmp',
        'avif' => 'imagecreatefromavif',
    ];
    if (!isset($readers[$ext]) || !function_exists($readers[$ext])) { $res['note'] = 'unsupported'; return $res; }
    if (($ext === 'png' || $ext === 'webp') && qs_image_is_animated($absPath)) { $res['note'] = 'animated'; return $res; }

    $targetBytes = $opt['max_kb'] * 1024;
    $before = $res['before'];
    if ($before <= $targetBytes) { $res['ok'] = true; $res['after'] = $before; $res['note'] = 'small-enough'; return $res; }

    $im = @$readers[$ext]($absPath);
    if (!$im) { $res['note'] = 'decode-failed'; return $res; }

    $w = imagesx($im);
    $h = imagesy($im);

    // 超宽先等比缩小
    if ($w > $opt['max_width']) {
        $nw = $opt['max_width'];
        $nh = max(1, (int)round($h * $nw / $w));
        $im2 = imagecreatetruecolor($nw, $nh);
        imagealphablending($im2, false);
        imagesavealpha($im2, true);
        imagecopyresampled($im2, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($im);
        $im = $im2;
        $w = $nw;
        $h = $nh;
    }

    $alpha = ($ext === 'png' || $ext === 'webp' || $ext === 'avif') && qs_image_has_alpha($im);

    switch ($opt['format']) {
        case 'jpg':
            $outExt = 'jpg';
            break;
        case 'webp':
            $outExt = function_exists('imagewebp') ? 'webp' : ($alpha ? 'png' : 'jpg');
            break;
        case 'keep':
            $outExt = $ext === 'jpeg' ? 'jpg' : $ext;
            break;
        default: // auto
            $outExt = $alpha ? (function_exists('imagewebp') ? 'webp' : 'png') : 'jpg';
            break;
    }

    $dir = dirname($absPath);
    $tmp = $dir . '/.opt_' . uniqid('', true) . '.' . $outExt;

    $quality = 88;
    $round = 0;
    $ok = false;
    while ($round < 24) {
        $round++;
        $ok = qs_image_write($im, $tmp, $outExt, $quality);
        if (!$ok) break;
        clearstatcache(true, $tmp);
        $size = (int)@filesize($tmp);
        if ($size > 0 && $size <= $targetBytes) break;
        if ($quality > 40) { $quality -= 6; continue; }
        // 质量到底还超标→再缩小一档
        $nw = (int)round($w * 0.85);
        if ($nw < 400) break;
        $nh = max(1, (int)round($h * $nw / $w));
        $im2 = imagecreatetruecolor($nw, $nh);
        imagealphablending($im2, false);
        imagesavealpha($im2, true);
        imagecopyresampled($im2, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($im);
        $im = $im2;
        $w = $nw;
        $h = $nh;
        $quality = 70;
    }
    imagedestroy($im);

    if (!$ok || !is_file($tmp)) { @unlink($tmp); $res['note'] = 'encode-failed'; return $res; }
    clearstatcache(true, $tmp);
    $after = (int)@filesize($tmp);

    if ($after <= 0 || $after >= $before * 0.95) {
        @unlink($tmp);
        $res['ok'] = true;
        $res['after'] = $before;
        $res['note'] = 'not-better';
        return $res;
    }

    // 落位：扩展名变了就改名，同名直接覆盖
    $newPath = $absPath;
    $physExt = strtolower((string)pathinfo($absPath, PATHINFO_EXTENSION));
    if ($outExt !== $physExt || $physExt === 'tmp') {
        $base = pathinfo($absPath, PATHINFO_FILENAME);
        $newPath = $dir . '/' . $base . '.' . $outExt;
        $i = 1;
        while (is_file($newPath)) {
            $newPath = $dir . '/' . $base . '_' . $i . '.' . $outExt;
            $i++;
        }
        if (!@rename($tmp, $newPath)) { @unlink($tmp); $res['note'] = 'rename-failed'; return $res; }
        @unlink($absPath);
    } else {
        if (!@rename($tmp, $newPath)) { @unlink($tmp); $res['note'] = 'rename-failed'; return $res; }
    }
    @chmod($newPath, 0644);

    $res['ok'] = true;
    $res['changed'] = true;
    $res['path'] = $newPath;
    $res['ext'] = $outExt;
    $res['after'] = (int)@filesize($newPath);
    $res['note'] = 'compressed';
    return $res;
}

/** 按格式写盘 */
function qs_image_write($im, string $path, string $ext, int $quality): bool
{
    if ($ext === 'jpg') {
        $flat = imagecreatetruecolor(imagesx($im), imagesy($im));
        $white = imagecolorallocate($flat, 255, 255, 255);
        imagefilledrectangle($flat, 0, 0, imagesx($im), imagesy($im), $white);
        imagecopy($flat, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
        $ok = imagejpeg($flat, $path, max(30, min(95, $quality)));
        imagedestroy($flat);
        return (bool)$ok;
    }
    if ($ext === 'webp') {
        if (!function_exists('imagewebp')) return false;
        imagealphablending($im, false);
        imagesavealpha($im, true);
        return (bool)imagewebp($im, $path, max(30, min(95, $quality)));
    }
    if ($ext === 'png') {
        imagealphablending($im, false);
        imagesavealpha($im, true);
        return (bool)imagepng($im, $path, 9);
    }
    if ($ext === 'avif') {
        return function_exists('imageavif') ? (bool)imageavif($im, $path, max(20, min(90, $quality))) : false;
    }
    return false;
}
