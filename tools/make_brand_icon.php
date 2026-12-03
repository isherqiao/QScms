<?php
/**
 * QScms 品牌图标生成器（纯 PHP + GD，字体渲染 "QS" 字母徽标，无说明文字）
 *
 * 产物：
 *   1. favicon.svg            — 矢量版（QS 字母徽标，绿色 #10b981 → #047857）
 *   2. favicon.ico            — 多尺寸（16/32/48/64/128/256，PNG 内嵌），站点根
 *   3. files/theme/Qsis_cms/image.jpg — Qsis_cms 主题图标（800×800）
 *   4. files/images/brand.svg — 同款矢量图副本
 *
 * 用法： php tools/make_brand_icon.php
 * 路径全部按脚本自身位置探测，不写死绝对路径。
 */

if (PHP_SAPI !== 'cli') { echo 'CLI only'; exit(1); }
if (!extension_loaded('gd')) { fwrite(STDERR, "GD 未启用\n"); exit(1); }

$ROOT = dirname(__DIR__);
$W    = 800;

$G1 = [0x10, 0xb9, 0x81];  // #10b981 主绿
$G2 = [0x04, 0x78, 0x57];  // #047857 深绿

function lerp($a, $b, $t) { return (int) round($a + ($b - $a) * $t); }

/** 圆角矩形内部判定 */
function inRoundRect($x, $y, $x0, $y0, $x1, $y1, $r)
{
    if ($x < $x0 || $x > $x1 || $y < $y0 || $y > $y1) return false;
    $cx = null; $cy = null;
    if ($x < $x0 + $r)      $cx = $x0 + $r;
    elseif ($x > $x1 - $r)  $cx = $x1 - $r;
    if ($y < $y0 + $r)      $cy = $y0 + $r;
    elseif ($y > $y1 - $r)  $cy = $y1 - $r;
    if ($cx === null || $cy === null) return true;
    return (($x - $cx) ** 2 + ($y - $cy) ** 2) <= $r * $r;
}

/** 选一个可用的粗体字库，优先 Segoe UI Black（Q 尾巴直斜，最像字母 Q） */
function pick_font()
{
    $candidates = ['seguibl.ttf', 'ariblk.ttf', 'arialbd.ttf', 'simhei.ttf'];
    foreach ($candidates as $f) {
        $p = 'C:/Windows/Fonts/' . $f;
        if (is_file($p)) return $p;
    }
    return '';
}

/* ---------- 母图：圆角渐变底 ---------- */
$img = imagecreatetruecolor($W, $W);
imagesavealpha($img, true);
imagealphablending($img, false);
imagefilledrectangle($img, 0, 0, $W, $W, imagecolorallocatealpha($img, 0, 0, 0, 127));

$pad = 40; $rad = 150; $S = 3;
for ($y = 0; $y < $W; $y++) {
    for ($x = 0; $x < $W; $x++) {
        $hits = 0; $sr = 0; $sg = 0; $sb = 0;
        for ($sy = 0; $sy < $S; $sy++) {
            for ($sx = 0; $sx < $S; $sx++) {
                $px = $x + ($sx + 0.5) / $S;
                $py = $y + ($sy + 0.5) / $S;
                if (!inRoundRect($px, $py, $pad, $pad, $W - $pad, $W - $pad, $rad)) continue;
                $t = ($px * 0.55 + $py * 0.45) / $W;
                $sr += lerp($G1[0], $G2[0], $t);
                $sg += lerp($G1[1], $G2[1], $t);
                $sb += lerp($G1[2], $G2[2], $t);
                $hits++;
            }
        }
        if ($hits === 0) continue;
        imagesetpixel($img, $x, $y, imagecolorallocatealpha(
            $img, (int) round($sr / $hits), (int) round($sg / $hits), (int) round($sb / $hits),
            (int) round(127 * (1 - $hits / ($S * $S)))
        ));
    }
}

/* ---------- 白色 QS 字母（图形化徽标，不加任何说明文字） ---------- */
imagealphablending($img, true);
$white = imagecolorallocate($img, 255, 255, 255);
$font  = pick_font();
if ($font !== '') {
    // 分字绘制：Q 与 S 各自测量，中间留出字距，整体水平+垂直居中
    $letters = ['Q', 'S'];
    $target  = 540;          // 两字母合计目标宽度
    $gap     = 40;           // 字母间距
    $bq = imagettfbbox(100, 0, $font, 'Q');
    $bs = imagettfbbox(100, 0, $font, 'S');
    $w100 = ($bq[2] - $bq[0]) + ($bs[2] - $bs[0]);
    $size = (int) round(100 * ($target - $gap) / max(1, $w100));

    $boxes = [];
    $total = 0;
    foreach ($letters as $i => $ch) {
        $b = imagettfbbox($size, 0, $font, $ch);
        $boxes[$ch] = ['b' => $b, 'w' => $b[2] - $b[0]];
        $total += $boxes[$ch]['w'] + ($i > 0 ? $gap : 0);
    }
    // 以两字母的实际上边界/下边界做整体垂直居中
    $top = min($boxes['Q']['b'][7], $boxes['S']['b'][7]);
    $bot = max($boxes['Q']['b'][1], $boxes['S']['b'][1]);
    $htot = $bot - $top;
    $x = (int) round(($W - $total) / 2);
    $y = (int) round(($W - $htot) / 2 - $top + 6);
    foreach ($letters as $i => $ch) {
        $d = $boxes[$ch];
        imagettftext($img, $size, 0, $x - $d['b'][0], $y, $white, $font, $ch);
        $x += $d['w'] + $gap;
    }
}

/* ---------- favicon.svg（矢量版，字体徽标） ---------- */
$svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800" width="800" height="800" role="img" aria-label="QScms">
  <defs>
    <linearGradient id="qsGreen" x1="0" y1="0" x2="0.8" y2="1">
      <stop offset="0" stop-color="#10b981"/>
      <stop offset="1" stop-color="#047857"/>
    </linearGradient>
  </defs>
  <rect x="40" y="40" width="720" height="720" rx="150" ry="150" fill="url(#qsGreen)"/>
  <text x="400" y="400" text-anchor="middle" dominant-baseline="central"
        font-family="Arial Black, Arial, Helvetica, sans-serif" font-weight="900"
        font-size="430" letter-spacing="-8" fill="#ffffff">QS</text>
</svg>
SVG;
file_put_contents($ROOT . '/favicon.svg', $svg . "\n");
@mkdir($ROOT . '/files/images', 0755, true);
file_put_contents($ROOT . '/files/images/brand.svg', $svg . "\n");

/* ---------- 各尺寸 PNG ---------- */
$sizes  = [16, 32, 48, 64, 128, 256];
$pngs   = [];
$tmpdir = sys_get_temp_dir();
foreach ($sizes as $s) {
    $thumb = imagecreatetruecolor($s, $s);
    imagesavealpha($thumb, true);
    imagealphablending($thumb, false);
    imagefilledrectangle($thumb, 0, 0, $s, $s, imagecolorallocatealpha($thumb, 0, 0, 0, 127));
    imagecopyresampled($thumb, $img, 0, 0, 0, 0, $s, $s, $W, $W);
    $f = $tmpdir . '/qs_icon_' . $s . '.png';
    imagepng($thumb, $f);
    imagedestroy($thumb);
    $pngs[$s] = $f;
}

/* ---------- 打包 ICO ---------- */
$entries = '';
$data    = '';
$offset  = 6 + 16 * count($sizes);
foreach ($sizes as $s) {
    $bytes   = file_get_contents($pngs[$s]);
    $wField  = ($s >= 256) ? 0 : $s;
    $entries .= pack('CCCCvvVV', $wField, $wField, 0, 0, 1, 32, strlen($bytes), $offset);
    $offset  += strlen($bytes);
    $data    .= $bytes;
}
file_put_contents($ROOT . '/favicon.ico', pack('vvv', 0, 1, count($sizes)) . $entries . $data);

/* ---------- Qsis_cms 主题图标 image.jpg（白底压透明区，无文字） ---------- */
$dst   = imagecreatetruecolor($W, $W);
imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
imagecopy($dst, $img, 0, 0, 0, 0, $W, $W);
imagejpeg($dst, $ROOT . '/files/theme/Qsis_cms/image.jpg', 92);

foreach ($pngs as $f) { @unlink($f); }
imagedestroy($img); imagedestroy($dst);

printf("favicon.svg  %d bytes\n", filesize($ROOT . '/favicon.svg'));
printf("favicon.ico  %d bytes (%d sizes)\n", filesize($ROOT . '/favicon.ico'), count($sizes));
printf("theme image  %d bytes\n", filesize($ROOT . '/files/theme/Qsis_cms/image.jpg'));
printf("font         %s\n", $font !== '' ? basename($font) : 'NONE');
