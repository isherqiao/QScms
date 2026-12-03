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
 * @Site         https://qsis.cn
 * @File         ai_provider_lib.php
 * @CreatedTime  01/12/26 10:30:00
 * @Description  AI 服务商与通道展开：服务商 Key + 勾选模型展开成 ai_api_list，被覆盖的手工行自动清理。
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

/**
 * 解析后台提交的 AI 服务商表单，展开成通道行
 *
 * 返回：
 *   providers 服务商列表（含勾选模型）
 *   manual    手工通道行（已被服务商覆盖的自动剔除）
 *   rows      最终 ai_api_list = 服务商展开行 + 保留的手工行
 *
 * @param array $post        $_POST（或等价数组）
 * @param array $saveAiList  从手工行解析出的通道列表 ['site','model','apikey']
 * @return array ['providers'=>array, 'manual'=>array, 'rows'=>array]
 */
function qs_ai_expand_providers(array $post, array $saveAiList): array
{
    $provKindArr   = $post['ai_prov_kind'] ?? [];
    $provNameArr   = $post['ai_prov_name'] ?? [];
    $provBaseArr   = $post['ai_prov_base'] ?? [];
    $provKeyArr    = $post['ai_prov_key'] ?? [];
    $provModelsArr = $post['ai_prov_models'] ?? [];

    $providers = [];
    $provRows = [];
    $provSig = [];

    if (is_array($provBaseArr)) {
        foreach ($provBaseArr as $idx => $pbase) {
            $base = rtrim(trim((string) $pbase), '/');
            $key  = trim((string) ($provKeyArr[$idx] ?? ''));
            $kind = trim((string) ($provKindArr[$idx] ?? 'custom'));
            $name = trim((string) ($provNameArr[$idx] ?? ''));
            $models = json_decode((string) ($provModelsArr[$idx] ?? '[]'), true);
            if (!is_array($models)) {
                $models = [];
            }
            $models = array_values(array_unique(array_filter(array_map(function ($m) {
                return is_string($m) ? trim($m) : '';
            }, $models), function ($m) {
                return $m !== '';
            })));

            if ($base === '' && $key === '') {
                continue;
            }

            $providers[] = [
                'kind'   => $kind !== '' ? $kind : 'custom',
                'name'   => $name,
                'base'   => $base,
                'apikey' => $key,
                'models' => $models,
            ];

            foreach ($models as $mid) {
                $sig = strtolower($base . '|' . $mid . '|' . $key);
                if (isset($provSig[$sig])) {
                    continue;
                }
                $provSig[$sig] = 1;
                $provRows[] = ['site' => $base, 'model' => $mid, 'apikey' => $key];
            }
        }
    }

    // 手工行：被服务商覆盖的剔除，避免同一模型出现两遍
    $manual = [];
    foreach ($saveAiList as $row) {
        $site = rtrim((string) ($row['site'] ?? ''), '/');
        $sig = strtolower($site . '|' . ($row['model'] ?? '') . '|' . ($row['apikey'] ?? ''));
        if (isset($provSig[$sig])) {
            continue;
        }
        $manual[] = $row;
    }

    return [
        'providers' => $providers,
        'manual'    => $manual,
        'rows'      => array_merge($provRows, $manual),
    ];
}
