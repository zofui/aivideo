<?php

declare(strict_types=1);

namespace App\Server\Aivideo;

use App\Common\Edition;
use App\Model\Aivideo\AiworkProjectAgentLog;
use App\Model\Aivideo\AiworkTask;
use App\Server\Com\LogServer;
use App\Server\Site\MoneyServer;
use Hyperf\Di\Annotation\Inject;

/**
 * AI 任务消费计算与余额、积分扣减。
 */
final class BillingServer
{
    public const NONE = 0;
    public const PENDING = 1;
    public const PROCESSING = 2;
    public const DONE = 3;
    public const FAILED = 4;

    #[Inject]
    protected ModalServer $modalServer;

    #[Inject]
    protected MoneyServer $moneyServer;

    public static function initialDeductStatus(): int
    {
        return self::isEnabled() ? self::PENDING : self::NONE;
    }

    public static function isEnabled(): bool
    {
        return !Edition::isStandalone();
    }

    public function settleTask(
        int|string $uniacid,
        int|string $taskid,
        array $params,
        array $result
    ): void {
        if (!self::isEnabled()) {
            AiworkTask::where('id',intval($taskid))
                ->where('uniacid',intval($uniacid))
                ->whereIn('deduct_status',[self::PENDING,self::PROCESSING])
                ->update([
                    'deduct_status' => self::NONE,
                    'consume_money' => 0,
                    'consume_jifen' => 0,
                ]);
            return;
        }

        $claimed = AiworkTask::where('id',intval($taskid))
            ->where('uniacid',intval($uniacid))
            ->where('deduct_status',self::PENDING)
            ->update(['deduct_status'=>self::PROCESSING]);
        if(empty($claimed)){
            return;
        }

        try {
            $cost = $this->taskCost($uniacid,$params,$result);
            $deduction = $this->moneyServer->deductAiworkCost(
                $uniacid,
                $cost,
                'AI任务消费扣除 #'.intval($taskid),
                intval($taskid)
            );
            AiworkTask::where('id',intval($taskid))
                ->where('uniacid',intval($uniacid))
                ->update([
                    'deduct_status' => self::DONE,
                    'consume_money' => $deduction['money'],
                    'consume_jifen' => $deduction['jifen'],
                ]);
        }catch(\Throwable $e) {
            AiworkTask::where('id',intval($taskid))
                ->where('uniacid',intval($uniacid))
                ->update(['deduct_status'=>self::FAILED]);
            $this->logFailure('aiwork_task_billing_failed',$uniacid,$taskid,$e);
        }
    }

    public function settleAgentLog(
        int|string $uniacid,
        int|string $logId,
        float $cost
    ): void {
        if (!self::isEnabled()) {
            AiworkProjectAgentLog::where('id',intval($logId))
                ->where('uniacid',intval($uniacid))
                ->whereIn('deduct_status',[self::PENDING,self::PROCESSING])
                ->update([
                    'deduct_status' => self::NONE,
                    'consume_money' => 0,
                    'consume_jifen' => 0,
                ]);
            return;
        }

        $claimed = AiworkProjectAgentLog::where('id',intval($logId))
            ->where('uniacid',intval($uniacid))
            ->where('deduct_status',self::PENDING)
            ->update(['deduct_status'=>self::PROCESSING]);
        if(empty($claimed)){
            return;
        }

        try {
            $deduction = $this->moneyServer->deductAiworkCost(
                $uniacid,
                $cost,
                'AI项目角色消费扣除 #'.intval($logId),
                intval($logId)
            );
            AiworkProjectAgentLog::where('id',intval($logId))
                ->where('uniacid',intval($uniacid))
                ->update([
                    'deduct_status' => self::DONE,
                    'consume_money' => $deduction['money'],
                    'consume_jifen' => $deduction['jifen'],
                ]);
        }catch(\Throwable $e) {
            AiworkProjectAgentLog::where('id',intval($logId))
                ->where('uniacid',intval($uniacid))
                ->update(['deduct_status'=>self::FAILED]);
            $this->logFailure('aiwork_agent_billing_failed',$uniacid,$logId,$e);
        }
    }

    private function taskCost(int|string $uniacid,array $params,array $result): float
    {
        $modalId = intval($params['modal_id'] ?? 0);
        $versionId = intval($params['version_id'] ?? 0);
        if($modalId <= 0 || $versionId <= 0){
            return 0.0;
        }
        $modal = $this->modalServer->get($modalId);
        $version = array_find(
            $modal['versions'] ?? [],
            static fn(array $item): bool => intval($item['id'] ?? 0) === $versionId
        );
        if(empty($version['modalid'])){
            return 0.0;
        }

        $productId = (string)($params['product_id'] ?? '');
        $priceType = intval($version['pricetype'] ?? -1);
        if($priceType < 0){
            $priceType = match($productId){
                VideoParams::PRODUCT_TYPE_IMAGE => 2,
                VideoParams::PRODUCT_TYPE_VIDEO => 1,
                VideoParams::PRODUCT_TYPE_AUDIO => 3,
                VideoParams::PRODUCT_TYPE_SPEECH => 4,
                default => 0,
            };
        }

        if($priceType === 0){
            $usage = is_array($result['usage'] ?? null) ? $result['usage'] : [];
            $input = $this->price($uniacid,$modalId,$versionId,'free|in');
            $output = $this->price($uniacid,$modalId,$versionId,'free|out');
            return $this->round(
                (
                    intval($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0) * $input
                    + intval($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0) * $output
                ) / 1000000
            );
        }
        if($priceType === 1){
            return $this->durationCost(
                $uniacid,$modalId,$versionId,$params,$result,
                $this->videoPriceRule($params,$result)
            );
        }
        if($priceType === 2){
            return $this->imageCost($uniacid,$modalId,$versionId,$params,$result);
        }
        if($priceType === 3){
            return $this->durationCost(
                $uniacid,$modalId,$versionId,$params,$result,
                ['audio'=>'standard']
            );
        }
        if($priceType === 4){
            $price = $this->price($uniacid,$modalId,$versionId,['char'=>'wan']);
            return $this->round(mb_strlen((string)($params['prompt'] ?? '')) / 10000 * $price);
        }
        return 0.0;
    }

    private function imageCost(
        int|string $uniacid,
        int $modalId,
        int $versionId,
        array $params,
        array $result
    ): float {
        $images = is_array($result['data'] ?? null) ? $result['data'] : [];
        $product = (string)($params['mode'] ?? '') === 'splitimg' ? 'split' : 'create';
        $mode = 'text';
        foreach($params['assets'] ?? [] as $asset){
            if((string)($asset['kind'] ?? '') === 'image'){
                $mode = 'ref';
                break;
            }
        }
        $fallbackPixels = intval($params['image_width'] ?? 0)
            * intval($params['image_height'] ?? 0);
        $cost = 0.0;
        foreach($images as $image){
            if(!is_array($image) || empty($image['url']) || !empty($image['error'])){
                continue;
            }
            $pixels = $this->imagePixels($image);
            $pixels = $pixels > 0 ? $pixels : $fallbackPixels;
            $cost += $this->price($uniacid,$modalId,$versionId,[
                'product' => $product,
                'pixel' => $pixels >= 2610000 ? 'd261' : 'x261',
                'mode' => $mode,
            ]);
        }
        return $this->round($cost);
    }

    private function durationCost(
        int|string $uniacid,
        int $modalId,
        int $versionId,
        array $params,
        array $result,
        array $rule
    ): float {
        $duration = $this->duration(
            $result['duration']
            ?? $result['original_duration']
            ?? $params['duration']
            ?? 0
        );
        return $this->round($this->price($uniacid,$modalId,$versionId,$rule) * $duration);
    }

    private function videoPriceRule(array $params,array $result): array
    {
        $hasVideo = false;
        foreach($params['assets'] ?? [] as $asset){
            if((string)($asset['kind'] ?? '') === 'video'){
                $hasVideo = true;
                break;
            }
        }
        return [
            'video' => $hasVideo ? 'videoy' : 'videon',
            'resol' => (string)(
                $result['resolution']
                ?? $result['output']['resolution']
                ?? $result['content']['resolution']
                ?? $params['resolution']
                ?? ''
            ),
        ];
    }

    private function price(
        int|string $uniacid,
        int $modalId,
        int $versionId,
        string|array $rule
    ): float {
        $price = $this->modalServer->getPrice($uniacid,$modalId,$versionId,$rule);
        return (float)($price['price'] ?? 0);
    }

    private function parsePixels(string $size): int
    {
        if(preg_match('/^\s*(\d+)\s*[x×]\s*(\d+)\s*$/u',$size,$matches)){
            return intval($matches[1]) * intval($matches[2]);
        }
        return 0;
    }

    private function imagePixels(array $image): int
    {
        $width = intval($image['width'] ?? 0);
        $height = intval($image['height'] ?? 0);
        return $width > 0 && $height > 0
            ? $width * $height
            : $this->parsePixels((string)($image['size'] ?? ''));
    }

    private function duration(mixed $value): float
    {
        if(is_numeric($value)){
            return max(0,round((float)$value,3));
        }
        if(is_string($value) && preg_match('/\d+(?:\.\d+)?/',$value,$matches)){
            return round((float)$matches[0],3);
        }
        return 0.0;
    }

    private function round(float $fee): float
    {
        return round(max(0,$fee),6);
    }

    private function logFailure(
        string $event,
        int|string $uniacid,
        int|string $targetId,
        \Throwable $error
    ): void {
        LogServer::write(json_encode([
            'event' => $event,
            'uniacid' => intval($uniacid),
            'target_id' => intval($targetId),
            'error' => mb_substr($error->getMessage(),0,500),
        ],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
    }
}
