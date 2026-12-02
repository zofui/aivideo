<?php

declare(strict_types = 1);

namespace App\Common;

use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Common\StatusCode;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\Result\ResultInterface;
use Hyperf\Config\Annotation\Value;
use Psr\Container\ContainerInterface;


class Qrcode
{

    protected int $defaultSize = 300;
    protected int $defaultMargin = 10;
    protected string $defaultFgColor = '#000000';
    protected string $defaultBgColor = '#FFFFFF';


    /**
     * 方法1：传入字符，生成二维码 Base64 编码
     * @param string $content 二维码内容（中文、URL、文本均可）
     * @param int|null $size 尺寸（像素，null 则用默认值）
     * @param int|null $margin 边距（像素，null 则用默认值）
     * @param string|null $fgColor 前景色（十六进制，null 则用默认值）
     * @param string|null $bgColor 背景色（十六进制，null 则用默认值）
     */
    public function create(
        string $content,
        ?int $size = null,
        ?int $margin = null,
        ?string $fgColor = null,
        ?string $bgColor = null
    ):ResultInterface {
        try {
            // 合并默认配置和传入参数
            $finalSize = $size ?? $this->defaultSize;
            $finalMargin = $margin ?? $this->defaultMargin;
            $finalFgColor = $fgColor ?? $this->defaultFgColor;
            $finalBgColor = $bgColor ?? $this->defaultBgColor;

            $builder = new Builder(
                writer: new PngWriter(),
                writerOptions: [],
                validateResult: false,
                data: $content,
                encoding: new Encoding('UTF-8'),
                errorCorrectionLevel: ErrorCorrectionLevel::High,
                size: $finalSize,
                margin: $finalMargin
            );

            // 直接返回带前缀的 Base64（前端可直接用 <img src="xxx">）
            // getString getDataUri saveToFile getMimeType
            return $builder->build();

        } catch (\Exception $e) {
            StatusCode::ERR('生成二维码失败:'.$e->getMessage());
        }
    }

    /**
     * 方法2：传入字符，返回二维码图片流（用于网页链接直接展示）
     * @param string $content 二维码内容
     * @param int|null $size 尺寸
     * @param int|null $margin 边距
     * @param string|null $fgColor 前景色
     * @param string|null $bgColor 背景色
     * @return string|null 图片二进制流（PNG 格式），失败返回 null
     */
    public function base64(
        string $content,
        ?int $size = null,
        ?int $margin = null,
        ?string $fgColor = null,
        ?string $bgColor = null
    ) {
        try {
            $rs = $this->create($content, $size, $margin, $fgColor, $bgColor);
            if (empty($rs)) {
                throw new \Exception('Base64 生成失败');
            }
            return $rs->getDataUri();
        } catch (\Exception $e) {
            StatusCode::ERR($e->getMessage());
        }
    }

    /**
     * 方法3：传入字符，返回二维码图片流（用于网页链接直接展示）
     * @param string $content 二维码内容
     * @param int|null $size 尺寸
     * @param int|null $margin 边距
     * @param string|null $fgColor 前景色
     * @param string|null $bgColor 背景色
     * @return string|null 图片二进制流（PNG 格式），失败返回 null
     */
    public function image(
        string $content,
        ?int $size = null,
        ?int $margin = null,
        ?string $fgColor = null,
        ?string $bgColor = null
    ) {
        try {
            $rs = $this->create($content, $size, $margin, $fgColor, $bgColor);
            if (empty($rs)) {
                throw new \Exception('Base64 生成失败');
            }
            return $rs->getString();
        } catch (\Exception $e) {
            StatusCode::ERR($e->getMessage());
        }
    }

}
