<?php

declare(strict_types = 1);

namespace App\Server\Com;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Annotation\Avalidate;

use App\Model\App\Sort;

use App\Common\StatusCode;
use App\Common\Util;


class SortServer
{


    public $product = 1;
    public $case = 2;
    public $article = 3;
    public $video = 4;
    public $course = 5;
    public $help = 6;

    /**
     * 添加分类
     * @param $uniacid 应用id
     * 
     */
    public function add($uniacid,$data) : array
    {
        $indata = [
            'name' => $data['name'] ?? '',
            'uniacid' => $uniacid,
            'type' => $data['type'] ?? 0,
            'pid' => $data['pid'] ?? 0,
            'thumb' => $data['thumb'] ?? '',
            'number' => $data['number'] ?? 0,
        ];
        if(empty($indata['name'])){
            statusCode::ERR('未设置名称');
        }

        if($data['id'] > 0){
            $sort = Sort::find($data['id']);
            if(empty($sort['id'])){
                statusCode::ERR('分类不存在');
            }
            if( $indata['uniacid'] > 0 && $sort['uniacid'] != $indata['uniacid']){
                statusCode::ERR('无权限编辑');
            }

            Sort::where('id',$data['id'])->update($indata);
            $id = $data['id'];
        }else{
            $id = Sort::insertGetId($indata);
        }
        $this->deleteSortCache($uniacid,$indata['type']);

        return [
            'id' => $id,
        ];
    }


    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:sort:#{type}",ttl:864000)]
    public function getAllsort($uniacid,$type)
    {
        $query = Sort::where('uniacid',$uniacid)->where('pid',0)->where('type',$type)->orderBy('number', 'desc')->get();
        if(!empty($query)){
            $rs = $query->toArray();
        }else{
            $rs = [];
        }
        $list = [];
        foreach ($rs as $v) {
            $thumb = !empty($v['thumb']) ? Util::tomedia($uniacid,$v['thumb']) : '';
            $item = [
                'id' => $v['id'],
                'pid' => 0,
                'name' => $v['name'],
                'number' => $v['number'],
                'thumb_url' => $thumb,
                'thumb' => $v['thumb'] ?? '',
                'down' => [],
            ];
            $query = Sort::where('uniacid',$uniacid)->where('pid',$v['id'])->orderBy('number', 'desc')->get();
            if(!empty($query)){
                $drs = $query->toArray();
            }else{
                $drs = [];
            }
            if(!empty($drs)){
                foreach ($drs as $vv) {
                    $thumb = !empty($v['thumb']) ? Util::tomedia($uniacid,$v['thumb']) : '';
                    $item['down'][] = [
                        'id' => $vv['id'],
                        'name' => $vv['name'],
                        'pid' => $v['id'],
                        'thumb_url' => $thumb,
                        'number' => $vv['number'],
                        'thumb' => $vv['thumb'] ?? '',
                    ];
                }
            }
            $list[] = $item;
        }
        $this->deleteSortCache($uniacid,$type);
        return $list;
    }

    /**
     * 删除分类
     */
    public function deleteSort($uniacid,$id):array
    {
        $sort = Sort::find($id);
        if(empty($sort['id'])){
            statusCode::ERR('分类不存在');
        }
        if( $uniacid > 0 && $sort['uniacid'] != $uniacid){
            statusCode::ERR('无权限删除');
        }
        $sort->delete();
        if($sort['pid'] <= 0){
            Sort::where('pid',$sort['id'])->delete();
        }
        $this->deleteSortCache($uniacid,$sort['type']);
        return [];
    }


    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "#{uniacid}:sort:#{type}")]
    public function deleteSortCache($uniacid,$type){
        return $uniacid;
    }

    
}