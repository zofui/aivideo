<?php

declare(strict_types = 1);

namespace App\Server\Site;

use Hyperf\Di\Annotation\Inject;

use App\Server\Site\AdminServer;
use App\Common\StatusCode;

use App\Annotation\Avalidate;
use App\Model\Site\Operationlog;

class OperationServer
{

    #[Inject]
    protected AdminServer $adminServer;


    
    /**
     * 列表
     * @param $data[pagenum,pagesize,name]
     */
    public function list(array $data) : array
    {
        $query = Operationlog::select();
        if(empty($data['ordby'])){
            $query->orderBy('id', 'desc');
        }

        if(!empty($data['type'])){
            $query->where('type', $data['type']);
        }
        if(!empty($data['adminid'])){
            $query->where('adminid', $data['adminid']);
        }
        if (!empty($data['name'])){
            $query->where('name','like', '%'.$data['name'].'%');
        }
        $pagenum = isset($data['pagenum']) ? intval($data['pagenum']) : 1;
        $pagesize = isset($data['pagesize']) ? intval($data['pagesize']) : 10;
        $rs = $query->paginate($pagesize,['*'],'page',$pagenum)->toArray();
        
        $list = [];
        if(!empty($rs['data'])){
            foreach ($rs['data'] as $v) {
                $adminname = '';
                if(!empty($v['adminid'])){
                    $admin = $this->adminServer->getAdmin($v['adminid']);
                    $adminname = $admin['username'] . '('.$v['adminid'].')';
                }

                $list[] = [
                    'id' => $v['id'],
                    'name' => $v['name'],
                    'path' => $v['path'],
                    'tips' => $v['tips'],
                    'content' => $v['content'],
                    'created_at' => $v['created_at'],
                    'admin' => $adminname
                ];
            }
        }
        return [
            'list' => $list,
            'total' => $rs['total'],
        ];
    }



    /**
     * 批量处理
     * @param $type 类型
     * @param $data 数据
     */
    #[Avalidate(rules:[
        ['name'=>'type','key' =>1,'rule'=>'in:delete,down,up,reset,clearall','message'=>'处理类型不正确'],
    ])]
    public function deal($adminid,string $type,array|string|null $data)
    {
        if(is_string($data)){
            $data = json_decode($data,true);
            if(empty($data) || !is_array($data)){
                statusCode::ERR('无数据处理');
            }
        }

        if(!empty($data)){
            $list = Operationlog::whereIn('id',$data)->get();
            $list = $list->toArray();
            if(empty($list)){
                statusCode::ERR('无数据处理');
            }
        }

        if($type == 'delete'){
            Operationlog::whereIn('id',$data)->delete();
        }elseif($type == 'clearall'){
            Operationlog::truncate();
        }
        return [
            'message' => '已处理',
            'data' => [],
        ];
    }

}