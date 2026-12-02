<?php

declare(strict_types=1);


namespace App\Controller\Admin;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\RequestMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Di\Annotation\Inject;

use App\Controller\AbstractController;
use App\Middleware\AdminAuth;

use App\Server\Com\FilesServer;
use App\Annotation\Avalidate;
use App\Annotation\OperationLog;

#[Controller(prefix: '/admin/files/')]
class FileController extends AbstractController
{

    #[Inject()]
    protected FilesServer $filesServer;


    
    #[RequestMapping(path: "getfiles", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[Avalidate(rules:[
        ['name' => 'pagenum', 'rule' => 'integer|between:1,30','message'=>'数量不正确'],
        ['name' => 'pagesize', 'rule' => 'integer|between:1,100','message'=>'页数不正确'],
        ['name' => 'type', 'rule' => 'in:image,video,other,audio,voice','message'=>'类型不允许'],
    ])]
    public function getfiles()
    {
        $admin = $this->session->get('admin');
        if($this->request->input('apptype') == 1){
            $uniacid = 0;
        }else{
            $uniacid = $this->session->get('uniacid');
        }

        $all = $this->request->all();
        $rs = $this->filesServer->getImagesList($admin['id'],$uniacid,$all);

        if($this->request->input('isinit',0) == 1){
            $rs['sortlist'] = $this->filesServer->getAllsort($admin['id'],$uniacid);
        }
        return $this->Success($rs);
    }
    


    #[RequestMapping(path: "upload", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'上传文件')]
    #[Avalidate(rules:[
        ['name' => 'type', 'rule' => 'in:image,video,other,audio,voice','message'=>'类型不正确'],
    ])]
    public function upload(): array
    {
        $type = $this->request->input('type','image');
        $sortid = $this->request->input('sortid',0);
        $files = $this->request->getUploadedFiles();
        $admin = $this->session->get('admin');
        if($this->request->input('apptype') == 1){
            $uniacid = 0;
        }else{
            $uniacid = $this->session->get('uniacid');
        }

        $rs = $this->filesServer->uploader('admin',$admin['id'],$uniacid,$type,$files,$sortid);
        return $this->Success($rs,'已上传');
    }


    #[RequestMapping(path: "delete", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'删除文件')]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'integer','message'=>'类型不正确'],
    ])]
    public function delete()
    {   
        $admin = $this->session->get('admin');
        if($this->request->input('apptype') == 1){
            $uniacid = 0;
        }else{
            $uniacid = $this->session->get('uniacid');
        }
        $id = $this->request->input('id');
        $rs = $this->filesServer->delete($admin['id'],$uniacid,$id);
        return $this->Success($rs,'已删除');
    }


    #[RequestMapping(path: "uploadurl", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'上传文件')]
    #[Avalidate(rules:[
        ['name' => 'url', 'rule' => 'url','message'=>'链接不正确'],
        ['name' => 'type', 'rule' => 'in:image,video,audio,other','message'=>'类型不正确'],
    ])]
    public function uploadurl()
    {
        $url = $this->request->input('url');
        $type = $this->request->input('type');
        $sortid = $this->request->input('sortid',0);
        $admin = $this->session->get('admin');
        if($this->request->input('apptype') == 1){
            $uniacid = 0;
        }else{
            $uniacid = $this->session->get('uniacid');
        }
        $rs = $this->filesServer->uploaderByUrl($admin['id'],$uniacid,$url,$type,$sortid);
        return $this->Success($rs,'已上传');
    }


    
    #[RequestMapping(path: "addsort", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'添加文件分类')]
    #[Avalidate(rules:[
        ['name' => 'name', 'rule' => 'required','message'=>'未填写名称'],
    ])]
    public function addsort()
    {
        $admin = $this->session->get('admin');
        $post = [
            'name' => $this->request->input('name'),
            'pid' => $this->request->input('pid',0),
            'number' => $this->request->input('number',0),
            'id' => $this->request->input('id',0),
        ];
        if($this->request->input('apptype') == 1){
            $uniacid = 0;
        }else{
            $uniacid = $this->session->get('uniacid');
        }
        $rs = $this->filesServer->addSort($admin['id'],$uniacid,$post);
        return $this->Success($rs,'已保存');
    }


    #[RequestMapping(path: "deletesort", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'删除文件分类')]
    #[Avalidate(rules:[
        ['name' => 'id', 'rule' => 'integer','message'=>'id不正确'],
    ])]
    public function deletesort()
    {
        $admin = $this->session->get('admin');
        $id = $this->request->input('id',0);
        if($this->request->input('apptype') == 1){
            $uniacid = 0;
        }else{
            $uniacid = $this->session->get('uniacid');
        }
        $rs = $this->filesServer->deleteSort($admin['id'],$uniacid,$id);
        return $this->Success([],'已删除');
    }


    #[RequestMapping(path: "movetosort", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'将文件更改分类')]
    #[Avalidate(rules:[
        ['name' => 'sortid', 'rule' => 'integer','message'=>'分类id不正确'],
        ['name' => 'files', 'rule' => 'json','message'=>'文件数据不正确'],
    ])]
    public function movetosort()
    {
        $admin = $this->session->get('admin');
        $sortid = $this->request->input('sortid',0);
        $files = $this->request->input('files');
        $files = json_decode($files,true);
        if($this->request->input('apptype') == 1){
            $uniacid = 0;
        }else{
            $uniacid = $this->session->get('uniacid');
        }
        foreach($files as $v){
            $this->filesServer->changeSort($admin['id'],$uniacid,$v,$sortid);
        }
        return $this->Success([],'已调整');
    }


    #[RequestMapping(path: "deleteall", methods: "post")]
    #[Middleware(AdminAuth::class)]
    #[OperationLog(name:'批量删除文件')]
    #[Avalidate(rules:[
        ['name' => 'files', 'rule' => 'json','message'=>'文件数据不正确'],
    ])]
    public function deleteall()
    {
        $admin = $this->session->get('admin');
        $files = $this->request->input('files');
        $files = json_decode($files,true);
        if($this->request->input('apptype') == 1){
            $uniacid = 0;
        }else{
            $uniacid = $this->session->get('uniacid');
        }
        foreach($files as $v){
            $this->filesServer->delete($admin['id'],$uniacid,$v);
        }
        return $this->Success([],'已删除');
    }

}
