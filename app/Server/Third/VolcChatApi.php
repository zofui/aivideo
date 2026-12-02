<?php

declare(strict_types = 1);

namespace App\Server\Third;

/**
 * 火山方舟 Chat Completions API。
 *
 * 支持文本、图片、视频、音频、PDF、工具调用、深度思考、联网搜索和流式输出。
 */
class VolcChatApi extends AbstractChatApi
{
    private const API_URL = 'https://ark.cn-beijing.volces.com/api/v3/chat/completions';
    private const API_URL_PLAN = 'https://ark.cn-beijing.volces.com/api/plan/v3/chat/completions';

    private const MODELS_URL = 'https://ark.cn-beijing.volces.com/api/v3/models';
    private const MODELS_URL_PLAN = 'https://ark.cn-beijing.volces.com/api/plan/v3/models';

    protected function getProviderName(): string
    {
        return '火山方舟';
    }

    protected function getApiKeyEnvName(): string
    {
        return 'ARK_API_KEY';
    }

    protected function getApiUrl(array $data): string
    {
        return ($data['acctype'] ?? 'normal') === 'plan'
            ? self::API_URL_PLAN
            : self::API_URL;
    }

    protected function getModelsUrl(array $data): string
    {
        return ($data['acctype'] ?? 'normal') === 'plan'
            ? self::MODELS_URL_PLAN
            : self::MODELS_URL;
    }

    /**
     * @return array<int, string>
     */
    protected function getAdditionalChatParameters(): array
    {
        return [
            'frequency_penalty',
            'logit_bias',
            'max_completion_tokens',
            'parallel_tool_calls',
            'presence_penalty',
            'prompt_cache_key',
            'service_tier',
            'web_search_options',
        ];
    }
}
