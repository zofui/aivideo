<?php

declare(strict_types = 1);

namespace App\Server\Data;

use Hyperf\Di\Annotation\Inject;
use Hyperf\Cache\Annotation\Cacheable;
use Hyperf\Cache\Annotation\CacheEvict;
use App\Annotation\Avalidate;

use App\Server\Settings\SettingServer;

use App\Common\StatusCode;
use App\Common\Util;
use App\Common\Encoder;

use App\Model\Data\Notice;
use App\Model\Data\NoticeReadlog;

class NoticeServer
{

    #[Inject()]
    protected Util $util;

    #[Inject()]
    protected Encoder $encoder;

    #[Inject()]
    protected SettingServer $settingServer;
    


    
    /**
     * 列表
     */
    public function List(int|string $uniacid,array $data) : array
    {
        $query = Notice::where('uniacid',0)->orderBy('id', 'desc');

        if(!empty($data['title'])){
            $query->where('title', $data['title']);
        }
        if(!empty($data['status'])){
            if($data['status'] == 1){
                $query->where('status', 0);
            }
            if($data['status'] == 2){
                $query->where('status', 1);
            }
        }
        if(!empty($data['endtime']) && is_string($data['endtime'])){
            $query->where('created_at', '>=', $data['endtime']);
        }
        if(!empty($data['starttime']) && is_Numeric($data['starttime'])){
            $query->where('created_at', '<=', date('Y-m-d H:i:s', $data['starttime']));
        }

        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {
                $list[] = $this->structItem($uniacid,$v);
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }
    
    
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "notice:#{code}",ttl:720000)]
    public function get(string $code): array
    {
        $info = Notice::where('code',$code)->first();
        if(empty($info['id'])){
            statusCode::ERR('数据不存在');
        }
        $info = $info->toArray();
        if($info['status'] == 1){
            statusCode::ERR('公告已下架');
        }
        $item = $this->structItem(0,$info);
        $item['content'] = !empty($info['content']) ? base64_decode($info['content']) : '';
        return $item;
    }


    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "notice:#{code}")]
    public function delCache($code)
    {
    }


    public function addinfo(string|int $uniacid,string|int $id)
    {
        if(empty($id)){
            return [
                'status' => 0,
                'content' => '',
                'istop' => 0,
                'istip' => 0,
            ];
        }else{
            $info = Notice::where('id',$id)->where('uniacid',$uniacid)->first();
            if(!$info['id']){
                statusCode::ERR('数据不存在');
            }
            return [
                'id' => $info['id'],
                'title' => $info['title'],
                'path' => $info['path'],
                'name' => $info['name'],
                'istop' => $info['istop'],
                'istip' => $info['istip'],
                'status' => $info['status'],
                'content' => base64_decode($info['content']),
            ];
        }
    }

    /**
     * 批量处理
     * @param $type 类型
     * @param $data 数据
     */
    #[Avalidate(rules:[
        ['name'=>'type','key' =>1,'rule'=>'in:delete,down,up,read','message'=>'处理类型不正确'],
    ])]
    public function deal(string|int $uniacid,string $type,array|string|null $data)
    {
        if(is_string($data)){
            $data = json_decode($data,true);
        }else{
            $data = $data;
        }
        if(empty($data) || !is_array($data)){
            statusCode::ERR('无数据');
        }

        if($type == 'read'){
            foreach($data as $v){
                $this->read($uniacid, $v);
            }
        }else{
            $list = Notice::where('uniacid',$uniacid)->whereIn('id',$data)->get()->toArray();
            if(empty($list)){
                statusCode::ERR('无数据处理');
            }
    
            if($type == 'delete'){
                Notice::whereIn('id',$data)->where('uniacid',$uniacid)->delete();
            }elseif($type == 'down'){
                Notice::whereIn('id',$data)->where('uniacid',$uniacid)->update(['status'=>1]);
            }elseif($type == 'up'){
                Notice::whereIn('id',$data)->where('uniacid',$uniacid)->update(['status'=>0]);
            }
    
            foreach($list as $v){
                $this->delCache($v['code']);
            }
        }

        return [
            'message' => '已处理',
            'data' => [],
        ];
    }


    /**
     * 未读公告数量
     * 1年前的公告不显示
     */
    public function getUnreadNotice(string|int $uniacid): array
    {
        $res = $this->List(0,['status'=>1,'pagenum'=>1,'pagesize'=>50,'endtime'=>time() - 3600*24*365]);

        $total = 0;
        $list = [];
        if(!empty($res['list'])){
            foreach($res['list'] as $v){
                $isread = $this->isRead($uniacid, $v['id']);
                if(!$isread){
                    $total++;
                    $list[] = $this->structItem($uniacid, $v);
                }
            }
        }
        return [
            'list' => $list,
            'total' => $total,
        ];
    }


    public function readall(string|int $uniacid)
    {
        $all = Notice::where('uniacid',0)->get()->toArray();
        if(!empty($all)){
            foreach($all as $v){
                $this->read($uniacid, $v['id']);
            }
        }
    }

    /**
     * 阅读
     */
    public function read(string|int $uniacid,string|int $id){
        $info = NoticeReadlog::where('uniacid',$uniacid)->where('nid',$id)->first();
        if(empty($info['id'])){
            NoticeReadlog::insert([
                'uniacid' => $uniacid,
                'nid' => $id,
            ]);
        }
        $this->delCacheIsRead($uniacid, $id);
    }

    /**
     * 是否已读
     */
    #[Cacheable(prefix: CACHE_PREFIX_KEY,value: "noticeisread:#{uniacid}:#{id}",ttl:720000)]
    public function isRead(string|int $uniacid,string|int $id)
    {
        $info = NoticeReadlog::where('uniacid',$uniacid)->where('nid',$id)->first();
        $this->delCacheIsRead($uniacid, $id);
        if(empty($info['id'])){
            return 0;
        }else{
            return 1;
        }
    }

    #[CacheEvict(prefix: CACHE_PREFIX_KEY,value: "noticeisread:#{uniacid}:#{id}")]
    public function delCacheIsRead(string|int $uniacid,string|int $id){
        
    }


    /**
     * 添加编辑
     * @param $uniacid 应用id 0是平台发给应用的公告
     * @param $jsondata 编辑的数据
     */
    public function add(string|int $uniacid,array|string|null $jsondata){

        $data = json_decode($jsondata,true);
        if(empty($data) || !is_array($data)){
            statusCode::ERR('数据错误');
        }
        $id = isset($data['id']) ? intval($data['id']) : 0;
        if($id > 0){
            $info = Notice::where('id',$data['id'])->where('uniacid',$uniacid)->first();
            if(!$info['id']){
                statusCode::ERR('数据不存在');
            }
        }
       
        $indata = [
            'uniacid' => $uniacid,
            'name' => !empty($data['name']) ? $data['name'] : '',
            'title' => !empty($data['title']) ? $data['title'] : '',
            'path' => !empty($data['path']) ? $data['path'] : '',
            'status' => $data['status'] ?? 0,
            'istop' => $data['istop'] ?? 0,
            'istip' => $data['istip'] ?? 0,
            'content' => !empty($data['content']) ? base64_encode($data['content']) : '',
        ];
        if(empty($indata['title'])){
            statusCode::ERR('未设置名称');
        }
        
        if($id > 0){
            $code = $info['code'];
            $rs = Notice::where('id',$info['id'])->update($indata);
        }else{
            $code = $this->createCode();
            $indata['code'] = $code;
            $id = Notice::insertGetId($indata);
            $rs = $id;
        }
        if(!$rs){
            statusCode::ERR('数据更新失败');
        }
        $this->delCache($code);

        return [
            'id' => $id,
        ];
    }
    
    public function createCode(){
        $code = $this->util->generateRandomString(8,2);
        $isset = Notice::where('code',$code)->first();
        if(empty($isset['id'])){
            return $code;
        }else{
            return $this->createCode();
        }
    }


    public function structItem(string|int $uniacid,array $v): array
    {
        $item = [
            'id' => $v['id'],
            'title' => $v['title'],
            'name' => $v['name'],
            'path' => $v['path'],
            'status' => $v['status'],
            'istop' => $v['istop'],
            'istip' => $v['istip'],
            'type' => 'notice',
            'created_at' => $v['created_at'],
            'statusstr' => $v['status'] == 1 ? '已下架' : '正常',
            'time' => $this->util->formatTime($v['created_at']),
            'isread' => $this->isRead($uniacid, $v['id']) ? 1 : 0,
        ];
        return $item;
    }

}