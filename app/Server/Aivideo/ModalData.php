<?php
declare(strict_types = 1);

namespace App\Server\Aivideo;

class ModalData
{
    

    public function getList() : array
    {
        return [
            'Seedance' => $this->Seedance,
            'Seedream' => $this->Seedream,
            'DS_doubao' => $this->DS_doubao,
            'DeepSeekApi' => $this->DeepSeekApi,
            'SeedSpeech' => $this->SeedSpeech,
            'SeedAudio' => $this->SeedAudio,
        ];
    }

    private $Seedance = [
        'name' => 'Seedance',
        'subtitle' => '字节跳动豆包大模型',
        'desc' => '字节跳动 Seed 团队研发，支持文字、图片、视频、音频输入，可生成运动流畅、细节丰富、风格多样且具备影视级美感的视频。',
        'status' => 0,
        'type' => 'video',
        'apitype' => 0,
        'version' => [
            [
                'name' => 'Seedance-2.5', 
                'modalid' => 'doubao-seedance-2-5-260628',
                'pricetype'=>0,
                'successrate'=>99,
                'status'=>0,
                'channel' => '标准推理通道',
                'iscurrent' => 1,
                'pricelist' => [
                    [
                        'ruleid' => '480p|videoy',
                        'price' => 42,
                    ],
                    [
                        'ruleid' => '480p|videon',
                        'price' => 70,
                    ],
                    [
                        'ruleid' => '720p|videoy',
                        'price' => 42,
                    ],
                    [
                        'ruleid' => '720p|videon',
                        'price' => 70,
                    ],
                    [
                        'ruleid' => '1080p|videoy',
                        'price' => 46,
                    ],
                    [
                        'ruleid' => '1080p|videon',
                        'price' => 77,
                    ],
                    [
                        'ruleid' => '4k|videoy',
                        'price' => 0,
                    ],
                    [
                        'ruleid' => '4k|videon',
                        'price' => 0,
                    ]
                ],
            ],
            [
                'name' => 'Seedance-2.0', 
                'modalid' => 'doubao-seedance-2-0-260128',
                'pricetype'=>0,
                'successrate'=>99,
                'channel' => '标准推理通道',
                'status'=>0,
                'pricelist' => [
                    [
                        'ruleid' => '480p|videoy',
                        'price' => 28,
                    ],
                    [
                        'ruleid' => '480p|videon',
                        'price' => 46,
                    ],
                    [
                        'ruleid' => '720p|videoy',
                        'price' => 28,
                    ],
                    [
                        'ruleid' => '720p|videon',
                        'price' => 46,
                    ],
                    [
                        'ruleid' => '1080p|videoy',
                        'price' => 31,
                    ],
                    [
                        'ruleid' => '1080p|videon',
                        'price' => 51,
                    ],
                    [
                        'ruleid' => '4k|videoy',
                        'price' => 16,
                    ],
                    [
                        'ruleid' => '4k|videon',
                        'price' => 26,
                    ]
                ],
            ],
            [
                'name' => 'Seedance-2.0-mini', 
                'modalid' => 'doubao-seedance-2-0-mini-260615',
                'pricetype'=>0,
                'successrate'=>99,
                'channel' => '标准推理通道',
                'status'=>0,
                'pricelist' => [
                    [
                        'ruleid' => '480p|videoy',
                        'price' => 14,
                    ],
                    [
                        'ruleid' => '480p|videon',
                        'price' => 23,
                    ],
                    [
                        'ruleid' => '720p|videoy',
                        'price' => 14,
                    ],
                    [
                        'ruleid' => '720p|videon',
                        'price' => 23,
                    ],
                    [
                        'ruleid' => '1080p|videoy',
                        'price' => 14,
                    ],
                    [
                        'ruleid' => '1080p|videon',
                        'price' => 23,
                    ],
                    [
                        'ruleid' => '4k|videoy',
                        'price' => 0,
                    ],
                    [
                        'ruleid' => '4k|videon',
                        'price' => 0,
                    ]
                ],
            ],
            [
                'name' => 'Seedance-2.0-fast', 
                'modalid' => 'doubao-seedance-2-0-fast-260128',
                'pricetype'=>0,
                'successrate'=>99,
                'channel' => '标准推理通道',
                'status'=>0,
                'pricelist' => [
                    [
                        'ruleid' => '480p|videoy',
                        'price' => 22,
                    ],
                    [
                        'ruleid' => '480p|videon',
                        'price' => 37,
                    ],
                    [
                        'ruleid' => '720p|videoy',
                        'price' => 22,
                    ],
                    [
                        'ruleid' => '720p|videon',
                        'price' => 37,
                    ],
                    [
                        'ruleid' => '1080p|videoy',
                        'price' => 22,
                    ],
                    [
                        'ruleid' => '1080p|videon',
                        'price' => 37,
                    ],
                    [
                        'ruleid' => '4k|videoy',
                        'price' => 0,
                    ],
                    [
                        'ruleid' => '4k|videon',
                        'price' => 0,
                    ]
                ],
            ],
            /*[
                'name' => 'Seedance-1.0-pro', 
                'modalid' => 'doubao-seedance-1-0-pro-250528',
                'pricetype'=>0,
                'successrate'=>99,
                'channel' => '标准推理通道',
                'status'=>0,
                'pricelist' => [
                    [
                        'ruleid' => '480p|videoy',
                        'price' => 15,
                    ],
                    [
                        'ruleid' => '480p|videon',
                        'price' => 15,
                    ],
                    [
                        'ruleid' => '720p|videoy',
                        'price' => 15,
                    ],
                    [
                        'ruleid' => '720p|videon',
                        'price' => 15,
                    ],
                    [
                        'ruleid' => '1080p|videoy',
                        'price' => 15,
                    ],
                    [
                        'ruleid' => '1080p|videon',
                        'price' => 15,
                    ],
                    [
                        'ruleid' => '4k|videoy',
                        'price' => 15,
                    ],
                    [
                        'ruleid' => '4k|videon',
                        'price' => 15,
                    ]
                ],
            ],
            [
                'name' => 'Seedance-1.0-pro-fast', 
                'modalid' => 'doubao-seedance-1-0-pro-fast-251015',
                'pricetype'=>0,
                'successrate'=>99,
                'channel' => '标准推理通道',
                'status'=>0,
                'pricelist' => [
                    [
                        'ruleid' => '480p|videoy',
                        'price' => 4.2,
                    ],
                    [
                        'ruleid' => '480p|videon',
                        'price' => 4.2,
                    ],
                    [
                        'ruleid' => '720p|videoy',
                        'price' => 4.2,
                    ],
                    [
                        'ruleid' => '720p|videon',
                        'price' => 4.2,
                    ],
                    [
                        'ruleid' => '1080p|videoy',
                        'price' => 4.2,
                    ],
                    [
                        'ruleid' => '1080p|videon',
                        'price' => 4.2,
                    ],
                    [
                        'ruleid' => '4k|videoy',
                        'price' => 4.2,
                    ],
                    [
                        'ruleid' => '4k|videon',
                        'price' => 4.2,
                    ]
                ],
            ],*/
        ],
        
    ];

    public $Seedream = [
        'name' => 'Seedream',
        'subtitle' => '字节跳动豆包大模型',
        'desc' => '字节跳动 Seed 团队研发，支持文字与图片输入，提供高可控、高质量的图片生成体验。',
        'status' => 0,
        'type' => 'image',
        'apitype' => 1,
        'version' => [
            [
                'name' => 'Seedream-5.0', 
                'modalid' => 'doubao-seedream-5-0-pro-260628',
                'pricetype'=>2,
                'successrate'=>99,
                'status'=>0,
                'channel' => '高保真渲染通道',
                'iscurrent' => 1,
                'pricelist' => [
                    [
                        'ruleid' => 'create|d261|ref',
                        'price' => 0.6,
                    ],
                    [
                        'ruleid' => 'create|d261|text',
                        'price' => 0.6,
                    ],
                    [
                        'ruleid' => 'create|x261|ref',
                        'price' => 0.3,
                    ],
                    [
                        'ruleid' => 'create|x261|text',
                        'price' => 0.3,
                    ],
                    [
                        'ruleid' => 'split|d261|ref',
                        'price' => 0.3,
                    ],
                    [
                        'ruleid' => 'split|d261|text',
                        'price' => 0.3,
                    ],
                    [
                        'ruleid' => 'split|x261|ref',
                        'price' => 0.15,
                    ],
                    [
                        'ruleid' => 'split|x261|text',
                        'price' => 0.15,
                    ],
                ]
            ],
            [
                'name' => 'Seedream-5.0-flash', 
                'modalid' => 'doubao-seedream-5-0-flash-260915',
                'pricetype'=>2,
                'successrate'=>99,
                'status'=>0,
                'channel' => '高保真渲染通道',
                'iscurrent' => 0,
                'pricelist' => [
                    [
                        'ruleid' => 'create|d261|ref',
                        'price' => 0.12,
                    ],
                    [
                        'ruleid' => 'create|d261|text',
                        'price' => 0.12,
                    ],
                    [
                        'ruleid' => 'create|x261|ref',
                        'price' => 0.12,
                    ],
                    [
                        'ruleid' => 'create|x261|text',
                        'price' => 0.12,
                    ],
                    [
                        'ruleid' => 'split|d261|ref',
                        'price' => 0.12,
                    ],
                    [
                        'ruleid' => 'split|d261|text',
                        'price' => 0.12,
                    ],
                    [
                        'ruleid' => 'split|x261|ref',
                        'price' => 0.12,
                    ],
                    [
                        'ruleid' => 'split|x261|text',
                        'price' => 0.12,
                    ],
                ]
            ],
            /*[
                'name' => 'Seedream-4.0', 
                'modalid' => 'doubao-seedream-4-0-250828',
                'pricetype'=>2,
                'successrate'=>99,
                'status'=>0,
                'channel' => '高保真渲染通道',
                'iscurrent' => 0,
                'pricelist' => [
                    [
                        'ruleid' => 'create|d261|ref',
                        'price' => 0.2,
                    ],
                    [
                        'ruleid' => 'create|d261|text',
                        'price' => 0.2,
                    ],
                    [
                        'ruleid' => 'create|x261|ref',
                        'price' => 0.2,
                    ],
                    [
                        'ruleid' => 'create|x261|text',
                        'price' => 0.2,
                    ],
                    [
                        'ruleid' => 'split|d261|ref',
                        'price' => 0,
                    ],
                    [
                        'ruleid' => 'split|d261|text',
                        'price' => 0,
                    ],
                    [
                        'ruleid' => 'split|x261|ref',
                        'price' => 0,
                    ],
                    [
                        'ruleid' => 'split|x261|text',
                        'price' => 0,
                    ],
                ]
            ],*/
        ],
    ];

    public $DS_doubao = [
        'name' => 'DeepSeek',
        'subtitle' => '深度求索推理模型',
        'desc' => '深度求索全新推出的旗舰混合推理模型，支持自适应深度思考与通用对话双模式，较前代模型推理精度与响应速度显著提升。',
        'status' => 0,
        'type' => 'chat',
        'apitype' => 2,
        'version' => [
            [
                'name' => 'V4.1-Flash', 
                'modalid' => 'deepseek-v4-1-flash-261017',
                'pricetype'=>0,
                'successrate'=>99,
                'status'=>0,
                'channel' => '标准推理通道',
                'iscurrent' => 1,
                'pricelist' => [
                    [
                        'ruleid' => 'free|in',
                        'price' => 1,
                    ],
                    [
                        'ruleid' => 'free|out',
                        'price' => 4,
                    ],
                    [
                        'ruleid' => 'busy|in',
                        'price' => 2,
                    ],
                    [
                        'ruleid' => 'busy|out',
                        'price' => 8,
                    ]
                ]
            ],
            [
                'name' => 'V4.1-Flash经济版', 
                'modalid' => 'deepseek-v4-1-flash-economy-261017',
                'pricetype'=>0,
                'successrate'=>99,
                'status'=>0,
                'channel' => '标准推理通道',
                'iscurrent' => 0,
                'pricelist' => [
                    [
                        'ruleid' => 'free|in',
                        'price' => 0.8,
                    ],
                    [
                        'ruleid' => 'free|out',
                        'price' => 3.2,
                    ],
                    [
                        'ruleid' => 'busy|in',
                        'price' => 1.6,
                    ],
                    [
                        'ruleid' => 'busy|out',
                        'price' => 6.4,
                    ]
                ]
            ]
        ],
    ];

    public $DeepSeekApi = [
        'name' => 'DeepSeek API',
        'subtitle' => '深度求索官方 API',
        'desc' => '直连 DeepSeek 官方 OpenAI 兼容接口，支持深度思考、流式对话；deepseek-flash 同时支持图片理解。',
        'status' => 0,
        'type' => 'chat',
        'apitype' => 5,
        'acctype' => 'normal',
        'version' => [
            [
                'name' => 'DeepSeek Flash',
                'modalid' => 'deepseek-flash',
                'pricetype' => 0,
                'successrate' => 99,
                'status' => 0,
                'channel' => '标准推理通道',
                'iscurrent' => 1,
                'pricelist' => [
                    ['ruleid' => 'free|in', 'price' => 0],
                    ['ruleid' => 'free|out', 'price' => 0],
                ],
            ],
            [
                'name' => 'DeepSeek V4 Pro',
                'modalid' => 'deepseek-v4-pro',
                'pricetype' => 0,
                'successrate' => 99,
                'status' => 0,
                'channel' => '标准推理通道',
                'iscurrent' => 0,
                'pricelist' => [
                    ['ruleid' => 'free|in', 'price' => 0],
                    ['ruleid' => 'free|out', 'price' => 0],
                ],
            ],
        ],
    ];

    public $SeedAudio = [
        'name' => 'SeedAudio',
        'subtitle' => '豆包语音音频生成',
        'desc' => '支持纯文本、参考图片、参考音频与音色生成，单次最长可生成120秒音频。',
        'status' => 0,
        'type' => 'audio',
        'apitype' => 4,
        'acctype' => 'normal',
        'version' => [
            [
                'name' => 'SeedAudio 1.0',
                'modalid' => 'seed-audio-1.0',
                'pricetype' => 3,
                'successrate' => 99,
                'status' => 0,
                'channel' => '标准推理通道',
                'iscurrent' => 1,
                'pricelist' => [
                    [
                        'ruleid' => 'standard',
                        'price' => 0,
                    ],
                ],
            ],
        ],
    ];

    public $SeedSpeech = [
        'name' => '豆包语音合成',
        'subtitle' => '豆包语音合成大模型',
        'desc' => '输入文本与音色ID，通过 HTTP SSE 单向流式接口合成语音，支持音色、语速、音量、音调、字幕和音频格式配置。',
        'status' => 0,
        'type' => 'speech',
        'apitype' => 6,
        'acctype' => 'normal',
        'version' => [
            [
                'name' => '语音合成 2.0',
                'modalid' => 'seed-tts-2-0',
                'pricetype' => 4,
                'successrate' => 99,
                'status' => 0,
                'channel' => '标准推理通道',
                'iscurrent' => 1,
                'pricelist' => [
                    ['ruleid' => 'wan', 'price' => 0],
                ],
            ]
        ],
    ];

}
