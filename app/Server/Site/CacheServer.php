<?php

declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Di\Annotation\AnnotationCollector;

use App\Server\Site\AdminServer;
use App\Common\StatusCode;
use App\Common\Util;

use Hyperf\Cache\CacheManager;
use App\Annotation\Avalidate;

class CacheServer
{

    #[Inject]
    protected AdminServer $adminServer;

    #[Inject]
    protected ContainerInterface $container;
    
    #[Inject]
    protected CacheManager $cache;
    
    /**
     * 列表
     * @param $data[pagenum,pagesize,name]
     */
    public function list(array $data) : array
    {

        $result = $this->getCacheList();
        $pageNum = max(1, $data['pagenum']);
        $pageSize = max(1, $data['pagesize']);
        $name = $data['name'] ?? '';
        $key = $data['key'] ?? '';
        
        // 2. 执行模糊搜索筛选
        $filtered = array_filter($result, function($item) use ($name, $key) {
            // 处理named字段搜索
            if (!empty($name)) {
                $namedValue = is_string($item['named']) ? $item['named'] : (string)$item['named'];
                if (strpos($namedValue, $name) === false) {
                    return false;
                }
            }
            
            // 处理value字段搜索
            if (!empty($key)) {
                $valueStr = is_scalar($item['value']) ? (string)$item['value'] : json_encode($item['value']);
                if (strpos($valueStr, $key) === false) {
                    return false;
                }
            }
            return true;
        });
        
        $total = count($filtered);
        
        $filtered = array_values($filtered);
        $offset = ($pageNum - 1) * $pageSize;
        $pageData = array_slice($filtered, $offset,intval($pageSize));   
        return [
            'total' => $total,
            'list' => $pageData,
        ];
    }
    
    
    /**
     * 清理缓存
     * @param $uniacid 应用id
     * @param $type single单个 vague模糊删除 all全部 allbyid单个应用的
     */
    public function delCache(int|string|null $uniacid,string $type,string $key='')
    {
        $pre = CACHE_PREFIX;

        /*if(!empty($key)){
            if($uniacid === 0 || $uniacid === '0'){
                $key = str_replace('#{uniacid}:','0:',$key);
            }elseif(!empty($uniacid)){
                $key = str_replace('#{uniacid}:',$uniacid.':',$key);
            }elseif(empty($uniacid)){
                $key = '*:';
            }
        }*/
        $driver = $this->cache->getDriver();

        if($type == 'single' || $type == 'vague'){
            if(empty($key)){
                StatusCode::ERR('还未选择key');
            }
            if($uniacid === 0 || $uniacid === '0'){
                $key = str_replace('#{uniacid}:','0:',$key);
            }elseif(!empty($uniacid)){
                $key = str_replace('#{uniacid}:',$uniacid.':',$key);
            }elseif(empty($uniacid)){
                $key = str_replace('#{uniacid}:','*:',$key);
            }
            if($type == 'single'){
                $driver->delete($pre.$key);
            }elseif($type == 'vague'){
                $driver->clearPrefix($pre.$key);
            }

        }elseif($type == 'all'){
            $driver->clearPrefix($pre);
        }elseif($type == 'allbyid'){
            if(!isset($uniacid)){
                StatusCode::ERR('还未选择应用');
            }
            $driver->clearPrefix($pre.$uniacid.':');
        }
        
        return [];
    }

    
    public function getCacheList()
    {
        $cacheableMethods = AnnotationCollector::getMethodsByAnnotation(Cacheable::class);
        $result = [];
        foreach ($cacheableMethods as $item) {
            $cacheable = $item['annotation']; // 注解实例，可直接访问其属性  
            
            $result[] = [
                'class' => $item['class'],       // 类名
                'method' => $item['method'],     // 方法名
                'prefix' => $cacheable->prefix,  // 缓存前缀
                'value' => $cacheable->value,    // 缓存键相关配置
                'ttl' => $cacheable->ttl,        // 过期时间
                'named' => $cacheable->named ?? '',    // 缓存名称
                'group' => $cacheable->group,    // 缓存分组
            ];
        }

        return $result;
    }


}