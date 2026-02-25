<?php

return [
    'RelateArticleFinder' => [
        'settings'          => 'RelateArticleFinder 设置',
        'api_base_url'      => 'API 基础地址',
        'api_key'           => 'API 密钥',
        'model'             => '嵌入模型',
        'batch_size'        => '批处理大小',
        'recommend_count'   => '相关文章数量',
        'embed_now_title'   => '立即计算嵌入',
        'embed_now_desc'    => '对未处理的文章触发一次批量嵌入计算。',
        'embed_now'         => '运行嵌入批处理',
        'stats_embedded'    => '已嵌入',
        'stats_total'       => '文章总数',
        'stats_pending'     => '待处理',
        'no_api_key'        => '请先设置 API Key 以查看嵌入状态。',
        'related_articles'  => '相关文章',
    ],
];
