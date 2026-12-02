<?php

declare(strict_types = 1);

namespace App\Server\Third;

/**
 * DeepSeek 官方 OpenAI 兼容 Chat Completions API。
 */
class DeepSeekChatApi extends AbstractChatApi
{
    private const API_URL = 'https://api.deepseek.com/chat/completions';
    private const MODELS_URL = 'https://api.deepseek.com/models';

    protected function getProviderName(): string
    {
        return 'DeepSeek';
    }

    protected function getApiKeyEnvName(): string
    {
        return 'DEEPSEEK_API_KEY';
    }

    protected function getApiUrl(array $_data): string
    {
        return self::API_URL;
    }

    protected function getModelsUrl(array $data): string
    {
        return self::MODELS_URL;
    }
}
