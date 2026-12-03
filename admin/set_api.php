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
 * @File         set_api.php
 * @CreatedTime  05/11/26 21:16:59
 * @LastEditTime 12/11/26 09:15:00
 * @Description  Post API and AI API settings panel: manages several API endpoint configurations and shows the saved entries.
 * @copyright    2016-2026 Qiaoshuo 乔硕 (isherqiao)
 */

// set_postapi.php｜PostAPI配置
$post_api = $qs_adv_config['post_api'] ?? 'close';
$AI_api = $qs_config['ai_api'] ?? ($qs_adv_config['ai_api'] ?? 'close');
$postapi_site_secret  = $qs_config['postapi_site_secret'] ?? '';

// 多条AI API配置数组（手工通道；服务商勾选的模型会自动并入，这里只放兼容旧版/特殊接口的行）
$ai_api_list = array_key_exists('ai_manual_list', $qs_config)
    ? (array) $qs_config['ai_manual_list']
    : ($qs_config['ai_api_list'] ?? []);
?>
<div class="small_form small_form2">
    <b><?= L('PostAPI_Config') ?></b>
    
    <?php if ($post_api === 'open'): ?>
    <div class="field">
        <div class="label"><?= L('API_Work_Mode') ?></div>
        <div class="price">
            <select name="post_api" class="input">
                <option value="close" <?= $post_api==='close' ? 'selected' : '' ?>><?= L('close') ?></option>
                <option value="open" <?= $post_api==='open' ? 'selected' : '' ?>><?= L('Open_Local_Readonly_API') ?></option>
            </select>
        </div>
        <div class="info"><?= L('Open_Local_Readonly_API_Desc') ?></div>
        <div class="clear"></div>
    </div>
    <div class="field">
        <div class="label"><?= L('Local_Site_Key') ?></div>
        <div class="price" style="display:flex;gap:8px;align-items:center;">
            <input 
                type="text" 
                id="postapi_site_secret" 
                name="postapi_site_secret" 
                value="<?= !empty($postapi_site_secret) ? L('API_Key_Generated') : '' ?>" 
                class="input" 
                style="flex:1;"
            >
            <button type="button" class="button" onclick="genQsisApiKey()"><?= L('Generate_Random_Secret_Key'); ?></button>
        </div>
        <div class="info"><?= L('Remote_Fetch_Index_Desc') ?></div>
        <div class="clear"></div>
    </div>
<script>
function genQsisApiKey(){
    const prefix = "QsisCms-";
    const chars = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789";
    let rand = "";
    for(let i=0;i<32;i++){
        rand += chars[Math.floor(Math.random()*chars.length)];
    }
    document.getElementById('postapi_site_secret').value = prefix + rand;
}
</script>
    <?php else: ?>
    <div class="field">
        <div class="label"></div>
        <div class="price">
            <span style="color:#999;"><?= L('PostAPI_Closed') ?></span>
        </div>
        <div class="clear"></div>
    </div>
    <?php endif; ?>
</div>

<?php
// ============ AI 服务商（一个 Key 拉取全部模型，勾选即用） ============
$qs_ai_prov_presets = [
    'siliconflow' => ['label' => '硅基流动 SiliconFlow', 'base' => 'https://api.siliconflow.cn', 'tip' => '国内直连，一个 Key 覆盖 DeepSeek / Qwen / GLM 等全部开源模型'],
    'dashscope'   => ['label' => '阿里百炼 DashScope', 'base' => 'https://dashscope.aliyuncs.com/compatible-mode', 'tip' => '阿里云百炼 OpenAI 兼容模式，Key 在百炼控制台创建'],
    'modelscope'  => ['label' => '魔搭 ModelScope', 'base' => 'https://api-inference.modelscope.cn', 'tip' => '魔搭社区推理 API（OpenAI 兼容），需在魔搭生成访问令牌'],
    'openai'      => ['label' => 'OpenAI', 'base' => 'https://api.openai.com', 'tip' => '官方或中转，填中转地址即可'],
    'custom'      => ['label' => '自定义 OpenAI 兼容', 'base' => '', 'tip' => '任何提供 /v1/models 与 /v1/chat/completions 的兼容服务'],
];
$qs_ai_providers = $qs_config['ai_provider_list'] ?? [];
if (!is_array($qs_ai_providers)) {
    $qs_ai_providers = [];
}
$qs_ai_prov_js = [];
foreach ($qs_ai_providers as $p) {
    $qs_ai_prov_js[] = [
        'kind'   => (string) ($p['kind'] ?? 'custom'),
        'name'   => (string) ($p['name'] ?? ''),
        'base'   => (string) ($p['base'] ?? ''),
        'key'    => (string) ($p['apikey'] ?? ''),
        'models' => array_values(array_map('strval', (array) ($p['models'] ?? []))),
    ];
}
?>
<div class="small_form small_form2" id="aiProvSection">
    <input type="hidden" name="ai_block" value="1">
    <b>AI 服务商（填一次 Key，拉取模型后勾选）</b>
    <div class="info" style="line-height:1.7;">
        一个服务商只填一个 API Key：点「拉取模型」从 /v1/models 取回全部模型，勾上要用的即可。保存后，勾中的模型会自动出现在下面的 AI 通道列表，发文页的「全局 AI 通道」下拉里就能选到。
    </div>

    <div class="field">
        <div class="label">AI 总开关</div>
        <div class="price">
            <select name="ai_api" class="input">
                <option value="open" <?= $AI_api === 'open' ? 'selected' : '' ?>>开启</option>
                <option value="close" <?= $AI_api === 'close' ? 'selected' : '' ?>>关闭</option>
            </select>
        </div>
        <div class="info">此开关只作为 AI 功能启用标记保存；发文页「全局 AI 通道」下拉以通道列表为准，不受它影响。</div>
        <div class="clear"></div>
    </div>

    <div class="field">
        <div class="label">添加服务商</div>
        <div class="price" style="display:flex;gap:6px;flex-wrap:wrap;">
            <?php foreach ($qs_ai_prov_presets as $k => $v): ?>
            <button type="button" class="button ai-prov-add" data-kind="<?= htmlspecialchars($k, ENT_QUOTES) ?>">+ <?= htmlspecialchars($v['label'], ENT_QUOTES) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="info" id="aiProvTip">选一个服务商，填入它的 API Key，再点「拉取模型」。</div>
        <div class="clear"></div>
    </div>

    <div id="aiProvWrap"></div>
</div>

<script>
var QS_AI_PRESETS = <?= json_encode($qs_ai_prov_presets, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
var QS_AI_PROVIDERS = <?= json_encode($qs_ai_prov_js, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
var QS_AI_MODELS_URL = '<?= QS_ADMIN_URL ?>/ajax_ai_models.php';

function qsAiEsc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
function qsAiCard(p) {
    var kind = p.kind || 'custom';
    var preset = QS_AI_PRESETS[kind] || QS_AI_PRESETS.custom;
    var models = p.models || [];
    var card = document.createElement('div');
    card.className = 'ai-prov-card';
    card.dataset.kind = kind;
    card.setAttribute('style', 'border:1px solid #e2e5e9;border-radius:6px;padding:10px;margin:0 0 12px 0;background:#fafbfc;');
    card.innerHTML =
        '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">' +
            '<strong class="ai-prov-title" style="font-size:14px;">' + qsAiEsc(p.name || preset.label) + '</strong>' +
            '<span class="ai-prov-count" style="color:#888;font-size:12px;"></span>' +
            '<span style="flex:1;"></span>' +
            '<button type="button" class="button ai-prov-fold" style="font-size:12px;">收起</button>' +
            '<button type="button" class="button ai-prov-del" style="font-size:12px;">删除</button>' +
        '</div>' +
        '<div class="ai-prov-body">' +
            '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px;">' +
                '<label style="flex:1;min-width:220px;font-size:12px;">接口地址' +
                    '<input type="text" class="input ai-prov-base" value="' + qsAiEsc(p.base || preset.base) + '" placeholder="https://..." style="width:100%;"></label>' +
                '<label style="flex:1;min-width:200px;font-size:12px;">API Key' +
                    '<input type="text" class="input ai-prov-key" value="' + qsAiEsc(p.key || '') + '" placeholder="sk-..." style="width:100%;"></label>' +
            '</div>' +
            '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">' +
                '<button type="button" class="button ai-prov-fetch">拉取模型</button>' +
                '<span class="ai-prov-status" style="font-size:12px;color:#666;"></span>' +
            '</div>' +
            '<div class="ai-prov-box" style="border:1px solid #e6e9ed;border-radius:4px;background:#fff;padding:8px;">' +
                '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:6px;">' +
                    '<input type="text" class="input ai-prov-filter" placeholder="搜索模型（如 qwen、deepseek）" style="flex:1;min-width:150px;">' +
                    '<button type="button" class="button ai-prov-all" style="font-size:12px;">全选</button>' +
                    '<button type="button" class="button ai-prov-none" style="font-size:12px;">清空</button>' +
                '</div>' +
                '<div class="ai-prov-list" style="max-height:300px;overflow:auto;"></div>' +
            '</div>' +
            '<input type="hidden" name="ai_prov_kind[]" value="' + qsAiEsc(kind) + '">' +
            '<input type="hidden" name="ai_prov_name[]" value="' + qsAiEsc(p.name || preset.label) + '">' +
            '<input type="hidden" name="ai_prov_base[]" value="">' +
            '<input type="hidden" name="ai_prov_key[]" value="">' +
            '<input type="hidden" name="ai_prov_models[]" value="">' +
        '</div>';
    qsAiRenderList(card, models, models);
    qsAiSync(card);
    return card;
}
function qsAiRenderList(card, allModels, checkedIds) {
    var list = card.querySelector('.ai-prov-list');
    if (!allModels.length) {
        list.innerHTML = '<div style="color:#999;font-size:12px;padding:6px 0;">还没有模型：填好接口地址和 Key 后点「拉取模型」。</div>';
        return;
    }
    var chk = {};
    checkedIds.forEach(function (id) { chk[id] = 1; });
    var html = '';
    allModels.forEach(function (m) {
        var id = (typeof m === 'string') ? m : (m.id || '');
        if (!id) return;
        var owner = (typeof m === 'object' && m.owner) ? ' <span style="color:#aaa;">(' + qsAiEsc(m.owner) + ')</span>' : '';
        html += '<label class="ai-prov-item" style="display:block;font-size:12px;padding:3px 0;cursor:pointer;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' +
            '<input type="checkbox" class="ai-prov-cb" value="' + qsAiEsc(id) + '"' + (chk[id] ? ' checked' : '') + '> ' + qsAiEsc(id) + owner + '</label>';
    });
    list.innerHTML = html;
}
function qsAiSync(card) {
    var ids = [];
    card.querySelectorAll('.ai-prov-cb').forEach(function (cb) { if (cb.checked) ids.push(cb.value); });
    card.querySelector('input[name="ai_prov_models[]"]').value = JSON.stringify(ids);
    var base = card.querySelector('.ai-prov-base').value.trim();
    var key = card.querySelector('.ai-prov-key').value.trim();
    card.querySelector('input[name="ai_prov_base[]"]').value = base;
    card.querySelector('input[name="ai_prov_key[]"]').value = key;
    card.querySelector('.ai-prov-count').textContent = '已选 ' + ids.length + ' 个模型';
    return ids;
}
function qsAiBind(card) {
    card.querySelector('.ai-prov-del').addEventListener('click', function () {
        if (confirm('删除这个服务商？已拉取的模型勾选会一起消失。')) card.remove();
    });
    card.querySelector('.ai-prov-fold').addEventListener('click', function () {
        var body = card.querySelector('.ai-prov-body');
        var hidden = body.style.display === 'none';
        body.style.display = hidden ? '' : 'none';
        this.textContent = hidden ? '收起' : '展开';
    });
    card.querySelector('.ai-prov-fetch').addEventListener('click', function () {
        var btn = this, st = card.querySelector('.ai-prov-status');
        var base = card.querySelector('.ai-prov-base').value.trim();
        var key = card.querySelector('.ai-prov-key').value.trim();
        if (!base || !key) { st.textContent = '先填接口地址和 API Key'; return; }
        var checked = [];
        card.querySelectorAll('.ai-prov-cb').forEach(function (cb) { if (cb.checked) checked.push(cb.value); });
        btn.disabled = true;
        st.style.color = '#666';
        st.textContent = '正在拉取…';
        var fd = new FormData();
        fd.append('base', base);
        fd.append('key', key);
        fd.append('kind', card.dataset.kind || 'custom');
        fetch(QS_AI_MODELS_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                btn.disabled = false;
                if (!j.ok) { st.style.color = '#c0392b'; st.textContent = j.err || '拉取失败'; return; }
                st.style.color = '#27ae60';
                st.textContent = '拉取到 ' + j.count + ' 个模型，已保留你原先勾选的 ' + checked.length + ' 个';
                qsAiRenderList(card, j.models, checked);
                qsAiSync(card);
            })
            .catch(function (e) {
                btn.disabled = false;
                st.style.color = '#c0392b';
                st.textContent = '请求失败：' + e;
            });
    });
    card.querySelector('.ai-prov-all').addEventListener('click', function () {
        card.querySelectorAll('.ai-prov-item').forEach(function (it) {
            if (it.style.display !== 'none') it.querySelector('.ai-prov-cb').checked = true;
        });
        qsAiSync(card);
    });
    card.querySelector('.ai-prov-none').addEventListener('click', function () {
        card.querySelectorAll('.ai-prov-cb').forEach(function (cb) { cb.checked = false; });
        qsAiSync(card);
    });
    card.querySelector('.ai-prov-filter').addEventListener('input', function () {
        var kw = this.value.trim().toLowerCase();
        card.querySelectorAll('.ai-prov-item').forEach(function (it) {
            var cb = it.querySelector('.ai-prov-cb');
            it.style.display = (!kw || cb.value.toLowerCase().indexOf(kw) >= 0) ? 'block' : 'none';
        });
    });
    card.querySelector('.ai-prov-list').addEventListener('change', function (e) {
        if (e.target.classList.contains('ai-prov-cb')) qsAiSync(card);
    });
    card.querySelector('.ai-prov-base').addEventListener('input', function () { qsAiSync(card); });
    card.querySelector('.ai-prov-key').addEventListener('input', function () { qsAiSync(card); });
}
document.addEventListener('DOMContentLoaded', function () {
    var wrap = document.getElementById('aiProvWrap');
    if (!wrap) return;
    QS_AI_PROVIDERS.forEach(function (p) {
        var card = qsAiCard(p);
        qsAiBind(card);
        wrap.appendChild(card);
    });
    document.querySelectorAll('.ai-prov-add').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var kind = this.dataset.kind;
            var preset = QS_AI_PRESETS[kind] || QS_AI_PRESETS.custom;
            var card = qsAiCard({ kind: kind, name: preset.label, base: preset.base, key: '', models: [] });
            qsAiBind(card);
            wrap.appendChild(card);
            card.scrollIntoView({ behavior: 'smooth', block: 'center' });
            var tip = document.getElementById('aiProvTip');
            if (tip) tip.textContent = preset.tip;
        });
    });
});
</script>

<div class="small_form small_form2">
    <b><?= L('AI_API_Config') ?><?= L('Execute_Top_To_Bottom') ?></b>
    <div class="info">下面这些是手工通道行，一般不用填；上面服务商勾中的模型保存后会自动并入 AI 通道列表。</div>
    
    <?php if ($AI_api === 'open'): ?>
    <div class="field">
        <div class="label"><?= L('API_Interface') ?></div>
        <div class="price"><?= L('Model_Version') ?></div>
        <div class="info">API Key</div>
        <div class="clear"></div>
    </div>

    <!-- 动态行容器 -->
    <div id="aiApiRowsWrap">
<?php
// 回显已经保存的多条配置
if(!empty($ai_api_list) && is_array($ai_api_list)){
    foreach($ai_api_list as $item){
        $site = htmlspecialchars($item['site']??'');
        $model = htmlspecialchars($item['model']??'');
        $key = htmlspecialchars($item['apikey']??''); $siteNamePh = L('API_Site_Name_Placeholder'); $modelIdPh = L('Model_ID_Placeholder'); $delPh = L('Delete');
        echo <<<HTML
    <div class="field ai-api-row">
        <div class="label">
            <input type="text" name="ai_site_name[]" value="{$site}" style="flex:1;" placeholder="{$siteNamePh}">
        </div>
        <div class="price" style="display:flex;gap:8px;align-items:center;">
            <input type="text" name="ai_model[]" value="{$model}" style="flex:1;" placeholder="{$modelIdPh}">
        </div>
        <div class="info">
            <div style="display:flex;gap:6px;align-items:center;">
                <input type="text" name="ai_apikey[]" value="{$key}" style="flex:1;" placeholder="sk-xxx API Key">
                <button type="button" class="button ai-row-del">{$delPh}</button>
            </div>
        </div>
        <div class="clear"></div>
    </div>
HTML;
    }
}
?>
    </div>

    <div class="field">
        <div class="label"></div>
        <div class="price">
            <button type="button" class="button" id="addAiApiRow"><?= L('Add_API_Row'); ?></button>
        </div>
        <div class="info"></div>
        <div class="clear"></div>
    </div>
<script>
function createAiApiRowHtml(){
    var div = document.createElement('div');
    div.className = "field ai-api-row";
    div.innerHTML = `
        <div class="label">
            <input type="text" name="ai_site_name[]" value="" style="flex:1;" placeholder="<?= L('API_Site_Name_Placeholder'); ?>">
        </div>
        <div class="price" style="display:flex;gap:8px;align-items:center;">
            <input type="text" name="ai_model[]" value="" style="flex:1;" placeholder="<?= L('Model_ID_Placeholder'); ?>">
        </div>
        <div class="info">
            <div style="display:flex;gap:6px;align-items:center;">
                <input type="text" name="ai_apikey[]" value="" style="flex:1;" placeholder="sk‑xxx API Key">
                <button type="button" class="button ai-row-del"><?= L('Delete'); ?></button>
            </div>
        </div>
        <div class="clear"></div>
    `;
    return div;
}

document.addEventListener('DOMContentLoaded', function(){
    var wrap = document.getElementById('aiApiRowsWrap');
    var addBtn = document.getElementById('addAiApiRow');

    //增加行
    if(addBtn && wrap){
        addBtn.addEventListener('click', function(e){
            e.preventDefault();
            var newRow = createAiApiRowHtml();
            wrap.appendChild(newRow);
        });
    }

    //删除行：事件委托
    document.body.addEventListener('click', function(e){
        if(e.target.classList.contains('ai-row-del')){
            e.preventDefault();
            var row = e.target.closest('.ai-api-row');
            if(row) row.remove();
        }
    });
});
</script>

    <?php else: ?>
    <div class="field">
        <div class="label"></div>
        <div class="price">
            <span style="color:#999;"><?= L('AI_API_Closed') ?></span>
        </div>
        <div class="clear"></div>
    </div>
    <?php endif; ?>
</div>

<?php
// AI 发文接口（外部 Agent 写入文章）
$ai_publish = $qs_config['ai_publish'] ?? 'close';
$ai_publish_key = $qs_config['ai_publish_key'] ?? '';
$ai_endpoint = rtrim((string) ($qs_config['site_link'] ?? ''), '/') . QS_ADMIN_URL . '/AI/publish.php';
?>
<div class="small_form small_form2">
    <b><?= L('AI_Publish_API') ?></b>

    <div class="field">
        <div class="label"><?= L('AI_Publish_Mode') ?></div>
        <div class="price">
            <select name="ai_publish" class="input">
                <option value="close" <?= $ai_publish === 'close' ? 'selected' : '' ?>><?= L('close') ?></option>
                <option value="open" <?= $ai_publish === 'open' ? 'selected' : '' ?>><?= L('open') ?></option>
            </select>
        </div>
        <div class="info"><?= L('AI_Publish_API_Desc') ?></div>
        <div class="clear"></div>
    </div>

    <?php if ($ai_publish === 'open'): ?>
    <div class="field">
        <div class="label"><?= L('AI_Publish_Key') ?></div>
        <div class="price" style="display:flex;gap:8px;align-items:center;">
            <input
                type="text"
                id="ai_publish_key"
                name="ai_publish_key"
                value="<?= !empty($ai_publish_key) ? L('AI_Key_Generated') : '' ?>"
                class="input"
                style="flex:1;"
            >
            <button type="button" class="button" onclick="genAiPublishKey()"><?= L('Generate_Random_Secret_Key') ?></button>
        </div>
        <div class="info"><?= L('AI_Publish_Key_Desc') ?></div>
        <div class="clear"></div>
    </div>
    <div class="field">
        <div class="label"><?= L('AI_Publish_Endpoint') ?></div>
        <div class="price">
            <input type="text" class="input" readonly value="<?= htmlspecialchars($ai_endpoint, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="info"><?= L('AI_Publish_Fields_Desc') ?></div>
        <div class="clear"></div>
    </div>
<script>
function genAiPublishKey(){
    var prefix = "QsisAI-";
    var chars = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789";
    var rand = "";
    for(var i=0;i<32;i++){
        rand += chars[Math.floor(Math.random()*chars.length)];
    }
    document.getElementById('ai_publish_key').value = prefix + rand;
}
</script>
    <?php else: ?>
    <div class="field">
        <div class="label"></div>
        <div class="price">
            <span style="color:#999;"><?= L('AI_Publish_API_Closed') ?></span>
        </div>
        <div class="clear"></div>
    </div>
    <?php endif; ?>
</div>
