# xExtension-RelateArticleFinder

一个 FreshRSS 扩展，使用兼容 OpenAI 的 Embedding API 和本地 SQLite 存储，为每篇文章推荐语义相关的文章。

- [English README](README.md)

## 功能特性

- 在每篇文章底部自动展示"相关文章"列表
- 使用向量嵌入（兼容 OpenAI 的 API）计算语义相似度
- 嵌入向量和推荐结果本地存储于 SQLite，无需外部数据库
- 支持任意兼容 OpenAI 的 Embedding 服务（OpenAI、Ollama 等）
- 切换模型时自动清除旧嵌入并重新计算
- FreshRSS 维护任务运行时自动清理已删除文章的孤立数据
- 可配置批处理大小和推荐数量
- 支持国际化（英文 / 中文）

## 工作原理

1. 触发嵌入后，扩展提取文章文本并发送至配置的 Embedding API
2. 嵌入向量按用户存储在本地 SQLite 数据库中
3. 通过余弦相似度计算所有已存储向量之间的相似性，找出最相关的文章
4. 相关文章链接注入到阅读视图中每篇文章的底部

## 目录结构

```
xExtension-RelateArticleFinder/
├── extension.php          # 扩展入口，包含钩子注册、数据库操作、嵌入逻辑
├── configure.phtml        # 设置表单及手动触发嵌入
├── metadata.json          # 扩展元数据
├── i18n/
│   ├── en/                # 英文翻译
│   └── zh-cn/             # 中文翻译
└── static/
    ├── script.js          # 嵌入按钮 JS
    └── style.css          # 相关文章样式
```

## 环境要求

- FreshRSS >= 1.20.0
- PHP 已启用 `pdo_sqlite` 和 `curl` 扩展
- 可用的兼容 OpenAI 的 Embedding API 端点及密钥

## 安装

1. 将本仓库克隆到 FreshRSS 扩展目录：

   ```bash
   cd /path/to/FreshRSS/extensions
   git clone https://github.com/your-repo/xExtension-RelateArticleFinder.git
   ```

2. 在 FreshRSS 中启用扩展：

   **设置 → 扩展 → RelateArticleFinder → 启用**

## 配置

进入 **设置 → 扩展 → RelateArticleFinder → 配置**，填写以下字段：

| 字段 | 说明 | 默认值 |
|---|---|---|
| API Base URL | Embedding API 的基础地址 | `https://api.openai.com` |
| API Key | 你的 API 密钥 | — |
| Model | 嵌入模型名称 | `text-embedding-ada-002` |
| Batch Size | 每次嵌入处理的文章数量 | `50` |
| Recommendation Count | 每篇文章展示的相关文章数量 | `5` |

> 修改模型后，所有已存储的嵌入向量将自动清除，下次触发嵌入时重新计算。

## 使用方法

1. 填写 API 配置并保存
2. 在设置页面点击 **立即嵌入**，为当前文章计算嵌入向量
3. 打开任意文章，若存在相关匹配，底部将显示"相关文章"列表
4. 定期重新触发嵌入（或依赖维护定时任务）以保持推荐的时效性

## 兼容性说明

- 嵌入数据按用户存储在 FreshRSS 用户数据目录下
- 维护钩子（`freshrss_user_maintenance`）会自动清理已删除文章的孤立嵌入记录
- 每篇文章最多存储 Top 10 候选，展示数量在读取时按配置截取

## 许可证

[MIT](LICENSE)
